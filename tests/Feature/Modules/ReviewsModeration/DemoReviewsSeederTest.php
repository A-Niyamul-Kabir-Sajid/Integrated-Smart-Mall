<?php

namespace Tests\Feature\Modules\ReviewsModeration;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\AnalyticsReports\Services\Reporting\MallDashboardService;
use App\Modules\AnalyticsReports\Services\Reporting\ShopDashboardService;
use App\Modules\AnalyticsReports\Services\ReportPeriod;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\ReviewsModeration\Contracts\ReviewSummaryLookup;
use App\Modules\ReviewsModeration\Enums\ReportReason;
use App\Modules\ReviewsModeration\Enums\ReviewStatus;
use App\Modules\ReviewsModeration\Models\Review;
use App\Modules\ReviewsModeration\Services\ModerationService;
use App\Modules\ReviewsModeration\Services\ReviewPolicy;
use App\Modules\ReviewsModeration\Services\ReviewReplyService;
use App\Modules\ReviewsModeration\Services\ReviewReportService;
use App\Modules\ReviewsModeration\Services\ReviewService;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoMallSeeder;
use Database\Seeders\DemoReviewsSeeder;
use Database\Seeders\DemoSalesHistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The review demonstration data: every review state is present, all of it is marked as simulated, seeding again
 * replaces it, real reviews survive, and the rating-trend stories of the sales history are unchanged.
 */
class DemoReviewsSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedDemo(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoSalesHistorySeeder::class, DemoReviewsSeeder::class]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mallDashboard(Mall $mall, ReportPeriod $period): array
    {
        return app(MallDashboardService::class)->dashboard($this->user('mall.admin@demo.test'), $mall, $period);
    }

    /**
     * @param  array<string, mixed>  $dashboard
     * @return list<string>
     */
    private function ratingDeclines(array $dashboard): array
    {
        return collect($dashboard['quality_flags'])->where('kind', 'rating_decline')->pluck('shop')->values()->all();
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function reviewBy(string $name, string $shop): Review
    {
        return Review::query()->where('author_user_id', $this->user(DemoReviewsSeeder::ACCOUNT_PREFIX.$name.'@sim.demo.test')->getKey())
            ->where('shop_id', Shop::query()->where('name', $shop)->value('shop_id'))->whereNull('shop_product_id')->firstOrFail();
    }

    private function listing(string $shop, string $product, string $option): ShopProduct
    {
        return ShopProduct::query()->where('shop_id', Shop::query()->where('name', $shop)->value('shop_id'))
            ->whereHas('variant', fn ($v) => $v->where('label', $option)->whereHas('product', fn ($p) => $p->where('name', $product)))->firstOrFail();
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return collect(['users', 'reviews', 'review_verifications', 'review_replies', 'review_reports', 'moderation_actions', 'purchases', 'verification_tokens', 'token_redemptions'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();
    }

    public function test_every_review_state_is_seeded_through_the_real_rules(): void
    {
        $this->seedDemo();

        $own = DB::table('reviews')->join('users', 'users.user_id', '=', 'reviews.author_user_id')->where('users.email', 'like', 'rv.%@sim.demo.test');
        $this->assertSame(30, (clone $own)->count(), '17 reviews for the review states and 13 product ratings');
        $this->assertSame(['hidden' => 1, 'published' => 28, 'withdrawn' => 1], (clone $own)->selectRaw('reviews.status, count(*) as total')->groupBy('reviews.status')->pluck('total', 'status')->map(fn ($n): int => (int) $n)->sortKeys()->all());

        // Four verified reviews: two keep the badge, a refund and a moderator took the other two away.
        $this->assertSame(4, DB::table('review_verifications')->count());
        $this->assertSame(2, DB::table('review_verifications')->whereNull('revoked_at')->count());
        $this->assertSame(['Purchase refunded'], DB::table('review_verifications')->whereNotNull('revoked_at')->where('revocation_reason', 'like', 'Purchase%')->pluck('revocation_reason')->all());

        $coldCoffee = app(ReviewSummaryLookup::class)->forListing($this->listing('Cafe Brew', 'Cold Coffee', 'Regular')->getKey());
        $this->assertSame([2, 4.5, 1], [$coldCoffee->reviewCount, $coldCoffee->averageRating, $coldCoffee->verifiedCount]);
        $this->assertSame(0, app(ReviewSummaryLookup::class)->forListing($this->listing('Cafe Brew', 'Cold Coffee', 'Large')->getKey())->verifiedCount);

        // Replies: six public (two on product reviews, four on simulated Cafe Brew shop reviews), one removed.
        $this->assertSame(['hidden' => 1, 'published' => 6], DB::table('review_replies')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n): int => (int) $n)->sortKeys()->all());

        // The moderation desk: the two spam reviews with two open reports each first (the older one leads), then the
        // reviews with one report, oldest first.
        $admin = $this->user('mall.admin@demo.test');
        $mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->firstOrFail();
        $queue = app(ModerationService::class)->reportedReviews($admin, $mall);
        $this->assertSame([2, 2, 1, 1, 1], $queue->getCollection()->pluck('open_reports_count')->map(fn ($n): int => (int) $n)->all());
        $this->assertSame([$this->reviewBy('dev', 'Fresh Mart')->getKey(), $this->reviewBy('bilal', 'Phone Fix')->getKey()], $queue->getCollection()->take(2)->pluck('review_id')->all());
        $this->assertSame(1, DB::table('review_reports')->where('status', 'open')->whereNull('details')->where('review_id', $this->reviewBy('bilal', 'Phone Fix')->getKey())->count(), 'one report gives no explanation');
        $this->assertSame($this->reviewBy('dev', 'Fresh Mart')->getKey(), $queue->first()->getKey());
        $this->assertSame([$this->reviewBy('amina', 'Gadget Hub')->getKey()], app(ModerationService::class)->hiddenReviews($admin, $mall)->getCollection()->pluck('review_id')->all());
        $this->assertSame(['dismissed' => 1, 'open' => 7, 'resolved' => 1], DB::table('review_reports')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n): int => (int) $n)->sortKeys()->all());
        $this->assertSame(['hide', 'restore'], $this->reviewBy('esha', 'Book Nook')->moderationActions->pluck('action.value')->all());
        $this->assertSame(ReviewStatus::Published, $this->reviewBy('esha', 'Book Nook')->status);

        // The edit window: open for a review written three days ago, closed for one written 45 days ago.
        $this->assertTrue(ReviewPolicy::authorMayEdit($this->reviewBy('amina', 'Fresh Mart')));
        $this->assertFalse(ReviewPolicy::authorMayEdit($this->reviewBy('bilal', 'Style Avenue')));
        $this->assertSame(ReviewStatus::Withdrawn, $this->reviewBy('amina', 'Juice Corner')->status);

        // The verifying sales are simulated and dated before the reviews they verify.
        $this->assertSame(4, DB::table('purchases')->where('external_receipt_ref', 'like', DemoReviewsSeeder::RECEIPT_PREFIX.'%')->count());
        $this->assertSame(0, DB::table('review_verifications')->join('reviews', 'reviews.review_id', '=', 'review_verifications.review_id')
            ->join('token_redemptions', 'token_redemptions.verification_token_id', '=', 'review_verifications.verification_token_id')
            ->join('verification_tokens', 'verification_tokens.verification_token_id', '=', 'token_redemptions.verification_token_id')
            ->join('purchase_items', 'purchase_items.purchase_item_id', '=', 'verification_tokens.purchase_item_id')
            ->join('purchases', 'purchases.purchase_id', '=', 'purchase_items.purchase_id')
            ->whereColumn('purchases.purchased_at', '>=', 'reviews.created_at')->count());
    }

    public function test_the_demo_reviews_are_counted_as_simulated_and_keep_the_trend_stories(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoSalesHistorySeeder::class]);

        $mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->firstOrFail();
        $period = ReportPeriod::fromInput($mall, now($mall->timezone)->subDays(179)->format('Y-m-d'), now($mall->timezone)->subDay()->format('Y-m-d'));
        // The sales history is generated back from today, so on some days it flags another shop by chance; compare with it.
        $declinesFromSalesHistory = $this->ratingDeclines($this->mallDashboard($mall, $period));

        $this->seed(DemoReviewsSeeder::class);
        $dashboard = $this->mallDashboard($mall, $period);

        $this->assertSame($dashboard['provenance']['reviews']['total'], $dashboard['provenance']['reviews']['simulated'], 'every seeded review comes from a simulated account');
        $this->assertGreaterThan(0, $dashboard['provenance']['reviews']['total']);

        $this->assertContains('Cafe Brew', $declinesFromSalesHistory);
        $this->assertSame($declinesFromSalesHistory, $this->ratingDeclines($dashboard), 'the review demonstrations do not create or hide a rating decline');

        // The sales history builds Cafe Brew's ratings on a line falling 0.28 stars every 9 days (-0.93 per 30 days).
        $trend = app(ShopDashboardService::class)->dashboard($this->user('owner@demo.test'), Shop::query()->where('name', 'Cafe Brew')->firstOrFail(), ReportPeriod::fromInput($mall, null, null))['feedback']['trend'];
        $this->assertTrue($trend['available'] && $trend['significant']);
        $this->assertEqualsWithDelta(-0.93, $trend['slope_per_30_days'], 0.3);
    }

    public function test_seeding_again_replaces_the_demo_reviews_and_keeps_real_ones(): void
    {
        $this->seedDemo();

        $customer = $this->user('customer@demo.test');
        $real = app(ReviewService::class)->submitShopReview($customer, Shop::query()->where('name', 'Cafe Brew')->firstOrFail(), ['rating' => 5, 'body' => 'A real review that must survive.']);
        app(ReviewReplyService::class)->reply($this->user('owner@demo.test'), $real, 'A real reply that must survive.');
        $first = $this->counts();

        $this->seed(DemoReviewsSeeder::class);
        $this->assertSame($first, $this->counts(), 'running the seeder again replaces its records instead of adding to them');

        $this->seed([DemoSalesHistorySeeder::class, DemoReviewsSeeder::class]);
        $this->assertSame($first, $this->counts(), 'the sales history can be seeded again on top of the review demonstrations');

        $this->assertSame(ReviewStatus::Published, $real->fresh()->status);
        $this->assertSame(1, $real->replies()->count());
    }

    public function test_the_sales_history_can_be_seeded_again_after_someone_answered_or_reported_a_simulated_review(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoSalesHistorySeeder::class]);

        $simulated = Review::query()->where('shop_id', Shop::query()->where('name', 'Cafe Brew')->value('shop_id'))->firstOrFail();
        app(ReviewReplyService::class)->reply($this->user('owner@demo.test'), $simulated, 'Thanks for visiting.');
        $report = app(ReviewReportService::class)->report($this->user('customer@demo.test'), $simulated, ReportReason::Other, 'Checking the desk.');
        app(ModerationService::class)->dismissReport($this->user('mall.admin@demo.test'), $report, 'Nothing wrong.');
        $reviews = DB::table('reviews')->count();

        $this->seed(DemoSalesHistorySeeder::class);

        $this->assertSame($reviews, DB::table('reviews')->count());
        $this->assertSame(0, DB::table('review_replies')->count() + DB::table('review_reports')->count() + DB::table('moderation_actions')->count());
    }
}

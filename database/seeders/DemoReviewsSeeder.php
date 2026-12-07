<?php

namespace Database\Seeders;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\RoleAssignmentService;
use App\Modules\AnalyticsReports\Services\Reporting\SourceData;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\PurchaseVerification\Enums\PurchaseStatus;
use App\Modules\PurchaseVerification\Models\Purchase;
use App\Modules\PurchaseVerification\Services\PurchaseService;
use App\Modules\PurchaseVerification\Services\VerificationCredentialService;
use App\Modules\ReviewsModeration\Enums\ReportReason;
use App\Modules\ReviewsModeration\Models\Review;
use App\Modules\ReviewsModeration\Services\ModerationService;
use App\Modules\ReviewsModeration\Services\ReviewReplyService;
use App\Modules\ReviewsModeration\Services\ReviewReportService;
use App\Modules\ReviewsModeration\Services\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Simulated reviews in every state the review system has, so it can be checked by hand: verified, unverified,
 * badge revoked by a refund, badge removed by a moderator, shop replies (one removed again), open reports,
 * a hidden review, a hidden-then-restored review, a dismissed report, a withdrawn review, a review still
 * inside the 30-day edit window and one outside it, and product ratings for several offers.
 *
 * Everything goes through the real services (sale recording, purchase codes, reviews, replies, reports and
 * moderation), so seeding also exercises their rules. The reviewers are accounts at sim.demo.test (password
 * "password"), so reports count their reviews as simulated; the verifying sales have receipts starting SIM-RV-.
 * Reviews used for moderation are dated more than 120 days ago, outside the rating-trend window, so they do not
 * change the trend stories of DemoSalesHistorySeeder. Running the seeder again replaces what it created.
 * Requires DemoMallSeeder and DemoAccountsSeeder; replies on DemoSalesHistorySeeder's Cafe Brew reviews are
 * added when those exist. Never run against real data.
 */
class DemoReviewsSeeder extends Seeder
{
    public const ACCOUNT_PREFIX = 'rv.';

    public const RECEIPT_PREFIX = 'SIM-RV-';

    /**
     * Local part => display name of the reviewers people can sign in as.
     */
    public const REVIEWERS = [
        'amina' => 'Amina Rahman (simulated)',
        'bilal' => 'Bilal Hossain (simulated)',
        'chitra' => 'Chitra Das (simulated)',
        'dev' => 'Dev Sarkar (simulated)',
        'esha' => 'Esha Khan (simulated)',
    ];

    private const SHOPPERS = 6;

    /**
     * Unverified product reviews: [shop, product, option, rating, body, days ago].
     */
    private const PRODUCT_RATINGS = [
        ['Fresh Mart', 'Mineral Water', '500 ml bottle', 4, 'Cold and cheap, always in stock.', 170],
        ['Fresh Mart', 'Mineral Water', '500 ml bottle', 5, 'Exactly what you expect, good price.', 160],
        ['Fresh Mart', 'Mineral Water', '500 ml bottle', 4, 'Fine, the fridge could be colder.', 150],
        ['Juice Corner', 'Mango Juice', 'Regular cup', 5, 'Thick and fresh, real mango taste.', 165],
        ['Juice Corner', 'Mango Juice', 'Regular cup', 4, 'Tasty but a little too sweet for me.', 145],
        ['Food Court', 'Chicken Burger', 'Burger with fries', 3, 'Burger was fine, fries were cold.', 168],
        ['Food Court', 'Chicken Burger', 'Burger with fries', 4, 'Juicy chicken and a big portion.', 152],
        ['Food Court', 'Chicken Burger', 'Burger with fries', 2, 'Took twenty minutes and was dry.', 140],
        ['Style Avenue', 'Cotton T-Shirt', 'Size M', 4, 'Soft cotton, kept its shape after washing.', 158],
        ['Style Avenue', 'Cotton T-Shirt', 'Size M', 5, 'Great fit and a good price.', 142],
        ['Gadget Hub', 'USB-C Charger 20W', '20 W', 4, 'Charges my phone fast, gets a bit warm.', 162],
        ['Gadget Hub', 'USB-C Charger 20W', '20 W', 3, 'Works, but the cable is not included.', 148],
        ['Phone Fix', 'USB-C Charger 20W', '20 W', 5, 'Cheaper than elsewhere and works well.', 155],
    ];

    private Mall $mall;

    private CarbonImmutable $today;

    /** @var array<string, User> */
    private array $people = [];

    public function __construct(
        private readonly ReviewService $reviews,
        private readonly ReviewReplyService $replies,
        private readonly ReviewReportService $reports,
        private readonly ModerationService $moderation,
        private readonly PurchaseService $purchases,
        private readonly VerificationCredentialService $credentials,
        private readonly RoleAssignmentService $roles,
    ) {}

    public function run(): void
    {
        $mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->first();
        $staff = User::query()->whereIn('email', ['owner@demo.test', 'manager@demo.test', 'staff@demo.test', 'mall.admin@demo.test'])->get()->keyBy('email');

        if ($mall === null || $staff->count() < 4) {
            return;
        }

        $this->mall = $mall;
        $this->today = CarbonImmutable::now($mall->timezone)->startOfDay();
        $this->clear();

        $owner = $staff['owner@demo.test'];
        $admin = $staff['mall.admin@demo.test'];

        foreach (self::REVIEWERS as $name => $display) {
            $this->people[$name] = $this->account(self::ACCOUNT_PREFIX.$name.SourceData::SIMULATED_REVIEWER_DOMAIN, $display);
        }

        // Cafe Brew: verified product reviews (a sale and a purchase code each), one unverified.
        $coldCoffee = $this->verified('amina', $owner, 'Cold Coffee', 'Regular', 5, 'Smooth and not too sweet. My go-to iced coffee.', 136, 135, 1);
        $espresso = $this->verified('bilal', $owner, 'Espresso', 'Single shot', 4, 'Strong shot with a good crema, a little pricey.', 149, 148, 2);
        $refunded = $this->verified('bilal', $owner, 'Cold Coffee', 'Large', 2, 'Mostly ice, the large size is not worth it.', 131, 130, 3);
        $croissant = $this->verified('chitra', $owner, 'Butter Croissant', 'One piece', 5, 'Flaky and buttery, clearly baked fresh.', 129, 128, 4);
        $this->listingReview('esha', 'Cafe Brew', 'Cold Coffee', 'Regular', 4, 'Good coffee, but the queue was long.', 126);

        // The refund takes the badge away automatically; a moderator removes another one.
        $this->purchases->changeStatus($owner, Purchase::query()->where('external_receipt_ref', self::RECEIPT_PREFIX.'03')->firstOrFail(), PurchaseStatus::Refunded);
        $this->moderation->revokeVerification($admin, $croissant, 'Simulated case: the receipt was shared by another customer.');

        // Shop replies: on product reviews and on the simulated Cafe Brew shop reviews, one removed again.
        $this->replies->reply($owner, $coldCoffee, 'Thank you, Amina! See you again soon.');
        $this->replies->reply($staff['manager@demo.test'], $refunded, 'Sorry about that. We have changed how much ice goes into the large cup.');
        $this->replyToSimulatedShopReviews($owner, $staff['staff@demo.test']);

        // Fresh Mart: a review inside the 30-day edit window, and a spam review with two open reports.
        $this->shopReview('amina', 'Fresh Mart', 4, 'Good selection of fresh fruit and a quick checkout.', 3);
        $spam = $this->shopReview('dev', 'Fresh Mart', 1, 'Cheap phones on my page, message me for deals!!!', 140);
        $this->reports->report($this->people['bilal'], $spam, ReportReason::Spam, 'Advertising another business.');
        $this->reports->report($this->people['chitra'], $spam, ReportReason::Other, 'This is an advert, not a review of the shop.');

        // Gadget Hub: an abusive review reported and hidden; a product review with an open report; one plain.
        $abusive = $this->shopReview('amina', 'Gadget Hub', 1, 'The staff are liars and cheats, never come here.', 138);
        $this->reports->report($this->people['esha'], $abusive, ReportReason::Abuse, 'Insults the staff instead of describing the visit.');
        $this->moderation->hide($admin, $abusive, 'Personal abuse against staff breaks the review rules.');
        $earbuds = $this->listingReview('esha', 'Gadget Hub', 'Wireless Earbuds', 'White', 2, 'The left earbud stopped charging after a week.', 134);
        $this->reports->report($this->people['dev'], $earbuds, ReportReason::ConflictOfInterest, 'I believe this reviewer works at a competing shop.');
        $this->listingReview('chitra', 'Gadget Hub', 'Wireless Earbuds', 'Black', 4, 'Good sound for the price; the case feels cheap.', 133);

        // Book Nook: hidden by mistake and restored, so the history has two decisions.
        $restored = $this->shopReview('esha', 'Book Nook', 2, 'Could not find the book I wanted and nobody helped.', 137);
        $this->moderation->hide($admin, $restored, 'Simulated case: hidden during a spam sweep.');
        $this->moderation->restore($admin, $restored, 'Checked again: a genuine experience, so it goes back up.');
        $this->spreadHistory($restored);

        // Pharma Care: a report that the moderator dismissed.
        $dismissed = $this->shopReview('dev', 'Pharma Care', 5, 'The pharmacist explained the dosage clearly.', 139);
        $this->reports->report($this->people['amina'], $dismissed, ReportReason::Other, 'I think the reviewer is a friend of the owner.');
        $this->moderation->dismissOpenReports($admin, $dismissed, 'No sign of a conflict of interest; the review stays.');

        // More of the moderation desk: another spam review with two reports (one gives no explanation), a harsh
        // review reported as abusive without an explanation, and a review by the owner's relative.
        $repairSpam = $this->shopReview('bilal', 'Phone Fix', 1, 'Half-price screen repairs at my stall upstairs, call me before you pay here!', 136);
        $this->reports->report($this->people['amina'], $repairSpam, ReportReason::Spam);
        $this->reports->report($this->people['esha'], $repairSpam, ReportReason::Other, 'Not a review of Phone Fix: it sends people to another stall.');
        $harsh = $this->shopReview('chitra', 'Food Court', 2, 'The counter staff shouted at me and the rice was cold.', 132);
        $this->reports->report($this->people['dev'], $harsh, ReportReason::Abuse);
        $relative = $this->shopReview('esha', 'Shoilo', 5, 'Best shop in the mall, buy everything here! My uncle runs it.', 131);
        $this->reports->report($this->people['amina'], $relative, ReportReason::ConflictOfInterest, 'The reviewer says the owner is her uncle.');

        // Juice Corner: withdrawn by its author. Style Avenue: outside the 30-day edit window.
        $this->reviews->withdrawReview($this->people['amina'], $this->shopReview('amina', 'Juice Corner', 3, 'Nice juices, but they had run out of mango.', 40));
        $this->shopReview('bilal', 'Style Avenue', 4, 'Nice panjabi collection; the fitting rooms were busy.', 45);

        $this->productRatings();
        $this->summary();
    }

    /**
     * Removes what the review demonstrations attach to simulated records: moderation history, reports, replies and
     * purchase verifications of reviews written by simulated accounts, reports filed by simulated accounts, and the
     * purchase codes of simulated sales. DemoSalesHistorySeeder calls this before it deletes simulated reviews and
     * sales, so it can run again even after someone replied to or reported a simulated review.
     */
    public static function removeDependentsOfSimulatedRecords(): void
    {
        $simulated = DB::table('users')->where('email', 'like', '%'.SourceData::SIMULATED_REVIEWER_DOMAIN)->pluck('user_id');
        $reviews = DB::table('reviews')->whereIn('author_user_id', $simulated)->pluck('review_id');

        foreach ($reviews->chunk(500) as $chunk) {
            DB::table('moderation_actions')->whereIn('review_id', $chunk)->delete();
            DB::table('review_reports')->whereIn('review_id', $chunk)->delete();
            DB::table('review_replies')->whereIn('review_id', $chunk)->delete();
            DB::table('review_verifications')->whereIn('review_id', $chunk)->delete();
        }

        $filed = DB::table('review_reports')->whereIn('reporter_user_id', $simulated)->pluck('review_report_id');
        DB::table('moderation_actions')->whereIn('review_report_id', $filed)->delete();
        DB::table('review_reports')->whereIn('review_report_id', $filed)->delete();

        $tokens = DB::table('verification_tokens')
            ->join('purchase_items', 'purchase_items.purchase_item_id', '=', 'verification_tokens.purchase_item_id')
            ->join('purchases', 'purchases.purchase_id', '=', 'purchase_items.purchase_id')
            ->where('purchases.external_receipt_ref', 'like', SourceData::SIMULATED_PREFIX.'%')
            ->pluck('verification_tokens.verification_token_id');

        DB::table('review_verifications')->whereIn('verification_token_id', $tokens)->delete();
        DB::table('token_redemptions')->whereIn('verification_token_id', $tokens)->delete();
        DB::table('verification_tokens')->whereIn('verification_token_id', $tokens)->delete();
    }

    private function clear(): void
    {
        self::removeDependentsOfSimulatedRecords();

        $own = DB::table('users')->where('email', 'like', self::ACCOUNT_PREFIX.'%'.SourceData::SIMULATED_REVIEWER_DOMAIN)->pluck('user_id');
        DB::table('reviews')->whereIn('author_user_id', $own)->delete();

        $sales = DB::table('purchases')->where('external_receipt_ref', 'like', self::RECEIPT_PREFIX.'%')->pluck('purchase_id');
        DB::table('purchase_items')->whereIn('purchase_id', $sales)->delete();
        DB::table('purchases')->whereIn('purchase_id', $sales)->delete();
    }

    private function account(string $email, string $name): User
    {
        $user = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email, 'display_name' => $name]);
        $this->roles->assignPlatformRole($user, RoleCode::Customer);

        return $user;
    }

    /**
     * A sale of one listing to the reviewer, a purchase code for it, and the reviewer's product review verified
     * with that code, dated as if the sale and the review happened on those days.
     */
    private function verified(string $who, User $seller, string $product, string $option, int $rating, string $body, int $soldDaysAgo, int $reviewedDaysAgo, int $number): Review
    {
        $listing = $this->listing('Cafe Brew', $product, $option);
        $soldAt = $this->at($soldDaysAgo);
        $purchase = $this->purchases->recordPurchase($seller, $listing->shop, [
            'external_receipt_ref' => sprintf('%s%02d', self::RECEIPT_PREFIX, $number),
            'buyer_user_id' => $this->people[$who]->getKey(),
            'purchased_at' => $soldAt,
            'items' => [['shop_product_id' => $listing->getKey(), 'quantity' => 1]],
        ]);
        $issued = $this->credentials->issueCredential($seller, $purchase->items->first());
        $review = $this->reviews->submitProductReview($this->people[$who], $listing, ['rating' => $rating, 'body' => $body], $issued->secret);

        $reviewedAt = $this->at($reviewedDaysAgo);
        DB::table('purchases')->where('purchase_id', $purchase->getKey())->update(['recorded_at' => $soldAt]);
        DB::table('verification_tokens')->where('purchase_item_id', $purchase->items->first()->getKey())->update(['issued_at' => $soldAt->addHour()]);
        DB::table('token_redemptions')->where('verification_token_id', $review->verification->verification_token_id)->update(['redeemed_at' => $reviewedAt]);
        DB::table('review_verifications')->where('review_id', $review->getKey())->update(['verified_at' => $reviewedAt]);
        $this->backdate($review, $reviewedAt);

        return $review->refresh();
    }

    private function listingReview(string $who, string $shop, string $product, string $option, int $rating, string $body, int $daysAgo): Review
    {
        $review = $this->reviews->submitProductReview($this->people[$who], $this->listing($shop, $product, $option), ['rating' => $rating, 'body' => $body]);
        $this->backdate($review, $this->at($daysAgo));

        return $review->refresh();
    }

    private function shopReview(string $who, string $shop, int $rating, string $body, int $daysAgo): Review
    {
        $review = $this->reviews->submitShopReview($this->people[$who], $this->shop($shop), ['rating' => $rating, 'body' => $body]);
        $this->backdate($review, $this->at($daysAgo));

        return $review->refresh();
    }

    /**
     * Replies to four of the simulated Cafe Brew shop reviews and removes a fifth reply again, leaving the rest
     * for the "Not answered yet" tab.
     */
    private function replyToSimulatedShopReviews(User $owner, User $staff): void
    {
        $simulated = Review::query()->where('shop_id', $this->shop('Cafe Brew')->getKey())->whereNull('shop_product_id')->published()
            ->whereHas('author', fn ($author) => $author->where('email', 'like', '%'.SourceData::SIMULATED_REVIEWER_DOMAIN))
            ->with('shop')->orderBy('created_at')->get();

        $texts = [
            'Thank you for the kind words, we hope to see you again.',
            'Glad you enjoyed it! Try the new cold brew next time.',
            'Sorry about the wait. We have added a second cashier at weekends.',
            'Thank you for telling us. The manager will speak to the team.',
        ];

        foreach ($simulated->take(4)->values() as $i => $review) {
            $this->replies->reply($i === 3 ? $staff : $owner, $review, $texts[$i]);
        }

        if ($simulated->count() > 4) {
            $this->replies->hideReply($owner, $this->replies->reply($owner, $simulated[4], 'A reply the shop removed again.'));
        }
    }

    private function productRatings(): void
    {
        $shoppers = [];

        for ($i = 1; $i <= self::SHOPPERS; $i++) {
            $shoppers[] = $this->account(sprintf('%sshopper%02d%s', self::ACCOUNT_PREFIX, $i, SourceData::SIMULATED_REVIEWER_DOMAIN), "Shopper {$i} (simulated)");
        }

        foreach (self::PRODUCT_RATINGS as $i => [$shop, $product, $option, $rating, $body, $daysAgo]) {
            $review = $this->reviews->submitProductReview($shoppers[$i % self::SHOPPERS], $this->listing($shop, $product, $option), ['rating' => $rating, 'body' => $body]);
            $this->backdate($review, $this->at($daysAgo));
        }
    }

    /**
     * Separates the hide and the restore in time, so the history lists them in the order they happened.
     */
    private function spreadHistory(Review $review): void
    {
        $actions = DB::table('moderation_actions')->where('review_id', $review->getKey())->orderBy('action')->get(['moderation_action_id', 'action']);

        foreach ($actions as $action) {
            DB::table('moderation_actions')->where('moderation_action_id', $action->moderation_action_id)
                ->update(['created_at' => now()->subDays($action->action === 'hide' ? 2 : 1)]);
        }
    }

    private function backdate(Review $review, CarbonImmutable $at): void
    {
        DB::table('reviews')->where('review_id', $review->getKey())->update(['created_at' => $at, 'updated_at' => $at]);
    }

    private function at(int $daysAgo): CarbonImmutable
    {
        return $this->today->subDays($daysAgo)->addHours(14)->utc();
    }

    private function shop(string $name): Shop
    {
        return Shop::query()->whereBelongsTo($this->mall)->where('name', $name)->firstOrFail();
    }

    private function listing(string $shop, string $product, string $option): ShopProduct
    {
        return ShopProduct::query()->active()->with('shop')
            ->where('shop_id', $this->shop($shop)->getKey())
            ->whereHas('variant', fn ($variant) => $variant->where('label', $option)->whereHas('product', fn ($p) => $p->where('name', $product)))
            ->firstOrFail();
    }

    private function summary(): void
    {
        $this->command?->info('Review demo data: sign in with password "password" as '.implode(', ', array_map(fn (string $n): string => self::ACCOUNT_PREFIX.$n.SourceData::SIMULATED_REVIEWER_DOMAIN, array_keys(self::REVIEWERS))).'.');
    }
}

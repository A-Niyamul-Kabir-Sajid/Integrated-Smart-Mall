<?php

namespace Tests\Feature\Seeders;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallOwnerAdmin\Models\Announcement;
use App\Modules\MallOwnerAdmin\Models\Complaint;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ShopOwnerOperations\Models\ShopOrder;
use App\Modules\ShopOwnerOperations\Models\ShopPromotion;
use App\Modules\ShopOwnerOperations\Models\ShopReturn;
use App\Modules\ShopOwnerOperations\Models\SupportThread;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\DemoMallSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DemoContentSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tables the demo left empty before this seeder, each of which must now hold something.
     */
    private const FILLED = [
        'announcements', 'map_displays', 'favourite_shops', 'favourite_products', 'shopping_lists', 'shopping_list_items',
        'user_preferences', 'parking_locations', 'shop_promotions', 'promotion_redemptions', 'stock_movements',
        'support_threads', 'support_messages', 'shop_staff_invitations', 'shop_order_events', 'purchase_receipts',
        'shop_returns', 'shop_return_items', 'shop_return_events', 'complaint_events',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_every_kind_of_content_is_seeded(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

        foreach (self::FILLED as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), "{$table} has demonstration rows");
        }

        $this->assertSame(['event' => 4, 'notice' => 6], Announcement::query()->get()->countBy(fn (Announcement $item): string => $item->kind->value)->sortKeys()->all());
        $this->assertSame(['archived', 'draft', 'published'], Announcement::query()->pluck('status')->map->value->unique()->sort()->values()->all());
        $this->assertSame(['advertisement', 'shop_sign'], MapDisplay::query()->pluck('kind')->map->value->unique()->sort()->values()->all());
        $listedShops = Shop::query()->listed()->pluck('shop_id')->sort()->values()->all();
        $this->assertSame($listedShops, MapDisplay::query()->where('kind', 'shop_sign')->pluck('shop_id')->sort()->values()->all(), 'one shop sign for every listed shop');
        $this->assertSame(4, MapDisplay::query()->where('kind', 'advertisement')->where('hidden', false)->count(), 'ads ready to place');
        $this->assertEqualsCanonicalizing(['accepted', 'cancelled', 'completed', 'ready', 'requested'], ShopOrder::query()->pluck('status')->map->value->all());
        $this->assertEqualsCanonicalizing(['completed', 'completed', 'requested'], ShopReturn::query()->pluck('status')->map->value->all());
        $this->assertEqualsCanonicalizing(['in_progress', 'open', 'resolved'], Complaint::query()->pluck('status')->map->value->all());
        $this->assertSame(1, ShopPromotion::query()->where('is_paused', true)->count());
        $this->assertSame(1, SupportThread::query()->where('status', 'closed')->count());
    }

    public function test_the_public_news_page_lists_events_and_notices(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

        $this->get(route('announcements.index', DemoMallSeeder::MALL_SLUG))->assertOk()
            ->assertSee('Winter Book Fair')
            ->assertSee('Live Acoustic Evening')
            ->assertSee('Car park ramp resurfacing')
            ->assertDontSee('Escalator maintenance on Friday morning')
            ->assertDontSee('Extended hours during the winter sale')
            ->assertDontSee('Old parking fee notice');
    }

    public function test_the_demo_mall_stays_within_its_map_spaces_and_the_shopper_can_sign_in(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

        $this->assertSame(16, Shop::query()->whereIn('status', ['active', 'closed'])->count());
        $this->assertTrue(auth()->attempt(['email' => DemoContentSeeder::SHOPPER_EMAIL, 'password' => DemoAccountsSeeder::PASSWORD]));
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);
        $counts = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), [...self::FILLED, 'users', 'purchases', 'shop_orders', 'complaints']);
        $before = $counts();

        $this->seed(DemoContentSeeder::class);

        $this->assertSame($before, $counts());
    }

    public function test_nothing_is_seeded_without_the_demo_mall(): void
    {
        $this->seed(DemoContentSeeder::class);

        $this->assertSame(0, Announcement::query()->count());
        $this->assertSame(0, User::query()->count());
    }
}

<?php

namespace Tests\Feature\Seeders;

use App\Modules\MallShopDirectory\Enums\MallStatus;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use Database\Seeders\DemoMallSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoMallSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_one_active_demo_mall(): void
    {
        $this->seed(DemoMallSeeder::class);

        $mall = Mall::query()->sole();
        $this->assertSame(DemoMallSeeder::MALL_SLUG, $mall->slug);
        $this->assertSame(MallStatus::Active, $mall->status);
        $this->assertSame('Asia/Dhaka', $mall->timezone);
        $this->assertSame(['B1', 'G', 'F1'], $mall->floors()->pluck('code')->all());
        $this->assertSame(27, Facility::query()->count());
        $this->assertSame(1, Facility::query()->where('status', 'temporarily_closed')->count());
        $perFloor = fn (string $type): array => Facility::query()->where('facility_type', $type)->with('floor')->get()
            ->countBy('floor.code')->sortKeys()->all();
        $this->assertSame(['F1' => 2, 'G' => 2], $perFloor('toilet'), 'Two washrooms on each shopping floor.');
        $this->assertSame(['F1' => 1, 'G' => 1], $perFloor('atm'));
        $this->assertSame(['F1' => 1, 'G' => 1], $perFloor('prayer_room'));
        $this->assertSame(['B1' => 1, 'F1' => 2, 'G' => 2], $perFloor('exit'), 'Two exits on each shopping floor, plus the car park exit.');
        $this->assertEqualsCanonicalizing(array_keys(DemoMallSeeder::SHOP_CATEGORIES), ShopCategory::query()->pluck('slug')->all());
    }

    public function test_seeds_shops_with_units_on_floors_of_the_same_mall(): void
    {
        $this->seed(DemoMallSeeder::class);

        $this->assertSame(16, Shop::query()->count());
        $this->assertSame(16, Shop::query()->listed()->count());
        $this->assertSame(2, Shop::query()->where('slug', 'food-court')->sole()->units()->count());
        $this->assertSame(
            ['F1' => 8, 'G' => 8],
            ShopUnit::query()->with('floor')->get()->groupBy('floor.code')->map(fn ($units): int => $units->pluck('shop_id')->unique()->count())->sortKeys()->all(),
            'Eight shops on the ground floor and eight on the first floor; none in the basement.',
        );

        ShopUnit::query()->with(['shop', 'floor'])->get()->each(
            fn (ShopUnit $unit) => $this->assertSame($unit->shop->mall_id, $unit->floor->mall_id)
        );
    }

    public function test_seeds_a_shared_catalogue_with_listings_only_active_shops_sell(): void
    {
        $this->seed(DemoMallSeeder::class);

        $this->assertGreaterThanOrEqual(280, Product::query()->count());
        $water = Product::query()->where('name', 'Mineral Water')->sole();
        $this->assertSame(2, $water->variants()->count());
        $this->assertSame(5, $water->listings()->count());

        $archived = ShopProduct::query()->where('status', 'archived')->with('shop')->get();
        $this->assertNotEmpty($archived);
        $this->assertSame(['sports-zone'], $archived->pluck('shop.slug')->unique()->values()->all());
    }

    public function test_every_shop_sells_a_range_of_its_own_products(): void
    {
        $this->seed(DemoMallSeeder::class);

        $listings = ShopProduct::query()->toBase()->selectRaw('shop_id, count(*) as listings')->groupBy('shop_id')->pluck('listings', 'shop_id');
        Shop::query()->get()->each(
            fn (Shop $shop) => $this->assertGreaterThanOrEqual(14, (int) ($listings[$shop->getKey()] ?? 0), $shop->name.' sells too few products.')
        );
        $this->assertSame(3, Product::query()->where('name', 'Movie Ticket')->sole()->variants()->count());
        $this->assertSame(
            ['Gadget Hub', 'Phone Fix'],
            Product::query()->where('name', 'USB-C Cable')->sole()->listings()->with('shop')->get()->pluck('shop.name')->sort()->values()->all(),
            'A product two shops sell can be compared.',
        );
    }
}

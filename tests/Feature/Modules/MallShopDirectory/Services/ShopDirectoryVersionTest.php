<?php

namespace Tests\Feature\Modules\MallShopDirectory\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Services\ShopService;
use App\Modules\SharedPlatform\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * ISM-197, D-032: every change of what the map service shows of a shop (name,
 * unit codes, hours, status) raises the shop's directory version and is
 * announced after it commits; other changes are not.
 */
class ShopDirectoryVersionTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private ShopService $shops;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ShopDirectoryChanged::class]);
        $this->shop = Shop::factory()->create(['name' => 'Cafe Aroma']);
        $this->shops = app(ShopService::class);
    }

    private function assertAnnounced(int $version): void
    {
        $this->assertSame($version, $this->shop->refresh()->directory_version);
        Event::assertDispatched(ShopDirectoryChanged::class, fn (ShopDirectoryChanged $event): bool => $event->shopId === $this->shop->getKey()
            && $event->mallId === $this->shop->mall_id
            && $event->version === $version);
    }

    public function test_a_new_shop_starts_at_version_one(): void
    {
        $this->assertSame(1, $this->shop->refresh()->directory_version);
        $this->assertNull($this->shop->opening_schedule);
    }

    public function test_new_hours_raise_the_version_and_the_same_hours_do_not(): void
    {
        $this->shops->setOpeningSchedule($this->shop, ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00']);
        $this->assertAnnounced(2);

        $this->shops->setOpeningSchedule($this->shop, ['type' => 'daily', 'intervals' => [['opens' => '10:00', 'closes' => '22:00']]]);
        $this->assertSame(2, $this->shop->refresh()->directory_version);
        Event::assertDispatchedTimes(ShopDirectoryChanged::class, 1);
        $this->assertSame(['type' => 'daily'], AuditLog::query()->where('action', 'shop.hours_changed')->get()->last()->metadata);

        $this->shops->setOpeningSchedule($this->shop, null);
        $this->assertAnnounced(3);
        $this->assertNull($this->shop->opening_schedule);
    }

    public function test_refused_hours_change_nothing(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        try {
            $this->shops->setOpeningSchedule($this->shop, ['type' => 'weekly', 'days' => [], 'opens' => '10:00', 'closes' => '22:00']);
        } finally {
            $this->assertSame(1, $this->shop->refresh()->directory_version);
            Event::assertNotDispatched(ShopDirectoryChanged::class);
        }
    }

    public function test_a_new_name_raises_the_version_and_other_profile_changes_do_not(): void
    {
        $this->shops->updateProfile($this->shop, ['name' => 'Cafe Aroma', 'description' => 'New words.']);
        $this->assertSame(1, $this->shop->refresh()->directory_version);
        Event::assertNotDispatched(ShopDirectoryChanged::class);

        $this->shops->updateProfile($this->shop, ['name' => 'Aroma Coffee House']);
        $this->assertAnnounced(2);
    }

    public function test_assigning_and_releasing_a_unit_and_a_status_change_raise_the_version(): void
    {
        $floor = Floor::factory()->create(['mall_id' => $this->shop->mall_id, 'code' => 'G']);

        $unit = $this->shops->assignUnit($this->shop, $floor, 'g-07');
        $this->assertAnnounced(2);

        $this->shops->releaseUnit($this->shop, $unit);
        $this->assertAnnounced(3);

        $this->shops->changeStatus($this->shop, ShopStatus::Closed, 'Renovation');
        $this->assertAnnounced(4);
    }

    public function test_the_change_is_announced_only_after_it_commits(): void
    {
        DB::beginTransaction();
        $this->shops->setOpeningSchedule($this->shop, ['type' => 'always']);
        Event::assertNotDispatched(ShopDirectoryChanged::class);
        DB::rollBack();

        Event::assertNotDispatched(ShopDirectoryChanged::class);
        $this->assertSame(1, $this->shop->refresh()->directory_version);
    }
}

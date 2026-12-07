<?php

namespace Tests\Feature;

use App\Exceptions\RouteNotPossible;
use App\Models\MallMap;
use App\Models\MapFacility;
use App\Models\MapNodeSetting;
use App\Models\MapShop;
use App\Services\PackagePresenter;
use App\Services\Routing\RoutePlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A shop or facility placed on the map but closed now: visitors are told it is
 * closed by its name, never that it is "Not on map yet", and a door set to
 * show while closed can still be routed to.
 */
class ClosedPlacesTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    private MapShop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        // 07:45 in Khulna: Gadget Hub opens at 10:00.
        Carbon::setTestNow('2026-12-08 01:45:00 UTC');
        $this->map = $this->pilotMap();
        $this->shop = MapShop::query()->create(['mall_id' => 'demo-mall-id', 'shop_id' => 'shop-gadget-hub', 'name' => 'Gadget Hub', 'codes' => ['G-101'], 'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '21:00'], 'timezone' => 'Asia/Dhaka', 'synced_version' => 1]);
        $this->map->shops()->attach($this->shop->id);
        foreach (['E-G-101', 'E-G-101-B'] as $door) {
            DB::table('map_entrance_shops')->insert(['mall_map_id' => $this->map->id, 'node_code' => $door, 'map_shop_id' => $this->shop->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_closed_shop_hidden_while_closed_is_not_listed_as_not_on_the_map(): void
    {
        $places = app(PackagePresenter::class)->places($this->map, [], false, true);

        $this->assertSame([], array_column($places['shops'], 'name'), 'hidden while it is closed');
        $this->assertSame([], array_column($places['unplaced_shops'], 'name'), 'but it is on the map');
    }

    public function test_a_closed_shop_is_refused_by_its_name_not_its_place_id(): void
    {
        foreach (['unit:G-101' => 'Gadget Hub (G-101) is closed or hidden now.', 'shop:shop-gadget-hub' => 'Gadget Hub is closed or hidden now.'] as $place => $message) {
            try {
                app(RoutePlanner::class)->plan($this->map, 'node:G-C01', [$place]);
                $this->fail("A route to {$place} should be refused while the shop is closed.");
            } catch (RouteNotPossible $refused) {
                $this->assertSame($message, $refused->getMessage());
            }
        }
    }

    public function test_a_door_shown_while_closed_is_listed_as_closed_and_can_be_routed_to(): void
    {
        foreach (['E-G-101', 'E-G-101-B'] as $door) {
            MapNodeSetting::query()->create(['mall_map_id' => $this->map->id, 'node_code' => $door, 'hidden' => false, 'when_closed' => 'show_closed', 'schedule' => null]);
        }

        $places = app(PackagePresenter::class)->places($this->map, [], false, true);
        $this->assertSame([['Gadget Hub', false]], array_map(fn (array $shop): array => [$shop['name'], $shop['open_now']], $places['shops']));
        $this->assertSame([], $places['unplaced_shops']);

        $route = app(RoutePlanner::class)->plan($this->map, 'node:G-C01', ['unit:G-101']);
        $this->assertSame('Gadget Hub (G-101)', $route['to'][0]['label']);
    }

    public function test_a_temporarily_closed_facility_is_refused_by_its_name_and_stays_on_the_map(): void
    {
        $facility = MapFacility::query()->create(['mall_id' => 'demo-mall-id', 'facility_id' => 'fac-baby-care', 'name' => 'Baby Care Room', 'facility_type' => 'baby_care', 'floor_code' => 'G', 'status' => 'temporarily_closed', 'is_accessible' => true, 'synced_version' => 1]);
        $this->map->facilities()->attach($facility->id);
        DB::table('map_facility_links')->insert(['mall_map_id' => $this->map->id, 'map_facility_id' => $facility->id, 'node_code' => 'G-N0001', 'created_at' => now(), 'updated_at' => now()]);

        $this->expectExceptionObject(new RouteNotPossible('closed', 'Baby Care Room is closed now.', 'to'));
        $this->assertNotContains('Baby Care Room', array_column(app(PackagePresenter::class)->places($this->map, [], false, true)['unplaced_facilities'], 'name'));

        app(RoutePlanner::class)->plan($this->map, 'node:G-C01', ['facility-id:fac-baby-care']);
    }
}

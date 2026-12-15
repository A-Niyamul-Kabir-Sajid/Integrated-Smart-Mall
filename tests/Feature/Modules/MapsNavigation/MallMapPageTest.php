<?php

namespace Tests\Feature\Modules\MapsNavigation;

use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\ParkingFacilities\Models\ParkingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ISM-64 in the Smart Mall app: the visitor's map page shows the map
 * service's embedded map, and QR codes land on it with their start point.
 */
class MallMapPageTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'ism_abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN';

    private const EMBED = 'http://map-service.test/embed/maps/map-1?expires=1&signature=abc';

    private Mall $mall;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.map_service' => ['url' => 'http://map-service.test', 'key' => self::KEY, 'timeout' => 5]]);
        $this->mall = Mall::factory()->create(['slug' => 'demo-mall', 'name' => 'Demo Mall']);
    }

    private function fakeEmbed(): void
    {
        Http::fake(['map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => now()->addMinutes(15)->toIso8601String(), 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201)]);
    }

    public function test_the_map_page_embeds_a_signed_link_without_the_key(): void
    {
        $this->fakeEmbed();

        $page = $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-101', 'step_free' => 1]))
            ->assertOk()
            ->assertSee('<iframe id="mall-map" src="'.e(self::EMBED).'"', false)
            ->assertSee('allow="fullscreen; xr-spatial-tracking"', false)
            ->assertSee('"http:\/\/map-service.test"', false)
            ->assertDontSee(self::KEY);

        // The map needs room even before the host's responsive stylesheet is available.
        preg_match('/<iframe id="mall-map"[^>]*\bheight="(\d+)"/', $page->getContent(), $frame);
        $this->assertGreaterThanOrEqual(560, (int) ($frame[1] ?? 0));

        // And with it: at least 560 px on phones (a 440 px frame hid the plan below the map's own form) and 640 px from sm.
        preg_match('/<iframe id="mall-map"[^>]*\bclass="([^"]*)"/', $page->getContent(), $classes);
        preg_match('/(?:^|\s)min-h-\[(\d+)px\]/', $classes[1] ?? '', $phone);
        preg_match('/(?:^|\s)sm:min-h-\[(\d+)px\]/', $classes[1] ?? '', $wider);
        $this->assertGreaterThanOrEqual(560, (int) ($phone[1] ?? 0));
        $this->assertGreaterThanOrEqual(640, (int) ($wider[1] ?? 0));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://map-service.test/api/v1/embed-links'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request['mall_ref'] === 'demo-mall'
            && $request['to'] === ['unit:G-101']
            && $request['step_free'] === true
            && $request['lang'] === 'en'
            && ! isset($request['from']));
    }

    public function test_an_end_point_key_is_passed_on_as_the_destination(): void
    {
        $this->fakeEmbed();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'point:k7m2x9q4ab']))->assertOk()->assertDontSee('That place is not on the map.');

        Http::assertSent(fn (Request $request): bool => $request['to'] === ['point:k7m2x9q4ab']);
    }

    public function test_the_map_speaks_bangla_when_the_visitor_does(): void
    {
        $this->fakeEmbed();

        $this->withSession(['locale' => 'bn'])->get(route('maps.show', ['publicMall' => 'demo-mall']))
            ->assertOk()
            ->assertSee('ম্যাপ');

        Http::assertSent(fn (Request $request): bool => $request['lang'] === 'bn');
    }

    public function test_a_badly_written_place_is_dropped_with_a_notice(): void
    {
        $this->fakeEmbed();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'G-101', 'from' => "unit:\x01"]))
            ->assertOk()
            ->assertSee('That place is not on the map. Choose it from the list.')
            ->assertSee(e(self::EMBED), false);

        Http::assertSent(fn (Request $request): bool => ! isset($request['to']) && ! isset($request['from']));
    }

    public function test_an_unknown_destination_falls_back_to_the_plain_map(): void
    {
        Http::fake(['map-service.test/api/v1/embed-links' => Http::sequence()
            ->push(['message' => 'unit:Z-9 is not on this map.', 'reason' => 'unknown_place'], 422)
            ->push(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201)]);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:Z-9']))
            ->assertOk()
            ->assertSee('That place is not on the map. Choose it from the list.')
            ->assertSee(e(self::EMBED), false);
    }

    public function test_a_mall_without_a_map_or_a_service_that_is_down_shows_a_notice(): void
    {
        Http::fake(['map-service.test/*' => Http::sequence()
            ->push(['message' => 'There is no published map for this mall.', 'reason' => 'no_map'], 404)
            ->push(['message' => 'The API key is unknown, revoked or expired.'], 401)]);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall']))->assertNotFound()->assertSee('This mall has no indoor map yet.')->assertDontSee('<iframe', false);
        $this->get(route('maps.show', ['publicMall' => 'demo-mall']))->assertStatus(503)->assertSee('The map is not available right now.');
    }

    public function test_an_answer_without_a_link_is_treated_as_unavailable(): void
    {
        Http::fake(['map-service.test/api/v1/embed-links' => Http::response(['data' => []], 201)]);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall']))->assertStatus(503)->assertDontSee('<iframe', false);
    }

    public function test_a_qr_code_opens_the_map_where_it_hangs(): void
    {
        Http::fake([
            'map-service.test/api/v1/checkpoints/k3j9x2m1q8wa' => Http::response(['data' => ['checkpoint_code' => 'G-C01', 'label' => 'Main entrance', 'mall_ref' => 'demo-mall', 'start' => 'checkpoint:k3j9x2m1q8wa']]),
            'map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201),
        ]);

        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'k3j9x2m1q8wa']))
            ->assertOk()
            ->assertSee('Start at Main entrance.')
            ->assertSee('data-my-location', false);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://map-service.test/api/v1/embed-links' && $request['from'] === 'checkpoint:k3j9x2m1q8wa');
    }

    public function test_a_mall_with_its_own_key_opens_its_map_and_qr_codes_with_it(): void
    {
        $ownKey = 'ism_ownmallkeyownmallkeyownmallkeyownmallk';
        Mall::factory()->create(['slug' => 'other-mall']);
        config(['services.map_service.mall_keys' => [$this->mall->getKey() => $ownKey]]);
        Http::fake([
            'map-service.test/api/v1/checkpoints/*' => Http::response(['data' => ['checkpoint_code' => 'G-C01', 'label' => 'Main entrance', 'mall_ref' => 'demo-mall', 'start' => 'checkpoint:k3j9x2m1q8wa']]),
            'map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201),
        ]);

        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'k3j9x2m1q8wa']))->assertOk()->assertDontSee($ownKey);
        $this->get(route('maps.show', ['publicMall' => 'other-mall']))->assertOk();

        $sent = fn (string $mallRef, string $key) => fn (Request $request): bool => ($request->data()['mall_ref'] ?? null) === $mallRef && $request->hasHeader('Authorization', 'Bearer '.$key);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/checkpoints/') && $request->hasHeader('Authorization', 'Bearer '.$ownKey));
        Http::assertSent($sent('demo-mall', $ownKey));
        // A mall without its own key keeps MAP_SERVICE_KEY; no mall's request carries another mall's key.
        Http::assertSent($sent('other-mall', self::KEY));
        Http::assertNotSent($sent('other-mall', $ownKey));
    }

    public function test_a_qr_code_of_another_mall_or_an_unknown_one_is_not_found(): void
    {
        Http::fake(['map-service.test/api/v1/checkpoints/*' => Http::sequence()
            ->push(['data' => ['checkpoint_code' => 'G-C01', 'mall_ref' => 'other-mall', 'start' => 'checkpoint:k3j9x2m1q8wa']])
            ->push(['message' => 'This QR code is not known.', 'reason' => 'unknown'], 404)]);

        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'k3j9x2m1q8wa']))->assertNotFound();
        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'nosuchcode12']))->assertNotFound();
        $this->get('/malls/demo-mall/map/qr/BAD-SLUG')->assertNotFound();
    }

    public function test_a_retired_qr_code_still_opens_the_map_without_a_start(): void
    {
        Http::fake([
            'map-service.test/api/v1/checkpoints/*' => Http::response(['message' => 'This QR code is no longer in use.', 'reason' => 'retired'], 410),
            'map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201),
        ]);

        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'k3j9x2m1q8wa']))
            ->assertOk()
            ->assertSee('This QR code is no longer in use.');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/embed-links') && ! isset($request['from']));
    }

    public function test_an_inactive_mall_has_no_map_page(): void
    {
        $this->mall->update(['status' => 'archived']);
        Http::fake();

        $this->get('/malls/demo-mall/map')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_the_mall_navigation_and_shop_page_link_to_the_map(): void
    {
        $shop = Shop::factory()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Cafe Brew']);
        ShopUnit::factory()->create(['shop_id' => $shop->getKey(), 'unit_code' => 'G-101']);

        $this->get(route('shops.show', ['publicMall' => 'demo-mall', 'publicShop' => $shop->slug]))
            ->assertOk()
            ->assertSee(route('maps.show', ['publicMall' => 'demo-mall']), false)
            ->assertSee(e(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-101'])), false)
            ->assertSee('Show on map');
    }

    /**
     * A listed shop at unit G-201 on the ground floor, a washroom on the same floor and two parking zones below.
     */
    private function directoryAroundTheMap(): Shop
    {
        $ground = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'G', 'name' => 'Ground Floor', 'sort_order' => 0]);
        $basement = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'B1', 'name' => 'Basement Parking', 'sort_order' => -1]);
        $shop = Shop::factory()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Gadget Hub', 'description' => 'Phones and chargers.']);
        ShopUnit::factory()->create(['shop_id' => $shop->getKey(), 'floor_id' => $ground->getKey(), 'unit_code' => 'G-201']);
        Facility::factory()->create(['floor_id' => $ground->getKey(), 'name' => 'Washroom', 'facility_type' => 'toilet']);
        Facility::factory()->create(['floor_id' => $ground->getKey(), 'name' => 'Drinking Water Point', 'facility_type' => 'other']);
        ParkingZone::factory()->count(2)->create(['floor_id' => $basement->getKey(), 'capacity' => 70]);

        return $shop;
    }

    public function test_the_chosen_shop_floors_and_facilities_are_shown_around_the_map(): void
    {
        $this->fakeEmbed();
        $shop = $this->directoryAroundTheMap();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-201']))
            ->assertOk()
            ->assertSeeInOrder(['Find on the map', 'Gadget Hub', 'Phones and chargers.', 'Ground Floor · G-201', 'Start directions', 'View shop'])
            ->assertSee('data-navigate="unit:G-201"', false)
            ->assertSee(route('shops.show', ['publicMall' => 'demo-mall', 'publicShop' => $shop->slug]), false)
            ->assertSee('data-floor="G" aria-pressed="true"', false)
            ->assertSee('data-floor="B1" aria-pressed="false"', false)
            ->assertSee('data-floor-missing hidden', false)
            ->assertSee("type === 'ism-map:ready'", false)
            ->assertSeeInOrder(['Facilities', 'Washrooms'])
            ->assertSee(e(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'facility-type:toilet'])), false)
            // Parking is no map tile (it is on the facilities page), and "other" facilities are no "nearest" destination.
            ->assertDontSee(route('facilities.index', ['publicMall' => 'demo-mall']).'#parking', false)
            ->assertDontSee('Other facilities')
            ->assertDontSee('facility-type%3Aother', false);
    }

    public function test_find_on_the_map_lists_matching_shops_and_facilities_that_keep_the_scanned_start(): void
    {
        $this->fakeEmbed();
        $this->directoryAroundTheMap();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'q' => 'gadget', 'from' => 'checkpoint:QR-01']))
            ->assertOk()
            ->assertSee(e(route('maps.show', ['publicMall' => 'demo-mall', 'from' => 'checkpoint:QR-01', 'to' => 'unit:G-201'])), false)
            ->assertSee('<input type="hidden" name="from" value="checkpoint:QR-01">', false);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'q' => 'washroom']))
            ->assertOk()->assertSee('Nearest: Washrooms')->assertDontSee('data-navigate="', false);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'q' => 'helicopter']))
            ->assertOk()->assertSee('Nothing on the map matches “helicopter”.');
    }

    public function test_the_directory_panels_stay_when_the_map_service_is_down(): void
    {
        Http::fake(['map-service.test/*' => Http::response(['message' => 'Down'], 500)]);
        $this->directoryAroundTheMap();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-201']))
            ->assertStatus(503)
            ->assertSee('The map is not available right now.')
            ->assertDontSee('<iframe', false)
            ->assertSee('Gadget Hub')
            ->assertSee('Basement Parking');
    }

    public function test_without_the_map_each_floor_opens_its_shops_or_its_parking(): void
    {
        Http::fake(['map-service.test/*' => Http::response(['message' => 'Down'], 500)]);
        $this->directoryAroundTheMap();
        Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'F2', 'name' => 'Second Floor', 'sort_order' => 2]);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall']))
            ->assertStatus(503)
            ->assertDontSee('data-floor="', false)
            ->assertSeeInOrder([
                'id="map-floors-heading"',
                'Second Floor',
                'No shops on this floor yet',
                'href="'.route('shops.index', ['publicMall' => 'demo-mall', 'floor' => 'G']).'"',
                'Ground Floor',
                'href="'.route('facilities.index', ['publicMall' => 'demo-mall']).'#parking"',
                'Basement Parking',
            ], false)
            ->assertDontSee('href="'.route('shops.index', ['publicMall' => 'demo-mall', 'floor' => 'F2']).'"', false);
    }

    public function test_shop_and_facility_id_destinations_are_passed_to_the_embed_link(): void
    {
        $this->fakeEmbed();

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'shop:01a24c63-shop']))
            ->assertOk()
            ->assertDontSee('That place is not on the map.');
        Http::assertSent(fn (Request $request): bool => $request['to'] === ['shop:01a24c63-shop']);

        $this->fakeEmbed();
        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'facility-id:01a24c63-fac']))
            ->assertOk()
            ->assertDontSee('That place is not on the map.');
        Http::assertSent(fn (Request $request): bool => $request['to'] === ['facility-id:01a24c63-fac']);
    }
}

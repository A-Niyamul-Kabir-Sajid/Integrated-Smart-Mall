<?php

namespace Tests\Feature;

use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapEntranceShop;
use App\Models\MapShop;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\MapEditService;
use App\Services\ShopDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-197 in the 3D editor: a shop entrance is assigned to one of the shops
 * the Smart Mall app attached to the map (or left Unassigned), the server
 * refuses shops of other maps or malls, a shop may have several main doors
 * (routes go to the nearest door), coded doors stay "not linked" until an
 * administrator links them, and links survive rebuilds and new versions.
 */
class ShopEntranceEditorTest extends TestCase
{
    use RefreshDatabase;

    private const MALL = '9b0d6f4e-0000-4000-8000-00000000000a';

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Inside the test shops' hours (10:00–22:00 in Dhaka), so routes to them work whatever the time the suite runs.
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', 'Asia/Dhaka'));
        $this->map = $this->pilotMap();
        $this->actingAs(User::factory()->create());
    }

    private function attachShop(string $shopId, string $name, ?MallMap $map = null, array $codes = ['G-07'], ?array $schedule = ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'], string $mallId = self::MALL): MapShop
    {
        return app(ShopDirectory::class)->attach($map ?? $this->map, $mallId, $shopId, ['name' => $name, 'codes' => $codes, 'schedule' => $schedule, 'timezone' => 'Asia/Dhaka'], 1)['shop'];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function addEntrance(array $body = []): TestResponse
    {
        return $this->postJson(route('admin.maps.end-points.store', $this->map), $body + ['kind' => 'shop_entrance', 'name' => 'Side door', 'floor_code' => 'G', 'x' => 10, 'y' => 1]);
    }

    private function graphNode(string $code): array
    {
        return collect($this->getJson(route('admin.maps.graph', $this->map))->assertOk()->json('nodes'))->firstWhere('code', $code);
    }

    public function test_with_no_shops_attached_an_entrance_is_saved_unassigned_and_is_no_visitor_destination(): void
    {
        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()->assertJsonPath('data', [])->assertJsonCount(3, 'entrances');

        $point = $this->addEntrance()->assertCreated()
            ->assertJsonPath('data.shop_id', null)->assertJsonPath('data.unit_code', null)->assertJsonPath('data.assignment', 'Unassigned')->json('data');

        // It stays in the editor with its walkway…
        $node = $this->graphNode('P-'.$point['key']);
        $this->assertSame(['node:P-'.$point['key'], 'point:'.$point['key']], $node['places']);
        $this->assertSame('Unassigned', $node['entrance']['assignment']);
        $this->assertTrue($point['connected']);
        // …but visitors are not offered it as a shop.
        [, $reader] = $this->apiKey();
        $places = $this->withToken($reader)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places');
        $this->assertNotContains('point:'.$point['key'], array_column($places['end_points'], 'place'));
        $this->assertSame(['1-205', 'G-101'], array_column($places['units'], 'unit_code'));
        $this->assertSame([], $places['shops']);
    }

    public function test_an_attached_shop_is_chosen_and_one_of_another_map_or_mall_is_refused(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy');
        $annex = $this->pilotMap('demo-mall-annex');
        $this->attachShop('annex-only', 'Annex Books', $annex);
        $this->attachShop('other-mall-shop', 'Elsewhere', $this->pilotMap('other-mall'), mallId: '9b0d6f4e-0000-4000-8000-00000000000b');

        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.label', 'Tech Galaxy (G-07)')->assertJsonPath('data.0.shop_id', 'tech-galaxy');

        $this->addEntrance(['shop_id' => 'tech-galaxy'])->assertCreated()->assertJsonPath('data.shop_id', 'tech-galaxy')->assertJsonPath('data.assignment', 'Tech Galaxy (G-07)');
        foreach (['annex-only', 'other-mall-shop', 'no-such-shop'] as $shopId) {
            $this->addEntrance(['shop_id' => $shopId, 'name' => "Door for {$shopId}"])->assertUnprocessable()->assertJsonValidationErrors('point');
            $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => $shopId])->assertUnprocessable()->assertJsonValidationErrors('shop_id');
        }
        $this->assertSame(1, MapEndPoint::query()->where('mall_map_id', $this->map->id)->count());
        $this->assertSame(1, MapEntranceShop::query()->count());

        // A door from the map package is assigned in its node panel; a junction cannot be.
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => 'tech-galaxy'])->assertOk()->assertJsonPath('data.assignment', 'Tech Galaxy (G-07)');
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'G-N0001']), ['shop_id' => 'tech-galaxy'])->assertUnprocessable()->assertJsonValidationErrors('shop_id');
        $node = $this->graphNode('E-G-101');
        $this->assertSame('Tech Galaxy main door', $node['label']);
        $this->assertSame(['node:E-G-101', 'shop:tech-galaxy', 'unit:G-101'], $node['places']);
    }

    public function test_a_shop_registered_before_it_has_an_entrance_is_offered_in_the_shop_selector(): void
    {
        // The Smart Mall app registers an approved shop with the map its mall edits (D-033).
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL])->save();
        [, $key] = app(ApiKeyIssuer::class)->issue('Smart Mall app', ['shops:sync'], null, [], [$this->map->id], self::MALL);
        $this->withToken($key)->putJson('/api/v1/shops/new-shop', ['name' => 'New Arrival', 'codes' => ['G-09'], 'schedule' => ['type' => 'always'], 'timezone' => 'Asia/Dhaka', 'version' => 1])
            ->assertOk()->assertJsonPath('attached', [$this->map->id]);

        // Not placed yet: it is in the selector with no entrances, and no entrance is assigned to it.
        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.shop_id', 'new-shop')->assertJsonPath('data.0.label', 'New Arrival (G-09)')
            ->assertJsonPath('data.0.entrances', []);
        $this->assertSame(0, MapEntranceShop::query()->count());

        // Choosing it for an entrance places it.
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => 'new-shop'])->assertOk()->assertJsonPath('data.assignment', 'New Arrival (G-09)');
        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()->assertJsonPath('data.0.entrances.0.node_code', 'E-G-101');
    }

    public function test_a_shop_may_have_several_main_doors_and_a_route_goes_to_the_nearest(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy');

        $front = $this->addEntrance(['shop_id' => 'tech-galaxy', 'name' => 'Front', 'is_primary' => true])->assertCreated()->json('data');
        $back = $this->addEntrance(['shop_id' => 'tech-galaxy', 'name' => 'Back', 'x' => 16, 'is_primary' => true])->assertCreated()->json('data');
        $side = $this->addEntrance(['shop_id' => 'tech-galaxy', 'name' => 'Side', 'x' => 6])->assertCreated()->json('data');
        // Saved again, a main door stays one; a main door of the map package (unit G-101) joins them.
        $this->patchJson($front['update_url'], ['name' => 'Front door', 'is_primary' => true])->assertOk()->assertJsonPath('data.shop_id', 'tech-galaxy');
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => 'tech-galaxy'])->assertOk()->assertJsonPath('data.main_door', true);

        $this->assertEqualsCanonicalizing([
            ['node_code' => 'P-'.$front['key'], 'floor_code' => 'G', 'main_door' => true],
            ['node_code' => 'P-'.$back['key'], 'floor_code' => 'G', 'main_door' => true],
            ['node_code' => 'P-'.$side['key'], 'floor_code' => 'G', 'main_door' => false],
            ['node_code' => 'E-G-101', 'floor_code' => 'G', 'main_door' => true],
        ], $this->getJson(route('admin.maps.shops', $this->map))->assertOk()->json('data.0.entrances'));
        $this->assertTrue($this->graphNode('P-'.$back['key'])['entrance']['main_door']);

        // One place, shop:tech-galaxy, stands for all its doors: the route goes to whichever is nearest from the start.
        [, $reader] = $this->apiKey();
        $nearest = fn (string $from): string => $this->withToken($reader)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => $from, 'to' => 'shop:tech-galaxy']))
            ->assertOk()->json('data.to.0.node_code');
        $this->assertSame('P-'.$side['key'], $nearest('node:G-C01'));
        $this->assertSame('P-'.$front['key'], $nearest('node:G-N0001'));
        $this->assertSame('E-G-101', $nearest('node:G-N0002'));

        // A door that is no shop's keeps the old rule: a unit has one main door.
        $this->addEntrance(['unit_code' => 'G-101', 'name' => 'Unit door', 'x' => 14, 'is_primary' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['point' => 'Unit G-101 already has a main door on this map.']);
    }

    public function test_reopening_an_entrance_changes_or_clears_its_shop_and_keeps_its_place_and_walkways(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy');
        $this->attachShop('book-nook', 'Book Nook', codes: []);
        $point = $this->addEntrance(['shop_id' => 'tech-galaxy'])->assertCreated()->json('data');
        $code = 'P-'.$point['key'];
        $edges = fn (): int => DB::table('map_edges as e')->join('map_nodes as n', 'n.id', '=', 'e.from_node_id')->where('n.node_code', $code)->count();
        $walkways = $edges();

        // A change that does not name the shop keeps it.
        $this->patchJson($point['update_url'], ['name' => 'Renamed door'])->assertOk()->assertJsonPath('data.shop_id', 'tech-galaxy');
        $this->patchJson($point['update_url'], ['shop_id' => 'book-nook'])->assertOk()->assertJsonPath('data.assignment', 'Book Nook');
        $this->patchJson($point['update_url'], ['shop_id' => null])->assertOk()->assertJsonPath('data.assignment', 'Unassigned');
        $this->assertSame(0, MapEntranceShop::query()->count());
        $this->assertSame($walkways, $edges());
        $this->assertEquals([10.0, 1.0], [(float) MapEndPoint::query()->sole()->x_m, (float) MapEndPoint::query()->sole()->y_m]);

        // A package door cleared in its node panel keeps its unit code and its walkways too.
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => 'book-nook'])->assertOk();
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => null])->assertOk()->assertJsonPath('data.assignment', 'unit G-101 (not linked)');

        // Changing a point to another kind drops its shop.
        $this->patchJson($point['update_url'], ['shop_id' => 'book-nook'])->assertOk();
        $this->patchJson($point['update_url'], ['kind' => 'node'])->assertOk()->assertJsonPath('data.shop_id', null);
        $this->assertSame(0, MapEntranceShop::query()->count());
    }

    public function test_coded_doors_are_shown_not_linked_keep_their_routes_and_are_never_linked_by_name(): void
    {
        // A shop with the same name and code as the door is attached; the door stays unlinked.
        $this->attachShop('cafe-aroma', 'Unit G-101', codes: ['G-101']);

        $door = $this->graphNode('E-G-101');
        $this->assertSame('unit G-101 (not linked)', $door['entrance']['assignment']);
        $this->assertNull($door['entrance']['shop_id']);
        $this->assertSame('Unit G-101 main door', $door['label']);
        $this->assertSame(0, MapEntranceShop::query()->count());

        [, $reader] = $this->apiKey();
        $door = $this->withToken($reader)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => 'node:G-C01', 'to' => 'unit:G-101']))->assertOk()->json('data.to.0.node_code');
        $this->assertContains($door, ['E-G-101', 'E-G-101-B']);
        $this->withToken($reader)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => 'node:G-C01', 'to' => 'shop:cafe-aroma']))
            ->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');

        // An existing point with a unit code keeps it when it is linked, so unit: links still work.
        $point = MapEndPoint::query()->create(['mall_map_id' => $this->map->id, 'key' => 'legacy0001', 'kind' => 'shop_entrance', 'sequence' => 1, 'name' => 'Old kiosk door', 'floor_code' => 'G', 'x_m' => 10, 'y_m' => 1, 'z_m' => 0, 'unit_code' => 'G-55', 'is_primary' => false]);
        app(MapEditService::class)->rebuild($this->map);
        $legacy = $this->getJson(route('admin.maps.end-points', $this->map))->assertOk()->json('data.0');
        $this->assertSame('unit G-55 (not linked)', $legacy['assignment']);
        $this->patchJson($legacy['update_url'], ['shop_id' => 'cafe-aroma'])->assertOk()->assertJsonPath('data.unit_code', 'G-55')->assertJsonPath('data.shop_id', 'cafe-aroma');
        $this->withToken($reader)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => 'node:G-C01', 'to' => 'unit:G-55']))
            ->assertOk()->assertJsonPath('data.to.0.node_code', 'P-'.$point->key);
    }

    public function test_a_rename_and_new_hours_keep_both_assignments_through_rebuilds_and_show_on_the_doors(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy');
        $first = $this->addEntrance(['shop_id' => 'tech-galaxy', 'is_primary' => true])->assertCreated()->json('data');
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-1-205']), ['shop_id' => 'tech-galaxy'])->assertOk();

        // The app renames the shop and changes its hours; an unrelated edit rebuilds the graph.
        [, $sync] = app(ApiKeyIssuer::class)->issue('Smart Mall app', ['shops:sync'], null, [], [$this->map->id], self::MALL);
        $this->withToken($sync)->patchJson('/api/v1/shops/tech-galaxy', ['name' => 'Tech Galaxy Plus', 'codes' => ['G-07'], 'schedule' => ['type' => 'per_day', 'hours' => ['1' => ['opens' => '09:00', 'closes' => '12:00']]], 'timezone' => 'Asia/Dhaka', 'version' => 2])->assertOk();
        $this->postJson(route('admin.maps.paths.store', $this->map), ['floor_code' => 'G', 'points' => [[20, 3], [30, 3]], 'step_free' => true, 'one_way' => false])->assertCreated();

        $this->assertSame('Tech Galaxy Plus main door', $this->graphNode('E-1-205')['label']);
        $this->assertStringContainsString('Tech Galaxy Plus', $this->graphNode('P-'.$first['key'])['what']);
        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()->assertJsonCount(2, 'data.0.entrances')->assertJsonPath('data.0.hours', 'Mon 09:00–12:00');

        // Monday 10:00 in Dhaka: open; the door shows the shop's hours, not its own.
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Dhaka'));
        $visibility = $this->graphNode('E-1-205')['visibility'];
        $this->assertSame(['state' => 'open', 'hours' => 'Mon 09:00–12:00'], ['state' => $visibility['state'], 'hours' => $visibility['hours']]);
        $this->assertSame('Tech Galaxy Plus', $visibility['shop']['name']);
    }

    public function test_a_linked_door_keeps_its_own_hide_and_when_closed_settings(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy', schedule: null);
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-1-205']), ['shop_id' => 'tech-galaxy'])->assertOk();

        // No hours: closed. The map hides closed doors unless told to show them as closed.
        $this->assertSame(['closed', false], [$this->graphNode('E-1-205')['visibility']['state'], $this->graphNode('E-1-205')['visibility']['visible']]);
        $this->postJson(route('admin.maps.node-settings', $this->map), ['node_code' => 'E-1-205', 'when_closed' => 'show_closed', 'schedule' => ['type' => 'daily', 'opens' => '00:00', 'closes' => '23:59']])
            ->assertOk()->assertJsonPath('data.state', 'closed')->assertJsonPath('data.visible', true)->assertJsonPath('data.hours', 'No opening hours (closed)')->assertJsonPath('data.schedule', null);
        $this->postJson(route('admin.maps.node-settings', $this->map), ['node_code' => 'E-1-205', 'hidden' => true, 'when_closed' => 'show_closed'])
            ->assertOk()->assertJsonPath('data.state', 'hidden');
    }

    public function test_a_new_version_of_the_mall_map_keeps_its_shops_and_assignments(): void
    {
        $this->attachShop('tech-galaxy', 'Tech Galaxy');
        $point = $this->addEntrance(['shop_id' => 'tech-galaxy'])->assertCreated()->json('data');
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => 'tech-galaxy'])->assertOk();

        $next = $this->pilotMap(publish: false);

        $this->assertSame(self::MALL, $next->refresh()->shop_editor_mall_id);
        $shops = $this->getJson(route('admin.maps.shops', $next))->assertOk()->assertJsonPath('data.0.shop_id', 'tech-galaxy')->json('data.0.entrances');
        $this->assertEqualsCanonicalizing(['E-G-101', 'P-'.$point['key']], array_column($shops, 'node_code'));
    }

    public function test_the_editor_shop_endpoints_need_a_signed_in_administrator(): void
    {
        auth()->logout();
        $this->getJson(route('admin.maps.shops', $this->map))->assertUnauthorized();
        $this->putJson(route('admin.maps.entrances.shop', [$this->map, 'E-G-101']), ['shop_id' => null])->assertUnauthorized();
        $this->patch(route('admin.maps.shop-editor', $this->map), ['shop_editor_mall_id' => self::MALL])->assertRedirect(route('login'));
        $this->assertNull($this->map->refresh()->shop_editor_mall_id);
    }
}

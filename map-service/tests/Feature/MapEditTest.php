<?php

namespace Tests\Feature;

use App\Exceptions\RouteNotPossible;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapGraphEdit;
use App\Models\MapNodeName;
use App\Models\MapPath;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\EdgeStatusService;
use App\Services\MapEditService;
use App\Services\NodeCatalog;
use App\Services\Routing\RoutePlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ISM-114 / ISM-115: administrators add points (node, shop entrance,
 * facility, QR code) and draw paths on a map; each has a unique key and
 * works like the package's own records. Coordinates refer to the pilot
 * fixture (MallMapFactory::pilotPackage()): ground floor walkways along y = 0
 * from G-C01 (0,0) through G-N0001 (10,0) to G-N0002 (20,0), up x = 10 to
 * G-N0003 (10,9), and from G-N0002 to the door E-G-101 (20,3).
 */
class MapEditTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
    }

    private function edits(): MapEditService
    {
        return app(MapEditService::class);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function point(array $data): MapEndPoint
    {
        return $this->edits()->createPoint($this->map, $data + ['kind' => 'node', 'name' => 'Kiosk', 'floor_code' => 'G']);
    }

    /**
     * @param  list<string>|string  $to
     * @return array<string, mixed>
     */
    private function route(string $from, array|string $to, bool $stepFree = false, ?MallMap $map = null): array
    {
        return app(RoutePlanner::class)->plan($map ?? $this->map, $from, (array) $to, $stepFree);
    }

    /**
     * @param  array<string, mixed>  $route
     * @return list<string>
     */
    private function codes(array $route): array
    {
        return array_column($route['path'], 'node_code');
    }

    private function assertUnreachable(string $from, string $to, bool $stepFree = false): void
    {
        try {
            $this->route($from, $to, $stepFree);
            $this->fail("{$from} → {$to} should have no route.");
        } catch (RouteNotPossible $error) {
            $this->assertSame('unreachable', $error->reason);
        }
    }

    public function test_a_node_point_gets_a_unique_key_and_joins_the_nearest_walkway(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        $other = $this->point(['name' => 'Bench', 'x' => 15.5, 'y' => -1.0]);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', $point->key);
        $this->assertNotSame($point->key, $other->key);
        $this->assertSame(1.5, $point->link_m);
        $this->assertSame(['G-C01', 'G-N0001', "P-{$point->key}-J", "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));
        $this->assertSame('Arrive at Kiosk.', end($this->route('node:G-C01', $point->place())['steps'])['instruction']);
    }

    public function test_a_point_near_a_walkway_end_joins_that_node_without_a_junction(): void
    {
        $point = $this->point(['x' => 10.1, 'y' => 0.1]);

        $this->assertNull(DB::table('map_nodes')->where('node_code', "P-{$point->key}-J")->first());
        $this->assertSame(['G-C01', 'G-N0001', "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));
    }

    public function test_points_on_one_walkway_reach_each_other_along_it_and_its_closure_still_stops_them(): void
    {
        // Two points beside the walkway G-N0001 (10,0) to G-N0002 (20,0), and a third that stands where the first joins it.
        $desk = $this->point(['name' => 'Desk', 'x' => 12.0, 'y' => 1.0]);
        $shop = $this->point(['name' => 'Shop door', 'x' => 17.0, 'y' => 1.0]);
        $qr = $this->point(['kind' => 'checkpoint', 'name' => 'Wall QR', 'checkpoint_code' => 'G-C10', 'x' => 12.0, 'y' => 1.8, 'qr_yaw' => 270]);

        $route = $this->route($desk->place(), $shop->place());
        $this->assertSame(["P-{$desk->key}", "P-{$desk->key}-J", "P-{$shop->key}-J", "P-{$shop->key}"], $this->codes($route));
        $this->assertSame(7.0, $route['total']['length_m']);

        $this->assertNull(DB::table('map_nodes')->where('node_code', "P-{$qr->key}-J")->first());
        $this->assertSame(["P-{$qr->key}", "P-{$desk->key}-J", "P-{$shop->key}-J", "P-{$shop->key}"], $this->codes($this->route($qr->place(), $shop->place())));

        $this->edits()->rebuild($this->map);
        $this->assertSame(7.0, $this->route($desk->place(), $shop->place())['total']['length_m']);

        app(EdgeStatusService::class)->set($this->map, 'G-N0001', 'G-N0002', 'closed', 'Cleaning');
        $this->assertUnreachable($desk->place(), $shop->place());
    }

    public function test_a_shop_entrance_point_works_as_a_door_of_its_unit(): void
    {
        $door = $this->point(['kind' => 'shop_entrance', 'name' => 'Gadget Hub door', 'unit_code' => 'G-05', 'is_primary' => true, 'x' => 16.0, 'y' => -1.0]);

        $route = $this->route('node:G-C01', 'unit:G-05');
        $this->assertSame("P-{$door->key}", $route['to'][0]['node_code']);
        $this->assertSame('Shop G-05', $route['to'][0]['label']);
        $this->assertSame(17.0, $route['total']['length_m']);
        $this->assertSame('entrance', DB::table('map_nodes')->where('id', $door->map_node_id)->value('node_type'));
        $this->assertTrue((bool) DB::table('map_shop_entrances')->where('unit_code', 'G-05')->value('is_primary'));
    }

    public function test_a_second_main_door_is_refused_but_a_side_door_is_used_when_nearer(): void
    {
        try {
            $this->point(['kind' => 'shop_entrance', 'name' => 'G-101 second door', 'unit_code' => 'G-101', 'is_primary' => true, 'x' => 19.0, 'y' => 1.0]);
            $this->fail('A second main door was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString('Unit G-101 already has a main door', $error->getMessage());
        }

        $side = $this->point(['kind' => 'shop_entrance', 'name' => 'G-101 corner door', 'unit_code' => 'G-101', 'x' => 15.0, 'y' => 0.5]);

        $this->assertSame("P-{$side->key}", $this->route('node:G-C01', 'unit:G-101')['to'][0]['node_code']);
        $this->assertSame(3, DB::table('map_shop_entrances')->where('unit_code', 'G-101')->count());
    }

    public function test_a_facility_point_is_found_by_name_and_as_the_nearest_of_its_type(): void
    {
        $toilet = $this->point(['kind' => 'facility', 'name' => 'Kiosk toilets', 'facility_type' => 'toilet', 'x' => 2.0, 'y' => 1.0]);

        $this->assertSame("P-{$toilet->key}", $this->route('node:G-C01', 'facility-type:toilet')['to'][0]['node_code']);
        $this->assertSame('Kiosk toilets', $this->route('node:G-C01', 'facility:Kiosk toilets')['to'][0]['label']);

        $this->expectExceptionMessage('A facility called “Toilets G” is already on this map');
        $this->point(['kind' => 'facility', 'name' => 'Toilets G', 'facility_type' => 'toilet', 'x' => 3.0, 'y' => 1.0]);
    }

    public function test_a_qr_code_point_hangs_on_a_wall_and_can_be_scanned(): void
    {
        $qr = $this->point(['kind' => 'checkpoint', 'name' => 'Corridor wall, facing north', 'checkpoint_code' => 'G-C10', 'x' => 12.0, 'y' => -0.5, 'qr_height' => 1.4, 'qr_yaw' => 90]);

        $node = DB::table('map_nodes')->where('id', $qr->map_node_id)->first();
        $this->assertEqualsWithDelta(12.0, $node->x_m, 0.001);
        $this->assertEqualsWithDelta(0.3, $node->y_m, 0.001);
        $this->assertSame('checkpoint', $node->node_type);
        $this->assertEquals(['x_m' => 12.0, 'y_m' => -0.5, 'z_m' => 1.4, 'yaw_deg' => 90.0, 'marker_height_m' => 1.4, 'physical_width_m' => 0.18], $qr->qr);

        $checkpoint = Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', 'G-C10')->sole();
        $this->assertSame('Corridor wall, facing north', $checkpoint->label);
        [, $key] = app(ApiKeyIssuer::class)->issue('App', ['maps:read']);
        $this->withToken($key)->getJson("/api/v1/checkpoints/{$checkpoint->public_slug}")
            ->assertOk()->assertJsonPath('data.node.node_code', "P-{$qr->key}");
        $this->assertSame('E-1-205', $this->route("checkpoint:{$checkpoint->public_slug}", 'unit:1-205')['to'][0]['node_code']);
    }

    public function test_bad_qr_codes_are_refused(): void
    {
        foreach ([
            [['checkpoint_code' => 'G-C01'], 'QR code G-C01 is already on this map'],
            [['checkpoint_code' => 'bad code!'], 'Give the QR code a code'],
            [['checkpoint_code' => 'G-C11', 'qr_height' => 5.0], 'between 0.2 and 3 m'],
        ] as [$data, $message]) {
            try {
                $this->point($data + ['kind' => 'checkpoint', 'name' => 'QR', 'x' => 12.0, 'y' => -0.5, 'qr_yaw' => 90]);
                $this->fail('Expected a refusal.');
            } catch (InvalidArgumentException $error) {
                $this->assertStringContainsString($message, $error->getMessage());
            }
        }
        $this->assertSame(0, MapEndPoint::query()->count());
    }

    public function test_a_point_far_from_walkways_waits_for_a_path_that_then_reaches_it(): void
    {
        $point = $this->point(['x' => 30.0, 'y' => 5.0]);
        $this->assertTrue($point->isLinked());
        $this->assertNull($point->link_m);
        $this->assertUnreachable('node:G-C01', $point->place());

        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]]);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', $path->key);
        $route = $this->route('node:G-C01', $point->place());
        $this->assertSame(['G-C01', 'G-N0001', 'G-N0002', 'E-G-101', "W-{$path->key}-2", "P-{$point->key}"], $this->codes($route));
        $this->assertSame(35.0, $route['total']['length_m']);
    }

    public function test_a_path_corner_near_a_walkway_splits_it_and_points_can_join_the_path(): void
    {
        $path = $this->edits()->createPath($this->map, 'G', [[15.0, 0.3], [15.0, 5.0]]);
        $junction = DB::table('map_nodes')->where('node_code', "W-{$path->key}-1")->first();
        $this->assertEquals([15.0, 0.0], [(float) $junction->x_m, (float) $junction->y_m]);

        $point = $this->point(['x' => 15.2, 'y' => 5.2]);

        $this->assertSame(['G-C01', 'G-N0001', "W-{$path->key}-1", "W-{$path->key}-2", "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));

        app(EdgeStatusService::class)->set($this->map, 'G-N0001', 'G-N0002', 'closed');
        $this->assertUnreachable('node:G-C01', $point->place());
    }

    public function test_a_point_made_before_a_path_joins_that_path_when_it_is_drawn(): void
    {
        // 3 m from where the path will end, more than 6 m from every walkway now.
        $point = $this->point(['x' => 30.0, 'y' => 8.0]);
        $this->assertNull($point->link_m);

        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]]);

        $this->assertSame(3.0, $point->refresh()->link_m);
        $this->assertSame(['G-C01', 'G-N0001', 'G-N0002', 'E-G-101', "W-{$path->key}-2", "W-{$path->key}-3", "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));

        $this->edits()->rebuild($this->map);
        $this->assertSame(3.0, $point->refresh()->link_m);
        $this->assertSame(38.0, $this->route('node:G-C01', $point->place())['total']['length_m']);
    }

    public function test_a_point_that_a_path_reaches_loses_its_own_link_to_another_walkway(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 4.0]);
        $this->assertSame(4.0, $point->link_m);
        $this->assertNotNull(DB::table('map_nodes')->where('node_code', "P-{$point->key}-J")->first());

        // From G-N0003 (10,9) straight to the point: the path's last corner is the point's node.
        $path = $this->edits()->createPath($this->map, 'G', [[10.0, 9.0], [15.0, 4.0]]);

        $point->refresh();
        $this->assertNull($point->link_m);
        $this->assertTrue($point->isLinked());
        $this->assertNull(DB::table('map_nodes')->where('node_code', "P-{$point->key}-J")->first());
        $this->assertSame(0, DB::table('map_edges')->where('map_end_point_id', $point->id)->count());
        $this->assertSame(['G-C01', 'G-N0001', 'G-N0003', "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));

        $this->edits()->deletePath($path);
        $this->assertSame(4.0, $point->refresh()->link_m);
        $this->assertSame(['G-C01', 'G-N0001', "P-{$point->key}-J", "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));
    }

    public function test_a_path_between_two_points_only_keeps_them_joined_to_the_walkways(): void
    {
        $first = $this->point(['name' => 'Left door', 'x' => 15.0, 'y' => 4.0]);
        $second = $this->point(['name' => 'Right door', 'x' => 18.0, 'y' => 4.0]);

        // The path joins the two doors to each other, not to the corridor.
        $this->edits()->createPath($this->map, 'G', [[15.0, 4.0], [18.0, 4.0]]);

        // The earlier door keeps its own link; the later one is now on the network through the path and needs none.
        $this->assertSame(4.0, $first->refresh()->link_m);
        $this->assertNull($second->refresh()->link_m);
        $this->assertSame(['G-C01', 'G-N0001', "P-{$first->key}-J", "P-{$first->key}"], $this->codes($this->route('node:G-C01', $first->place())));
        $this->assertSame(['G-C01', 'G-N0001', "P-{$first->key}-J", "P-{$first->key}", "P-{$second->key}"], $this->codes($this->route('node:G-C01', $second->place())));
    }

    public function test_a_graph_change_on_a_points_link_still_applies_after_a_rebuild(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 4.0]);
        $removal = $this->edits()->createGraphEdit($this->map, ['action' => 'remove_edge', 'from_code' => "P-{$point->key}", 'to_code' => "P-{$point->key}-J"]);
        $this->assertNull($removal->refresh()->problem);
        $this->assertUnreachable('node:G-C01', $point->place());

        // A later path elsewhere rebuilds the graph: the point is joined before the change that names its link.
        $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]]);
        $this->edits()->rebuild($this->map);

        $this->assertNull($removal->refresh()->problem);
        $this->assertUnreachable('node:G-C01', $point->place());
    }

    public function test_one_way_and_not_step_free_paths_are_respected(): void
    {
        $point = $this->point(['x' => 30.0, 'y' => 5.0]);
        $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]], stepFree: false, oneWay: true);

        $this->assertSame(35.0, $this->route('node:G-C01', $point->place())['total']['length_m']);
        $this->assertUnreachable($point->place(), 'node:G-C01');
        $this->assertUnreachable('node:G-C01', $point->place(), stepFree: true);
    }

    public function test_bad_paths_are_refused(): void
    {
        foreach ([
            [[[1.0, 1.0]], 'A path needs 2 to 100 corners'],
            [[[1.0, 1.0], [1.01, 1.0]], 'in the same place'],
            [[[10.0, 0.1], [10.2, 0.2]], 'adds no walkway'],
        ] as [$corners, $message]) {
            try {
                $this->edits()->createPath($this->map, 'G', $corners);
                $this->fail('Expected a refusal.');
            } catch (InvalidArgumentException $error) {
                $this->assertStringContainsString($message, $error->getMessage());
            }
        }
        $this->assertSame(0, MapPath::query()->count());
        $this->expectExceptionMessage('This map has no floor 9');
        $this->edits()->createPath($this->map, '9', [[0.0, 0.0], [5.0, 0.0]]);
    }

    public function test_deleting_edits_leaves_the_package_graph_and_keeps_other_closures(): void
    {
        $nodes = $this->map->nodes()->count();
        $edges = $this->map->edges()->count();
        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]]);
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        app(EdgeStatusService::class)->set($this->map, 'E-G-101', "W-{$path->key}-2", 'closed', 'Cleaning');

        $this->edits()->deletePoint($point);

        $closed = DB::table('map_edges')->where('map_path_id', $path->id)->where('status', 'closed')->get();
        $this->assertCount(2, $closed);
        $this->assertSame('Cleaning', $closed[0]->closed_reason);

        $this->edits()->deletePath($path);
        $this->assertSame($nodes, $this->map->nodes()->count());
        $this->assertSame($edges, $this->map->edges()->count());
    }

    public function test_rebuilding_and_a_new_map_version_keep_points_paths_and_keys(): void
    {
        $point = $this->point(['x' => 30.0, 'y' => 5.0]);
        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]]);
        $qr = $this->point(['kind' => 'checkpoint', 'name' => 'Wall QR', 'checkpoint_code' => 'G-C10', 'x' => 12.0, 'y' => -0.5, 'qr_yaw' => 90]);

        $this->artisan('map:rebuild-graph', ['map' => $this->map->id])->assertSuccessful();
        $this->assertSame(35.0, $this->route('node:G-C01', $point->place())['total']['length_m']);

        $version = $this->pilotMap('demo-mall');
        $this->assertSame([$point->key, $qr->key], MapEndPoint::query()->where('mall_map_id', $version->id)->orderBy('sequence')->pluck('key')->all());
        $this->assertSame($path->key, MapPath::query()->where('mall_map_id', $version->id)->value('key'));
        $this->assertSame(35.0, $this->route('node:G-C01', $point->place(), map: $version)['total']['length_m']);
        $slug = Checkpoint::query()->where('checkpoint_code', 'G-C10')->value('public_slug');
        $this->assertSame("P-{$qr->key}", $this->route("checkpoint:{$slug}", 'unit:G-101', map: $version)['from']['node_code']);
    }

    public function test_the_editor_gets_edit_times_that_rebuilds_leave_and_new_map_versions_keep(): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo('2026-11-01 09:30:00');
        $point = $this->point(['x' => 30.0, 'y' => 5.0]);
        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]]);
        $graphEdit = $this->edits()->createGraphEdit($this->map, ['action' => 'connect', 'from_code' => 'G-C01', 'to_code' => 'G-N0003']);
        $this->travelTo('2026-11-02 10:00:00');
        $this->edits()->updatePoint($point, ['name' => 'Kiosk east']);
        app(NodeCatalog::class)->rename($this->map, 'G-N0002', 'Stairs landing');
        $this->travelTo('2026-11-03 11:00:00');
        $this->artisan('map:rebuild-graph', ['map' => $this->map->id])->assertSuccessful();
        $this->edits()->createGraphEdit($this->map, ['action' => 'move_node', 'node_code' => 'G-N0001', 'x' => 10.0, 'y' => 0.5]);
        $this->travelBack();

        $index = $this->getJson(route('admin.maps.end-points', $this->map))->assertOk();
        $this->assertSame('2026-11-01T09:30:00+00:00', $index->json('data.0.created_at'));
        $this->assertSame('2026-11-02T10:00:00+00:00', $index->json('data.0.edited_at'), 'the rename, not the rebuild or later edits');
        $this->assertSame('2026-11-01T09:30:00+00:00', $index->json('paths.0.edited_at'));
        $graph = $this->getJson(route('admin.maps.graph', $this->map))->assertOk();
        $this->assertSame('2026-11-01T09:30:00+00:00', $graph->json('edits.0.edited_at'));
        $nodes = collect($graph->json('nodes'))->keyBy('code');
        $this->assertSame('2026-11-01T09:30:00+00:00', $nodes['G-C01']['edited_at'], 'an end of the connection');
        $this->assertSame('2026-11-02T10:00:00+00:00', $nodes['G-N0002']['edited_at'], 'named');
        $this->assertSame('2026-11-03T11:00:00+00:00', $nodes['G-N0001']['edited_at'], 'moved');
        $this->assertNull($nodes['E-G-101']['edited_at'], 'never edited');

        $version = $this->pilotMap('demo-mall');
        $times = fn ($model): array => [$model->created_at->toDateTimeString(), $model->edited_at->toDateTimeString()];
        $this->assertSame(['2026-11-01 09:30:00', '2026-11-02 10:00:00'], $times(MapEndPoint::query()->where('mall_map_id', $version->id)->where('key', $point->key)->sole()));
        $this->assertSame(['2026-11-01 09:30:00', '2026-11-01 09:30:00'], $times(MapPath::query()->where('mall_map_id', $version->id)->where('key', $path->key)->sole()));
        $this->assertSame(['2026-11-01 09:30:00', '2026-11-01 09:30:00'], $times(MapGraphEdit::query()->where('mall_map_id', $version->id)->where('key', $graphEdit->key)->sole()));
        $this->assertSame('2026-11-02 10:00:00', MapNodeName::query()->where('mall_map_id', $version->id)->where('node_code', 'G-N0002')->sole()->updated_at->toDateTimeString());
    }

    public function test_administrators_add_points_and_paths_through_json_and_see_keys_and_drawn_walkways(): void
    {
        $this->actingAs(User::factory()->create());

        $door = $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'shop_entrance', 'name' => 'Gadget Hub door', 'unit_code' => 'G-05', 'is_primary' => true, 'floor_code' => 'G', 'x' => 16, 'y' => -1])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'shop_entrance')
            ->assertJsonPath('data.kind_label', 'Shop entrance')
            ->assertJsonPath('data.connected', true)
            ->json('data');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', $door['key']);

        $qr = $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'checkpoint', 'name' => 'Wall QR', 'checkpoint_code' => 'G-C10', 'floor_code' => 'G', 'x' => 12, 'y' => -0.5, 'qr_z' => 1.5, 'qr_yaw' => 90])
            ->assertCreated()->assertJsonPath('data.qr.marker_height_m', 1.5)->json('data');
        $this->assertStringContainsString('/malls/demo-mall/map/qr/', $qr['qr_url']);

        $this->postJson(route('admin.maps.paths.store', $this->map), ['floor_code' => 'G', 'points' => [[20, 3], [30, 3]], 'step_free' => true, 'one_way' => false, 'name' => 'Shortcut'])
            ->assertCreated()->assertJsonPath('data.joined', true)->assertJsonPath('data.length_m', 10)->assertJsonPath('data.corners', 2);

        $index = $this->getJson(route('admin.maps.end-points', $this->map))->assertOk();
        $this->assertCount(2, $index->json('data'));
        $this->assertSame('Shortcut', $index->json('paths.0.name'));
        $this->assertContains('path', array_column($index->json('overlay.edges'), 'kind'));
        $this->assertContains('link', array_column($index->json('overlay.edges'), 'kind'));

        // ISM-197: a shop entrance needs no unit code; without a shop it is saved unassigned.
        $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'shop_entrance', 'name' => 'Door', 'floor_code' => 'G', 'x' => 1, 'y' => 1])
            ->assertCreated()->assertJsonPath('data.unit_code', null)->assertJsonPath('data.shop_id', null)->assertJsonPath('data.assignment', 'Unassigned');
        $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'checkpoint', 'name' => 'QR', 'floor_code' => 'G', 'x' => 1, 'y' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['checkpoint_code', 'qr_yaw']);
        $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'statue', 'name' => 'X', 'floor_code' => 'G', 'x' => 1, 'y' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson(route('admin.maps.end-points.store', $this->map), ['kind' => 'facility', 'name' => 'Toilets G', 'facility_type' => 'toilet', 'floor_code' => 'G', 'x' => 1, 'y' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('point');
    }

    public function test_the_points_and_paths_page_adds_with_forms_and_lists_keys(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.maps.end-points.store', $this->map), ['kind' => 'facility', 'name' => 'Kiosk toilets', 'facility_type' => 'toilet', 'floor_code' => 'G', 'x' => 2, 'y' => 1])
            ->assertRedirect()->assertSessionHas('status');
        $this->post(route('admin.maps.paths.store', $this->map), ['floor_code' => 'G', 'corners' => "20, 3\n30 3\n30;5", 'step_free' => '0', 'one_way' => '0'])
            ->assertRedirect()->assertSessionHas('status');
        $path = MapPath::query()->sole();
        $this->assertSame([[20, 3], [30, 3], [30, 5]], $path->points);
        $this->assertFalse($path->is_accessible);

        $this->post(route('admin.maps.paths.store', $this->map), ['floor_code' => 'G', 'corners' => "20, 3\nnorth"])->assertSessionHasErrors('corners');

        $point = MapEndPoint::query()->sole();
        $this->get(route('admin.maps.end-points', $this->map))->assertOk()
            ->assertSee($point->key)->assertSee('Kiosk toilets')->assertSee($path->key)->assertSee('joined to the map');

        $this->patch(route('admin.maps.paths.update', [$this->map, $path]), ['name' => 'Back corridor'])->assertRedirect();
        $this->assertSame('Back corridor', $path->refresh()->name);
        $this->patch(route('admin.maps.end-points.update', [$this->map, $point]), ['name' => 'Toilets G'])->assertSessionHasErrors('point');
        $this->delete(route('admin.maps.paths.destroy', [$this->map, $path]))->assertRedirect();
        $this->assertSame(0, MapPath::query()->count());

        $other = $this->pilotMap('other-mall');
        $this->delete(route('admin.maps.end-points.destroy', [$other, $point]))->assertNotFound();
    }

    public function test_the_embedded_map_offers_node_points_and_labels_them(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        $this->point(['kind' => 'shop_entrance', 'name' => 'Gadget Hub door', 'unit_code' => 'G-05', 'x' => 16.0, 'y' => -1.0]);
        [, $key] = app(ApiKeyIssuer::class)->issue('App', ['maps:read'], null, ['http://127.0.0.1:8000']);

        $this->withToken($key)->getJson('/api/v1/malls/demo-mall')
            ->assertOk()
            ->assertJsonPath('data.places.end_points.0.kind', 'shop_entrance')
            ->assertJsonPath('data.places.end_points.1', ['key' => $point->key, 'kind' => 'node', 'name' => 'Kiosk', 'floor_code' => 'G', 'open_now' => true, 'place' => $point->place()])
            ->assertJsonFragment(['unit_code' => 'G-05', 'floor_code' => 'G', 'entrances' => 1, 'place' => 'unit:G-05']);

        $url = $this->withToken($key)->postJson('/api/v1/embed-links', ['mall_ref' => 'demo-mall', 'to' => $point->place()])->assertCreated()->json('data.url');
        preg_match('#id="embed-config">(.*?)</script>#s', $this->get($url)->assertOk()->getContent(), $match);
        $token = json_decode(html_entity_decode($match[1]), true)['token'];
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))
            ->assertOk()->assertJsonPath("data.labels.P-{$point->key}", 'Kiosk');
    }

    public function test_guests_cannot_see_or_change_points_and_paths(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]]);

        $this->get(route('admin.maps.end-points', $this->map))->assertRedirect(route('login'));
        $this->post(route('admin.maps.end-points.store', $this->map), ['kind' => 'node', 'name' => 'X', 'floor_code' => 'G', 'x' => 15, 'y' => 1])->assertRedirect(route('login'));
        $this->post(route('admin.maps.paths.store', $this->map), ['floor_code' => 'G', 'corners' => "1,1\n5,1"])->assertRedirect(route('login'));
        $this->delete(route('admin.maps.end-points.destroy', [$this->map, $point]))->assertRedirect(route('login'));
        $this->delete(route('admin.maps.paths.destroy', [$this->map, $path]))->assertRedirect(route('login'));
        $this->assertSame(1, MapEndPoint::query()->count());
        $this->assertSame(1, MapPath::query()->count());
    }

    public function test_points_and_qr_codes_get_a_default_height_that_can_be_changed(): void
    {
        $node = $this->point(['x' => 15.0, 'y' => 1.5]);
        $sign = $this->point(['name' => 'Hanging sign', 'x' => 16.0, 'y' => 1.5, 'height' => 2.6]);
        $qr = $this->point(['kind' => 'checkpoint', 'name' => 'Wall QR', 'checkpoint_code' => 'G-C10', 'x' => 12.0, 'y' => -0.5, 'qr_yaw' => 90]);

        $this->assertSame(1.5, $node->height_m);
        $this->assertSame(2.6, $sign->height_m);
        $this->assertSame(1.4, $qr->height_m);
        $this->assertSame(1.4, $qr->qr['marker_height_m']);

        $qr = $this->edits()->updatePoint($qr, ['height' => 1.75]);
        $this->assertSame(1.75, $qr->qr['marker_height_m']);
        $this->assertSame(1.75, $qr->qr['z_m']);

        try {
            $this->edits()->updatePoint($qr, ['height' => 3.5]);
            $this->fail('A QR code at 3.5 m was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString('between 0.2 and 3 m', $error->getMessage());
        }
        $this->assertSame(1.75, $qr->refresh()->height_m);
    }

    public function test_editing_a_point_moves_it_changes_its_kind_and_keeps_its_key(): void
    {
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        $key = $point->key;

        $moved = $this->edits()->updatePoint($point, ['x' => 2.0, 'y' => 1.0]);
        $this->assertSame($key, $moved->key);
        $this->assertSame(3.0, $this->route('node:G-C01', $moved->place())['total']['length_m']);

        $toilet = $this->edits()->updatePoint($moved, ['kind' => 'facility', 'facility_type' => 'toilet', 'name' => 'Kiosk toilets']);
        $this->assertSame('facility', $toilet->kind);
        $this->assertSame("P-{$key}", $this->route('node:G-C01', 'facility-type:toilet')['to'][0]['node_code']);
        $this->assertSame(1, DB::table('map_facility_anchors')->where('map_end_point_id', $toilet->id)->count());

        // Saving it again with its own name is not a clash with itself.
        $this->edits()->updatePoint($toilet, ['name' => 'Kiosk toilets', 'height' => 1.2]);
        $this->assertSame(1.2, $toilet->refresh()->height_m);

        $this->expectExceptionMessage('A facility called “Toilets G” is already on this map');
        $this->edits()->updatePoint($toilet, ['name' => 'Toilets G']);
    }

    public function test_redrawing_keeps_names_and_closures_on_the_original_corners(): void
    {
        $this->actingAs(User::factory()->create());
        $path = $this->edits()->createPath($this->map, 'G', [[20, 3], [30, 3], [40, 3]]);
        $middle = "W-{$path->key}-2";
        $end = "W-{$path->key}-3";
        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => $middle, 'name' => 'East lobby'])->assertOk();
        app(EdgeStatusService::class)->set($this->map, $middle, $end, 'closed', 'Repairs');
        $url = route('admin.maps.paths.update', [$this->map, $path]);
        $this->patchJson($url, ['points' => [[20, 3], [25, 3], [30, 3], [40, 3]]])->assertOk();
        $this->artisan('map:rebuild-graph', ['map' => $this->map->id])->assertSuccessful();
        $this->assertUnreachable("node:{$middle}", "node:{$end}");
        $this->assertSame(10.0, $this->route('node:E-G-101', "node:{$middle}")['total']['length_m']);
        $this->patchJson($url, ['points' => [[20, 3], [30, 3], [35, 3], [40, 3]]])
            ->assertUnprocessable()->assertJsonValidationErrors('path');
        $this->assertUnreachable("node:{$end}", "node:{$middle}");
        $version = $this->pilotMap();
        $this->assertEquals(30, $version->nodes()->where('node_code', $middle)->sole()->x_m);
        $this->assertSame('East lobby', $version->nodeNames()->where('node_code', $middle)->sole()->name);
    }

    public function test_merging_in_reverse_selection_order_keeps_the_shared_named_corner(): void
    {
        $west = $this->edits()->createPath($this->map, 'G', [[20, 3], [30, 3]]);
        $east = $this->edits()->createPath($this->map, 'G', [[30.2, 3], [40, 3]]);
        $shared = "W-{$west->key}-2";
        $end = "W-{$east->key}-2";
        app(EdgeStatusService::class)->set($this->map, $shared, $end, 'closed', 'Repairs');
        $this->edits()->mergePaths($east, $west);
        $this->assertEquals(30, $this->map->nodes()->where('node_code', $shared)->sole()->x_m);
        $this->assertUnreachable("node:{$shared}", "node:{$end}");
    }

    public function test_a_redraw_cannot_relocate_a_closed_segment_with_the_same_corner_count(): void
    {
        $path = $this->edits()->createPath($this->map, 'G', [[20, 3], [30, 3], [40, 3]]);
        $from = "W-{$path->key}-2";
        $to = "W-{$path->key}-3";
        $closures = app(EdgeStatusService::class);
        $closures->set($this->map, $from, $to, 'closed', 'Repairs', bothWays: false);
        $url = route('admin.maps.paths.update', [$this->map, $path]);
        $redraw = ['points' => [[20, 3], [35, 8], [45, 8]]];
        $this->actingAs(User::factory()->create())->patchJson($url, $redraw)
            ->assertUnprocessable()->assertJsonValidationErrors('path');
        $this->assertEquals([30, 3], $path->refresh()->points[1]);
        $this->assertUnreachable("node:{$from}", "node:{$to}");
        $this->assertSame(10.0, $this->route("node:{$to}", "node:{$from}")['total']['length_m']);
        $closures->set($this->map, $from, $to, 'open');
        $this->patchJson($url, $redraw)->assertOk();
    }

    public function test_an_invalid_point_edit_reopens_only_its_own_form_and_fields(): void
    {
        $point = $this->point(['x' => 2, 'y' => 1]);
        $page = route('admin.maps.end-points', $this->map);
        $this->actingAs(User::factory()->create())->from($page)
            ->patch(route('admin.maps.end-points.update', [$this->map, $point]), [
                '_point_form' => $point->key, 'kind' => 'checkpoint', 'name' => 'Landing sign', 'x' => 10001, 'height' => 2.1,
            ])->assertRedirect($page)->assertSessionHasErrors('x');
        $html = $this->get($page)->assertOk()->getContent();
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@value="Landing sign"]')->length);
        $form = '//details[@open]//form[@data-point-form]';
        $this->assertSame(1, $xpath->query($form.'//input[@name="name" and @value="Landing sign"]')->length);
        $this->assertSame(1, $xpath->query($form.'//label[@data-kind-field="checkpoint" and not(@hidden)]/input[@name="checkpoint_code"]')->length);
        $this->assertSame(1, $xpath->query($form.'//label[@data-kind-field="facility" and @hidden]')->length);
    }

    public function test_import_respects_an_empty_published_edit_set(): void
    {
        $original = $this->point(['x' => 3, 'y' => 1]);
        $current = $this->pilotMap();
        $copy = $current->endPoints()->where('key', $original->key)->sole();
        $this->actingAs(User::factory()->create())
            ->deleteJson(route('admin.maps.end-points.destroy', [$current, $copy]))->assertNoContent();
        $this->assertSame(0, $this->pilotMap()->endPoints()->count());
    }

    public function test_editing_a_path_redraws_it_and_changes_its_flags(): void
    {
        $point = $this->point(['x' => 30.0, 'y' => 5.0]);
        $path = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0], [30.0, 5.0]], name: 'East shortcut');
        $this->assertSame(35.0, $this->route('node:G-C01', $point->place())['total']['length_m']);

        $path = $this->edits()->updatePath($path, ['points' => [[20.0, 0.0], [30.0, 0.0], [30.0, 5.0]]]);
        $this->assertSame('East shortcut', $path->name);
        $this->assertSame(35.0, $this->route('node:G-C01', $point->place())['total']['length_m']);
        $this->assertSame(['G-C01', 'G-N0001', 'G-N0002', "W-{$path->key}-2", "P-{$point->key}"], $this->codes($this->route('node:G-C01', $point->place())));

        $this->edits()->updatePath($path, ['step_free' => false]);
        $this->assertUnreachable('node:G-C01', $point->place(), stepFree: true);

        $this->expectExceptionMessage('A path needs 2 to 100 corners');
        $this->edits()->updatePath($path, ['points' => [[20.0, 0.0]]]);
    }

    public function test_two_paths_that_meet_at_an_end_merge_into_one(): void
    {
        $point = $this->point(['x' => 30.0, 'y' => 8.0]);
        $first = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]], name: 'First');
        $second = $this->edits()->createPath($this->map, 'G', [[30.2, 3.1], [30.0, 8.0]]);
        $separate = $this->route('node:G-C01', $point->place())['total']['length_m'];

        $merged = $this->edits()->mergePaths($first, $second);

        $this->assertSame($first->key, $merged->key);
        $this->assertSame('First', $merged->name);
        $this->assertEquals([[20, 3], [30, 3], [30, 8]], $merged->points);
        $this->assertNull(MapPath::query()->find($second->id));
        $this->assertEqualsWithDelta($separate, $this->route('node:G-C01', $point->place())['total']['length_m'], 0.3);
    }

    public function test_paths_that_do_not_meet_or_run_against_each_other_are_not_merged(): void
    {
        $a = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]]);
        $b = $this->edits()->createPath($this->map, 'G', [[35.0, 3.0], [40.0, 3.0]]);
        try {
            $this->edits()->mergePaths($a, $b);
            $this->fail('Paths that do not meet were merged.');
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString('do not meet at an end', $error->getMessage());
        }

        $c = $this->edits()->createPath($this->map, 'G', [[20.0, 0.0], [26.0, -4.0]], oneWay: true);
        $d = $this->edits()->createPath($this->map, 'G', [[30.0, -4.0], [26.0, -4.0]], oneWay: true);
        $this->expectExceptionMessage('run against each other');
        $this->edits()->mergePaths($c, $d);
    }

    public function test_administrators_edit_and_merge_through_json_and_forms(): void
    {
        $this->actingAs(User::factory()->create());
        $point = $this->point(['x' => 15.0, 'y' => 1.5]);
        $first = $this->edits()->createPath($this->map, 'G', [[20.0, 3.0], [30.0, 3.0]]);
        $second = $this->edits()->createPath($this->map, 'G', [[30.0, 3.0], [30.0, 8.0]]);

        $this->patchJson(route('admin.maps.end-points.update', [$this->map, $point]), ['x' => 2, 'y' => 1, 'height' => 2.2, 'name' => 'Moved kiosk'])
            ->assertOk()
            ->assertJsonPath('data.key', $point->key)
            ->assertJsonPath('data.name', 'Moved kiosk')
            ->assertJsonPath('data.height_m', 2.2)
            ->assertJsonPath('data.position.x', 2);

        $this->patch(route('admin.maps.paths.update', [$this->map, $first]), ['name' => 'Corridor', 'corners' => "20, 3\n29, 3\n30, 3", 'step_free' => '1', 'one_way' => '0'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame(3, count($first->refresh()->points));

        $this->postJson(route('admin.maps.paths.merge', [$this->map, $first]), ['with' => 'nosuchkey1'])->assertUnprocessable()->assertJsonValidationErrors('with');
        $this->postJson(route('admin.maps.paths.merge', [$this->map, $first]), ['with' => $second->key])
            ->assertOk()->assertJsonPath('data.key', $first->key)->assertJsonPath('data.corners', 4);
        $this->assertSame(1, MapPath::query()->count());

        $this->get(route('admin.maps.end-points', $this->map))->assertOk()->assertSee('Moved kiosk')->assertSee('2.20 m high')->assertSee('Save path');
    }

    /**
     * Each save rebuilds the graph. Points and paths are applied in memory
     * and written together, so a save on a map with many points stays a few
     * dozen queries (Neon answers each in about 0.2 s; a query per row took
     * longer than PHP's 30 second limit and the move was lost).
     */
    public function test_moving_a_qr_code_on_a_busy_map_writes_the_graph_in_few_queries(): void
    {
        $edits = app(MapEditService::class);
        for ($i = 0; $i < 40; $i++) {
            $edits->createPoint($this->map, ['kind' => 'node', 'name' => "Bench {$i}", 'floor_code' => 'G', 'x' => 1 + ($i % 20) * 0.9, 'y' => $i < 20 ? 0.6 : -0.6]);
        }
        $edits->createPath($this->map, 'G', [[2, 5], [8, 5]]);
        $qr = $edits->createPoint($this->map, ['kind' => 'checkpoint', 'name' => 'By the door', 'checkpoint_code' => 'G-C10', 'floor_code' => 'G', 'x' => 12.0, 'y' => -0.5, 'qr_height' => 1.4, 'qr_yaw' => 90]);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $moved = $edits->updatePoint($qr, ['x' => 14.0, 'y' => -0.5, 'qr_yaw' => 90]);

        $this->assertLessThan(100, $queries, "Moving one QR code took {$queries} queries.");
        $this->assertSame(14.0, $moved->x_m);
        $this->assertNotNull($moved->map_node_id);
        $this->assertSame(0, MapEndPoint::query()->where('mall_map_id', $this->map->id)->whereNull('map_node_id')->count());
        $this->assertSame(1, DB::table('map_checkpoint_anchors')->where('mall_map_id', $this->map->id)->where('checkpoint_code', 'G-C10')->count());
        $anchor = DB::table('map_nodes')->where('id', $moved->map_node_id)->first();
        $this->assertSame('P-'.$moved->key, $anchor->node_code);
        $this->assertSame(2, DB::table('map_edges')->where('map_end_point_id', $moved->id)->whereNull('parent_edge_id')
            ->where(fn ($query) => $query->where('from_node_id', $moved->map_node_id)->orWhere('to_node_id', $moved->map_node_id))->count());
        $this->assertNull(MapPath::query()->where('mall_map_id', $this->map->id)->value('problem'));
    }

    public function test_moving_a_qr_code_keeps_the_size_it_was_printed_at(): void
    {
        $qr = $this->point(['kind' => 'checkpoint', 'name' => 'Small code', 'checkpoint_code' => 'G-C12', 'x' => 12.0, 'y' => -0.5, 'qr_yaw' => 90]);
        $this->assertSame(0.18, $qr->qr['physical_width_m']);
        $qr->forceFill(['qr' => ['physical_width_m' => 0.1] + $qr->qr])->save();

        $moved = $this->edits()->updatePoint($qr, ['x' => 14.0, 'qr_yaw' => 270]);

        $this->assertSame(0.1, $moved->qr['physical_width_m']);
        $this->assertEqualsWithDelta(14.0, $moved->qr['x_m'], 0.001);
        $this->assertSame(270.0, (float) $moved->qr['yaw_deg']);
        $anchor = json_decode(DB::table('map_checkpoint_anchors')->where('checkpoint_code', 'G-C12')->value('qr'), true);
        $this->assertSame(0.1, $anchor['physical_width_m']);
    }
}

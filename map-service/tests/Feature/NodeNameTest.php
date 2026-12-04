<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapNodeName;
use App\Models\User;
use App\Services\MapEditService;
use App\Services\NodeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ISM-114, decision D-025: administrators name nodes of the navigation graph,
 * and every node says what it is and how apps route to it. Pilot fixture
 * (MallMapFactory::pilotPackage()): QR G-C01, junctions G-N0001 to G-N0003,
 * shop G-101 with a main and a side door, Toilets G, the Central Lift.
 */
class NodeNameTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
    }

    /**
     * @return array{code: string, name: string|null, label: string|null, what: string, places: list<string>, point_key: string|null}
     */
    private function node(string $code, ?MallMap $map = null): array
    {
        return app(NodeCatalog::class)->describe($map ?? $this->map)[$code];
    }

    /**
     * @return array{0: string|null, 1: string, 2: list<string>}
     */
    private function summary(string $code): array
    {
        $node = $this->node($code);

        return [$node['label'], $node['what'], $node['places']];
    }

    public function test_a_junction_has_no_name_until_an_administrator_gives_it_one(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertSame(['code' => 'G-N0001', 'name' => null, 'label' => null, 'what' => 'Junction', 'places' => ['node:G-N0001'], 'point_key' => null], $this->node('G-N0001'));

        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => '  Atrium centre '])
            ->assertOk()->assertJsonPath('data.name', 'Atrium centre')->assertJsonPath('data.label', 'Atrium centre');
        $node = collect($this->getJson(route('admin.maps.graph', $this->map))->json('nodes'))->firstWhere('code', 'G-N0001');
        $this->assertSame(['Atrium centre', 'Atrium centre', 'Junction'], [$node['name'], $node['label'], $node['what']]);

        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => 'Fountain'])->assertJsonPath('data.label', 'Fountain');
        $this->assertSame(1, MapNodeName::query()->count());

        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => ''])
            ->assertOk()->assertJsonPath('data.name', null)->assertJsonPath('data.label', null);
        $this->assertSame(0, MapNodeName::query()->count());
    }

    public function test_every_node_says_what_stands_on_it_and_how_to_route_to_it(): void
    {
        $slug = Checkpoint::query()->where('checkpoint_code', 'G-C01')->value('public_slug');

        $this->assertSame(['Unit G-101 main door', 'Shop entrance of unit G-101 (not linked), main door', ['node:E-G-101', 'unit:G-101']], $this->summary('E-G-101'));
        $this->assertSame(['Unit G-101 door', 'Shop entrance of unit G-101 (not linked), side door', ['node:E-G-101-B', 'unit:G-101']], $this->summary('E-G-101-B'));
        $this->assertSame(['Toilets G', 'Facility “Toilets G” (toilet)', ['node:G-F-Toilets-G', 'facility:Toilets G', 'facility-type:toilet']], $this->summary('G-F-Toilets-G'));
        $this->assertSame(['Main entrance, pillar facing the doors', 'Where visitors stand at QR code G-C01 · Main entrance, pillar facing the doors', ['node:G-C01', "checkpoint:{$slug}"]], $this->summary('G-C01'));
        $this->assertSame(['Central Lift', 'Stop of the lift “Central Lift” on floor G', ['node:G-X-Central-Lift']], $this->summary('G-X-Central-Lift'));
        $this->assertSame(['East Escalator', 'Stop of the escalator “East Escalator” on floor 1', ['node:1-X-East-Escalator']], $this->summary('1-X-East-Escalator'));

        $edits = app(MapEditService::class);
        $point = $edits->createPoint($this->map, ['kind' => 'node', 'name' => 'Kiosk', 'floor_code' => 'G', 'x' => 15.0, 'y' => 1.5]);
        $path = $edits->createPath($this->map, 'G', [[10.0, 0.0], [10.0, -4.0], [14.0, -4.0]], name: 'Back corridor');
        $this->assertSame(['Kiosk', "Node “Kiosk”, point {$point->key}", ['node:P-'.$point->key, $point->place()]], $this->summary('P-'.$point->key));
        $this->assertSame($point->key, $this->node('P-'.$point->key)['point_key']);
        $this->assertSame([null, "Where point “Kiosk” ({$point->key}) joins the walkway"], array_slice($this->summary('P-'.$point->key.'-J'), 0, 2));
        $this->assertSame([null, "Corner of path “Back corridor” ({$path->key})"], array_slice($this->summary('W-'.$path->key.'-3'), 0, 2));

        // An administrator's name comes first; taking it away shows the facility's own name again.
        app(NodeCatalog::class)->rename($this->map, 'G-F-Toilets-G', 'Washrooms by the lift');
        $this->assertSame('Washrooms by the lift', $this->node('G-F-Toilets-G')['label']);
        $this->assertSame('Toilets G', app(NodeCatalog::class)->rename($this->map, 'G-F-Toilets-G', null)['label']);
    }

    public function test_naming_a_points_node_renames_the_point_which_keeps_a_name(): void
    {
        $catalog = app(NodeCatalog::class);
        $point = app(MapEditService::class)->createPoint($this->map, ['kind' => 'node', 'name' => 'Kiosk', 'floor_code' => 'G', 'x' => 15.0, 'y' => 1.5]);

        $this->assertSame('Coffee kiosk', $catalog->rename($this->map, 'P-'.$point->key, 'Coffee kiosk')['label']);
        $this->assertSame('Coffee kiosk', $point->refresh()->name);
        $this->assertSame(0, MapNodeName::query()->count());

        $this->expectExceptionMessage('a point always has a name');
        $catalog->rename($this->map, 'P-'.$point->key, '');
    }

    public function test_the_graph_inspector_can_resolve_and_delete_the_owning_point(): void
    {
        $this->actingAs(User::factory()->create());
        $point = app(MapEditService::class)->createPoint($this->map, [
            'kind' => 'facility', 'name' => 'East prayer room', 'facility_type' => 'prayer_room',
            'floor_code' => 'G', 'x' => 15.0, 'y' => 1.5,
        ]);
        $code = 'P-'.$point->key;
        $graph = $this->getJson(route('admin.maps.graph', $this->map))->assertOk();
        $key = collect($graph->json('nodes'))->firstWhere('code', $code)['point_key'];
        $points = $this->getJson(route('admin.maps.end-points', $this->map))->assertOk();
        $target = collect($points->json('data'))->firstWhere('key', $key);
        $this->assertSame('facility', $target['kind']);
        $this->deleteJson($target['update_url'])->assertNoContent();
        $this->getJson(route('admin.maps.graph', $this->map))->assertOk()->assertJsonMissing(['code' => $code])
            ->assertJsonFragment(['code' => 'G-N0001']);
    }

    public function test_unknown_nodes_and_long_names_are_refused_and_nothing_is_saved(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N9999', 'name' => 'Nowhere'])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'Node G-N9999 is not on this map.');
        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => str_repeat('a', 121)])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(route('admin.maps.node-names', $this->map), ['name' => 'No node'])
            ->assertUnprocessable()->assertJsonValidationErrors('node_code');
        $this->assertSame(0, MapNodeName::query()->count());

        try {
            app(NodeCatalog::class)->rename($this->map, 'G-N9999', '');
            $this->fail('Taking a name from a node that is not there was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('Node G-N9999 is not on this map.', $error->getMessage());
        }
    }

    public function test_names_survive_a_rebuild_and_move_to_a_new_map_version_but_not_to_another_mall(): void
    {
        app(NodeCatalog::class)->rename($this->map, 'G-N0001', 'Atrium centre');

        $this->artisan('map:rebuild-graph', ['map' => $this->map->id])->assertSuccessful();
        $this->assertSame('Atrium centre', $this->node('G-N0001')['label']);

        $version = $this->pilotMap('demo-mall');
        $this->assertSame('Atrium centre', $this->node('G-N0001', $version)['label']);
        $this->assertNull($this->node('G-N0001', $this->pilotMap('other-mall'))['label']);
    }

    public function test_the_points_page_names_renames_and_clears_nodes_and_lists_names_of_nodes_that_are_gone(): void
    {
        $this->actingAs(User::factory()->create());
        $page = route('admin.maps.end-points', $this->map);

        $this->from($page)->post(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0002', 'name' => 'Food court corner'])
            ->assertRedirect($page)->assertSessionHas('status', 'Node G-N0002 is now called “Food court corner”.');
        $this->get($page)->assertOk()->assertSee('Node names')->assertSee('Food court corner')
            ->assertSee('label="Unit G-101 main door · Shop entrance of unit G-101 (not linked), main door"', false);

        $this->from($page)->post(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0002', 'name' => ''])
            ->assertSessionHas('status', 'Node G-N0002 has no name now.');
        $this->from($page)->post(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N9999', 'name' => 'Nowhere'])
            ->assertSessionHasErrors('name');

        // A name whose node left the graph is shown as such and can still be cleared.
        MapNodeName::query()->create(['mall_map_id' => $this->map->id, 'node_code' => 'G-N0777', 'name' => 'Old stage']);
        $this->get($page)->assertSee('Old stage')->assertSee('not on the map now');
        $this->from($page)->post(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0777', 'name' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, MapNodeName::query()->count());
    }

    public function test_guests_cannot_name_nodes(): void
    {
        $this->post(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => 'Atrium'])->assertRedirect(route('login'));
        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => 'G-N0001', 'name' => 'Atrium'])->assertUnauthorized();
        $this->assertSame(0, MapNodeName::query()->count());
        $this->assertSame(0, MapEndPoint::query()->count());
    }
}

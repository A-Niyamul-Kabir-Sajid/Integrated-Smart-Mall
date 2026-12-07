<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\User;
use App\Services\MapEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Fixtures\GlbBuilder;
use Tests\TestCase;

/**
 * After floor detection names a scan's floors G, F1…, an administrator
 * changes a floor's code, name and height in the 3D editor. The name can
 * always change; the code and height only on a draft. Everything on the
 * floor goes with it, and nothing changes when a change is refused or fails.
 */
class FloorEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
    }

    public function test_a_detected_floor_gets_a_new_code_name_and_height_and_everything_on_it_follows(): void
    {
        $map = $this->twoStoreyDraft();
        $point = $this->postJson(route('admin.maps.end-points.store', $map), ['kind' => 'node', 'name' => 'Upper corridor', 'floor_code' => 'F1', 'x' => 12, 'y' => -1.5])->assertCreated()->json('data');
        $this->postJson(route('admin.maps.paths.store', $map), ['floor_code' => 'F1', 'points' => [[2, -1.5], [20, -1.5]], 'step_free' => true, 'one_way' => false])->assertCreated();
        $sign = Annotation::factory()->create(['mall_map_id' => $map->id, 'floor_code' => 'F1', 'z_m' => 5.0]);
        $revision = $map->refresh()->annotation_revision;
        $model = Storage::disk('local')->get($map->storage_dir.'/floors/F1_model.glb');

        $this->patchJson(route('admin.maps.floors.update', [$map, 'F1']), ['floor_code' => 'L2', 'name' => 'Upper corridor level', 'elevation_m' => 3.5])
            ->assertOk()
            ->assertJsonPath('floor', ['floor_code' => 'L2', 'name' => 'Upper corridor level', 'elevation_m' => 3.5])
            ->assertJsonPath('floor_codes', ['G', 'L2'])
            ->assertJsonPath('message', 'Saved floor L2 · Upper corridor level (3.5 m). Facilities placed on it show as moved in the Smart Mall app until the app’s floor codes match this map’s again.');

        $map->refresh();
        $package = $this->getJson(route('admin.maps.package', $map))->assertOk();
        $this->assertSame(['G', 'L2'], $package->json('floors.*.floor_code'));
        $this->assertSame(['Ground floor', 'Upper corridor level'], $package->json('floors.*.name'));
        $this->assertEquals([0, 3.5], $package->json('floors.*.elevation_m'));
        $this->assertSame('floors/F1_model.glb', $package->json('floors.1.model.file'), 'The 3D model stays the same file, in the same place.');
        $this->assertSame($model, Storage::disk('local')->get($map->storage_dir.'/floors/F1_model.glb'));
        $this->assertSame(['G', 'L2'], array_keys($package->json('scans')));
        $this->assertSame(['G', 'L2'], $map->floor_codes);
        $this->assertEquals([['G', 0.0], ['L2', 3.5]], $map->floors()->get()->map(fn ($floor): array => [$floor->floor_code, $floor->elevation_m])->all());

        $points = $this->getJson(route('admin.maps.end-points', $map))->json();
        $this->assertSame('L2', $points['data'][0]['floor_code']);
        $this->assertEqualsWithDelta(3.5, $points['data'][0]['position']['z'], 1e-9, 'The point stands on the floor at its new height.');
        $this->assertSame(['L2'], array_column($points['paths'], 'floor_code'));
        $node = DB::table('map_nodes')->where('mall_map_id', $map->id)->where('node_code', 'P-'.$point['key'])->first();
        $this->assertSame('L2', $node->floor_code);
        $this->assertEqualsWithDelta(3.5, $node->z_m, 1e-9);
        $this->assertSame(0, DB::table('map_nodes')->where('mall_map_id', $map->id)->where('floor_code', 'F1')->count());

        $sign->refresh();
        $this->assertSame('L2', $sign->floor_code);
        $this->assertEqualsWithDelta(5.0, $sign->z_m, 1e-9, 'Signs hang on the model, which does not move.');
        $this->assertSame($revision + 1, $map->annotation_revision, 'An editor holding the old signs must reload them.');
    }

    public function test_codes_can_be_matched_to_the_smart_mall_app_one_floor_at_a_time(): void
    {
        $map = $this->twoStoreyDraft();

        $this->patchJson(route('admin.maps.floors.update', [$map, 'F1']), ['floor_code' => 'G', 'name' => 'Ground floor', 'elevation_m' => 3.4])
            ->assertUnprocessable()->assertJsonValidationErrors(['floor' => 'This map already has a floor G.']);

        $this->patchJson(route('admin.maps.floors.update', [$map, 'G']), ['floor_code' => 'B1', 'name' => 'Basement', 'elevation_m' => 0])->assertOk();
        $this->patchJson(route('admin.maps.floors.update', [$map, 'F1']), ['floor_code' => 'G', 'name' => 'Ground floor', 'elevation_m' => 3.4])->assertOk();

        $this->assertSame(['B1', 'G'], $map->refresh()->floor_codes);
    }

    public function test_the_package_graph_lifts_and_qr_codes_of_an_authored_floor_follow_it(): void
    {
        $map = $this->pilotMap(publish: false);
        $this->actingAs($this->admin);

        $this->patchJson(route('admin.maps.floors.update', [$map, '1']), ['floor_code' => 'F1', 'name' => 'First floor', 'elevation_m' => 5.25])->assertOk();

        $package = $map->refresh()->package();
        $this->assertSame(['G', 'F1'], array_column($package['floors'], 'floor_code'));
        $upper = array_values(array_filter($package['nodes'], fn (array $node): bool => $node['node_code'] === '1-C01'))[0];
        $this->assertSame('F1', $upper['floor_code']);
        $this->assertEqualsWithDelta(5.25, $upper['z_m'], 1e-9);
        $this->assertSame('1-C01', $upper['node_code'], 'Node codes stay, so names, settings and links stay.');
        $checkpoint = array_values(array_filter($package['checkpoints'], fn (array $c): bool => $c['checkpoint_code'] === '1-C01'))[0];
        $this->assertSame('F1', $checkpoint['floor_code']);
        $this->assertEqualsWithDelta(6.65, $checkpoint['qr']['z_m'], 1e-9, 'The QR code moves up with the floor.');
        $this->assertSame(['G', 'F1'], array_column($package['connectors'][0]['stops'], 'floor_code'));
        $this->assertSame(0, DB::table('map_nodes')->where('mall_map_id', $map->id)->where('floor_code', '1')->count());
        $this->assertSame(0, DB::table('map_connector_stops')->where('mall_map_id', $map->id)->where('floor_code', '1')->count());
        $this->assertGreaterThan(0, DB::table('map_connector_stops')->where('mall_map_id', $map->id)->where('floor_code', 'F1')->count());
    }

    public function test_a_published_map_floor_can_be_renamed_but_not_recoded_or_moved(): void
    {
        $map = $this->pilotMap(publish: true);
        $this->actingAs($this->admin);
        $before = Storage::disk('local')->get($map->storage_dir.'/map_package.json');

        foreach ([['floor_code' => 'F1', 'name' => 'Level 1', 'elevation_m' => 5], ['floor_code' => '1', 'name' => 'Level 1', 'elevation_m' => 5.5]] as $change) {
            $this->patchJson(route('admin.maps.floors.update', [$map, '1']), $change)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['floor' => 'The code and height of a published map’s floor cannot change: apps, routes and printed QR signs use them. Change the name only, or unpublish the map first.']);
        }
        $this->assertSame($before, Storage::disk('local')->get($map->storage_dir.'/map_package.json'));

        $this->patchJson(route('admin.maps.floors.update', [$map, '1']), ['floor_code' => '1', 'name' => 'Level 1', 'elevation_m' => 5])
            ->assertOk()->assertJsonPath('message', 'Saved floor 1 · Level 1 (5 m).');
        $this->assertSame('Level 1', $map->refresh()->package()['floors'][1]['name']);
        $this->assertSame(['G', '1'], $map->floor_codes);
    }

    public function test_bad_values_are_refused_and_change_nothing(): void
    {
        $map = $this->twoStoreyDraft();
        $before = Storage::disk('local')->get($map->storage_dir.'/map_package.json');
        $url = route('admin.maps.floors.update', [$map, 'F1']);

        $this->patchJson($url, ['floor_code' => 'f 1', 'name' => 'First', 'elevation_m' => 3])
            ->assertJsonValidationErrors(['floor' => 'A floor code is 1 to 20 letters, digits or hyphens, starting with a letter or digit, such as B1, G or F1.']);
        $this->patchJson($url, ['floor_code' => 'g', 'name' => 'First', 'elevation_m' => 3])->assertJsonValidationErrors(['floor' => 'This map already has a floor G.']);
        $this->patchJson($url, ['floor_code' => 'F1', 'name' => '', 'elevation_m' => 3])->assertJsonValidationErrors(['name' => 'Give the floor a name.']);
        $this->patchJson($url, ['floor_code' => 'F1', 'name' => 'First', 'elevation_m' => 'high'])->assertJsonValidationErrors(['elevation_m' => 'The floor height is a number of metres.']);
        $this->patchJson($url, ['floor_code' => 'F1', 'name' => 'First', 'elevation_m' => 5000])->assertJsonValidationErrors(['elevation_m']);
        $this->patchJson($url, ['floor_code' => str_repeat('A', 21), 'name' => 'First', 'elevation_m' => 3])->assertJsonValidationErrors(['floor_code']);

        $this->assertSame($before, Storage::disk('local')->get($map->storage_dir.'/map_package.json'));
        $this->assertSame(['G', 'F1'], $map->refresh()->floor_codes);
    }

    public function test_when_rebuilding_the_graph_fails_the_floor_and_its_points_are_unchanged(): void
    {
        $map = $this->twoStoreyDraft();
        $this->postJson(route('admin.maps.end-points.store', $map), ['kind' => 'node', 'name' => 'Upper corridor', 'floor_code' => 'F1', 'x' => 12, 'y' => -1.5])->assertCreated();
        $before = Storage::disk('local')->get($map->storage_dir.'/map_package.json');
        $this->mock(MapEditService::class)->shouldReceive('applyAll')->andThrow(new RuntimeException('disk full'));

        try {
            $this->withoutExceptionHandling()->patchJson(route('admin.maps.floors.update', [$map, 'F1']), ['floor_code' => 'L2', 'name' => 'Upper', 'elevation_m' => 3.9]);
            $this->fail('The failure should reach the caller.');
        } catch (RuntimeException $error) {
            $this->assertSame('disk full', $error->getMessage());
        }

        $this->assertSame($before, Storage::disk('local')->get($map->storage_dir.'/map_package.json'));
        $this->assertSame(['G', 'F1'], $map->refresh()->floor_codes);
        $this->assertSame(['F1'], DB::table('map_end_points')->where('mall_map_id', $map->id)->pluck('floor_code')->all());
        $this->assertEqualsWithDelta(3.4, DB::table('map_end_points')->where('mall_map_id', $map->id)->value('z_m'), 0.03);
    }

    public function test_an_unknown_floor_is_not_found_and_guests_cannot_change_floors(): void
    {
        $map = $this->twoStoreyDraft();

        $this->patchJson(route('admin.maps.floors.update', [$map, 'F9']), ['floor_code' => 'F9', 'name' => 'Nine', 'elevation_m' => 30])->assertNotFound();

        auth()->logout();
        $this->patch(route('admin.maps.floors.update', [$map, 'F1']), ['floor_code' => 'L2', 'name' => 'Upper', 'elevation_m' => 3])->assertRedirect(route('login'));
        $this->assertSame(['G', 'F1'], $map->refresh()->floor_codes);
    }

    /**
     * A scan with two storeys (0 m and 3.4 m) imported on the Maps page; signed in as an administrator.
     */
    private function twoStoreyDraft(): MallMap
    {
        $scan = (new GlbBuilder)
            ->floor(0, -3, 30, 0, 0)->room(0, -3, 30, 0, 0, 3.2)->ceiling(0, -3, 30, 0, 3.2)
            ->floor(0, -3, 30, 0, 3.4)->room(0, -3, 30, 0, 3.4, 6.4);
        $this->actingAs($this->admin)->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('Corridors.glb', $scan->bytes()), 'name' => 'Corridors'])
            ->assertSessionHas('status', 'Imported “Corridors” as a draft with 2 floors: G and F1. Open it in the 3D editor to draw its walkways.');

        return MallMap::query()->sole();
    }
}

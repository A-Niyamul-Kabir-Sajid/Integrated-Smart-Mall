<?php

namespace Tests\Feature;

use App\Models\MallMap;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\Glb\GlbFile;
use App\Services\Glb\GlbFloorSplitter;
use App\Services\Glb\Matrix;
use App\Services\Glb\StoreyDetector;
use App\Services\MapPublisher;
use App\Services\PackageImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Fixtures\GlbBuilder;
use Tests\TestCase;

/**
 * A raw .glb chosen with "Import a map" on the Maps page becomes a draft with
 * one floor per storey found in the scan: the 3D editor loads one model per
 * floor, so choosing G or F1 shows that storey and "All floors" shows both,
 * and a point placed on F1 stays on F1. Scans with one storey, or with too
 * little evidence, are one floor G as before, with a message that says which.
 */
class GlbStoreyImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
    }

    public function test_a_two_storey_scan_becomes_floors_g_and_f1_that_show_their_own_storey(): void
    {
        $scan = $this->corridors();

        $this->import('Lsh45 copy.glb', $scan->bytes(), 'Lsh45 copy')
            ->assertSessionHas('status', 'Imported “Lsh45 copy” as a draft with 2 floors: G and F1. Open it in the 3D editor to draw its walkways.');

        $map = MallMap::query()->sole();
        $this->assertSame('draft', $map->status);
        $this->assertSame(['G', 'F1'], $map->floor_codes);
        $this->assertSame(0, $map->nodes()->count(), 'No walkways, QR codes or lifts are made up.');
        $this->assertSame(0, $map->edges()->count());

        // What the 3D editor loads: the package, then each floor's model through its link.
        $package = $this->actingAs($this->admin)->getJson(route('admin.maps.package', $map))->assertOk();
        $this->assertSame(['G', 'F1'], $package->json('floors.*.floor_code'));
        $this->assertSame(['Ground floor', 'First floor'], $package->json('floors.*.name'));
        $this->assertEqualsWithDelta([0.0, 3.4], $package->json('floors.*.elevation_m'), 0.03);
        $this->assertSame('multiple', $package->json('floor_detection.outcome'));
        $this->assertSame([], $package->json('connectors'));
        $ground = $this->model($package->json('floors.0.model.url'));
        $first = $this->model($package->json('floors.1.model.url'));

        $groundHeights = $this->centroidHeights($ground);
        $firstHeights = $this->centroidHeights($first);
        $this->assertNotSame($ground->jsonText.$ground->bin, $first->jsonText.$first->bin, 'G and F1 show different models.');
        $this->assertLessThan(2.9, max($groundHeights), 'G shows only the lower storey.');
        $this->assertGreaterThanOrEqual(2.9, min($firstHeights), 'F1 shows only the upper storey.');
        $this->assertSame($scan->triangleCount(), count($groundHeights) + count($firstHeights), 'All floors together show the whole scan.');
        $this->assertSame($package->json('floors.0.model.triangles'), count($groundHeights));
        $this->assertCount(1, $first->json['images'], 'The texture is kept.');

        // Both floors also receive aligned 2D plan PNGs from the same GLB, readable without nodes.
        $this->assertSame('floors/G_plan.png', $package->json('floors.0.plan.file'));
        $this->assertSame('floors/F1_plan.png', $package->json('floors.1.plan.file'));
        $this->get($package->json('floors.0.plan.url'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($package->json('floors.1.plan.url'))->assertOk()->assertHeader('Content-Type', 'image/png');

        // A point placed on F1 in the editor stands on F1, at its height, and stays there.
        $point = $this->postJson(route('admin.maps.end-points.store', $map), ['kind' => 'node', 'name' => 'Upper corridor', 'floor_code' => 'F1', 'x' => 12, 'y' => -1.5])
            ->assertCreated()->json('data');
        $this->assertSame('F1', $point['floor_code']);
        $this->assertEqualsWithDelta(3.4, $point['position']['z'], 0.03);

        $reopened = $this->getJson(route('admin.maps.end-points', $map))->assertOk()->json('data');
        $this->assertSame([['F1', 'Upper corridor']], array_map(fn (array $p): array => [$p['floor_code'], $p['name']], $reopened));
        $this->assertEqualsWithDelta(3.4, $reopened[0]['position']['z'], 0.03);
        $this->assertSame(['G', 'F1'], $this->getJson(route('admin.maps.package', $map))->json('floors.*.floor_code'), 'Reopening the draft keeps its floors.');
    }

    public function test_a_one_storey_scan_keeps_its_file_as_floor_g_at_the_height_of_its_floor(): void
    {
        $bytes = (new GlbBuilder)->floor(0, 0, 12, 8, 0.4)->room(0, 0, 12, 8, 0.4, 3.2)->ceiling(0, 0, 12, 8, 3.2)->bytes();

        $this->import('Hall.glb', $bytes, 'Hall')
            ->assertSessionHas('status', 'Imported “Hall” as a draft with one floor: G. Open it in the 3D editor to draw its walkways.');

        $map = MallMap::query()->sole();
        $this->assertSame(['G'], $map->floor_codes);
        $this->assertSame($bytes, Storage::disk('local')->get($map->storage_dir.'/floors/G_model.glb'));
        $package = $this->getJson(route('admin.maps.package', $map));
        $this->assertEqualsWithDelta(0.4, $package->json('floors.0.elevation_m'), 0.03);
        $this->assertSame('single', $package->json('floor_detection.outcome'));
        $this->assertSame('floors/G_plan.png', $package->json('floors.0.plan.file'));
        $this->get($package->json('floors.0.plan.url'))->assertOk()->assertHeader('Content-Type', 'image/png');

        // Publishing with 0 nodes still serves usable 2D plan and 3D model URLs to visitors.
        app(MapPublisher::class)->assignMall($map, 'single-mall');
        app(MapPublisher::class)->publish($map);
        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall', ['maps:read'], null, ['http://127.0.0.1:8000']);
        $embedUrl = $this->withToken($plain)->postJson('/api/v1/embed-links', ['mall_ref' => 'single-mall'])->assertCreated()->json('data.url');
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $this->get($embedUrl)->assertOk()->getContent(), $match);
        $embedToken = json_decode(html_entity_decode($match[1]), true)['token'];
        $embedData = $this->withHeader('X-Embed-Token', $embedToken)->getJson(route('embed.data', $map))->assertOk();
        $this->assertNotEmpty($embedData->json('data.floors.0.plan.url'));
        $this->assertNotEmpty($embedData->json('data.floors.0.model_url'));
    }

    public function test_a_sparse_scan_is_one_floor_g_at_0_m_and_the_message_says_detection_was_inconclusive(): void
    {
        $bytes = (new GlbBuilder)->floor(0, 0, 1, 1, 0.3)->wall(0, 0, 1, 0, 0.3, 2)->bytes();

        $this->import('Corner.glb', $bytes, 'Corner')->assertSessionHas('status',
            'Imported “Corner” as a draft with one floor, G. Automatic floor detection was inconclusive: too little level floor was found (1.0 m²). Open it in the 3D editor to draw its walkways.');

        $map = MallMap::query()->sole();
        $this->assertSame(['G'], $map->floor_codes);
        $this->assertSame($bytes, Storage::disk('local')->get($map->storage_dir.'/floors/G_model.glb'));
        $package = $this->getJson(route('admin.maps.package', $map));
        $package->assertJsonPath('floors.0.elevation_m', 0)->assertJsonPath('floor_detection.outcome', 'inconclusive');
    }

    public function test_an_unexpected_analysis_error_still_imports_the_scan_as_one_floor(): void
    {
        $this->mock(StoreyDetector::class)->shouldReceive('detect')->andThrow(new RuntimeException('boom'));

        $this->import('Atrium.glb', $this->corridors()->bytes(), 'Atrium')->assertSessionHas('status',
            'Imported “Atrium” as a draft with one floor, G. Automatic floor detection was inconclusive: the geometry could not be analysed. Open it in the 3D editor to draw its walkways.');
        $this->assertSame(['G'], MallMap::query()->sole()->floor_codes);
    }

    public function test_when_the_storey_models_cannot_be_written_nothing_is_imported_or_left_behind(): void
    {
        $this->mock(GlbFloorSplitter::class)->shouldReceive('split')->andReturnUsing(function ($glb, $detection, array $paths): array {
            file_put_contents($paths[0], 'half a file');

            throw new RuntimeException('disk full');
        });
        $before = glob(storage_path('app/glb-import-*')) ?: [];

        $this->import('Atrium.glb', $this->corridors()->bytes(), 'Atrium')
            ->assertSessionHasErrors(['model' => 'The scan has 2 floors, but their models could not be written. Nothing was imported; try again, or tell the developers.']);

        $this->assertSame(0, MallMap::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame($before, glob(storage_path('app/glb-import-*')) ?: [], 'The working folder is removed.');
    }

    public function test_a_file_that_is_not_a_glb_is_still_refused(): void
    {
        $this->import('Atrium.glb', 'glTF'.pack('V', 1).'old version', 'Atrium')
            ->assertSessionHasErrors(['model' => 'This is not a binary glTF 2 file (.glb).']);
        $this->assertSame(0, MallMap::query()->count());
    }

    public function test_an_authored_package_keeps_the_floors_it_declares(): void
    {
        $folder = storage_path('framework/testing/authored-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($folder.'/floors');
        $lower = (new GlbBuilder)->floor(0, 0, 12, 8, 0)->room(0, 0, 12, 8, 0, 3)->bytes();
        $upper = $this->corridors()->bytes();
        File::put($folder.'/floors/G_model.glb', $lower);
        File::put($folder.'/floors/F1_model.glb', $upper);
        File::put($folder.'/map_package.json', (string) json_encode([
            'format' => 'ism-map-package', 'format_version' => 1, 'generated_at' => '2026-12-01T10:00:00+00:00',
            'floors' => [
                ['floor_code' => 'G', 'name' => 'Ground Floor', 'elevation_m' => 0.0, 'model' => ['file' => 'floors/G_model.glb']],
                ['floor_code' => 'F1', 'name' => 'First Floor', 'elevation_m' => 3.36, 'model' => ['file' => 'floors/F1_model.glb']],
            ],
            'nodes' => [], 'edges' => [], 'connectors' => [], 'checkpoints' => [], 'shop_entrances' => [], 'facility_anchors' => [],
            'stats' => ['floors' => 2],
        ]));

        try {
            $map = app(PackageImporter::class)->import($folder, 'Authored');
        } finally {
            File::deleteDirectory($folder);
        }

        $this->assertSame(['G', 'F1'], $map->floor_codes);
        $this->assertSame([0.0, 3.36], $map->floors()->pluck('elevation_m')->all());
        $this->assertSame($lower, Storage::disk('local')->get($map->storage_dir.'/floors/G_model.glb'));
        $this->assertSame($upper, Storage::disk('local')->get($map->storage_dir.'/floors/F1_model.glb'), 'A package is never cut up, even when its model has two storeys.');
        $this->assertArrayNotHasKey('floor_detection', $map->package());
    }

    /**
     * Two corridors, one above the other, like the reported scan: the lower
     * floor at 0 m, the upper at 3.4 m, a 0.2 m slab and a roof.
     */
    private function corridors(): GlbBuilder
    {
        return (new GlbBuilder)
            ->floor(0, 0, 30, 3, 0)->room(0, 0, 30, 3, 0, 3.2)->ceiling(0, 0, 30, 3, 3.2)
            ->floor(0, 0, 30, 3, 3.4)->room(0, 0, 30, 3, 3.4, 6.4)->ceiling(0, 0, 30, 3, 6.4);
    }

    private function import(string $fileName, string $bytes, string $name): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent($fileName, $bytes), 'name' => $name]);
    }

    /**
     * Download a floor's model through the signed link the editor uses.
     */
    private function model(string $url): GlbFile
    {
        $response = $this->get($url)->assertOk();

        return GlbFile::fromBytes($response->streamedContent());
    }

    /**
     * The world height of every triangle's centre.
     *
     * @return list<float>
     */
    private function centroidHeights(GlbFile $glb): array
    {
        $heights = [];
        foreach ($glb->meshInstances() as $instance) {
            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] as $primitive) {
                $p = Matrix::transformPoints($glb->values($primitive['attributes']['POSITION']), $instance['matrix']);
                $indices = $glb->triangleIndices($primitive);
                for ($t = 0; $t < count($indices); $t += 3) {
                    $heights[] = ($p[$indices[$t] * 3 + 1] + $p[$indices[$t + 1] * 3 + 1] + $p[$indices[$t + 2] * 3 + 1]) / 3;
                }
            }
        }

        return $heights;
    }
}

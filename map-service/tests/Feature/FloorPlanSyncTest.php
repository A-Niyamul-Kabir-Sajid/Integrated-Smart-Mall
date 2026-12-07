<?php

namespace Tests\Feature;

use App\Services\ApiKeyIssuer;
use App\Services\FloorEditor;
use App\Services\Glb\GlbFile;
use App\Services\Glb\GlbFloorSplitter;
use App\Services\Glb\StoreyDetector;
use App\Services\MapPublisher;
use App\Services\PackageImporter;
use App\Services\PackagePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\GlbBuilder;
use Tests\TestCase;

class FloorPlanSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_existing_multi_floor_glb_import_without_plans_auto_generates_2d_plans_on_embed_data(): void
    {
        $folder = $this->tempFolder();
        File::ensureDirectoryExists($folder.'/floors');

        $scanBytes = (new GlbBuilder)
            ->floor(0, 0, 24, 6, 0)->room(0, 0, 24, 6, 0, 3.0)->ceiling(0, 0, 24, 6, 3.0)
            ->floor(0, 0, 24, 6, 3.4)->room(0, 0, 24, 6, 3.4, 6.4)->ceiling(0, 0, 24, 6, 6.4)
            ->bytes();
        $fullGlbPath = $folder.'/source.glb';
        File::put($fullGlbPath, $scanBytes);

        $glb = GlbFile::open($fullGlbPath);
        $detection = app(StoreyDetector::class)->detect($glb);
        $this->assertTrue($detection->isMultiple());

        app(GlbFloorSplitter::class)->split($glb, $detection, [
            $folder.'/floors/G_model.glb',
            $folder.'/floors/F1_model.glb',
        ]);

        // Write an older v1.1.0 GLB import package that has floor GLBs but NO 2D plan PNGs.
        File::put($folder.'/map_package.json', (string) json_encode([
            'format' => 'ism-map-package',
            'format_version' => 1,
            'generated_at' => '2026-12-01T10:00:00+00:00',
            'generator' => ['tool' => 'map-service GLB import', 'version' => '1.1.0'],
            'floors' => [
                ['floor_code' => 'G', 'name' => 'Ground floor', 'elevation_m' => $detection->elevations[0], 'model' => ['file' => 'floors/G_model.glb']],
                ['floor_code' => 'F1', 'name' => 'First floor', 'elevation_m' => $detection->elevations[1], 'model' => ['file' => 'floors/F1_model.glb']],
            ],
            'floor_detection' => $detection->toArray(),
            'nodes' => [], 'edges' => [], 'connectors' => [], 'checkpoints' => [], 'shop_entrances' => [], 'facility_anchors' => [],
            'stats' => ['floors' => 2],
        ]));

        $map = app(PackageImporter::class)->import($folder, 'Legacy Multi Storey');
        app(MapPublisher::class)->assignMall($map, 'niagara-city-mall');
        app(MapPublisher::class)->publish($map);

        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall', ['maps:read'], null, ['http://127.0.0.1:8000']);
        $embedUrl = $this->withToken($plain)->postJson('/api/v1/embed-links', ['mall_ref' => 'niagara-city-mall'])->assertCreated()->json('data.url');
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $this->get($embedUrl)->assertOk()->getContent(), $match);
        $token = json_decode(html_entity_decode($match[1]), true)['token'];

        $data = $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $map))->assertOk();
        $gPlanUrl = $data->json('data.floors.0.plan.url');
        $f1PlanUrl = $data->json('data.floors.1.plan.url');

        $this->assertNotEmpty($gPlanUrl);
        $this->assertNotEmpty($f1PlanUrl);
        $this->assertStringContainsString('v=', $gPlanUrl);

        $gBytes = $this->get($gPlanUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent();
        $f1Bytes = $this->get($f1PlanUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent();
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($gBytes, 0, 8));
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($f1Bytes, 0, 8));

        $persisted = $map->fresh()->package();
        $this->assertSame('glb', $persisted['floors'][0]['plan']['source'] ?? null);
        $this->assertNotEmpty($persisted['floors'][0]['plan']['model_fingerprint'] ?? null);
        $this->assertSame('floors/G_plan.png', $persisted['floors'][0]['plan']['file']);
        $this->assertSame('floors/F1_plan.png', $persisted['floors'][1]['plan']['file']);
        $this->assertArrayHasKey('plan_transform', $persisted);
    }

    public function test_replacing_a_3d_glb_model_or_changing_floor_code_regenerates_its_2d_plan(): void
    {
        $folder = $this->tempFolder();
        File::ensureDirectoryExists($folder.'/floors');
        File::put($folder.'/floors/G_model.glb', (new GlbBuilder)->floor(0, 0, 12, 8, 0.2)->room(0, 0, 12, 8, 0.2, 3.0)->bytes());
        File::put($folder.'/map_package.json', (string) json_encode([
            'format' => 'ism-map-package',
            'format_version' => 1,
            'generated_at' => '2026-12-01T10:00:00+00:00',
            'floors' => [
                ['floor_code' => 'G', 'name' => 'Ground floor', 'elevation_m' => 0.2, 'model' => ['file' => 'floors/G_model.glb']],
            ],
            'nodes' => [], 'edges' => [], 'connectors' => [], 'checkpoints' => [], 'shop_entrances' => [], 'facility_anchors' => [],
            'stats' => ['floors' => 1],
        ]));

        $map = app(PackageImporter::class)->import($folder, 'Draft Single');
        app(MapPublisher::class)->assignMall($map, 'niagara-city-mall');

        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall', ['maps:read'], null, ['http://127.0.0.1:8000']);

        // First generation as draft via PackagePresenter
        $first = app(PackagePresenter::class)->package($map);
        $fp1 = $first['floors'][0]['plan']['model_fingerprint'] ?? null;
        $this->assertNotEmpty($fp1);
        $widthBefore = $first['floors'][0]['plan']['width_px'];
        $this->assertSame(280, $widthBefore);

        // Replace the 3D GLB with a wider building (22 m wide)
        $disk = Storage::disk('local');
        $largerGlb = (new GlbBuilder)->floor(0, 0, 22, 8, 0.2)->room(0, 0, 22, 8, 0.2, 3.0)->bytes();
        $disk->put($map->storage_dir.'/floors/G_model.glb', $largerGlb);

        $second = app(PackagePresenter::class)->package($map->fresh());
        $fp2 = $second['floors'][0]['plan']['model_fingerprint'] ?? null;
        $this->assertNotSame($fp1, $fp2);
        $this->assertGreaterThan($widthBefore, $second['floors'][0]['plan']['width_px']);

        // Renaming floor code G -> GF moves the generated plan to floors/GF_plan.png and cleans old G_plan.png
        $updatedFloor = app(FloorEditor::class)->update($map->fresh(), 'G', [
            'floor_code' => 'GF',
            'name' => 'Ground Atrium',
            'elevation_m' => 0.25,
        ]);

        $this->assertSame('floors/GF_plan.png', $updatedFloor['plan']['file']);
        $this->assertTrue($disk->exists($map->storage_dir.'/floors/GF_plan.png'));
        $this->assertFalse($disk->exists($map->storage_dir.'/floors/G_plan.png'));
    }

    public function test_authored_blender_floor_plans_are_never_overwritten_even_with_glb_models(): void
    {
        $folder = $this->tempFolder();
        File::ensureDirectoryExists($folder.'/floors');
        $authoredBytes = "\x89PNG\r\n\x1a\nauthored-custom-plan-bytes";
        File::put($folder.'/floors/G_model.glb', (new GlbBuilder)->floor(0, 0, 12, 8, 0.0)->room(0, 0, 12, 8, 0.0, 3.0)->bytes());
        File::put($folder.'/floors/G_plan.png', $authoredBytes);
        File::put($folder.'/map_package.json', (string) json_encode([
            'format' => 'ism-map-package',
            'format_version' => 1,
            'generated_at' => '2026-12-01T10:00:00+00:00',
            'floors' => [
                [
                    'floor_code' => 'G',
                    'name' => 'Ground Floor',
                    'elevation_m' => 0.0,
                    'plan' => ['file' => 'floors/G_plan.png', 'width_px' => 500, 'height_px' => 400, 'metres_per_pixel' => 0.05, 'world_origin_x_m' => -5, 'world_origin_y_m' => 5],
                    'model' => ['file' => 'floors/G_model.glb'],
                ],
            ],
            'nodes' => [], 'edges' => [], 'connectors' => [], 'checkpoints' => [], 'shop_entrances' => [], 'facility_anchors' => [],
            'stats' => ['floors' => 1],
        ]));

        $map = app(PackageImporter::class)->import($folder, 'Authored Package');
        $presented = app(PackagePresenter::class)->package($map);

        $this->assertSame($authoredBytes, Storage::disk('local')->get($map->storage_dir.'/floors/G_plan.png'));
        $this->assertSame(500, $presented['floors'][0]['plan']['width_px']);
        $this->assertArrayNotHasKey('model_fingerprint', $presented['floors'][0]['plan']);
    }

    public function test_unreadable_dummy_glb_models_do_not_break_package_presentation(): void
    {
        $folder = $this->packageFolder();
        $map = app(PackageImporter::class)->import($folder, 'Fixture Map');
        // Remove plan so FloorPlanSync attempts to read the placeholder non-binary GLB.
        $package = $map->package();
        unset($package['floors'][0]['plan']);
        Storage::disk('local')->put($map->storage_dir.'/map_package.json', (string) json_encode($package));

        $presented = app(PackagePresenter::class)->package($map);
        $this->assertSame('Fixture Map', $presented['map']['name']);
        $this->assertArrayNotHasKey('plan', $presented['floors'][0]);
    }

    private function tempFolder(): string
    {
        $folder = storage_path('framework/testing/sync-'.Str::random(8));
        File::ensureDirectoryExists($folder);

        return $folder;
    }
}

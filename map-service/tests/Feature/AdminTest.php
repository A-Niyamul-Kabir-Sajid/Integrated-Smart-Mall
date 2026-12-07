<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\User;
use App\Services\MapEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['email' => 'admin@map.test']);
    }

    public function test_guests_are_sent_to_sign_in_and_json_gets_401(): void
    {
        $map = MallMap::factory()->create();

        $this->get('/admin/maps')->assertRedirect('/login');
        $this->get('/admin/api-keys')->assertRedirect('/login');
        $this->getJson("/admin/maps/{$map->id}/package")->assertUnauthorized();
        $this->putJson("/admin/maps/{$map->id}/annotations", ['annotations' => []])->assertUnauthorized();
    }

    public function test_admin_can_preview_a_private_raw_scan_by_its_address(): void
    {
        Storage::disk('local')->put('scans/Stairs demo.glb', 'scan bytes');
        Storage::disk('local')->put('scans/notes.txt', 'private notes');
        $preview = '/admin/scans/Stairs%20demo.glb';

        $this->get($preview)->assertRedirect('/login');
        $this->get($preview.'/model')->assertRedirect('/login');
        // The Maps page no longer lists raw scans (ISM-193): maps are imported from a .glb file instead.
        $this->actingAs($this->admin)->get('/admin/maps')->assertDontSee($preview)->assertDontSee('Raw scans');
        $this->get($preview)->assertOk()->assertSee($preview.'/model');
        $this->get($preview.'/model')->assertOk()->assertHeader('Content-Type', 'model/gltf-binary')->assertStreamedContent('scan bytes');
        $this->get('/admin/scans/Missing.glb')->assertNotFound();
        $this->get('/admin/scans/notes.txt/model')->assertNotFound();
    }

    public function test_sign_in_with_the_right_password_only(): void
    {
        $this->post('/login', ['email' => 'admin@map.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'admin@map.test', 'password' => 'password'])->assertRedirect('/admin/maps');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_the_maps_page_no_longer_imports_package_folders(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ism-root-'.uniqid();
        $this->packageFolder(root: $root);
        config(['mapservice.import_root' => $root]);

        $this->actingAs($this->admin)->get('/admin/maps')->assertOk()->assertDontSee('sample/package')->assertSee('name="model"', false);
        // Packages from Blender are imported with php artisan map:import; the page takes a .glb file only.
        $this->actingAs($this->admin)->post('/admin/maps/import', ['folder' => 'sample/package', 'name' => 'Sample floor', 'publish' => '1'])
            ->assertSessionHasErrors(['model' => 'Choose a .glb file.']);
        $this->assertDatabaseCount('mall_maps', 0);
    }

    public function test_the_viewer_loads_a_map_and_saves_all_annotations(): void
    {
        $map = MallMap::factory()->draft()->create();
        Annotation::factory()->for($map)->create(['code' => 'ann-0001', 'text' => 'Old sign']);
        Annotation::factory()->for($map)->create(['code' => 'ann-0002', 'text' => 'Removed sign']);

        $this->actingAs($this->admin)->get("/admin/maps/{$map->id}")->assertRedirect("/viewer/index.html?map={$map->id}");
        $this->actingAs($this->admin)->getJson("/admin/maps/{$map->id}/package")->assertOk()->assertJsonStructure(['file_urls' => ['floors/G_model.glb']]);
        $this->actingAs($this->admin)->getJson("/admin/maps/{$map->id}/annotations")->assertOk()->assertJsonCount(2, 'annotations');

        $this->actingAs($this->admin)->putJson("/admin/maps/{$map->id}/annotations", ['revision' => 0, 'annotations' => [
            $this->annotationPayload(['id' => 'ann-0001', 'text' => 'Cafe Aroma']),
            $this->annotationPayload(['id' => 'ann-0003', 'kind' => 'advertisement', 'width_m' => 0.8, 'mount' => 'floor', 'lift_m' => 0.1, 'text' => 'Winter Sale', 'image' => self::PNG_DATA_URL]),
        ]])
            ->assertOk()
            ->assertJsonPath('format', 'ism-map-annotations')
            ->assertJsonCount(2, 'annotations')
            ->assertJsonPath('annotations.0.text', 'Cafe Aroma')
            ->assertJsonPath('annotations.1.id', 'ann-0003');

        $this->assertSame(['ann-0001', 'ann-0003'], $map->annotations()->pluck('code')->all());
        $this->assertNotNull(Annotation::query()->where('code', 'ann-0003')->value('image_path'));
    }

    public function test_the_viewer_save_is_refused_when_invalid_and_changes_nothing(): void
    {
        $map = MallMap::factory()->create();
        Annotation::factory()->for($map)->create(['code' => 'ann-0001', 'text' => 'Keep me']);

        $this->actingAs($this->admin)->putJson("/admin/maps/{$map->id}/annotations", ['revision' => 0, 'annotations' => [$this->annotationPayload(['text' => ''])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['annotations.0.text']);
        $this->actingAs($this->admin)->putJson("/admin/maps/{$map->id}/annotations", ['revision' => 0, 'annotations' => [$this->annotationPayload(['floor_code' => 'X9'])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['annotations.0.floor_code']);

        $this->assertSame(['Keep me'], $map->annotations()->pluck('text')->all());
    }

    public function test_a_stale_editor_cannot_overwrite_a_saved_edit_or_an_api_change(): void
    {
        $map = $this->pilotMap();
        $url = route('admin.maps.annotations', $map);
        $editor = $this->actingAs($this->admin);
        $revision = $editor->getJson($url)->assertOk()->json('revision');
        $input = ['revision' => $revision, 'annotations' => [$this->annotationPayload(['text' => 'East lobby'])]];
        $latest = $editor->putJson($url, $input)->assertOk()->json('revision');
        $editor->putJson($url, ['revision' => $revision, 'annotations' => []])->assertConflict();
        $editor->putJson($url, ['annotations' => []])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame('East lobby', $map->annotations()->sole()->text);

        [, $key] = $this->apiKey(['maps:read', 'annotations:write']);
        $editor->withToken($key)->postJson("/api/v1/maps/{$map->id}/annotations", $this->annotationPayload(['text' => 'West lobby']))->assertCreated();
        $editor->putJson($url, ['revision' => $latest, 'annotations' => []])->assertConflict();
        $editor->getJson($url)->assertOk()->assertJsonCount(2, 'annotations');
    }

    public function test_publish_unpublish_and_delete(): void
    {
        $map = MallMap::factory()->draft()->create();

        $this->actingAs($this->admin)->patch("/admin/maps/{$map->id}/status", ['status' => 'published'])->assertSessionHas('status');
        $this->assertTrue($map->fresh()->isPublished());
        $this->actingAs($this->admin)->patch("/admin/maps/{$map->id}/status", ['status' => 'archived'])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->delete("/admin/maps/{$map->id}")->assertRedirect('/admin/maps');
        $this->assertDatabaseCount('mall_maps', 0);
        Storage::disk('local')->assertMissing($map->storage_dir.'/map_package.json');
    }

    public function test_the_maps_page_counts_what_each_map_has_now_and_warns_which_map_a_publish_replaces(): void
    {
        $live = $this->pilotMap('demo-mall');
        app(MapEditService::class)->createPoint($live, ['kind' => 'checkpoint', 'name' => 'Kiosk pillar', 'floor_code' => 'G', 'x' => 12.0, 'y' => 1.0, 'checkpoint_code' => 'G-C77', 'qr_yaw' => 90]);
        $draft = $this->pilotMap('demo-mall', publish: false);
        $draft->update(['name' => 'Pilot mall v2']);
        $loose = MallMap::factory()->draft()->create(['name' => 'Loose map', 'mall_ref' => null]);
        $edges = $this->actingAs($this->admin)->getJson(route('admin.maps.graph', $live))->json('edges');
        $walkways = count(array_filter($edges, fn (array $edge): bool => ! $edge['connector']));

        $page = $this->actingAs($this->admin)->get('/admin/maps')->assertOk();
        // QR codes are counted as they are now (2 from the package and 1 added), not as the package said.
        $page->assertSee('<b>3</b> QR codes', false)->assertSee("<b>{$walkways}</b> walkways", false)->assertSee('<b>1</b> points', false)
            ->assertSee('data-confirm="Publish Pilot mall v2 for mall demo-mall? Pilot mall goes back to draft."', false)
            ->assertSee('<option value="demo-mall">', false)->assertSee('No mall');

        $this->actingAs($this->admin)->patch("/admin/maps/{$draft->id}/status", ['status' => 'published'])
            ->assertSessionHas('status', '“Pilot mall v2” is now the published map of mall demo-mall. “Pilot mall” went back to draft.');
        $this->assertFalse($live->fresh()->isPublished());
        $this->actingAs($this->admin)->patch("/admin/maps/{$loose->id}/status", ['status' => 'published'])
            ->assertSessionHas('status', '“Loose map” is now visible through the API. It belongs to no mall, so the Smart Mall app cannot find it: open Edit to set its mall slug.');
        $this->actingAs($this->admin)->patch("/admin/maps/{$loose->id}/status", ['status' => 'draft'])
            ->assertSessionHas('status', '“Loose map” is hidden from the API.');
    }

    public function test_an_admin_creates_a_key_sees_it_once_and_revokes_it(): void
    {
        $map = MallMap::factory()->create();
        $response = $this->actingAs($this->admin)->post('/admin/api-keys', ['name' => 'Smart Mall app', 'maps' => [$map->id], 'abilities' => ['maps:read'], 'expires_in_days' => 30]);
        $plain = session('new_key');

        $response->assertRedirect('/admin/api-keys');
        $this->assertMatchesRegularExpression('/^ism_[A-Za-z0-9]{40}$/', $plain);
        $key = ApiKey::query()->sole();
        $this->assertTrue($key->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->withToken($plain)->getJson('/api/v1/maps')->assertOk();

        $this->actingAs($this->admin)->get('/admin/api-keys')->assertOk()->assertSee($plain);
        $this->actingAs($this->admin)->get('/admin/api-keys')->assertOk()->assertSee($key->prefix)->assertDontSee($plain);

        $this->actingAs($this->admin)->post("/admin/api-keys/{$key->id}/revoke")->assertSessionHas('status');
        $this->assertNotNull($key->fresh()->revoked_at);
        $this->withToken($plain)->getJson('/api/v1/maps')->assertUnauthorized();

        $this->actingAs($this->admin)->post('/admin/api-keys', ['name' => 'Bad', 'maps' => [$map->id], 'abilities' => ['admin:all']])->assertSessionHasErrors('abilities.0');
    }

    public function test_the_admin_command_creates_and_resets_an_administrator(): void
    {
        $this->assertSame(0, Artisan::call('map:admin', ['email' => 'second@map.test', '--password' => 'secret-pass']));
        $this->post('/login', ['email' => 'second@map.test', 'password' => 'secret-pass'])->assertRedirect('/admin/maps');

        $this->assertSame(1, Artisan::call('map:admin', ['email' => 'third@map.test', '--password' => 'short']));
        $this->assertSame(1, Artisan::call('map:admin', ['email' => 'not-an-email', '--password' => 'long-enough']));
    }
}

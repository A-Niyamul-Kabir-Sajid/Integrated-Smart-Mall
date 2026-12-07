<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\User;
use App\Services\AnnotationStore;
use App\Services\ApiKeyIssuer;
use App\Services\EmbedService;
use App\Services\MapEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Covers:
 * 1. Per-floor visitor map visibility (hidden_floors excluding 2D, 3D, routes, QR, and AR).
 * 2. Signed ISM Map Viewer launch links (/api/v1/viewer-links -> /viewer-launch/{map} -> /viewer/index.html?map={map})
 *    and strict scoped authorization for mall admins with proper API access.
 */
class HiddenFloorAndViewerLaunchTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    private ApiKey $readKey;

    private string $readPlain;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        [$this->readKey, $this->readPlain] = app(ApiKeyIssuer::class)->issue(
            'Niagara Viewer Key',
            ['maps:read'],
            null,
            ['http://127.0.0.1:8000'],
            [$this->map->id],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function embedConfig(TestResponse $page): array
    {
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $page->getContent(), $match);

        return json_decode(html_entity_decode($match[1] ?? '{}'), true);
    }

    public function test_hidden_floor_is_excluded_from_embed_2d_3d_places_routes_and_ar(): void
    {
        app(AnnotationStore::class)->create($this->map, [
            'kind' => 'advertisement',
            'floor_code' => 'G',
            'text' => 'Ground Floor Banner',
            'subtitle' => '',
            'background' => '#111111',
            'color' => '#ffffff',
            'width_m' => 1.2,
            'lift_m' => 1.2,
            'mount' => 'floor',
            'position' => ['x' => 2.0, 'y' => 1.0, 'z' => 0],
            'yaw_deg' => 0,
        ]);
        app(AnnotationStore::class)->create($this->map, [
            'kind' => 'advertisement',
            'floor_code' => '1',
            'text' => 'Hidden Floor Banner',
            'subtitle' => '',
            'background' => '#111111',
            'color' => '#ffffff',
            'width_m' => 1.2,
            'lift_m' => 1.2,
            'mount' => 'floor',
            'position' => ['x' => 4.0, 'y' => 2.0, 'z' => 5],
            'yaw_deg' => 0,
        ]);

        $link = $this->withToken($this->readPlain)
            ->postJson('/api/v1/embed-links', [
                'mall_ref' => 'demo-mall',
                'hidden_floors' => ['1'],
            ])
            ->assertCreated()
            ->json('data.url');

        $page = $this->get($link)->assertOk();
        $token = (string) ($this->embedConfig($page)['token'] ?? '');
        $this->assertNotSame('', $token);

        // 1. embed.data excludes hidden floor '1' (no 2D plan, no 3D model_url, no nodes/edges/places/QR on floor 1)
        $data = $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/data")
            ->assertOk()
            ->json('data');

        $floorCodes = array_column($data['floors'], 'floor_code');
        $this->assertSame(['G'], $floorCodes);
        $this->assertSame(['G'], array_column($data['places']['floors'], 'floor_code'));
        $this->assertEmpty(array_filter($data['nodes'], fn (array $node): bool => $node['floor'] === '1'));
        $this->assertEmpty(array_filter($data['edges'], fn (array $edge): bool => $edge[2] === '1'));
        $this->assertEmpty(array_filter($data['places']['units'], fn (array $unit): bool => $unit['floor_code'] === '1'));
        $this->assertEmpty(array_filter($data['qr_codes'], fn (array $qr): bool => $qr['floor_code'] === '1'));
        $this->assertEmpty(array_filter($data['annotations'], fn (array $ann): bool => $ann['floor_code'] === '1'));
        $this->assertContains('Ground Floor Banner', array_column($data['annotations'], 'text'));

        // 2. Routing to hidden floor '1' (unit:1-205) is refused with reason floor_hidden
        $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/route?from=node:G-C01&to=unit:1-205")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'floor_hidden');

        // 3. Routing on visible floor 'G' still works normally
        $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/route?from=node:G-C01&to=unit:G-101")
            ->assertOk()
            ->assertJsonPath('data.floors', ['G']);

        // 4. AR link targeting hidden floor '1' is refused with reason floor_hidden
        $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/ar-link?from=node:G-C01&to=unit:1-205")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'floor_hidden');

        // 5. AR link targeting visible floor 'G' succeeds and carries hidden floor restriction into AR session
        $arUrl = $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/ar-link?from=node:G-C01&to=unit:G-101")
            ->assertOk()
            ->json('data.url');

        $arPage = $this->get($arUrl)->assertOk();
        preg_match('#<script type="application/json" id="ar-config">(.*?)</script>#s', $arPage->getContent(), $arMatch);
        $arConfig = json_decode(html_entity_decode($arMatch[1] ?? '{}'), true);
        $arToken = (string) ($arConfig['token'] ?? '');
        $this->assertNotSame('', $arToken);

        $arData = $this->withHeader('X-Embed-Token', $arToken)
            ->getJson("/embed/maps/{$this->map->id}/data")
            ->assertOk()
            ->json('data');
        $this->assertSame(['G'], array_column($arData['floors'], 'floor_code'));

        // 6. Direct signed AR page targeting hidden floor '1' is unavailable (403)
        $directHiddenAr = app(EmbedService::class)->arLink($this->readKey, $this->map, [
            'to' => 'unit:1-205',
            'from' => 'node:G-C01',
            'hidden_floors' => ['1'],
        ]);
        $this->get($directHiddenAr['url'])
            ->assertForbidden()
            ->assertSee('AR view is unavailable for this floor.');
    }

    public function test_hiding_every_floor_is_refused_on_embed_link_and_unavailable_on_embed_page(): void
    {
        $this->withToken($this->readPlain)
            ->postJson('/api/v1/embed-links', [
                'mall_ref' => 'demo-mall',
                'hidden_floors' => ['G', '1'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'all_floors_hidden');

        $directAllHidden = app(EmbedService::class)->link($this->readKey, $this->map, [
            'hidden_floors' => ['G', '1'],
        ]);
        $this->get($directAllHidden['url'])
            ->assertNotFound()
            ->assertSee('No floors of this map are available to visitors right now.');
    }

    public function test_viewer_links_require_mall_bound_configure_access_and_respect_map_ownership(): void
    {
        $mallA = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        $mallB = '01b35d74-d160-72ee-bf8d-fb1ce81852b6';
        $issuer = app(ApiKeyIssuer::class);

        // No API key -> 401
        $this->postJson('/api/v1/viewer-links', ['mall_ref' => 'demo-mall'])->assertUnauthorized();

        // Key without mall_id -> 403 no_mall
        $this->withToken($this->readPlain)
            ->postJson('/api/v1/viewer-links', ['mall_ref' => 'demo-mall'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'no_mall');

        // Mall-bound read-only key -> 403 missing_ability
        [, $boundReadOnly] = $issuer->issue('Read Only Bound', ['maps:read'], null, ['http://127.0.0.1:8000'], [$this->map->id], $mallA);
        $this->withToken($boundReadOnly)
            ->postJson('/api/v1/viewer-links', ['mall_ref' => 'demo-mall'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability');

        // Map designated to Mall A -> Mall B's sync key is refused (403 not_editor)
        $this->map->forceFill(['shop_editor_mall_id' => $mallA])->save();
        [, $mallBKey] = $issuer->issue('Mall B Editor', ['maps:read', 'displays:sync'], null, ['http://127.0.0.1:8000'], [$this->map->id], $mallB);
        $this->withToken($mallBKey)
            ->postJson('/api/v1/viewer-links', ['mall_ref' => 'demo-mall'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_editor');

        // Key not granted this map -> 404 no_map
        $otherMap = $this->pilotMap('other-mall');
        [, $ungrantedKey] = $issuer->issue('Other Map Only', ['maps:read', 'displays:sync'], null, ['http://127.0.0.1:8000'], [$otherMap->id], $mallA);
        $this->withToken($ungrantedKey)
            ->postJson('/api/v1/viewer-links', ['map_id' => $this->map->id])
            ->assertNotFound()
            ->assertJsonPath('reason', 'no_map');
    }

    public function test_signed_viewer_launch_grants_strictly_scoped_access_to_ism_map_viewer_until_revoked(): void
    {
        $mallId = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        $this->map->forceFill(['shop_editor_mall_id' => $mallId])->save();
        $otherMap = $this->pilotMap('other-mall');

        $issuer = app(ApiKeyIssuer::class);
        [$editorKey, $editorPlain] = $issuer->issue(
            'Niagara Mall Admin Key',
            ['maps:read', 'shops:sync', 'displays:sync'],
            null,
            ['http://127.0.0.1:8000'],
            [$this->map->id],
            $mallId,
        );

        // Key inspection reports viewer configurability & configurable maps
        $this->withToken($editorPlain)
            ->getJson('/api/v1/key?mall_ref=demo-mall')
            ->assertOk()
            ->assertJsonPath('data.can_configure_viewer', true)
            ->assertJsonPath('data.configurable_maps.0.id', $this->map->id)
            ->assertJsonPath('data.mall_map.published_map.floor_codes', ['G', '1']);

        // Request signed viewer link with trusted return_url
        $returnUrl = "http://127.0.0.1:8000/admin/malls/{$mallId}/map-displays";
        $launch = $this->withToken($editorPlain)
            ->postJson('/api/v1/viewer-links', [
                'mall_ref' => 'demo-mall',
                'return_url' => $returnUrl,
            ])
            ->assertCreated()
            ->assertJsonPath('data.map_id', $this->map->id)
            ->json('data.url');

        // Launch link avoids public/viewer/ directory collision, sets scoped session, and routes to /viewer/index.html?map=<id>
        $this->assertStringContainsString("/viewer-launch/{$this->map->id}", $launch);
        $this->get($launch)
            ->assertRedirect("/viewer/index.html?map={$this->map->id}");

        // Viewer endpoints for THIS map now succeed without platform admin login,
        // returning standalone viewer_mode ('scoped', no back button) and exact per-ability permissions.
        $this->getJson("/admin/maps/{$this->map->id}/package")
            ->assertOk()
            ->assertJsonPath('map.id', $this->map->id)
            ->assertJsonPath('viewer_mode', 'scoped')
            ->assertJsonPath('viewer_permissions', [
                'annotations' => false,
                'displays' => true,
                'shops' => true,
                'facilities' => false,
                'graph' => false,
            ])
            ->assertJsonPath('viewer_return_url', $returnUrl);

        $this->getJson("/admin/maps/{$this->map->id}/annotations")->assertOk();
        $this->getJson("/admin/maps/{$this->map->id}/displays")->assertOk();
        $this->getJson("/admin/maps/{$this->map->id}/shops")->assertOk();

        // Granular write permissions are enforced server-side according to the API key's abilities:
        // this key has shops:sync + displays:sync, NOT graph:write or facilities:sync.
        $this->postJson("/admin/maps/{$this->map->id}/graph", ['action' => 'move_node', 'node_code' => 'G-C01', 'x' => 1, 'y' => 1])
            ->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability');
        $this->postJson("/admin/maps/{$this->map->id}/node-names", ['node_code' => 'G-C01', 'name' => 'Blocked'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability');
        $this->putJson("/admin/maps/{$this->map->id}/facilities/00000000-0000-0000-0000-000000000001/node", ['node_code' => 'G-C01'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability');
        $this->putJson("/admin/maps/{$this->map->id}/annotations", [
            'revision' => (int) ($this->map->fresh()->annotation_revision ?? 0),
            'annotations' => [],
        ])->assertOk();

        // Platform admin pages and OTHER maps stay strictly refused!
        $this->get('/admin/api-keys')->assertRedirect('/login');
        $this->get('/admin/maps')->assertRedirect('/login');
        $this->delete("/admin/maps/{$this->map->id}")->assertRedirect('/login');
        $this->getJson("/admin/maps/{$otherMap->id}/package")->assertUnauthorized();

        // Untrusted return_url origin is stripped (never reflected back)
        $untrustedLaunch = $this->withToken($editorPlain)
            ->postJson('/api/v1/viewer-links', [
                'mall_ref' => 'demo-mall',
                'return_url' => 'https://evil.example/phish',
            ])
            ->assertCreated()
            ->json('data.url');
        $this->get($untrustedLaunch)->assertRedirect("/viewer/index.html?map={$this->map->id}");
        $this->getJson("/admin/maps/{$this->map->id}/package")
            ->assertOk()
            ->assertJsonPath('viewer_mode', 'scoped')
            ->assertJsonMissingPath('viewer_return_url');

        // Revoking the API key immediately terminates the viewer session
        $issuer->revoke($editorKey);
        $this->getJson("/admin/maps/{$this->map->id}/package")->assertUnauthorized();
        $this->get($launch)->assertForbidden()->assertSee('This map viewer link is no longer valid.');

        // Opening a map from map-service /admin/maps as a signed-in admin restores full admin mode
        $this->actingAs(User::factory()->create())
            ->get(route('admin.maps.show', $this->map))
            ->assertRedirect("/viewer/index.html?map={$this->map->id}");
        $this->getJson("/admin/maps/{$this->map->id}/package")
            ->assertOk()
            ->assertJsonPath('viewer_mode', 'admin')
            ->assertJsonPath('viewer_permissions.graph', true);
    }

    public function test_key_endpoint_returns_floor_names_per_map_and_cross_map_route_prompts_not_implemented(): void
    {
        $buildingB = $this->pilotMap('building-b');
        app(MapEditService::class)->createPoint($buildingB, [
            'kind' => 'node',
            'name' => 'Building B Lobby',
            'floor_code' => 'G',
            'x' => 12.0,
            'y' => -0.5,
        ]);
        $pointB = MapEndPoint::query()->where('mall_map_id', $buildingB->id)->sole();

        [, $multiPlain] = app(ApiKeyIssuer::class)->issue(
            'Multi Building Key',
            ['maps:read'],
            null,
            ['http://127.0.0.1:8000'],
            [$this->map->id, $buildingB->id],
        );

        // GET /api/v1/key includes accessible_maps with actual floor names from map_floors
        $this->withToken($multiPlain)
            ->getJson('/api/v1/key?mall_ref=demo-mall')
            ->assertOk()
            ->assertJsonCount(2, 'data.accessible_maps')
            ->assertJsonPath('data.accessible_maps.0.floors.0.floor_code', 'G')
            ->assertJsonPath('data.accessible_maps.0.floors.0.name', 'Ground floor');

        // Routing from a node on Map 1 to a point that exists on Map 2 returns 422 different_maps
        $embedUrl = $this->withToken($multiPlain)
            ->postJson('/api/v1/embed-links', ['map_id' => $this->map->id])
            ->assertCreated()
            ->json('data.url');
        $page = $this->get($embedUrl)->assertOk();
        $token = (string) ($this->embedConfig($page)['token'] ?? '');

        $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/route?from=node:G-C01&to=point:{$pointB->key}")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'different_maps')
            ->assertJsonPath('message', 'Connect two map feature is not implemented yet.');
    }

    public function test_embed_shows_all_mall_items_including_unplaced_and_respects_hide_unlinked_items_toggle(): void
    {
        $mallId = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        $this->map->forceFill(['shop_editor_mall_id' => $mallId])->save();

        // Add a map-only facility ("Gazi Toilet"), an unlinked shop sign, and a map-only advertisement (NOT in Smart Mall)
        app(MapEditService::class)->createPoint($this->map, [
            'kind' => 'facility',
            'name' => 'Gazi Toilet',
            'facility_type' => 'toilet',
            'floor_code' => 'G',
            'x' => 11.0,
            'y' => 1.0,
        ]);

        $otherUnit = (string) $this->map->shopEntrances()->where('unit_code', '!=', 'G-101')->value('unit_code');
        $otherFloor = (string) $this->map->shopEntrances()->with('node')->where('unit_code', $otherUnit)->firstOrFail()->node->floor_code;

        app(AnnotationStore::class)->create($this->map, [
            'kind' => 'shop_sign',
            'floor_code' => $otherFloor,
            'unit_code' => $otherUnit,
            'text' => 'Unlinked Map Sign',
            'subtitle' => '',
            'background' => '#ffffff',
            'color' => '#111111',
            'width_m' => 1.5,
            'lift_m' => 2.2,
            'mount' => 'wall',
            'position' => ['x' => 10, 'y' => 1, 'z' => 0],
            'yaw_deg' => 0,
        ]);
        app(AnnotationStore::class)->create($this->map, [
            'kind' => 'advertisement',
            'floor_code' => 'G',
            'text' => 'Map Only Promo Ad',
            'subtitle' => 'Keep visible unless manually hidden',
            'background' => '#ffffff',
            'color' => '#111111',
            'width_m' => 1.2,
            'lift_m' => 1.2,
            'mount' => 'floor',
            'position' => ['x' => 10.5, 'y' => 1.2, 'z' => 0],
            'yaw_deg' => 0,
        ]);

        // Sync TWO mall shops (Apex Footwear placed, Cafe Brew NOT placed yet)
        // and TWO mall facilities (Mall Prayer Room placed, Mall ATM NOT placed yet).
        [, $mallPlain] = app(ApiKeyIssuer::class)->issue(
            'Niagara Full Key',
            ['maps:read', 'shops:sync', 'facilities:sync'],
            null,
            ['http://127.0.0.1:8000'],
            [$this->map->id],
            $mallId,
        );

        $this->withToken($mallPlain)
            ->putJson('/api/v1/shops/shop-apex', [
                'name' => 'Apex Footwear',
                'codes' => ['G-101'],
                'schedule' => ['type' => 'always'],
                'timezone' => 'Asia/Dhaka',
                'version' => 1,
            ])
            ->assertOk();
        $this->withToken($mallPlain)
            ->putJson('/api/v1/shops/shop-cafe', [
                'name' => 'Cafe Brew',
                'codes' => ['G-01'],
                'schedule' => ['type' => 'always'],
                'timezone' => 'Asia/Dhaka',
                'version' => 1,
            ])
            ->assertOk();

        $entranceNode = $this->map->shopEntrances()->with('node')->where('unit_code', 'G-101')->firstOrFail()->node->node_code;
        $junctionNode = $this->map->nodes()->where('floor_code', 'G')->where('node_type', 'junction')->firstOrFail()->node_code;

        $this->withToken($mallPlain)
            ->putJson("/api/v1/maps/{$this->map->id}/entrances/{$entranceNode}/shop", ['shop_id' => 'shop-apex'])
            ->assertOk();

        $this->withToken($mallPlain)
            ->putJson('/api/v1/facilities/fac-prayer', [
                'name' => 'Mall Prayer Room',
                'facility_type' => 'prayer_room',
                'floor_code' => 'G',
                'is_accessible' => true,
                'status' => 'open',
                'location_note' => null,
                'version' => 1,
            ])
            ->assertOk();
        $this->withToken($mallPlain)
            ->putJson('/api/v1/facilities/fac-atm', [
                'name' => 'Mall ATM',
                'facility_type' => 'atm',
                'floor_code' => 'G',
                'is_accessible' => true,
                'status' => 'open',
                'location_note' => null,
                'version' => 1,
            ])
            ->assertOk();

        $admin = User::factory()->create();
        $this->actingAs($admin)
            ->putJson("/admin/maps/{$this->map->id}/facilities/fac-prayer/node", ['node_code' => $junctionNode])
            ->assertOk();
        auth()->logout();

        $embedUrl = $this->withToken($mallPlain)
            ->postJson('/api/v1/embed-links', ['map_id' => $this->map->id])
            ->assertCreated()
            ->json('data.url');
        $page = $this->get($embedUrl)->assertOk();
        $token = (string) ($this->embedConfig($page)['token'] ?? '');

        // 1. Default (hide_unlinked_items = false): shows ALL mall items (placed + unplaced) AND map-only items
        $defaultData = $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/data")
            ->assertOk()
            ->json('data');

        $this->assertSame(['Apex Footwear'], array_column($defaultData['places']['shops'], 'name'));
        $this->assertSame(['Cafe Brew'], array_column($defaultData['places']['unplaced_shops'], 'name'));
        $this->assertContains('Gazi Toilet', array_column($defaultData['places']['facilities'], 'name'));
        $this->assertContains('Mall Prayer Room', array_column($defaultData['places']['facilities'], 'name'));
        $this->assertSame(['Mall ATM'], array_column($defaultData['places']['unplaced_facilities'], 'name'));
        $this->assertContains($otherUnit, array_column($defaultData['places']['units'], 'unit_code'));
        $this->assertArrayHasKey($otherUnit, $defaultData['signs']);
        $this->assertContains('Unlinked Map Sign', array_column($defaultData['annotations'], 'text'));
        $this->assertContains('Map Only Promo Ad', array_column($defaultData['annotations'], 'text'));

        // 2. Enable hide_unlinked_items in ISM Map Viewer
        $this->actingAs($admin)
            ->patchJson("/admin/maps/{$this->map->id}/visitor-visibility", ['hide_unlinked_items' => true])
            ->assertOk()
            ->assertJson(['hide_unlinked_items' => true]);
        $this->getJson("/admin/maps/{$this->map->id}/package")
            ->assertOk()
            ->assertJsonPath('hide_unlinked_items', true);
        auth()->logout();

        // Visitor embed now hides map-only facilities, unlinked shop entrances, and unlinked shop signs,
        // while keeping synced mall items (placed + unplaced)!
        $filteredData = $this->withHeader('X-Embed-Token', $token)
            ->getJson("/embed/maps/{$this->map->id}/data")
            ->assertOk()
            ->json('data');

        $this->assertSame(['Apex Footwear'], array_column($filteredData['places']['shops'], 'name'));
        $this->assertSame(['Cafe Brew'], array_column($filteredData['places']['unplaced_shops'], 'name'));
        $this->assertSame(['Mall Prayer Room'], array_column($filteredData['places']['facilities'], 'name'));
        $this->assertSame(['Mall ATM'], array_column($filteredData['places']['unplaced_facilities'], 'name'));
        $this->assertSame(['prayer_room'], array_column($filteredData['places']['facility_types'], 'type'));
        $this->assertSame(['G-101'], array_column($filteredData['places']['units'], 'unit_code'));
        $this->assertArrayNotHasKey($otherUnit, $filteredData['signs']);
        $this->assertNotContains('Unlinked Map Sign', array_column($filteredData['annotations'], 'text'));
        $this->assertContains('Map Only Promo Ad', array_column($filteredData['annotations'], 'text'));

        // Public annotations endpoint hides the unlinked shop_sign, but NEVER auto-hides the advertisement!
        $annotations = $this->withToken($mallPlain)
            ->getJson("/api/v1/maps/{$this->map->id}/annotations")
            ->assertOk()
            ->json('data');
        $texts = array_column($annotations, 'text');
        $this->assertNotContains('Unlinked Map Sign', $texts);
        $this->assertContains('Map Only Promo Ad', $texts);
    }
}

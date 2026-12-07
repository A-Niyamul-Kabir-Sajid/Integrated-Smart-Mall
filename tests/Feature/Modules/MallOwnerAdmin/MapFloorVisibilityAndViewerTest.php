<?php

namespace Tests\Feature\Modules\MallOwnerAdmin;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\MapsNavigation\Enums\MapServiceConnectionStatus;
use App\Modules\MapsNavigation\Models\MallMapHiddenFloor;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;
use App\Modules\SharedPlatform\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapFloorVisibilityAndViewerTest extends TestCase
{
    use RefreshDatabase;

    private Mall $mall;

    private User $mallAdmin;

    private Floor $ground;

    private Floor $fourth;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.map_service.url' => 'http://map-service.test:8100',
            'services.map_service.key' => '',
            'services.map_service.mall_keys' => [],
        ]);

        $this->mall = Mall::factory()->create([
            'name' => 'Niagara City Mall',
            'slug' => 'niagara-city-mall',
            'status' => 'active',
        ]);

        $this->ground = Floor::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'code' => 'G',
            'name' => 'Ground Floor',
            'sort_order' => 0,
            'status' => 'active',
        ]);

        $this->fourth = Floor::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'code' => '4F',
            'name' => '4th Floor',
            'sort_order' => 4,
            'status' => 'active',
        ]);

        $this->mallAdmin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($this->mallAdmin, $this->mall, RoleCode::MallAdmin);
    }

    private function connectMallKey(array $abilities = ['maps:read', 'shops:sync', 'displays:sync'], ?string $remoteMallId = null): void
    {
        MallMapServiceConnection::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'status' => MapServiceConnectionStatus::Connected,
            'api_key_encrypted' => 'ism_'.str_repeat('a', 40),
            'key_identifier' => 'ism_aaaaaaaa••••',
            'key_label' => 'Niagara Mall Admin Key',
            'verified_abilities' => $abilities,
            'remote_mall_id' => $remoteMallId ?? $this->mall->getKey(),
            'allowed_origins' => ['http://127.0.0.1:8000'],
            'last_check_status' => 'ready',
        ]);
    }

    public function test_unauthorized_users_cannot_change_floor_visibility_or_launch_viewer(): void
    {
        $customer = User::factory()->create();
        $otherMall = Mall::factory()->create();
        $otherAdmin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($otherAdmin, $otherMall, RoleCode::MallAdmin);

        $floorsUrl = route('mall-admin.map-displays.floors.update', $this->mall);
        $viewerUrl = route('mall-admin.map-displays.viewer', $this->mall);

        $this->put($floorsUrl, ['floor_codes' => ['G', '4F'], 'visible_floors' => ['G']])->assertRedirect('/login');
        $this->post($viewerUrl)->assertRedirect('/login');

        $this->actingAs($customer)->put($floorsUrl, ['floor_codes' => ['G', '4F'], 'visible_floors' => ['G']])->assertForbidden();
        $this->actingAs($customer)->post($viewerUrl)->assertForbidden();

        $this->actingAs($otherAdmin)->put($floorsUrl, ['floor_codes' => ['G', '4F'], 'visible_floors' => ['G']])->assertForbidden();
        $this->actingAs($otherAdmin)->post($viewerUrl)->assertForbidden();
    }

    public function test_mall_admin_can_hide_fourth_floor_and_visitor_map_and_qr_enforce_it(): void
    {
        $this->connectMallKey();

        $shop = Shop::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'name' => 'Skyline Cinema',
            'status' => 'active',
        ]);
        ShopUnit::factory()->create([
            'floor_id' => $this->fourth->getKey(),
            'shop_id' => $shop->getKey(),
            'unit_code' => '4F-401',
        ]);

        Http::fake([
            'http://map-service.test:8100/api/v1/malls/niagara-city-mall' => Http::response([
                'data' => [
                    'id' => '80a4f986-2fce-45b2-9833-37cad6bad133',
                    'floor_codes' => ['G', '4F'],
                    'places' => [
                        'floors' => [
                            ['floor_code' => 'G', 'name' => 'Ground Floor'],
                            ['floor_code' => '4F', 'name' => '4th Floor'],
                        ],
                    ],
                ],
            ]),
            'http://map-service.test:8100/api/v1/key*' => Http::response([
                'data' => [
                    'prefix' => 'ism_aaaaaaaa',
                    'can_configure_viewer' => true,
                    'configurable_maps' => [
                        ['id' => '80a4f986-2fce-45b2-9833-37cad6bad133', 'name' => 'Niagara Main', 'status' => 'published', 'floor_codes' => ['G', '4F'], 'is_shop_editor' => true],
                    ],
                ],
            ]),
            'http://map-service.test:8100/api/v1/embed-links' => Http::response([
                'data' => [
                    'url' => 'http://map-service.test:8100/embed/maps/80a4f986-2fce-45b2-9833-37cad6bad133?hf%5B0%5D=4F&signature=ok',
                    'expires_at' => now()->addMinutes(15)->toIso8601String(),
                    'map_id' => '80a4f986-2fce-45b2-9833-37cad6bad133',
                    'mall_ref' => 'niagara-city-mall',
                ],
            ], 201),
            'http://map-service.test:8100/api/v1/checkpoints/qr4f' => Http::response([
                'data' => [
                    'slug' => 'qr4f',
                    'checkpoint_code' => '4F-C01',
                    'label' => '4th Floor Lift',
                    'mall_ref' => 'niagara-city-mall',
                    'floor_code' => '4F',
                    'start' => 'checkpoint:qr4f',
                ],
            ]),
        ]);

        // Admin hides 4th floor (leaves only G checked); status notice floats fixed at top of viewport
        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->put(route('mall-admin.map-displays.floors.update', $this->mall), [
                'floor_codes' => ['G', '4F'],
                'visible_floors' => ['G'],
            ])
            ->assertOk()
            ->assertSee('data-floating-status', false)
            ->assertSee('position:fixed;top:16px', false)
            ->assertSee('Dismiss notification')
            ->assertSee('Hidden · 3D &amp; AR unavailable', false)
            ->assertSee('Visible to visitors (2D, 3D &amp; AR)', false);

        $this->assertDatabaseHas('mall_map_hidden_floors', [
            'mall_id' => $this->mall->getKey(),
            'floor_code' => '4F',
        ]);
        $this->assertDatabaseMissing('mall_map_hidden_floors', [
            'mall_id' => $this->mall->getKey(),
            'floor_code' => 'G',
        ]);

        $audit = AuditLog::query()->where('action', 'map_service.floor_visibility_updated')->latest('occurred_at')->first();
        $this->assertNotNull($audit);
        $this->assertSame(['4F'], $audit->metadata['hidden_floors'] ?? null);

        // Visitor map passes hidden_floors=['4F'] to map-service and disables 4F in the UI
        $this->get(route('maps.show', ['publicMall' => $this->mall->slug, 'to' => 'unit:4F-401']))
            ->assertOk()
            ->assertSee('data-floor="4F" aria-pressed="false" disabled data-floor-hidden="1"', false)
            ->assertSee('Unavailable (3D &amp; AR off)', false)
            ->assertSee('Floor unavailable (3D &amp; AR off)', false);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'http://map-service.test:8100/api/v1/embed-links'
                && ($request['hidden_floors'] ?? null) === ['4F'];
        });

        // Scanning a QR checkpoint on the hidden 4th floor shows unavailable notice instead of starting on 4F
        $this->get(route('maps.qr', ['publicMall' => $this->mall->slug, 'slug' => 'qr4f']))
            ->assertOk()
            ->assertSee('That floor is currently unavailable on the visitor map.');

        // Re-enabling 4th floor removes the hidden record
        $this->actingAs($this->mallAdmin)
            ->put(route('mall-admin.map-displays.floors.update', $this->mall), [
                'floor_codes' => ['G', '4F'],
                'visible_floors' => ['G', '4F'],
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $this->assertSame(0, MallMapHiddenFloor::query()->where('mall_id', $this->mall->getKey())->count());
    }

    public function test_visitor_map_handles_all_floors_hidden_cleanly(): void
    {
        $this->connectMallKey();
        MallMapHiddenFloor::query()->create(['mall_id' => $this->mall->getKey(), 'floor_code' => 'G']);
        MallMapHiddenFloor::query()->create(['mall_id' => $this->mall->getKey(), 'floor_code' => '4F']);

        Http::fake([
            'http://map-service.test:8100/api/v1/embed-links' => Http::response([
                'message' => 'No floors of this map are currently visible to visitors.',
                'reason' => 'all_floors_hidden',
            ], 422),
        ]);

        $this->get(route('maps.show', ['publicMall' => $this->mall->slug]))
            ->assertNotFound()
            ->assertSee('No floors are currently available on the visitor map.');
    }

    public function test_mall_admin_with_proper_api_access_can_route_to_ism_map_viewer(): void
    {
        $this->connectMallKey(['maps:read', 'shops:sync', 'displays:sync']);
        $mapId = '80a4f986-2fce-45b2-9833-37cad6bad133';
        $launchUrl = "http://map-service.test:8100/viewer-launch/{$mapId}?key=1&signature=signed123";

        Http::fake([
            'http://map-service.test:8100/api/v1/malls/niagara-city-mall' => Http::response(['data' => ['floor_codes' => ['G', '4F']]]),
            'http://map-service.test:8100/api/v1/key*' => Http::response([
                'data' => [
                    'prefix' => 'ism_aaaaaaaa',
                    'can_configure_viewer' => true,
                    'configurable_maps' => [
                        ['id' => $mapId, 'name' => 'Niagara Main', 'status' => 'published', 'floor_codes' => ['G', '4F'], 'is_shop_editor' => true],
                    ],
                ],
            ]),
            'http://map-service.test:8100/api/v1/viewer-links' => Http::response([
                'data' => [
                    'url' => $launchUrl,
                    'expires_at' => now()->addMinutes(10)->toIso8601String(),
                    'map_id' => $mapId,
                    'map_name' => 'Niagara Main',
                    'status' => 'published',
                ],
            ], 201),
        ]);

        // Map displays page shows the Configure map in 3D Viewer button opening cleanly in a new tab
        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('Configure map in 3D Viewer')
            ->assertSee('target="_blank"', false);

        // Posting launches and redirects to map-service's signed viewer launch URL
        $this->actingAs($this->mallAdmin)
            ->post(route('mall-admin.map-displays.viewer', $this->mall), [
                'map_id' => $mapId,
                'return_to' => 'map-displays',
            ])
            ->assertRedirect($launchUrl);

        Http::assertSent(function (HttpClientRequest $request) use ($mapId): bool {
            return $request->url() === 'http://map-service.test:8100/api/v1/viewer-links'
                && ($request['map_id'] ?? null) === $mapId
                && ($request['mall_ref'] ?? null) === 'niagara-city-mall'
                && $request->hasHeader('Authorization', 'Bearer ism_'.str_repeat('a', 40));
        });

        $audit = AuditLog::query()->where('action', 'map_service.viewer_opened')->latest('occurred_at')->first();
        $this->assertNotNull($audit);
        $this->assertSame($mapId, $audit->metadata['map_id'] ?? null);
        $this->assertStringNotContainsString(str_repeat('a', 40), json_encode($audit->metadata));
    }

    public function test_viewer_launch_is_refused_for_read_only_key_disconnected_mall_or_untrusted_redirect(): void
    {
        // 1. Read-only key: button hidden, POST refused by map-service missing_ability
        // 2. Untrusted host in viewer-links response is refused (no open redirect)
        $this->connectMallKey(['maps:read']);

        Http::fake([
            'http://map-service.test:8100/api/v1/viewer-links' => Http::sequence()
                ->push(['message' => 'Read only key.', 'reason' => 'missing_ability'], 403)
                ->push(['data' => ['url' => 'https://evil.example/viewer/launch/123', 'map_id' => '123', 'map_name' => 'Evil', 'status' => 'published']], 201),
        ]);

        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertDontSee('action="'.route('mall-admin.map-displays.viewer', $this->mall).'"', false)
            ->assertSee('View-only or shared keys cannot open the 3D editor.');

        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->post(route('mall-admin.map-displays.viewer', $this->mall))
            ->assertOk()
            ->assertSee('This API key is view-only and cannot configure maps in the 3D Map Viewer.');

        MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->update([
            'verified_abilities' => ['maps:read', 'displays:sync'],
        ]);

        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->post(route('mall-admin.map-displays.viewer', $this->mall))
            ->assertOk()
            ->assertSee('The map service returned an invalid viewer link.');
    }

    public function test_unconnected_mall_disables_buttons_prefix_paste_explains_itself_and_multiple_maps_attach_their_own_controls(): void
    {
        // 1. No mall key connected (shared fallback only): Add ad or sign, 3D viewer, and floor visibility save are disabled
        config(['services.map_service.key' => 'ism_'.str_repeat('s', 40)]);
        $page = $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk();

        $page->assertDontSee('href="'.route('mall-admin.map-displays.create', $this->mall).'"', false)
            ->assertDontSee('action="'.route('mall-admin.map-displays.viewer', $this->mall).'"', false)
            ->assertSee('Connect this mall’s map service API key above to manage connected maps, floor visibility, and map ads or signs.');

        // 2. Pasting a 12-char shortened key prefix explains why it failed without even hitting the map service
        Http::preventStrayRequests();
        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->post(route('mall-admin.map-service.connect', $this->mall), [
                'api_key' => 'ism_UE9Cwvpj',
                'return_to' => 'map-displays',
            ])
            ->assertOk()
            ->assertSee('That looks like a shortened key prefix (12 characters), not the full 44-character API key.');

        // 3. Connecting a full 44-char key granted three maps/buildings attaches per-map 3D config and named floor visibility
        $map1 = '80a4f986-2fce-45b2-9833-37cad6bad133';
        $map2 = '91b50a97-3adf-56c3-a944-48dbe7cbe244';
        $map3 = 'a2c61ba8-4be0-67d4-ba55-59ecf8dcf355';
        Http::fake([
            'http://map-service.test:8100/api/v1/key*' => Http::response([
                'data' => [
                    'prefix' => 'ism_UE9Cwvpj',
                    'name' => 'Niagara Three-Map Key',
                    'mall_id' => $this->mall->getKey(),
                    'abilities' => ['maps:read', 'shops:sync', 'displays:sync'],
                    'allowed_origins' => ['http://127.0.0.1:8000'],
                    'map_scope' => 'granted',
                    'granted_maps_count' => 3,
                    'editable_maps_count' => 3,
                    'can_configure_viewer' => true,
                    'accessible_maps' => [
                        [
                            'id' => $map1,
                            'name' => 'Building 1',
                            'status' => 'published',
                            'mall_ref' => 'niagara-city-mall',
                            'floor_codes' => ['G', 'F1', 'F2'],
                            'floors' => [
                                ['floor_code' => 'G', 'name' => 'Atrium Ground'],
                                ['floor_code' => 'F1', 'name' => 'Fashion Level'],
                                ['floor_code' => 'F2', 'name' => 'Food Court'],
                            ],
                            'is_shop_editor' => true,
                            'can_configure' => true,
                        ],
                        [
                            'id' => $map2,
                            'name' => 'Building 2',
                            'status' => 'published',
                            'mall_ref' => 'niagara-b2',
                            'floor_codes' => ['G', 'F1'],
                            'floors' => [
                                ['floor_code' => 'G', 'name' => 'East Lobby'],
                                ['floor_code' => 'F1', 'name' => 'Cinema Deck'],
                            ],
                            'is_shop_editor' => true,
                            'can_configure' => true,
                        ],
                        [
                            'id' => $map3,
                            'name' => 'Building 3',
                            'status' => 'published',
                            'mall_ref' => 'niagara-b3',
                            'floor_codes' => ['B1', 'G'],
                            'floors' => [
                                ['floor_code' => 'B1', 'name' => 'South Parking'],
                                ['floor_code' => 'G', 'name' => 'Annex Concourse'],
                            ],
                            'is_shop_editor' => true,
                            'can_configure' => true,
                        ],
                    ],
                    'mall_map' => [
                        'mall_ref' => 'niagara-city-mall',
                        'status' => 'ready',
                        'visitor_ready' => true,
                        'published_map' => ['id' => $map1, 'name' => 'Building 1', 'floor_codes' => ['G', 'F1', 'F2'], 'is_shop_editor' => true],
                    ],
                ],
            ]),
            'http://map-service.test:8100/api/v1/embed-links' => Http::response([
                'data' => [
                    'url' => "http://map-service.test:8100/embed/maps/{$map2}?signature=ok",
                    'expires_at' => now()->addMinutes(15)->toIso8601String(),
                    'map_id' => $map2,
                    'mall_ref' => 'niagara-b2',
                ],
            ], 201),
        ]);

        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->post(route('mall-admin.map-service.connect', $this->mall), [
                'api_key' => 'ism_UE9Cwvpj'.str_repeat('x', 32),
                'return_to' => 'map-displays',
            ])
            ->assertOk()
            ->assertDontSee('Open Map service page')
            ->assertSee('Test connection')
            ->assertSee('Connected maps &amp; buildings', false)
            ->assertSee('Building 1')
            ->assertSee('Building 2')
            ->assertSee('Building 3')
            ->assertSee('Atrium Ground')
            ->assertSee('Cinema Deck')
            ->assertSee('Annex Concourse')
            ->assertSee('name="map_id" value="'.$map1.'"', false)
            ->assertSee('name="map_id" value="'.$map2.'"', false)
            ->assertSee('name="map_id" value="'.$map3.'"', false)
            ->assertSee('href="'.route('mall-admin.map-displays.create', $this->mall).'"', false);

        // Hiding F1 on Building 2 does NOT hide F1 on Building 1
        $this->actingAs($this->mallAdmin)
            ->put(route('mall-admin.map-displays.floors.update', $this->mall), [
                'map_id' => $map2,
                'floor_codes' => ['G', 'F1'],
                'visible_floors' => ['G'],
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $this->assertDatabaseHas('mall_map_hidden_floors', ['mall_id' => $this->mall->getKey(), 'map_id' => $map2, 'floor_code' => 'F1']);
        $this->assertDatabaseMissing('mall_map_hidden_floors', ['mall_id' => $this->mall->getKey(), 'map_id' => $map1, 'floor_code' => 'F1']);

        // Visitor page shows map switcher across all 3 published buildings, AR navigation button, and prompts when start & end are in different maps
        $this->get(route('maps.show', [
            'publicMall' => $this->mall->slug,
            'map' => $map2,
            'from_map' => $map1,
            'from' => 'node:G-C01',
        ]))
            ->assertOk()
            ->assertSee('Building 1')
            ->assertSee('Building 2')
            ->assertSee('Building 3')
            ->assertSee('id="map-ar-btn"', false)
            ->assertSee('AR navigation')
            ->assertSee('AR navigation is only available in Chrome on an Android phone (WebAR).')
            ->assertSee('Connect two map feature is not implemented yet.');
    }

    public function test_mall_admin_can_push_shops_facilities_and_displays_to_map_and_attach_ads_to_shops(): void
    {
        $mapId = '80a4f986-2fce-45b2-9833-37cad6bad133';
        $shop = Shop::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'name' => 'Apex Footwear',
            'status' => 'active',
        ]);
        ShopUnit::factory()->create([
            'floor_id' => $this->ground->getKey(),
            'shop_id' => $shop->getKey(),
            'unit_code' => 'G-101',
        ]);
        $facility = Facility::factory()->create([
            'floor_id' => $this->ground->getKey(),
            'name' => 'Gazi Toilet',
            'facility_type' => 'toilet',
            'status' => 'open',
        ]);

        // Unconnected mall sees the push button disabled and POST /sync is refused cleanly.
        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('Push shops &amp; facilities to map', false)
            ->assertDontSee('action="'.route('mall-admin.map-displays.sync', $this->mall).'"', false);

        $this->actingAs($this->mallAdmin)
            ->post(route('mall-admin.map-displays.sync', $this->mall))
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHasErrors('sync', null, 'mapContentSync');

        // Connect per-mall key with sync abilities + one unclaimed map
        MallMapServiceConnection::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'status' => MapServiceConnectionStatus::Connected,
            'api_key_encrypted' => 'ism_'.str_repeat('d', 40),
            'key_identifier' => 'ism_dddddddd••••',
            'key_label' => 'Niagara Full Sync',
            'verified_abilities' => ['maps:read', 'shops:sync', 'facilities:sync', 'displays:sync'],
            'remote_mall_id' => $this->mall->getKey(),
            'allowed_origins' => ['http://127.0.0.1:8000'],
            'last_check_status' => 'ready',
            'accessible_maps' => [
                ['id' => $mapId, 'name' => 'Lsh45', 'status' => 'published', 'mall_ref' => 'niagara-city-mall', 'floor_codes' => ['G'], 'floors' => [['floor_code' => 'G', 'name' => 'Ground floor']], 'is_shop_editor' => false, 'can_configure' => true],
            ],
        ]);

        // Fake map-service endpoints (both for auto-sync on display creation and for explicit Push button)
        Http::fake([
            "http://map-service.test:8100/api/v1/maps/{$mapId}/shops/{$shop->getKey()}" => Http::response([
                'data' => ['shop_id' => $shop->getKey(), 'name' => 'Apex Footwear'],
                'attached' => true,
                'details' => 'created',
            ], 201),
            "http://map-service.test:8100/api/v1/shops/{$shop->getKey()}" => Http::response([
                'details' => 'updated',
                'maps' => [$mapId],
                'attached' => [$mapId],
                'skipped' => [],
            ]),
            "http://map-service.test:8100/api/v1/facilities/{$facility->getKey()}" => Http::response([
                'details' => 'created',
                'maps' => [$mapId],
                'attached' => [$mapId],
                'skipped' => [],
            ]),
            'http://map-service.test:8100/api/v1/displays/*' => Http::response([
                'details' => 'created',
                'maps' => [$mapId],
                'attached' => [$mapId],
                'skipped' => [],
            ]),
        ]);

        // Create both a shop-attached advertisement and a general mall advertisement
        $this->actingAs($this->mallAdmin)
            ->post(route('mall-admin.map-displays.store', $this->mall), [
                'kind' => 'advertisement',
                'shop_id' => $shop->getKey(),
                'text' => 'Apex 50% Off',
                'subtitle' => 'Weekend sale',
                'shown' => 'always',
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $this->actingAs($this->mallAdmin)
            ->post(route('mall-admin.map-displays.store', $this->mall), [
                'kind' => 'advertisement',
                'shop_id' => '',
                'text' => 'Mall Eid Fest',
                'subtitle' => 'All floors',
                'shown' => 'always',
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $shopAd = MapDisplay::query()->where('text', 'Apex 50% Off')->sole();
        $mallAd = MapDisplay::query()->where('text', 'Mall Eid Fest')->sole();
        $this->assertSame($shop->getKey(), $shopAd->shop_id);
        $this->assertNull($mallAd->shop_id);

        $details = app(MapDisplayService::class)->mapDetails($shopAd->getKey());
        $this->assertSame($shop->getKey(), $details['content']['shop_id'] ?? null);

        // Index distinguishes Shop advertisement (with shop name) from Mall advertisement
        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('action="'.route('mall-admin.map-displays.sync', $this->mall).'"', false)
            ->assertSee('Shop advertisement')
            ->assertSee('Apex Footwear')
            ->assertSee('Mall advertisement');

        // Attaching a shop from another mall is refused
        $otherMall = Mall::factory()->create();
        $otherShop = Shop::factory()->create(['mall_id' => $otherMall->getKey(), 'status' => 'active']);
        $this->actingAs($this->mallAdmin)
            ->post(route('mall-admin.map-displays.store', $this->mall), [
                'kind' => 'advertisement',
                'shop_id' => $otherShop->getKey(),
                'text' => 'Wrong Mall Ad',
                'shown' => 'always',
            ])
            ->assertSessionHasErrors('business');

        // Push shops, facilities, and displays to the map service
        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->post(route('mall-admin.map-displays.sync', $this->mall))
            ->assertOk()
            ->assertSee('Pushed 1 shop, 1 facility, 2 ads/signs to the map service.');

        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), "/api/v1/maps/{$mapId}/shops/{$shop->getKey()}"));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), "/api/v1/shops/{$shop->getKey()}"));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), "/api/v1/facilities/{$facility->getKey()}"));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), "/api/v1/displays/{$shopAd->getKey()}") && ($req['shop_id'] ?? null) === $shop->getKey());

        $audit = AuditLog::query()->where('action', 'map_service.content_synced')->latest('occurred_at')->first();
        $this->assertNotNull($audit);
        $this->assertSame(1, $audit->metadata['shops_synced'] ?? null);
        $this->assertSame(1, $audit->metadata['facilities_synced'] ?? null);
        $this->assertSame(2, $audit->metadata['displays_synced'] ?? null);
    }
}

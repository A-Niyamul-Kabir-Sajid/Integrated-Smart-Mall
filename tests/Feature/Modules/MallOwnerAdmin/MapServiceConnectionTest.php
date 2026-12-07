<?php

namespace Tests\Feature\Modules\MallOwnerAdmin;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Services\FacilityService;
use App\Modules\MallShopDirectory\Services\ShopService;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Listeners\SyncShopToMapService;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;
use App\Modules\MapsNavigation\Services\MapServiceConnectionService;
use App\Modules\SharedPlatform\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Per-mall map-service API key management: authorization, read-only candidate
 * verification, encrypted storage, secret hygiene, resolution precedence,
 * concurrency safety, visitor map usage, and live sync rotation without
 * editing .env or restarting workers.
 */
class MapServiceConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const ENV_SHARED_KEY = 'ism_sharedsharedsharedsharedsharedsharedsh';

    private const ENV_MALL_KEY = 'ism_envmallkeyenvmallkeyenvmallkeyenvmallk';

    private const UI_KEY_ONE = 'ism_uikeyoneuikeyoneuikeyoneuikeyoneuikey1';

    private const UI_KEY_TWO = 'ism_uikeytwouikeytwouikeytwouikeytwouikey2';

    private const UI_KEY_STALE = 'ism_uikeystaleuikeystaleuikeystaleuikeyst3';

    private const EMBED_URL = 'http://map-service.test/embed/maps/map-1?expires=1&signature=abc';

    private Mall $mall;

    private Mall $otherMall;

    private User $admin;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->mall = Mall::factory()->create(['name' => 'Niagara City Mall', 'slug' => 'niagara-city-mall', 'timezone' => 'Asia/Dhaka']);
        $this->otherMall = Mall::factory()->create(['name' => 'Harbour Mall', 'slug' => 'harbour-mall', 'timezone' => 'Asia/Dhaka']);

        $this->admin = User::factory()->create();
        $this->otherAdmin = User::factory()->create();
        $memberships = app(MembershipService::class);
        $memberships->grantMallRole($this->admin, $this->mall, RoleCode::MallAdmin);
        $memberships->grantMallRole($this->otherAdmin, $this->otherMall, RoleCode::MallAdmin);

        config([
            'app.url' => 'http://127.0.0.1:8000',
            'services.map_service' => [
                'url' => 'http://map-service.test',
                'key' => null,
                'timeout' => 5,
                'mall_keys' => [],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{data: array<string, mixed>}
     */
    private function keyCheckPayload(array $overrides = []): array
    {
        return [
            'data' => [
                'prefix' => 'ism_uikeyone',
                'name' => 'Niagara City Mall',
                'mall_id' => $this->mall->getKey(),
                'abilities' => ['maps:read', 'shops:sync', 'facilities:sync', 'displays:sync'],
                'allowed_origins' => ['http://127.0.0.1:8000'],
                'expires_at' => null,
                'map_scope' => 'granted',
                'granted_maps_count' => 1,
                'editable_maps_count' => 1,
                'mall_map' => [
                    'mall_ref' => $this->mall->slug,
                    'status' => 'ready',
                    'visitor_ready' => true,
                    'published_map' => [
                        'id' => 'map-1',
                        'name' => 'Niagara Main Map',
                        'is_shop_editor' => true,
                    ],
                ],
                ...$overrides,
            ],
        ];
    }

    public function test_only_the_malls_administrator_can_read_or_manage_the_connection(): void
    {
        $customer = User::factory()->create();
        $shop = Shop::factory()->create(['mall_id' => $this->mall->getKey()]);
        $shopOwner = User::factory()->create();
        app(MembershipService::class)->grantShopRole($shopOwner, $shop, RoleCode::ShopOwner);

        // Guest is redirected to login for every endpoint.
        $this->get(route('mall-admin.map-service.show', $this->mall))->assertRedirect(route('login'));
        $this->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE])->assertRedirect(route('login'));
        $this->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => self::UI_KEY_ONE])->assertRedirect(route('login'));
        $this->post(route('mall-admin.map-service.test', $this->mall))->assertRedirect(route('login'));
        $this->delete(route('mall-admin.map-service.disconnect', $this->mall))->assertRedirect(route('login'));

        // Customer, shop owner, and admin of another mall are forbidden on every action.
        foreach ([$customer, $shopOwner, $this->otherAdmin] as $intruder) {
            $this->actingAs($intruder)->get(route('mall-admin.map-service.show', $this->mall))->assertForbidden();
            $this->actingAs($intruder)->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE])->assertForbidden();
            $this->actingAs($intruder)->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => self::UI_KEY_ONE])->assertForbidden();
            $this->actingAs($intruder)->post(route('mall-admin.map-service.test', $this->mall))->assertForbidden();
            $this->actingAs($intruder)->delete(route('mall-admin.map-service.disconnect', $this->mall))->assertForbidden();
        }

        Http::assertNothingSent();
        $this->assertSame(0, MallMapServiceConnection::query()->count());

        // The mall's own administrator reaches both Map service and Map displays (with the panel) and sees navigation links.
        $this->actingAs($this->admin)->get(route('mall-admin.dashboard', $this->mall))
            ->assertOk()
            ->assertSee(route('mall-admin.map-service.show', $this->mall), false)
            ->assertSee('Map service');

        $this->actingAs($this->admin)->get(route('mall-admin.map-service.show', $this->mall))
            ->assertOk()
            ->assertSee('Niagara City Mall')
            ->assertSee('Test and connect');

        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('Map service connection')
            ->assertSee('Test and connect');
    }

    public function test_connect_test_replace_disconnect_and_reconnect_lifecycle_with_encryption_and_secret_hygiene(): void
    {
        Http::fake([
            'map-service.test/api/v1/key*' => function (Request $request) {
                $prefix = $request->hasHeader('Authorization', 'Bearer '.self::UI_KEY_TWO) ? 'ism_uikeytwo' : 'ism_uikeyone';

                return Http::response($this->keyCheckPayload(['prefix' => $prefix]));
            },
        ]);

        // 1. Connect from the Map service page.
        $connectResponse = $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE]);

        $connectResponse->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status', 'Key accepted. Visitor map is ready.');
        $this->assertStringNotContainsString(self::UI_KEY_ONE, json_encode(session()->all()));

        $page = $this->actingAs($this->admin)->get(route('mall-admin.map-service.show', $this->mall))->assertOk();
        $page->assertSee('Connected')
            ->assertSee('ism_uikeyone••••')
            ->assertSee('Verified for this mall')
            ->assertSee('View published maps (maps:read)')
            ->assertSee('Sync shops (shops:sync)')
            ->assertSee('Open mall map')
            ->assertSee(route('maps.show', ['publicMall' => $this->mall->slug]), false)
            ->assertSee('Test connection')
            ->assertSee('Replace key')
            ->assertSee('Disconnect')
            ->assertDontSee(self::UI_KEY_ONE);

        // Verify stored encrypted value is NOT plaintext and uniqueness constraint exists.
        $rawStored = DB::table('mall_map_service_connections')->where('mall_id', $this->mall->getKey())->value('api_key_encrypted');
        $this->assertIsString($rawStored);
        $this->assertNotSame(self::UI_KEY_ONE, $rawStored);
        $this->assertStringNotContainsString(self::UI_KEY_ONE, $rawStored);

        $connection = MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->sole();
        $this->assertSame(self::UI_KEY_ONE, $connection->api_key_encrypted);
        $this->assertArrayNotHasKey('api_key_encrypted', $connection->toArray());

        // 2. Test active connection.
        $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.test', $this->mall))
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status', 'Key accepted. Visitor map is ready.');

        // 3. Blank replacement is refused and NEVER erases or modifies the active key.
        $this->actingAs($this->admin)
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => ''])
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHasErrors('api_key', errorBag: 'mapServiceReplace');
        $this->assertSame(self::UI_KEY_ONE, $connection->refresh()->api_key_encrypted);

        // 4. Replace key from the map-displays page (verifying return_to=map-displays works too).
        $this->actingAs($this->admin)
            ->put(route('mall-admin.map-service.replace', $this->mall), [
                'api_key' => self::UI_KEY_TWO,
                'expected_version' => $connection->version,
                'return_to' => 'map-displays',
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHas('status', 'Key accepted. Visitor map is ready.');

        $this->assertSame(self::UI_KEY_TWO, $connection->refresh()->api_key_encrypted);
        $this->assertSame('ism_uikeytwo••••', $connection->key_identifier);

        $displaysPage = $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))->assertOk();
        $displaysPage->assertSee('ism_uikeytwo••••')->assertDontSee(self::UI_KEY_TWO);

        // 5. Disconnect persists disconnected state and explains consequences.
        $this->actingAs($this->admin)
            ->delete(route('mall-admin.map-service.disconnect', $this->mall), ['expected_version' => $connection->version])
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status');

        $connection->refresh();
        $this->assertTrue($connection->isDisconnected());
        $this->assertNull($connection->api_key_encrypted);

        // 6. Reconnect succeeds cleanly.
        $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.connect', $this->mall), [
                'api_key' => self::UI_KEY_ONE,
                'expected_version' => $connection->version,
            ])
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status', 'Key accepted. Visitor map is ready.');

        $this->assertTrue($connection->refresh()->isConnected());
        $this->assertSame(self::UI_KEY_ONE, $connection->api_key_encrypted);

        // Audit logs recorded every action and NEVER contain any raw API key.
        $auditDump = json_encode(AuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString(self::UI_KEY_ONE, $auditDump);
        $this->assertStringNotContainsString(self::UI_KEY_TWO, $auditDump);
    }

    public function test_database_uniqueness_constraint_forbids_two_connections_for_one_mall(): void
    {
        MallMapServiceConnection::factory()->create(['mall_id' => $this->mall->getKey()]);

        $this->expectException(QueryException::class);
        MallMapServiceConnection::factory()->create(['mall_id' => $this->mall->getKey()]);
    }

    public function test_invalid_key_timeout_redirect_and_wrong_mall_sync_key_fail_clearly_and_preserve_working_key(): void
    {
        $badSecret = 'ism_badsecretkeybadsecretkeybadsecretkeyba';
        $step = 0;

        Http::fake([
            'map-service.test/api/v1/key*' => function () use (&$step) {
                $step++;

                return match ($step) {
                    1 => Http::response($this->keyCheckPayload()),
                    2 => Http::response(['message' => 'The API key is unknown, revoked or expired.'], 401),
                    3 => throw new ConnectionException('Connection timed out'),
                    4 => Http::response('', 302, ['Location' => 'https://evil.example.test/steal']),
                    default => Http::response($this->keyCheckPayload([
                        'mall_id' => $this->otherMall->getKey(),
                        'abilities' => ['maps:read', 'shops:sync'],
                    ])),
                };
            },
        ]);

        // First connect a valid working key.
        $this->actingAs($this->admin)->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE]);
        $connection = MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->sole();

        // 1. Invalid / revoked / expired key (401) — never flashed to session or rendered in HTML!
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => $badSecret])
            ->assertOk()
            ->assertSee('rejected this API key')
            ->assertDontSee($badSecret);

        $this->assertStringNotContainsString($badSecret, json_encode(session()->all()));
        $this->assertSame(self::UI_KEY_ONE, $connection->refresh()->api_key_encrypted);

        // 2. Service timeout / unreachable is distinguished from invalid key.
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => self::UI_KEY_TWO])
            ->assertOk()
            ->assertSee('could not be reached or timed out')
            ->assertDontSee('rejected this API key')
            ->assertDontSee(self::UI_KEY_TWO);
        $this->assertSame(self::UI_KEY_ONE, $connection->refresh()->api_key_encrypted);

        // 3. Unexpected 302 redirect to another host is NOT followed and fails safely.
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => self::UI_KEY_TWO])
            ->assertOk()
            ->assertSee('unexpected redirect')
            ->assertDontSee(self::UI_KEY_TWO);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example.test'));
        $this->assertSame(self::UI_KEY_ONE, $connection->refresh()->api_key_encrypted);

        // 4. Sync key bound to Mall B is REFUSED for Mall A even if Mall A's published map is readable!
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => self::UI_KEY_TWO])
            ->assertOk()
            ->assertSee('bound to another mall')
            ->assertDontSee(self::UI_KEY_TWO);
        // 5. Validation failure (e.g., oversized key) NEVER flashes api_key into session _old_input!
        $oversizedSecret = 'ism_'.str_repeat('Z', 260);
        $this->actingAs($this->admin)
            ->put(route('mall-admin.map-service.replace', $this->mall), ['api_key' => $oversizedSecret])
            ->assertRedirect()
            ->assertSessionHasErrors('api_key', errorBag: 'mapServiceReplace');

        $this->assertStringNotContainsString($oversizedSecret, json_encode(session()->all()));
        $this->assertArrayNotHasKey('api_key', (array) session()->get('_old_input', []));
        $this->assertSame(self::UI_KEY_ONE, $connection->refresh()->api_key_encrypted);
    }

    public function test_valid_read_only_key_unpublished_map_draft_and_embed_origin_states_are_reported_honestly(): void
    {
        Http::fake([
            'map-service.test/api/v1/key*' => Http::sequence()
                ->push($this->keyCheckPayload([
                    'mall_id' => null,
                    'abilities' => ['maps:read'],
                    'editable_maps_count' => 0,
                    'mall_map' => [
                        'mall_ref' => $this->mall->slug,
                        'status' => 'no_published_map',
                        'visitor_ready' => false,
                        'published_map' => null,
                    ],
                ]))
                ->push($this->keyCheckPayload([
                    'mall_id' => null,
                    'abilities' => ['maps:read'],
                    'mall_map' => [
                        'mall_ref' => $this->mall->slug,
                        'status' => 'draft_only',
                        'visitor_ready' => false,
                        'published_map' => null,
                    ],
                ]))
                ->push($this->keyCheckPayload([
                    'mall_id' => null,
                    'abilities' => ['maps:read'],
                    'allowed_origins' => ['https://other-site.example.com'],
                ])),
        ]);

        // 1. Valid read-only key (mall_id null) with NO published map (must NOT falsely claim "draft").
        $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE])
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status', 'Key accepted. No published map is available for this mall.');

        $page = $this->actingAs($this->admin)->get(route('mall-admin.map-service.show', $this->mall))->assertOk();
        $page->assertSee('Connected')
            ->assertSee('Read-only key (not bound to a mall)')
            ->assertSee('Key accepted. No published map is available for this mall.')
            ->assertDontSee('draft map')
            ->assertDontSee('Open mall map')
            ->assertDontSee('Sync shops (shops:sync)');

        // 2. API explicitly reports draft_only.
        $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.test', $this->mall))
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall))
            ->assertSessionHas('status', 'Key accepted. A draft map exists for this mall, but no map is published yet.');

        // 3. API reports published map ready, but allowed_origins does not include Smart Mall's origin.
        $this->actingAs($this->admin)
            ->post(route('mall-admin.map-service.test', $this->mall))
            ->assertRedirect(route('mall-admin.map-service.show', $this->mall));

        $this->actingAs($this->admin)->get(route('mall-admin.map-service.show', $this->mall))
            ->assertOk()
            ->assertSee('not listed in the key’s allowed embed sites')
            ->assertSee('https://other-site.example.com');
    }

    public function test_concurrent_slower_submission_cannot_overwrite_a_later_disconnect_or_replacement(): void
    {
        $service = app(MapServiceConnectionService::class);
        $phase = 'initial';
        $interceptedReplace = false;

        Http::fake([
            'map-service.test/api/v1/key*' => function (Request $request) use ($service, &$phase, &$interceptedReplace) {
                if ($phase === 'concurrent_disconnect') {
                    $service->disconnect($this->admin, $this->mall);

                    return Http::response($this->keyCheckPayload(['prefix' => 'ism_uikeysta']));
                }

                if ($phase === 'concurrent_replace' && ! $interceptedReplace && $request->hasHeader('Authorization', 'Bearer '.self::UI_KEY_STALE)) {
                    $interceptedReplace = true;
                    $service->connect($this->admin, $this->mall, self::UI_KEY_TWO);

                    return Http::response($this->keyCheckPayload(['prefix' => 'ism_uikeysta']));
                }

                $prefix = $request->hasHeader('Authorization', 'Bearer '.self::UI_KEY_TWO) ? 'ism_uikeytwo' : 'ism_uikeyone';

                return Http::response($this->keyCheckPayload(['prefix' => $prefix]));
            },
        ]);

        // Start with UI_KEY_ONE connected (version 1).
        $service->connect($this->admin, $this->mall, self::UI_KEY_ONE);

        // Case 1: While a slow replacement (UI_KEY_STALE) is waiting on the map service, a disconnect commits.
        $phase = 'concurrent_disconnect';

        try {
            $service->connect($this->admin, $this->mall, self::UI_KEY_STALE);
            $this->fail('Stale replacement after a concurrent disconnect must be rejected.');
        } catch (BusinessRuleViolation $error) {
            $this->assertSame('map_service.stale_connection_update', $error->rule);
        }

        $connection = MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->sole();
        $this->assertTrue($connection->isDisconnected());
        $this->assertNull($connection->api_key_encrypted);

        // Case 2: While a slow connect (UI_KEY_STALE) is waiting on the map service, a faster connect (UI_KEY_TWO) commits.
        $phase = 'concurrent_replace';

        try {
            $service->connect($this->admin, $this->mall, self::UI_KEY_STALE);
            $this->fail('Stale connect after a concurrent replacement must be rejected.');
        } catch (BusinessRuleViolation $error) {
            $this->assertSame('map_service.stale_connection_update', $error->rule);
        }

        $connection->refresh();
        $this->assertTrue($connection->isConnected());
        $this->assertSame(self::UI_KEY_TWO, $connection->api_key_encrypted);
    }

    public function test_precedence_preserves_env_fallback_overrides_with_ui_key_and_blocks_fallback_on_disconnect(): void
    {
        config(['services.map_service' => [
            'url' => 'http://map-service.test',
            'key' => self::ENV_SHARED_KEY,
            'timeout' => 5,
            'mall_keys' => [$this->mall->getKey() => self::ENV_MALL_KEY],
        ]]);

        Http::fake([
            'map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED_URL, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => $this->mall->slug]], 201),
            'map-service.test/api/v1/key*' => Http::response($this->keyCheckPayload()),
        ]);

        $gateway = app(MapServiceGateway::class);

        // 1. Unconfigured malls keep legacy env behavior: mall uses ENV_MALL_KEY, otherMall uses ENV_SHARED_KEY (and cannot sync).
        $this->assertTrue($gateway->hasMallKey($this->mall->getKey()));
        $this->assertFalse($gateway->hasMallKey($this->otherMall->getKey()));

        $this->get(route('maps.show', ['publicMall' => $this->mall->slug]))->assertOk();
        $this->get(route('maps.show', ['publicMall' => $this->otherMall->slug]))->assertOk();

        Http::assertSent(fn (Request $r): bool => $r['mall_ref'] === $this->mall->slug && $r->hasHeader('Authorization', 'Bearer '.self::ENV_MALL_KEY));
        Http::assertSent(fn (Request $r): bool => $r['mall_ref'] === $this->otherMall->slug && $r->hasHeader('Authorization', 'Bearer '.self::ENV_SHARED_KEY));

        // 2. Saving a UI key for mall overrides ENV_MALL_KEY immediately while otherMall stays unaffected.
        $this->actingAs($this->admin)->post(route('mall-admin.map-service.connect', $this->mall), ['api_key' => self::UI_KEY_ONE]);

        $this->get(route('maps.show', ['publicMall' => $this->mall->slug]))->assertOk();
        Http::assertSent(fn (Request $r): bool => $r['mall_ref'] === $this->mall->slug && $r->hasHeader('Authorization', 'Bearer '.self::UI_KEY_ONE));

        // 3. Explicit disconnect disables BOTH visitor map (no fallback to ENV_MALL_KEY or ENV_SHARED_KEY!) and sync.
        $this->actingAs($this->admin)->delete(route('mall-admin.map-service.disconnect', $this->mall));

        $this->assertFalse($gateway->hasMallKey($this->mall->getKey()));
        $countBefore = count(Http::recorded());

        $this->get(route('maps.show', ['publicMall' => $this->mall->slug]))
            ->assertStatus(503)
            ->assertSee('The map is not available right now.')
            ->assertDontSee(self::UI_KEY_ONE)
            ->assertDontSee(self::ENV_MALL_KEY)
            ->assertDontSee(self::ENV_SHARED_KEY);

        // No outbound HTTP request was even attempted for the disconnected mall.
        $this->assertCount($countBefore, Http::recorded());

        // Other mall still works normally with its fallback!
        $this->get(route('maps.show', ['publicMall' => $this->otherMall->slug]))->assertOk();
    }

    public function test_queued_sync_job_uses_rotated_key_and_respects_disconnect_in_same_running_worker(): void
    {
        // Configure mall ONLY through the UI (no env keys at all!).
        Http::fake([
            'map-service.test/api/v1/key*' => function (Request $request) {
                $prefix = $request->hasHeader('Authorization', 'Bearer '.self::UI_KEY_TWO) ? 'ism_uikeytwo' : 'ism_uikeyone';

                return Http::response($this->keyCheckPayload(['prefix' => $prefix]));
            },
            'map-service.test/api/v1/shops/*' => Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []]),
            'map-service.test/api/v1/facilities/*' => Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []]),
            'map-service.test/api/v1/displays/*' => Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []]),
        ]);

        $service = app(MapServiceConnectionService::class);
        $service->connect($this->admin, $this->mall, self::UI_KEY_ONE);

        $floor = Floor::factory()->for($this->mall)->create(['code' => 'G']);
        $shop = Shop::factory()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Cafe Niagara']);

        // Queue a shop sync BEFORE rotating the key.
        Queue::fake();
        app(ShopService::class)->updateProfile($shop, ['name' => 'Cafe Niagara Updated']);

        $queuedEvent = null;
        Queue::assertPushed(CallQueuedListener::class, function (CallQueuedListener $job) use (&$queuedEvent): bool {
            if ($job->class === SyncShopToMapService::class) {
                $queuedEvent = $job->data[0];

                return true;
            }

            return false;
        });
        $this->assertNotNull($queuedEvent);

        // Simulate a long-lived queue worker that already resolved the listener BEFORE rotation!
        $runningWorkerListener = app(SyncShopToMapService::class);

        // Now rotate the key in the UI without restarting the worker or clearing config.
        $service->connect($this->admin, $this->mall, self::UI_KEY_TWO);

        // The same running worker handles the previously queued job -> MUST use UI_KEY_TWO!
        $runningWorkerListener->handle($queuedEvent);

        Http::assertSent(fn (Request $r): bool => $r->method() === 'PUT'
            && str_contains($r->url(), '/api/v1/shops/'.$shop->getKey())
            && $r->hasHeader('Authorization', 'Bearer '.self::UI_KEY_TWO));
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/api/v1/shops/')
            && $r->hasHeader('Authorization', 'Bearer '.self::UI_KEY_ONE));

        // Facility and display sync also work for a UI-only mall!
        $facility = app(FacilityService::class)->create($this->mall, [
            'floor_id' => $floor->getKey(),
            'name' => 'North Washroom',
            'facility_type' => 'toilet',
            'is_accessible' => true,
        ]);
        $display = app(MapDisplayService::class)->create($this->admin, $this->mall, [
            'kind' => 'advertisement',
            'text' => 'Grand Opening',
        ]);
        Queue::assertPushed(CallQueuedListener::class, 3);

        // Now disconnect the mall, and handle the already-queued shop job in the same worker -> sends NOTHING and does NOT fail!
        $service->disconnect($this->admin, $this->mall);
        $recordedBefore = count(Http::recorded());

        $disconnectedListener = $runningWorkerListener->withFakeQueueInteractions();
        $disconnectedListener->handle($queuedEvent);
        $disconnectedListener->assertNotFailed();

        $this->assertCount($recordedBefore, Http::recorded());
        $this->assertNotNull($facility);
        $this->assertNotNull($display);
    }

    public function test_bangla_locale_renders_localized_map_service_page(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['locale' => 'bn'])
            ->get(route('mall-admin.map-service.show', $this->mall))
            ->assertOk()
            ->assertSee('মানচিত্র সেবা')
            ->assertSee('পরীক্ষা ও সংযোগ করুন');
    }
}

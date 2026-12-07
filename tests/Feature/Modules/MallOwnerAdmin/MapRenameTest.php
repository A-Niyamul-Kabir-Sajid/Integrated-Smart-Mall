<?php

namespace Tests\Feature\Modules\MallOwnerAdmin;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Enums\MapServiceConnectionStatus;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;
use App\Modules\SharedPlatform\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapRenameTest extends TestCase
{
    use RefreshDatabase;

    private Mall $mall;

    private User $mallAdmin;

    private string $mapId = '80a4f986-2fce-45b2-9833-37cad6bad133';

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

        $this->mallAdmin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($this->mallAdmin, $this->mall, RoleCode::MallAdmin);
    }

    private function connectMallKey(array $abilities = ['maps:read', 'shops:sync', 'displays:sync'], bool $canConfigure = true): void
    {
        MallMapServiceConnection::factory()->create([
            'mall_id' => $this->mall->getKey(),
            'status' => MapServiceConnectionStatus::Connected,
            'api_key_encrypted' => 'ism_'.str_repeat('a', 40),
            'key_identifier' => 'ism_aaaaaaaa••••',
            'key_label' => 'Niagara Admin Key',
            'verified_abilities' => $abilities,
            'remote_mall_id' => $this->mall->getKey(),
            'allowed_origins' => ['http://127.0.0.1:8000'],
            'published_map_name' => 'Lsh45',
            'accessible_maps' => [
                [
                    'id' => $this->mapId,
                    'name' => 'Lsh45',
                    'status' => 'published',
                    'mall_ref' => 'niagara-city-mall',
                    'floor_codes' => ['G', 'F1'],
                    'floors' => [
                        ['floor_code' => 'G', 'name' => 'Ground floor'],
                        ['floor_code' => 'F1', 'name' => 'First floor'],
                    ],
                    'is_shop_editor' => $canConfigure,
                    'can_configure' => $canConfigure,
                ],
            ],
            'last_check_status' => 'ready',
        ]);
    }

    public function test_unauthorized_users_cannot_rename_maps(): void
    {
        $customer = User::factory()->create();
        $otherMall = Mall::factory()->create();
        $otherAdmin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($otherAdmin, $otherMall, RoleCode::MallAdmin);

        $url = route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]);

        $this->patch($url, ['name' => 'Nope'])->assertRedirect('/login');
        $this->actingAs($customer)->patch($url, ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($otherAdmin)->patch($url, ['name' => 'Nope'])->assertForbidden();
    }

    public function test_mall_admin_sees_rename_form_and_renames_map_with_audit_log(): void
    {
        $this->connectMallKey();

        Http::fake([
            "http://map-service.test:8100/api/v1/maps/{$this->mapId}" => Http::response([
                'data' => [
                    'id' => $this->mapId,
                    'name' => 'Niagara Main Building',
                    'status' => 'published',
                    'mall_ref' => 'niagara-city-mall',
                ],
            ], 200),
        ]);

        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('Rename map')
            ->assertSee('action="'.route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]).'"', false);

        $this->actingAs($this->mallAdmin)
            ->followingRedirects()
            ->patch(route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]), [
                'name' => '  Niagara Main Building  ',
            ])
            ->assertOk()
            ->assertSee('Map renamed to “Niagara Main Building”.')
            ->assertSee('Niagara Main Building');

        Http::assertSent(fn (HttpClientRequest $req): bool => $req->method() === 'PATCH'
            && str_ends_with($req->url(), "/api/v1/maps/{$this->mapId}")
            && $req->data()['name'] === 'Niagara Main Building');

        $connection = MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->firstOrFail();
        $this->assertSame('Niagara Main Building', $connection->published_map_name);
        $this->assertSame('Niagara Main Building', $connection->accessible_maps[0]['name'] ?? null);

        $audit = AuditLog::query()->where('action', 'map_service.map_renamed')->first();
        $this->assertNotNull($audit);
        $this->assertSame(['map_id' => $this->mapId, 'old_name' => 'Lsh45', 'new_name' => 'Niagara Main Building'], $audit->metadata);
    }

    public function test_duplicate_name_and_read_only_key_are_refused_cleanly(): void
    {
        $this->connectMallKey();

        Http::fake([
            "http://map-service.test:8100/api/v1/maps/{$this->mapId}" => Http::response([
                'message' => 'Another map already has this name.',
                'reason' => 'invalid_name',
            ], 422),
        ]);

        $this->actingAs($this->mallAdmin)
            ->patch(route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]), [
                'name' => 'Taken Map Name',
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHasErrors(['name' => 'Another map already has this name.'], null, 'mapRename');

        // Read-only key disables the rename control and gets refused if submitted.
        MallMapServiceConnection::query()->where('mall_id', $this->mall->getKey())->delete();
        $this->connectMallKey(['maps:read'], false);

        Http::fake([
            "http://map-service.test:8100/api/v1/maps/{$this->mapId}" => Http::response([
                'message' => 'This API key is read-only and does not have permission to rename maps.',
                'reason' => 'missing_ability',
            ], 403),
        ]);

        $this->actingAs($this->mallAdmin)
            ->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertDontSee('action="'.route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]).'"', false);

        $this->actingAs($this->mallAdmin)
            ->patch(route('mall-admin.map-displays.maps.rename', [$this->mall, $this->mapId]), [
                'name' => 'Should Fail',
            ])
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHasErrors(['name'], null, 'mapRename');
    }
}

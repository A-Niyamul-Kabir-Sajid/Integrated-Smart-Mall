<?php

namespace Tests\Feature;

use App\Models\MallMap;
use App\Services\ApiKeyIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Read-only API key capability check (GET /api/v1/key): authentication,
 * response contract, secret hygiene, and strict mall/map isolation.
 */
class KeyCapabilityApiTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $mallAPublished;

    private MallMap $mallADraft;

    private MallMap $mallBPublished;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mallAPublished = MallMap::factory()->create([
            'name' => 'Niagara Main Published',
            'mall_ref' => 'niagara-city-mall',
            'status' => 'published',
            'shop_editor_mall_id' => 'mall-a-uuid',
        ]);
        $this->mallADraft = MallMap::factory()->create([
            'name' => 'Niagara Draft Floor',
            'mall_ref' => 'niagara-draft-mall',
            'status' => 'draft',
            'shop_editor_mall_id' => 'mall-a-uuid',
        ]);
        $this->mallBPublished = MallMap::factory()->create([
            'name' => 'Other Mall Map',
            'mall_ref' => 'other-mall',
            'status' => 'published',
            'shop_editor_mall_id' => 'mall-b-uuid',
        ]);
    }

    public function test_missing_unknown_revoked_and_expired_keys_are_rejected_with_401(): void
    {
        $issuer = app(ApiKeyIssuer::class);
        [$revokedKey, $revokedPlain] = $issuer->issue('Revoked', ['maps:read'], mapIds: [$this->mallAPublished->id]);
        $issuer->revoke($revokedKey);

        [, $expiredPlain] = $issuer->issue('Expired', ['maps:read'], expiresAt: now()->subMinute(), mapIds: [$this->mallAPublished->id]);

        $this->getJson('/api/v1/key')->assertUnauthorized();
        $this->withToken('ism_notarealkeynotarealkeynotarealkeynotar')->getJson('/api/v1/key')->assertUnauthorized();
        $this->withToken($revokedPlain)->getJson('/api/v1/key')->assertUnauthorized();
        $this->withToken($expiredPlain)->getJson('/api/v1/key')->assertUnauthorized();
    }

    public function test_it_returns_only_the_callers_own_metadata_without_raw_key_or_hash(): void
    {
        [$key, $plain] = app(ApiKeyIssuer::class)->issue(
            name: 'Niagara City Mall',
            abilities: ['maps:read', 'shops:sync', 'facilities:sync'],
            expiresAt: now()->addDays(30),
            allowedOrigins: ['http://127.0.0.1:8000'],
            mapIds: [$this->mallAPublished->id],
            mallId: 'mall-a-uuid',
        );

        $response = $this->withToken($plain)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.prefix', $key->prefix)
            ->assertJsonPath('data.name', 'Niagara City Mall')
            ->assertJsonPath('data.mall_id', 'mall-a-uuid')
            ->assertJsonPath('data.abilities', ['maps:read', 'shops:sync', 'facilities:sync'])
            ->assertJsonPath('data.allowed_origins', ['http://127.0.0.1:8000'])
            ->assertJsonPath('data.map_scope', 'granted')
            ->assertJsonPath('data.granted_maps_count', 1)
            ->assertJsonPath('data.editable_maps_count', 1)
            ->assertJsonPath('data.mall_map.mall_ref', 'niagara-city-mall')
            ->assertJsonPath('data.mall_map.status', 'ready')
            ->assertJsonPath('data.mall_map.visitor_ready', true)
            ->assertJsonPath('data.mall_map.published_map.id', $this->mallAPublished->id)
            ->assertJsonPath('data.mall_map.published_map.name', 'Niagara Main Published')
            ->assertJsonPath('data.mall_map.published_map.is_shop_editor', true);

        $body = $response->getContent();
        $this->assertStringNotContainsString($plain, $body);
        $this->assertStringNotContainsString($key->key_hash, $body);
    }

    public function test_a_sync_only_key_without_maps_read_still_authenticates_and_reports_missing_maps_read(): void
    {
        [, $plain] = app(ApiKeyIssuer::class)->issue(
            name: 'Niagara Sync Only',
            abilities: ['shops:sync'],
            mapIds: [$this->mallAPublished->id],
            mallId: 'mall-a-uuid',
        );

        $this->withToken($plain)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_id', 'mall-a-uuid')
            ->assertJsonPath('data.abilities', ['shops:sync'])
            ->assertJsonPath('data.mall_map.status', 'missing_maps_read')
            ->assertJsonPath('data.mall_map.visitor_ready', false)
            ->assertJsonPath('data.mall_map.published_map', null);
    }

    public function test_readiness_distinguishes_draft_only_no_origins_and_ungranted_maps_without_leaking(): void
    {
        $issuer = app(ApiKeyIssuer::class);

        // Key granted the published map but no allowed embed origins.
        [, $noOrigins] = $issuer->issue('No Origins', ['maps:read'], allowedOrigins: [], mapIds: [$this->mallAPublished->id]);
        $this->withToken($noOrigins)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_map.status', 'no_origins')
            ->assertJsonPath('data.mall_map.visitor_ready', false)
            ->assertJsonPath('data.mall_map.published_map.id', $this->mallAPublished->id);

        // Key granted ONLY a draft map for niagara-draft-mall reports draft_only.
        [, $draftGranted] = $issuer->issue('Draft Granted', ['maps:read'], allowedOrigins: ['http://127.0.0.1:8000'], mapIds: [$this->mallADraft->id]);
        $this->withToken($draftGranted)
            ->getJson('/api/v1/key?mall_ref=niagara-draft-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_map.status', 'draft_only')
            ->assertJsonPath('data.mall_map.visitor_ready', false)
            ->assertJsonPath('data.mall_map.published_map', null);

        // Key NOT granted niagara-city-mall OR niagara-draft-mall sees no_published_map for both (never leaks existence).
        [, $mallBKey] = $issuer->issue('Mall B Key', ['maps:read', 'shops:sync'], allowedOrigins: ['http://127.0.0.1:8000'], mapIds: [$this->mallBPublished->id], mallId: 'mall-b-uuid');
        $this->withToken($mallBKey)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_id', 'mall-b-uuid')
            ->assertJsonPath('data.mall_map.status', 'no_published_map')
            ->assertJsonPath('data.mall_map.published_map', null);

        $this->withToken($mallBKey)
            ->getJson('/api/v1/key?mall_ref=niagara-draft-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_map.status', 'no_published_map')
            ->assertJsonPath('data.mall_map.published_map', null);
    }

    public function test_a_key_bound_to_mall_b_exposes_its_true_mall_id_even_on_a_shared_map(): void
    {
        [, $sharedMallBKey] = app(ApiKeyIssuer::class)->issue(
            name: 'Mall B Shared',
            abilities: ['maps:read', 'shops:sync'],
            allowedOrigins: ['http://127.0.0.1:8000'],
            mapIds: [$this->mallAPublished->id],
            mallId: 'mall-b-uuid',
        );

        $this->withToken($sharedMallBKey)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_id', 'mall-b-uuid')
            ->assertJsonPath('data.editable_maps_count', 0)
            ->assertJsonPath('data.mall_map.published_map.is_shop_editor', false);
    }

    public function test_invalid_mall_ref_format_is_rejected_with_422(): void
    {
        [, $plain] = app(ApiKeyIssuer::class)->issue('Valid', ['maps:read'], mapIds: [$this->mallAPublished->id]);

        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=BAD_SLUG!')->assertUnprocessable();
    }
}

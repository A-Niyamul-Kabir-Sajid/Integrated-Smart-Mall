<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\EmbedService;
use App\Services\MapPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-194, decision D-030: a key reaches only the maps given to it, several
 * keys share a map, and administrators name, extend, limit, revoke and
 * re-issue keys without ever seeing a stored key again.
 */
class ApiKeyGrantTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $demo;

    private MallMap $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->demo = $this->pilotMap('demo-mall');
        $this->other = $this->pilotMap('other-mall');
    }

    public function test_a_key_reads_only_the_maps_given_to_it(): void
    {
        [, $plain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], mapIds: [$this->demo->id]);
        $otherSlug = Checkpoint::query()->where('mall_ref', 'other-mall')->where('checkpoint_code', 'G-C01')->value('public_slug');
        $demoSlug = Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', 'G-C01')->value('public_slug');
        $this->withToken($plain);

        $this->getJson('/api/v1/maps')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->demo->id);
        $this->getJson("/api/v1/maps/{$this->demo->id}")->assertOk();
        $this->getJson('/api/v1/malls/demo-mall')->assertOk();
        $this->getJson("/api/v1/checkpoints/{$demoSlug}")->assertOk();

        foreach (['', '/annotations', '/places', '/closures', '/routes?from=node:G-C01&to=unit:G-101'] as $path) {
            $this->getJson("/api/v1/maps/{$this->other->id}{$path}")->assertNotFound()->assertJsonPath('message', 'Map not found.');
        }
        $this->getJson('/api/v1/malls/other-mall')->assertNotFound();
        $this->getJson('/api/v1/malls/other-mall/routes?from=node:G-C01&to=unit:G-101')->assertNotFound();
        $this->getJson("/api/v1/checkpoints/{$otherSlug}")->assertNotFound()->assertJsonPath('reason', 'no_map');
        $this->postJson('/api/v1/embed-links', ['mall_ref' => 'other-mall'])->assertNotFound()->assertJsonPath('reason', 'no_map');
        $this->postJson('/api/v1/embed-links', ['map_id' => $this->other->id])->assertNotFound()->assertJsonPath('reason', 'no_map');
    }

    public function test_writing_keys_cannot_change_a_map_they_were_not_given(): void
    {
        [, $plain] = app(ApiKeyIssuer::class)->issue('Demo desk', ['maps:read', 'annotations:write', 'graph:write'], mapIds: [$this->demo->id]);
        $this->withToken($plain);

        $this->patchJson("/api/v1/maps/{$this->other->id}/edges", ['from' => 'G-C01', 'to' => 'G-N0001', 'status' => 'closed'])->assertNotFound();
        $this->deleteJson("/api/v1/maps/{$this->other->id}/annotations/ann-0001")->assertNotFound();
        $this->assertSame(0, $this->other->edges()->where('status', 'closed')->count());
    }

    public function test_one_key_with_several_maps_reads_each_and_several_keys_share_one_map(): void
    {
        [, $both] = app(ApiKeyIssuer::class)->issue('Group', ['maps:read'], mapIds: [$this->demo->id, $this->other->id]);
        [, $second] = app(ApiKeyIssuer::class)->issue('Kiosk', ['maps:read'], mapIds: [$this->demo->id]);

        $this->withToken($both)->getJson('/api/v1/maps')->assertJsonCount(2, 'data');
        $this->withToken($both)->getJson('/api/v1/malls/other-mall')->assertOk();
        // Both keys read the same map: the same nodes and places.
        $first = $this->withToken($both)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places');
        $this->assertSame($first, $this->withToken($second)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places'));
    }

    public function test_a_key_from_before_grants_still_reaches_every_map(): void
    {
        [$key, $plain] = $this->apiKey();

        $this->assertTrue($key->reachesEveryMap());
        $this->withToken($plain)->getJson('/api/v1/maps')->assertJsonCount(2, 'data');
        $this->withToken($plain)->getJson('/api/v1/malls/other-mall')->assertOk();
    }

    public function test_a_new_version_of_a_malls_map_is_given_to_the_keys_of_that_mall(): void
    {
        [$key, $plain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], mapIds: [$this->demo->id]);

        $version = $this->pilotMap('demo-mall');

        $this->assertFalse($this->demo->fresh()->isPublished());
        $this->assertEqualsCanonicalizing([$this->demo->id, $version->id], $key->maps()->pluck('mall_maps.id')->all());
        $this->withToken($plain)->getJson('/api/v1/malls/demo-mall')->assertOk()->assertJsonPath('data.id', $version->id);
        // Nothing is given across malls.
        $this->assertFalse($key->fresh()->allows($this->other));
    }

    public function test_an_open_embedded_map_ends_when_its_map_is_taken_from_the_key(): void
    {
        [$key] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], null, ['http://127.0.0.1:8000'], [$this->demo->id, $this->other->id]);
        $token = app(EmbedService::class)->token($key, $this->demo);
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->demo))->assertOk();

        app(ApiKeyIssuer::class)->setMaps($key, [$this->other->id]);

        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->demo))->assertUnauthorized();
    }

    public function test_an_administrator_creates_a_key_for_chosen_maps_and_a_mall(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.api-keys.store'), ['name' => 'Niagara City Mall', 'abilities' => ['maps:read']])->assertSessionHasErrors(['maps' => 'Choose at least one map.']);
        $this->post(route('admin.api-keys.store'), ['name' => 'Niagara City Mall', 'maps' => ['no-such-map'], 'abilities' => ['maps:read']])->assertSessionHasErrors('maps.0');
        $this->post(route('admin.api-keys.store'), ['maps' => [$this->demo->id], 'abilities' => ['maps:read']])->assertSessionHasErrors(['name' => 'Give the name of the mall the key is for.']);
        $this->assertDatabaseCount('api_keys', 0);

        $this->post(route('admin.api-keys.store'), [
            'name' => 'Niagara City Mall', 'maps' => [$this->other->id, $this->demo->id], 'abilities' => ['maps:read', 'graph:write'], 'expires_in_days' => 30,
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHas('status', 'Key for “Niagara City Mall” created. Copy it now: it is shown only once.');
        $key = ApiKey::query()->sole();
        $this->assertSame(['maps:read', 'graph:write'], $key->abilities);
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $key->grantedMapIds());

        // The new key is shown once with a copy button; afterwards only its start, which copies too.
        $plain = session('new_key');
        $this->get(route('admin.api-keys.index'))->assertSee('data-copy="'.$plain.'"', false);
        $this->get(route('admin.api-keys.index'))->assertDontSee($plain)->assertSee('data-copy="'.$key->prefix.'"', false)
            ->assertSee(route('admin.maps.show', $this->demo))->assertSee('Niagara City Mall');
    }

    public function test_renaming_the_mall_of_a_key_keeps_its_maps_and_its_key(): void
    {
        [$key, $plain] = app(ApiKeyIssuer::class)->issue('Niagra', ['maps:read'], mapIds: [$this->demo->id]);
        $hash = $key->key_hash;

        $this->actingAs(User::factory()->create())->patch(route('admin.api-keys.rename', $key), ['name' => 'Niagara City Mall'])
            ->assertSessionHas('status', 'The key of “Niagra” is now named “Niagara City Mall”. Its maps and its key did not change.');
        $this->patch(route('admin.api-keys.rename', $key), ['name' => ''])->assertSessionHasErrors('name');

        $key->refresh();
        $this->assertSame(['Niagara City Mall', $hash, [$this->demo->id]], [$key->name, $key->key_hash, $key->grantedMapIds()]);
        $this->withToken($plain)->getJson('/api/v1/malls/demo-mall')->assertOk();
    }

    public function test_an_administrator_changes_the_maps_and_abilities_of_a_key(): void
    {
        [$key, $plain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], mapIds: [$this->demo->id]);
        $this->actingAs(User::factory()->create());

        $this->patch(route('admin.api-keys.maps', $key), ['maps' => []])->assertSessionHasErrors(['maps' => 'Choose at least one map.']);
        $this->patch(route('admin.api-keys.maps', $key), ['maps' => [$this->other->id]])->assertSessionHas('status');
        $this->withToken($plain)->getJson('/api/v1/malls/demo-mall')->assertNotFound();
        $this->withToken($plain)->getJson('/api/v1/malls/other-mall')->assertOk();

        $this->patch(route('admin.api-keys.abilities', $key), ['abilities' => []])->assertSessionHasErrors(['abilities' => 'A key needs at least one ability.']);
        $this->patch(route('admin.api-keys.abilities', $key), ['abilities' => ['admin:all']])->assertSessionHasErrors('abilities.0');
        $this->withToken($plain)->patchJson("/api/v1/maps/{$this->other->id}/edges", ['from' => 'G-C01', 'to' => 'G-N0001', 'status' => 'closed'])->assertForbidden();
        $this->patch(route('admin.api-keys.abilities', $key), ['abilities' => ['maps:read', 'graph:write']])->assertSessionHas('status');
        $this->assertSame(['maps:read', 'graph:write'], $key->fresh()->abilities);
    }

    public function test_extending_keeps_the_same_key_and_brings_back_an_expired_one(): void
    {
        $this->travelTo(now()->startOfDay());
        [$key, $plain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], now()->addDays(10), mapIds: [$this->demo->id]);
        $hash = $key->key_hash;
        $this->actingAs(User::factory()->create());

        $this->patch(route('admin.api-keys.extend', $key), ['days' => '30'])->assertSessionHasNoErrors();
        $this->assertTrue($key->fresh()->expires_at->equalTo(now()->addDays(40)));

        $this->travel(41)->days();
        $this->withToken($plain)->getJson('/api/v1/maps')->assertUnauthorized();
        $this->get(route('admin.api-keys.index'))->assertSee('expired');
        // An expired key extends from today, with the same secret.
        $this->patch(route('admin.api-keys.extend', $key), ['days' => '90'])->assertSessionHasNoErrors();
        $this->assertTrue($key->fresh()->expires_at->equalTo(now()->addDays(90)));
        $this->assertSame($hash, $key->fresh()->key_hash);
        $this->withToken($plain)->getJson('/api/v1/maps')->assertOk();

        $this->patch(route('admin.api-keys.extend', $key), ['days' => 'never'])->assertSessionHas('status', '“Demo mall” no longer expires. The key did not change.');
        $this->assertNull($key->fresh()->expires_at);
        $this->patch(route('admin.api-keys.extend', $key), ['days' => '12'])->assertSessionHasErrors('days');
    }

    public function test_a_revoked_key_stays_refused_and_re_issuing_makes_a_new_one_with_its_settings(): void
    {
        [$old, $oldPlain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read', 'graph:write'], now()->addDays(30), ['https://mall.example'], [$this->demo->id, $this->other->id]);
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.api-keys.reissue', $old))->assertSessionHasErrors(['key' => '“Demo mall” is still active: revoke it first, or extend it.']);
        $this->post(route('admin.api-keys.revoke', $old))->assertSessionHas('status');

        // A revoked key cannot be extended or changed back into use.
        $this->patch(route('admin.api-keys.extend', $old), ['days' => '30'])->assertSessionHasErrors(['days' => '“Demo mall” is revoked: re-issue it instead.']);
        $this->patch(route('admin.api-keys.maps', $old), ['maps' => [$this->demo->id]])->assertSessionHasErrors('maps');
        $this->patch(route('admin.api-keys.abilities', $old), ['abilities' => ['maps:read']])->assertSessionHasErrors('abilities');
        $this->assertNotNull($old->fresh()->revoked_at);

        $this->post(route('admin.api-keys.reissue', $old))->assertRedirect(route('admin.api-keys.index'))->assertSessionHas('new_key');
        $newPlain = session('new_key');
        $new = ApiKey::query()->whereKeyNot($old->id)->sole();
        $this->assertNotSame($oldPlain, $newPlain);
        $this->assertSame($old->id, $new->reissued_from_id);
        $this->assertSame(['Demo mall', ['maps:read', 'graph:write'], ['https://mall.example']], [$new->name, $new->abilities, $new->origins()]);
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $new->grantedMapIds());
        $this->assertTrue($new->expires_at->between(now()->addDays(29), now()->addDays(31)));

        $this->withToken($oldPlain)->getJson('/api/v1/maps')->assertUnauthorized();
        $this->withToken($newPlain)->getJson('/api/v1/maps')->assertOk()->assertJsonCount(2, 'data');
        $this->get(route('admin.api-keys.index'))->assertSee('replaces <code>'.$old->prefix.'…</code>', false);
    }

    public function test_the_maps_page_lists_the_malls_given_each_published_map_in_order(): void
    {
        $issuer = app(ApiKeyIssuer::class);
        $issuer->issue('Niagara City Mall', ['maps:read'], mapIds: [$this->demo->id]);
        $this->travel(1)->minutes();
        $issuer->issue('Kiosk app', ['maps:read'], mapIds: [$this->demo->id, $this->other->id]);
        [$revoked] = $issuer->issue('Old partner', ['maps:read'], mapIds: [$this->demo->id]);
        $issuer->revoke($revoked);
        $issuer->issue('Expired partner', ['maps:read'], now()->subDay(), mapIds: [$this->demo->id]);
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('admin.maps.index'))->assertOk()->getContent();
        preg_match_all('#<tr data-search="[^"]*'.$this->demo->id.'.*?<ol class="recipients"[^>]*>(.*?)</ol>#s', $html, $lists);
        $this->assertSame(['Niagara City Mall', 'Kiosk app'], array_map('trim', preg_match_all('#<li>(.*?)</li>#s', $lists[1][0] ?? '', $items) ? $items[1] : []));

        // A draft map lists no malls.
        app(MapPublisher::class)->unpublish($this->other);
        preg_match('#<tr data-search="[^"]*'.$this->other->id.'.*?</tr>#s', $this->get(route('admin.maps.index'))->getContent(), $row);
        $this->assertStringContainsString('draft', $row[0]);
        $this->assertStringNotContainsString('class="recipients"', $row[0]);
    }

    public function test_the_command_creates_a_key_for_chosen_maps(): void
    {
        $this->artisan('api-key:create', ['name' => 'Demo mall', '--map' => [$this->demo->id]])
            ->expectsOutputToContain('Maps: Pilot mall')
            ->assertSuccessful();
        $this->assertSame([$this->demo->id], ApiKey::query()->sole()->grantedMapIds());

        $this->artisan('api-key:create', ['name' => 'Typo', '--map' => ['no-such-map']])->expectsOutputToContain('Choose maps from the list.')->assertFailed();
    }

    public function test_a_key_with_shops_sync_names_its_mall_by_id_which_stays_when_the_mall_is_renamed(): void
    {
        $this->actingAs(User::factory()->create());
        $mallId = '9b0d6f4e-0000-4000-8000-00000000000a';

        $this->post(route('admin.api-keys.store'), ['name' => 'Niagara City Mall', 'maps' => [$this->demo->id], 'abilities' => ['maps:read', 'shops:sync']])
            ->assertSessionHasErrors(['mall_id' => 'A key with shops:sync needs the Smart Mall app mall id it serves.']);
        $this->post(route('admin.api-keys.store'), ['name' => 'Niagara City Mall', 'maps' => [$this->demo->id], 'abilities' => ['shops:sync'], 'mall_id' => 'not an id!'])
            ->assertSessionHasErrors('mall_id');
        $this->assertDatabaseCount('api_keys', 0);

        $this->post(route('admin.api-keys.store'), ['name' => 'Niagara City Mall', 'maps' => [$this->demo->id, $this->other->id], 'abilities' => ['maps:read', 'shops:sync'], 'mall_id' => $mallId])
            ->assertRedirect(route('admin.api-keys.index'));
        $key = ApiKey::query()->sole();
        $this->assertSame([$mallId, ['maps:read', 'shops:sync']], [$key->mall_id, $key->abilities]);
        $this->get(route('admin.api-keys.index'))->assertSee($mallId)->assertSee('shops:sync')->assertSee('Smart Mall app mall id');

        // Renaming the mall keeps its id, its maps and its key; the id may be corrected.
        $hash = $key->key_hash;
        $this->patch(route('admin.api-keys.rename', $key), ['name' => 'Niagara Mall'])->assertSessionHasNoErrors();
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => ''])->assertSessionHasErrors('mall_id');
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-42'])->assertSessionHas('status', '“Niagara Mall” serves mall mall-42. The key did not change.');
        $key->refresh();
        $this->assertSame(['Niagara Mall', 'mall-42', $hash], [$key->name, $key->mall_id, $key->key_hash]);
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $key->grantedMapIds());

        // shops:sync cannot be added to a key without a mall id; a re-issued key keeps the id.
        [$plainKey] = app(ApiKeyIssuer::class)->issue('Reader', ['maps:read'], mapIds: [$this->demo->id]);
        $this->patch(route('admin.api-keys.abilities', $plainKey), ['abilities' => ['maps:read', 'shops:sync']])->assertSessionHasErrors('abilities');
        $this->assertSame(['maps:read'], $plainKey->refresh()->abilities);
        app(ApiKeyIssuer::class)->revoke($key);
        [$reissued] = app(ApiKeyIssuer::class)->reissue($key->refresh());
        $this->assertSame(['mall-42', ['maps:read', 'shops:sync']], [$reissued->mall_id, $reissued->abilities]);
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-43'])->assertSessionHasErrors('mall_id');
    }

    public function test_the_command_creates_a_shops_sync_key_for_a_mall(): void
    {
        $this->artisan('api-key:create', ['name' => 'Demo mall', '--ability' => ['shops:sync'], '--map' => [$this->demo->id]])
            ->expectsOutputToContain('A key with shops:sync needs the Smart Mall app mall id it serves.')->assertFailed();
        $this->artisan('api-key:create', ['name' => 'Demo mall', '--ability' => ['maps:read', 'shops:sync'], '--map' => [$this->demo->id], '--mall-id' => 'mall-42'])
            ->expectsOutputToContain('Smart Mall app mall: mall-42')->assertSuccessful();
        $this->assertSame('mall-42', ApiKey::query()->sole()->mall_id);
    }

    public function test_guests_cannot_manage_keys(): void
    {
        [$key] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], mapIds: [$this->demo->id]);

        $this->patch(route('admin.api-keys.rename', $key), ['name' => 'Taken'])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.maps', $key), ['maps' => [$this->other->id]])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.abilities', $key), ['abilities' => ['graph:write']])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-42'])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.extend', $key), ['days' => 'never'])->assertRedirect(route('login'));
        $this->post(route('admin.api-keys.reissue', $key))->assertRedirect(route('login'));

        $key->refresh();
        $this->assertSame(['Demo mall', ['maps:read'], [$this->demo->id], null, null], [$key->name, $key->abilities, $key->grantedMapIds(), $key->expires_at, $key->mall_id]);
    }
}

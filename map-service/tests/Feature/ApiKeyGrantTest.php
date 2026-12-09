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

        // The new key is shown once in the banner; afterwards the raw key stays out of HTML and copies via the authenticated copy endpoint.
        $plain = session('new_key');
        $this->get(route('admin.api-keys.index'))->assertSee('data-copy="'.$plain.'"', false);
        $this->get(route('admin.api-keys.index'))->assertDontSee($plain)->assertSee('data-copy-url="'.route('admin.api-keys.copy', $key).'"', false)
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

    public function test_a_revoked_key_is_refused_and_re_issuing_reactivates_the_previous_key_with_row_message(): void
    {
        [$old, $oldPlain] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read', 'graph:write'], now()->addDays(30), ['https://mall.example'], [$this->demo->id, $this->other->id]);
        $oldHash = $old->key_hash;
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.api-keys.reissue', $old))->assertSessionHasErrors(['key' => '“Demo mall” is still active: revoke it first, or extend it.']);
        $this->post(route('admin.api-keys.revoke', $old))->assertSessionHas('status');

        // A revoked key cannot be extended or changed while revoked.
        $this->patch(route('admin.api-keys.extend', $old), ['days' => '30'])->assertSessionHasErrors(['days' => '“Demo mall” is revoked: re-issue it instead.']);
        $this->patch(route('admin.api-keys.maps', $old), ['maps' => [$this->demo->id]])->assertSessionHasErrors('maps');
        $this->patch(route('admin.api-keys.abilities', $old), ['abilities' => ['maps:read']])->assertSessionHasErrors('abilities');
        $this->assertNotNull($old->fresh()->revoked_at);
        $this->withToken($oldPlain)->getJson('/api/v1/maps')->assertUnauthorized();

        // Re-issuing does NOT create a new key: it reactivates the existing key and shows the message below its row.
        $response = $this->post(route('admin.api-keys.reissue', $old))
            ->assertRedirect(route('admin.api-keys.index'))
            ->assertSessionMissing('new_key')
            ->assertSessionMissing('status')
            ->assertSessionHas('reissued_key_id', $old->id)
            ->assertSessionHas('reissued_status');

        $this->assertDatabaseCount('api_keys', 1);
        $reissued = $old->fresh();
        $this->assertNull($reissued->revoked_at);
        $this->assertSame($oldHash, $reissued->key_hash);
        $this->assertSame(['Demo mall', ['maps:read', 'graph:write'], ['https://mall.example']], [$reissued->name, $reissued->abilities, $reissued->origins()]);
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $reissued->grantedMapIds());
        $this->assertTrue($reissued->expires_at->between(now()->addDays(29), now()->addDays(31)));

        // The previous API key works again immediately.
        $this->withToken($oldPlain)->getJson('/api/v1/maps')->assertOk()->assertJsonCount(2, 'data');

        // Follow the redirect and verify the message sits right below that key's row (not in the top flash or a new-key card).
        $html = $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertDontSee('Open map')
            ->getContent();
        $xpath = $this->xpath($html);
        $this->assertSame(0, $xpath->query("//div[@id='new-key-card']")->length);
        $this->assertSame(0, $xpath->query("//main/div[contains(@class, 'flash')]")->length);
        $inlineRow = $xpath->query("//tbody[@id='key-rows']/tr[@data-key-row='{$old->id}']/following-sibling::tr[1][@id='reissued-key-row' and @data-key-detail='{$old->id}']")->item(0);
        $this->assertNotNull($inlineRow);
        $this->assertStringContainsString("Key “Demo mall” re-issued. The previous API key ({$old->prefix}…) is active again", $inlineRow->textContent);

        // Granted maps in the row and inside the inline editor are directly clickable links into the 3D editor without a separate Open map link.
        $mapLinks = $xpath->query("//tbody[@id='key-rows']/tr[@data-key-row='{$old->id}']//a[contains(@class, 'ak-map-link')]");
        $this->assertSame(2, $mapLinks->length);
        $hrefs = [$mapLinks->item(0)->getAttribute('href'), $mapLinks->item(1)->getAttribute('href')];
        $this->assertEqualsCanonicalizing([route('admin.maps.show', $this->demo), route('admin.maps.show', $this->other)], $hrefs);

        $editorMapLinks = $xpath->query("//tr[@id='key-editor-{$old->id}']//a[contains(@class, 'ak-map-check-link')]");
        $this->assertSame(2, $editorMapLinks->length);
        $this->assertEqualsCanonicalizing(
            [route('admin.maps.show', $this->demo), route('admin.maps.show', $this->other)],
            [$editorMapLinks->item(0)->getAttribute('href'), $editorMapLinks->item(1)->getAttribute('href')],
        );
        $this->assertSame(
            1,
            $xpath->query("//tbody[@id='key-rows']/tr[@data-key-row='{$old->id}']//button[@data-key-edit-toggle='{$old->id}']")->length,
        );

        // Re-issuing an expired key also keeps the same key and restores its original lifetime from now.
        $this->travel(40)->days();
        $this->withToken($oldPlain)->getJson('/api/v1/maps')->assertUnauthorized();
        $this->post(route('admin.api-keys.reissue', $old))->assertRedirect(route('admin.api-keys.index'))->assertSessionHas('reissued_key_id', $old->id);
        $this->assertDatabaseCount('api_keys', 1);
        $this->assertSame($oldHash, $old->fresh()->key_hash);
        $this->assertTrue($old->fresh()->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->withToken($oldPlain)->getJson('/api/v1/maps')->assertOk()->assertJsonCount(2, 'data');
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
        $this->get(route('admin.api-keys.index'))->assertSee($mallId)->assertSee('shops:sync')->assertSee('Smart Mall mall ID');

        // Renaming the mall keeps its id, its maps and its key; the id may be corrected.
        $hash = $key->key_hash;
        $this->patch(route('admin.api-keys.rename', $key), ['name' => 'Niagara Mall'])->assertSessionHasNoErrors();
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => ''])->assertSessionHasErrors('mall_id');
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-42'])->assertSessionHas('status', '“Niagara Mall” serves mall mall-42. The key did not change.');
        $key->refresh();
        $this->assertSame(['Niagara Mall', 'mall-42', $hash], [$key->name, $key->mall_id, $key->key_hash]);
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $key->grantedMapIds());

        // shops:sync cannot be added to a key without a mall id; a revoked key refuses mall-id edits, and re-issuing keeps the same key and id.
        [$plainKey] = app(ApiKeyIssuer::class)->issue('Reader', ['maps:read'], mapIds: [$this->demo->id]);
        $this->patch(route('admin.api-keys.abilities', $plainKey), ['abilities' => ['maps:read', 'shops:sync']])->assertSessionHasErrors('abilities');
        $this->assertSame(['maps:read'], $plainKey->refresh()->abilities);
        app(ApiKeyIssuer::class)->revoke($key);
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-43'])->assertSessionHasErrors('mall_id');
        $reissued = app(ApiKeyIssuer::class)->reissue($key->refresh());
        $this->assertSame([$key->id, 'mall-42', ['maps:read', 'shops:sync']], [$reissued->id, $reissued->mall_id, $reissued->abilities]);
    }

    public function test_the_command_creates_a_shops_sync_key_for_a_mall(): void
    {
        $this->artisan('api-key:create', ['name' => 'Demo mall', '--ability' => ['shops:sync'], '--map' => [$this->demo->id]])
            ->expectsOutputToContain('A key with shops:sync needs the Smart Mall app mall id it serves.')->assertFailed();
        $this->artisan('api-key:create', ['name' => 'Demo mall', '--ability' => ['maps:read', 'shops:sync'], '--map' => [$this->demo->id], '--mall-id' => 'mall-42'])
            ->expectsOutputToContain('Smart Mall app mall: mall-42')->assertSuccessful();
        $this->assertSame('mall-42', ApiKey::query()->sole()->mall_id);
    }

    public function test_a_revoked_or_expired_key_can_be_deleted_but_an_active_one_cannot(): void
    {
        $issuer = app(ApiKeyIssuer::class);
        [$active, $activePlain] = $issuer->issue('Active mall', ['maps:read'], mapIds: [$this->demo->id]);
        [$revoked] = $issuer->issue('Old partner', ['maps:read'], mapIds: [$this->demo->id, $this->other->id]);
        [$expired] = $issuer->issue('Expired partner', ['maps:read'], now()->subDay(), mapIds: [$this->other->id]);
        $issuer->revoke($revoked);
        // A key re-issued from the revoked one only forgets what it replaced.
        $successor = ApiKey::query()->findOrFail($issuer->issue('Successor', ['maps:read'], mapIds: [$this->demo->id])[0]->id);
        $successor->forceFill(['reissued_from_id' => $revoked->id])->save();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertSee('Delete the key of Old partner', false)
            ->assertSee('Delete the key of Expired partner', false)
            ->assertDontSee('Delete the key of Active mall', false);

        $this->delete(route('admin.api-keys.destroy', $active))
            ->assertSessionHasErrors(['key' => '“Active mall” is still active: revoke it first, then delete it.']);
        $this->assertNotNull($active->fresh());
        $this->withToken($activePlain)->getJson('/api/v1/maps')->assertOk();

        $this->delete(route('admin.api-keys.destroy', $revoked))
            ->assertRedirect(route('admin.api-keys.index'))
            ->assertSessionHas('status', "Key “Old partner” ({$revoked->prefix}…) deleted. Its maps are kept.");
        $this->delete(route('admin.api-keys.destroy', $expired))->assertRedirect(route('admin.api-keys.index'));

        $this->assertNull($revoked->fresh());
        $this->assertNull($expired->fresh());
        $this->assertDatabaseMissing('api_key_map', ['api_key_id' => $revoked->id]);
        $this->assertDatabaseMissing('api_key_map', ['api_key_id' => $expired->id]);
        $this->assertNull($successor->fresh()->reissued_from_id);
        $this->assertNotNull($this->demo->fresh());
        $this->assertNotNull($this->other->fresh());
        $this->assertSame([$this->demo->id], $active->fresh()->grantedMapIds());
    }

    public function test_guests_cannot_manage_keys(): void
    {
        [$key] = app(ApiKeyIssuer::class)->issue('Demo mall', ['maps:read'], mapIds: [$this->demo->id]);
        [$revoked] = app(ApiKeyIssuer::class)->issue('Old partner', ['maps:read'], mapIds: [$this->demo->id]);
        app(ApiKeyIssuer::class)->revoke($revoked);
        $this->delete(route('admin.api-keys.destroy', $revoked))->assertRedirect(route('login'));
        $this->assertNotNull($revoked->fresh());

        $this->patch(route('admin.api-keys.rename', $key), ['name' => 'Taken'])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.maps', $key), ['maps' => [$this->other->id]])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.abilities', $key), ['abilities' => ['graph:write']])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.mall-id', $key), ['mall_id' => 'mall-42'])->assertRedirect(route('login'));
        $this->patch(route('admin.api-keys.extend', $key), ['days' => 'never'])->assertRedirect(route('login'));
        $this->post(route('admin.api-keys.reissue', $key))->assertRedirect(route('login'));

        $key->refresh();
        $this->assertSame(['Demo mall', ['maps:read'], [$this->demo->id], null, null], [$key->name, $key->abilities, $key->grantedMapIds(), $key->expires_at, $key->mall_id]);
    }

    public function test_create_key_form_renders_grouped_sections_all_abilities_and_copy_api_key_control(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertSee('Recipient name')
            ->assertSee('Expires after (days)')
            ->assertSee('Leave empty to create a key with no expiry.')
            ->assertSee('Maps this key can use')
            ->assertSee('No maps match your search.')
            ->assertSee('Permissions')
            ->assertSee('Read maps')
            ->assertSee('Manage signs and advertisements')
            ->assertSee('Manage walkway closures')
            ->assertSee('Sync mall shops')
            ->assertSee('Sync mall facilities')
            ->assertSee('Sync mall displays')
            ->assertSee('Smart Mall mall ID')
            ->assertSee('Account → Malls you administer → Facilities')
            ->assertSee('Allowed embed sites')
            ->assertSee('Create key')
            ->getContent();

        $xpath = $this->xpath($html);
        // Every ability in ApiKey::ABILITIES is rendered inside #create-key, with only maps:read checked by default.
        $boxes = $xpath->query("//form[@id='create-key']//input[@name='abilities[]']");
        $rendered = [];
        $checked = [];
        foreach ($boxes as $box) {
            $rendered[] = $box->getAttribute('value');
            if ($box->hasAttribute('checked')) {
                $checked[] = $box->getAttribute('value');
            }
        }
        $this->assertSame(array_keys(ApiKey::ABILITIES), $rendered);
        $this->assertSame(['maps:read'], $checked);

        // Creating a read-only key does not expand permissions and exposes Copy API key once.
        $this->post(route('admin.api-keys.store'), [
            '_create_key' => '1',
            'name' => 'Read Only Kiosk',
            'maps' => [$this->demo->id],
            'abilities' => ['maps:read'],
            'allowed_origins' => 'http://127.0.0.1:8000',
        ])->assertRedirect(route('admin.api-keys.index'));

        $plain = session('new_key');
        $key = ApiKey::query()->sole();
        $this->assertSame(['maps:read'], $key->abilities);
        $this->assertNull($key->mall_id);

        $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertSee('Copy API key')
            ->assertSee('data-copy="'.$plain.'"', false);
        // On reload, the raw key is NOT embedded in HTML; instead logged-in admins copy it via the authenticated copy endpoint.
        $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertDontSee($plain)
            ->assertSee('data-copy-url="'.route('admin.api-keys.copy', $key).'"', false)
            ->assertSee('API key:');

        $this->postJson(route('admin.api-keys.copy', $key))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['key' => $plain]);

        // Legacy hash-only keys show their prefix and return 404 from the full-key copy endpoint.
        $key->forceFill(['key_encrypted' => null])->save();
        $this->get(route('admin.api-keys.index'))->assertOk()
            ->assertDontSee($plain)
            ->assertSee('Key prefix:')
            ->assertSee('data-copy="'.$key->prefix.'"', false);
        $this->postJson(route('admin.api-keys.copy', $key))->assertNotFound();

        // Regenerating a legacy key gives it a fresh copyable 44-char key while keeping its settings.
        $this->post(route('admin.api-keys.regenerate', $key))
            ->assertRedirect(route('admin.api-keys.index'))
            ->assertSessionHas('new_key');
        $regenerated = session('new_key');
        $this->assertNotSame($plain, $regenerated);
        $this->assertSame(44, strlen($regenerated));
        $this->assertSame($regenerated, $key->fresh()->plainKey());
        $this->assertSame(['maps:read'], $key->fresh()->abilities);

        $this->postJson(route('admin.api-keys.copy', $key))
            ->assertOk()
            ->assertJson(['key' => $regenerated]);

        // Unauthenticated callers cannot copy any API key.
        auth()->logout();
        $this->postJson(route('admin.api-keys.copy', $key))->assertUnauthorized();
    }

    public function test_create_key_form_enforces_mall_sync_rules_and_restores_all_entered_values_on_validation_failure(): void
    {
        $this->actingAs(User::factory()->create());
        $mallUuid = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';

        // Every mall-scoped sync ability requires mall_id, while non-mall abilities do not.
        foreach (ApiKey::MALL_ABILITIES as $mallAbility) {
            $this->post(route('admin.api-keys.store'), [
                '_create_key' => '1',
                'name' => 'Mall Sync App',
                'maps' => [$this->demo->id],
                'abilities' => ['maps:read', $mallAbility],
            ])->assertSessionHasErrors('mall_id');
        }
        $this->assertDatabaseCount('api_keys', 0);

        // Failed validation restores recipient, expiry, origins, mall ID, permissions, and selected maps,
        // and reflects the mall ID requirement beside the affected field.
        $response = $this->from(route('admin.api-keys.index'))->followingRedirects()->post(route('admin.api-keys.store'), [
            '_create_key' => '1',
            'name' => 'Niagara Sync Service',
            'expires_in_days' => '45',
            'maps' => [$this->demo->id, $this->other->id],
            'abilities' => ['maps:read', 'facilities:sync', 'displays:sync'],
            'mall_id' => '',
            'allowed_origins' => "http://127.0.0.1:8000\nhttps://mall.example",
        ]);

        $response->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame('Niagara Sync Service', $xpath->query("//input[@id='create-key-name']")->item(0)?->getAttribute('value'));
        $this->assertSame('45', $xpath->query("//input[@id='create-key-expires']")->item(0)?->getAttribute('value'));
        $this->assertSame("http://127.0.0.1:8000\nhttps://mall.example", trim((string) $xpath->query("//textarea[@id='create-key-origins']")->item(0)?->textContent));
        $this->assertSame('true', $xpath->query("//input[@id='create-key-mall-id']")->item(0)?->getAttribute('aria-invalid'));
        $this->assertSame(1, $xpath->query("//p[@id='create-key-mall-id-error']")->length);
        $this->assertStringContainsString('Required for facilities:sync, displays:sync', (string) $xpath->query("//span[@id='create-key-mall-id-req']")->item(0)?->textContent);

        $checkedMaps = [];
        foreach ($xpath->query("//form[@id='create-key']//input[@name='maps[]' and @checked]") as $box) {
            $checkedMaps[] = $box->getAttribute('value');
        }
        $this->assertEqualsCanonicalizing([$this->demo->id, $this->other->id], $checkedMaps);

        $checkedAbilities = [];
        foreach ($xpath->query("//form[@id='create-key']//input[@name='abilities[]' and @checked]") as $box) {
            $checkedAbilities[] = $box->getAttribute('value');
        }
        $this->assertSame(['maps:read', 'facilities:sync', 'displays:sync'], $checkedAbilities);

        // Providing the full UUID succeeds and stores only the chosen permissions.
        $this->post(route('admin.api-keys.store'), [
            '_create_key' => '1',
            'name' => 'Niagara Sync Service',
            'expires_in_days' => '45',
            'maps' => [$this->demo->id, $this->other->id],
            'abilities' => ['maps:read', 'facilities:sync', 'displays:sync'],
            'mall_id' => $mallUuid,
            'allowed_origins' => "http://127.0.0.1:8000\nhttps://mall.example",
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHasNoErrors();

        $key = ApiKey::query()->sole();
        $this->assertSame($mallUuid, $key->mall_id);
        $this->assertSame(['maps:read', 'facilities:sync', 'displays:sync'], $key->abilities);
        $this->assertSame(['http://127.0.0.1:8000', 'https://mall.example'], $key->origins());
    }

    public function test_unchecking_the_only_map_and_submitting_restores_zero_selected_maps_with_inline_error(): void
    {
        $this->other->delete();
        $this->actingAs(User::factory()->create());

        $response = $this->from(route('admin.api-keys.index'))->followingRedirects()->post(route('admin.api-keys.store'), [
            '_create_key' => '1',
            'name' => 'No Maps Key',
            'abilities' => ['maps:read'],
            'allowed_origins' => '',
        ]);

        $response->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(0, $xpath->query("//form[@id='create-key']//input[@name='maps[]' and @checked]")->length);
        $this->assertSame(1, $xpath->query("//p[@id='create-key-maps-error']")->length);
        $this->assertSame('', trim((string) $xpath->query("//textarea[@id='create-key-origins']")->item(0)?->textContent));
    }

    public function test_key_rows_have_one_edit_button_preserve_mall_id_save_atomically_and_label_prefix_copy_accurately(): void
    {
        $issuer = app(ApiKeyIssuer::class);
        $mallUuid = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        $expiry = now()->addDays(25)->startOfSecond();

        [$withMall, $plainWithMall] = $issuer->issue(
            'Niagara Sync Key',
            ['maps:read', 'shops:sync'],
            $expiry,
            ['http://127.0.0.1:8000'],
            [$this->demo->id],
            $mallUuid,
        );
        [$withoutMall] = $issuer->issue(
            'Kiosk Reader',
            ['maps:read'],
            null,
            ['http://127.0.0.1:8000'],
            [$this->other->id],
            null,
        );
        $origHash = $withMall->key_hash;

        // Simulate a legacy hash-only row on $withoutMall while keeping encrypted full-key copy on $withMall.
        $withoutMall->forceFill(['key_encrypted' => null])->save();

        $this->actingAs(User::factory()->create());

        $html = $this->get(route('admin.api-keys.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        // Each collapsed row has exactly ONE Edit button, NO old inline pencils or <details> editors, and NO Revoke button in the summary row.
        foreach ([$withMall, $withoutMall] as $rowKey) {
            $summaryXpath = "//tbody[@id='key-rows']/tr[@data-key-row='{$rowKey->id}']";
            $this->assertSame(1, $xpath->query("{$summaryXpath}//button[@data-key-edit-toggle='{$rowKey->id}']")->length);
            $this->assertSame(0, $xpath->query("{$summaryXpath}//details")->length);
            $this->assertSame(0, $xpath->query("{$summaryXpath}//button[contains(@class, 'edit-name')]")->length);
            $this->assertSame(0, $xpath->query("{$summaryXpath}//button[normalize-space()='Revoke']")->length);

            // Revoke lives inside the expanded inline panel as a separate destructive form.
            $this->assertSame(1, $xpath->query("//tr[@id='key-editor-{$rowKey->id}']//form[contains(@action, '/revoke')]//button[normalize-space()='Revoke']")->length);
        }

        // Encrypted-backed key ($withMall) labels "API key:", never embeds raw secret in HTML, and copies via authenticated copy URL.
        $this->assertStringNotContainsString($plainWithMall, $html);
        $fullCode = $xpath->query("//code[@id='key-prefix-{$withMall->id}']")->item(0);
        $this->assertNotNull($fullCode);
        $this->assertSame(route('admin.api-keys.copy', $withMall), $fullCode->getAttribute('data-copy-url'));
        $this->assertSame('API key copied to clipboard.', $fullCode->getAttribute('data-copied'));
        $this->postJson(route('admin.api-keys.copy', $withMall))
            ->assertOk()
            ->assertJson(['key' => $plainWithMall]);

        // Legacy hash-only row ($withoutMall) labels "Key prefix:", excludes ellipsis from copyable text and data-copy, and announces "Prefix copied".
        $prefixCode = $xpath->query("//code[@id='key-prefix-{$withoutMall->id}']")->item(0);
        $this->assertNotNull($prefixCode);
        $this->assertSame($withoutMall->prefix, $prefixCode->textContent);
        $this->assertSame($withoutMall->prefix, $prefixCode->getAttribute('data-copy'));
        $this->assertSame('Prefix copied', $prefixCode->getAttribute('data-copied'));
        $this->assertStringNotContainsString('…', $prefixCode->textContent);

        // Mall ID input is pre-filled with the complete persisted value for $withMall, and empty with "Full mall ID" placeholder for $withoutMall.
        $mallInputA = $xpath->query("//input[@id='key-edit-mall-id-{$withMall->id}']")->item(0);
        $mallInputB = $xpath->query("//input[@id='key-edit-mall-id-{$withoutMall->id}']")->item(0);
        $this->assertSame($mallUuid, $mallInputA?->getAttribute('value'));
        $this->assertSame($mallUuid, $mallInputA?->getAttribute('data-saved-value'));
        $this->assertSame('', $mallInputB?->getAttribute('value'));
        $this->assertSame('Full mall ID', $mallInputB?->getAttribute('placeholder'));

        // Changing an unrelated field via the unified update endpoint preserves mall_id, expiry, hash, and maps.
        $this->patch(route('admin.api-keys.update', $withMall), [
            '_editing_key' => $withMall->id,
            'name' => 'Niagara Sync Renamed',
            'mall_id' => $mallUuid,
            'abilities' => ['maps:read', 'shops:sync'],
            'map_scope' => 'selected',
            'maps' => [$this->demo->id],
            'expiry_action' => 'keep',
            'allowed_origins' => "http://127.0.0.1:8000\nhttps://mall.example",
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHas('status');

        $withMall->refresh();
        $this->assertSame('Niagara Sync Renamed', $withMall->name);
        $this->assertSame($mallUuid, $withMall->mall_id);
        $this->assertSame($origHash, $withMall->key_hash);
        $this->assertTrue($withMall->expires_at->equalTo($expiry));
        $this->assertSame(['http://127.0.0.1:8000', 'https://mall.example'], $withMall->origins());

        // Saving a key with no expiry keeps expires_at null.
        $this->patch(route('admin.api-keys.update', $withoutMall), [
            '_editing_key' => $withoutMall->id,
            'name' => 'Kiosk Reader Updated',
            'mall_id' => '',
            'abilities' => ['maps:read'],
            'map_scope' => 'selected',
            'maps' => [$this->other->id],
            'expiry_action' => 'keep',
            'allowed_origins' => 'http://127.0.0.1:8000',
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHasNoErrors();
        $this->assertNull($withoutMall->fresh()->expires_at);
        $this->assertNull($withoutMall->fresh()->mall_id);

        // Validation failure (clearing mall_id while shops:sync is selected + invalid origin) is atomic,
        // reopens ONLY the submitted row with attempted values, and never leaks into the other row.
        $failedHtml = $this->from(route('admin.api-keys.index'))->followingRedirects()->patch(route('admin.api-keys.update', $withMall), [
            '_editing_key' => $withMall->id,
            'name' => 'Attempted Partial Name',
            'mall_id' => '',
            'abilities' => ['maps:read', 'shops:sync'],
            'map_scope' => 'selected',
            'maps' => [$this->other->id],
            'expiry_action' => '30',
            'allowed_origins' => 'not-a-valid-origin',
        ])->assertOk()->getContent();

        // Nothing changed in DB (atomic).
        $withMall->refresh();
        $this->assertSame('Niagara Sync Renamed', $withMall->name);
        $this->assertSame($mallUuid, $withMall->mall_id);
        $this->assertSame([$this->demo->id], $withMall->grantedMapIds());
        $this->assertTrue($withMall->expires_at->equalTo($expiry));

        // Only $withMall's editor reopened; $withoutMall stayed collapsed with its own values untouched.
        $fx = $this->xpath($failedHtml);
        $this->assertFalse($fx->query("//tr[@id='key-editor-{$withMall->id}']")->item(0)->hasAttribute('hidden'));
        $this->assertTrue($fx->query("//tr[@id='key-editor-{$withoutMall->id}']")->item(0)->hasAttribute('hidden'));
        $this->assertSame('Attempted Partial Name', $fx->query("//input[@id='key-edit-name-{$withMall->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('', $fx->query("//input[@id='key-edit-mall-id-{$withMall->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame(1, $fx->query("//p[@id='key-edit-mall-id-error-{$withMall->id}']")->length);
        $this->assertSame(1, $fx->query("//p[@id='key-edit-origins-error-{$withMall->id}']")->length);
        $this->assertSame('Kiosk Reader Updated', $fx->query("//input[@id='key-edit-name-{$withoutMall->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame(0, $fx->query("//p[@id='key-edit-mall-id-error-{$withoutMall->id}']")->length);
    }

    public function test_legacy_all_maps_key_retains_access_on_rename_and_revoked_key_cannot_be_reactivated_by_saving(): void
    {
        $issuer = app(ApiKeyIssuer::class);
        [$legacy, $legacyPlain] = $issuer->issue('Legacy All Maps', ['maps:read'], mapIds: []);
        $this->assertTrue($legacy->reachesEveryMap());

        $this->actingAs(User::factory()->create());

        // Renaming a legacy all-maps key via unified update with map_scope=all preserves all-maps access.
        $this->patch(route('admin.api-keys.update', $legacy), [
            '_editing_key' => $legacy->id,
            'name' => 'Legacy Renamed',
            'mall_id' => '',
            'abilities' => ['maps:read'],
            'map_scope' => 'all',
            'expiry_action' => 'keep',
            'allowed_origins' => 'http://127.0.0.1:8000',
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHasNoErrors();

        $legacy->refresh();
        $this->assertSame('Legacy Renamed', $legacy->name);
        $this->assertTrue($legacy->reachesEveryMap());
        $this->withToken($legacyPlain)->getJson('/api/v1/maps')->assertOk()->assertJsonCount(2, 'data');

        // Explicitly narrowing to selected maps works.
        $this->patch(route('admin.api-keys.update', $legacy), [
            '_editing_key' => $legacy->id,
            'name' => 'Legacy Narrowed',
            'mall_id' => '',
            'abilities' => ['maps:read'],
            'map_scope' => 'selected',
            'maps' => [$this->demo->id],
            'expiry_action' => 'keep',
            'allowed_origins' => 'http://127.0.0.1:8000',
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHasNoErrors();

        $legacy->refresh();
        $legacy->forgetGrants();
        $this->assertSame([$this->demo->id], $legacy->grantedMapIds());
        $this->withToken($legacyPlain)->getJson('/api/v1/maps')->assertOk()->assertJsonCount(1, 'data');

        // Revoking and then saving a name change via unified update never reactivates the key.
        $issuer->revoke($legacy);
        $this->patch(route('admin.api-keys.update', $legacy), [
            '_editing_key' => $legacy->id,
            'name' => 'Legacy Revoked Name',
        ])->assertRedirect(route('admin.api-keys.index'))->assertSessionHas('status');

        $legacy->refresh();
        $this->assertSame('Legacy Revoked Name', $legacy->name);
        $this->assertTrue($legacy->isRevoked());
        $this->withToken($legacyPlain)->getJson('/api/v1/maps')->assertUnauthorized();

        // Top flash popup renders with data-flash-toast and dismiss button.
        $this->followingRedirects()->patch(route('admin.api-keys.update', $legacy), [
            '_editing_key' => $legacy->id,
            'name' => 'Legacy Revoked Name 2',
        ])->assertOk()->assertSee('data-flash-toast', false)->assertSee('data-dismiss-toast', false);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }
}

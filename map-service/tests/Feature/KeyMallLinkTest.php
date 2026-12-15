<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-041: a map gets its mall from the key it is given. The Smart Mall app
 * sends its mall slug when it checks its key; the key remembers it, and
 * every map given to the key without a mall is linked to that mall, so the
 * administrator never types the slug.
 */
class KeyMallLinkTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $mapIds
     * @return array{0: ApiKey, 1: string}
     */
    private function key(array $mapIds, string $name = 'Niagara City Mall'): array
    {
        return app(ApiKeyIssuer::class)->issue($name, ['maps:read'], allowedOrigins: ['http://127.0.0.1:8000'], mapIds: $mapIds);
    }

    public function test_the_app_checking_its_key_links_a_published_map_without_a_mall_and_makes_it_the_visitor_map(): void
    {
        $older = MallMap::factory()->create(['name' => 'Lsh455', 'mall_ref' => 'niagara-city-mall', 'status' => 'published']);
        $map = MallMap::factory()->create(['name' => 'Cse321', 'mall_ref' => null, 'status' => 'published']);
        [$key, $plain] = $this->key([$map->id]);

        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_ref', 'niagara-city-mall')
            ->assertJsonPath('data.linked_maps', ['Cse321'])
            ->assertJsonPath('data.mall_map.status', 'ready')
            ->assertJsonPath('data.mall_map.published_map.id', $map->id);

        $this->assertSame('niagara-city-mall', $key->refresh()->mall_ref);
        $this->assertSame(['niagara-city-mall', 'published'], [$map->refresh()->mall_ref, $map->status]);
        // One published map per mall: the mall's earlier one goes back to draft, as on the Maps page.
        $this->assertSame('draft', $older->refresh()->status);

        // Checking again changes nothing more.
        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()->assertJsonPath('data.linked_maps', [])->assertJsonPath('data.mall_map.status', 'ready');
    }

    public function test_maps_that_already_have_a_mall_keep_it_and_drafts_stay_drafts(): void
    {
        $other = MallMap::factory()->create(['name' => 'Other mall map', 'mall_ref' => 'other-mall', 'status' => 'published']);
        $draft = MallMap::factory()->create(['name' => 'New version', 'mall_ref' => null, 'status' => 'draft']);
        [, $plain] = $this->key([$other->id, $draft->id]);

        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.linked_maps', ['New version'])
            ->assertJsonPath('data.mall_map.status', 'draft_only');

        $this->assertSame(['other-mall', 'published'], [$other->refresh()->mall_ref, $other->status]);
        $this->assertSame(['niagara-city-mall', 'draft'], [$draft->refresh()->mall_ref, $draft->status]);
    }

    public function test_without_a_slug_or_without_grants_nothing_is_linked(): void
    {
        $map = MallMap::factory()->create(['name' => 'Loose map', 'mall_ref' => null, 'status' => 'published']);
        [$granted, $grantedPlain] = $this->key([$map->id]);
        // A key from before grants reaches every map; it must not claim them all.
        [$everyMap, $everyMapPlain] = $this->key([], 'Old key');

        $this->withToken($grantedPlain)->getJson('/api/v1/key')->assertOk()->assertJsonPath('data.linked_maps', []);
        $this->withToken($everyMapPlain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')->assertOk()->assertJsonPath('data.linked_maps', []);

        $this->assertNull($map->refresh()->mall_ref);
        $this->assertNull($granted->refresh()->mall_ref);
        $this->assertSame('niagara-city-mall', $everyMap->refresh()->mall_ref);
        $this->withToken($grantedPlain)->getJson('/api/v1/key?mall_ref=Bad Slug!')->assertUnprocessable();
        $this->assertNull($map->refresh()->mall_ref);
    }

    public function test_a_map_given_later_to_a_key_whose_mall_is_known_is_linked_at_once(): void
    {
        $first = MallMap::factory()->create(['name' => 'First', 'mall_ref' => null, 'status' => 'draft']);
        $later = MallMap::factory()->create(['name' => 'Later', 'mall_ref' => null, 'status' => 'draft']);
        [$key, $plain] = $this->key([$first->id]);
        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')->assertOk();

        $this->actingAs(User::factory()->create())
            ->patch(route('admin.api-keys.maps', $key), ['maps' => [$first->id, $later->id]])
            ->assertRedirect();

        $this->assertSame('niagara-city-mall', $later->refresh()->mall_ref);
    }

    public function test_the_maps_page_offers_the_malls_the_keys_learned_instead_of_a_typed_slug(): void
    {
        $map = MallMap::factory()->create(['name' => 'Cse321', 'mall_ref' => null, 'status' => 'draft']);
        MallMap::factory()->create(['name' => 'Old map', 'mall_ref' => 'old-mall', 'status' => 'draft']);
        [, $plain] = $this->key([MallMap::factory()->create(['mall_ref' => null])->id], 'Test cse321');
        $this->withToken($plain)->getJson('/api/v1/key?mall_ref=niagara-city-mall')->assertOk();

        $this->actingAs(User::factory()->create())->get('/admin/maps')
            ->assertOk()
            ->assertSee('<select', false)
            ->assertSee('niagara-city-mall · key Test cse321')
            ->assertSee('old-mall (no key has connected from it yet)')
            ->assertDontSee('list="mall-refs"', false);

        $this->actingAs(User::factory()->create())
            ->patch(route('admin.maps.update', $map), ['_editing_map' => $map->id, 'name' => 'Cse321', 'mall_ref' => 'niagara-city-mall'])
            ->assertRedirect();
        $this->assertSame('niagara-city-mall', $map->refresh()->mall_ref);
    }
}

<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\MapFacility;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-94, D-033: the Smart Mall app registers its facilities with the
 * facilities:sync ability; the map service lists them on the maps the mall
 * edits, an administrator places them on a node in the 3D editor, and only
 * a placed facility on its own floor is a visitor destination
 * (facility-id:<id>). Ids, not names, tell facilities apart.
 */
class FacilitySyncApiTest extends TestCase
{
    use RefreshDatabase;

    private const MALL = '9b0d6f4e-0000-4000-8000-00000000000a';

    private const OTHER_MALL = '9b0d6f4e-0000-4000-8000-00000000000b';

    private const TOILETS_EAST = 'f-0001';

    private const TOILETS_WEST = 'f-0002';

    private MallMap $map;

    private string $key;

    private string $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL])->save();
        $this->key = $this->syncKey([$this->map->id]);
        $this->reader = $this->apiKey()[1];
    }

    /**
     * @param  list<string>  $mapIds
     * @param  list<string>  $abilities
     */
    private function syncKey(array $mapIds, string $mallId = self::MALL, array $abilities = ['facilities:sync']): string
    {
        return app(ApiKeyIssuer::class)->issue('Smart Mall app', $abilities, null, [], $mapIds, $mallId)[1];
    }

    /**
     * A facility as the Smart Mall app sends it.
     *
     * @return array<string, mixed>
     */
    private function facility(int $version = 1, array $overrides = []): array
    {
        return array_replace([
            'name' => 'Toilets',
            'facility_type' => 'toilet',
            'floor_code' => 'G',
            'is_accessible' => true,
            'status' => 'open',
            'location_note' => 'Behind the food court',
            'version' => $version,
        ], $overrides);
    }

    private function register(string $facilityId = self::TOILETS_EAST, array $body = [], ?string $key = null): TestResponse
    {
        return $this->withToken($key ?? $this->key)->putJson("/api/v1/facilities/{$facilityId}", $body + $this->facility());
    }

    private function place(string $facilityId, string $nodeCode): TestResponse
    {
        return $this->actingAs(User::factory()->create())->putJson(route('admin.maps.facilities.link', [$this->map, $facilityId]), ['node_code' => $nodeCode]);
    }

    private function routeTo(string $place): TestResponse
    {
        return $this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/routes?".http_build_query(['from' => 'node:G-C01', 'to' => $place]));
    }

    private function listed(string $facilityId): array
    {
        return collect($this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/facilities")->assertOk()->json('data'))->firstWhere('facility_id', $facilityId);
    }

    public function test_registering_lists_a_facility_once_on_the_map_the_mall_edits_not_placed(): void
    {
        $this->register()->assertOk()
            ->assertJsonPath('details', 'created')->assertJsonPath('maps', [$this->map->id])->assertJsonPath('attached', [$this->map->id])
            ->assertJsonPath('data.name', 'Toilets')->assertJsonPath('data.placement', 'not_placed')->assertJsonPath('data.place', 'facility-id:'.self::TOILETS_EAST);
        $this->register()->assertOk()->assertJsonPath('details', 'unchanged')->assertJsonPath('attached', []);

        $this->assertSame(1, MapFacility::query()->count());
        $this->assertSame(1, DB::table('map_facility_attachments')->count());
        $this->assertSame('not_placed', $this->listed(self::TOILETS_EAST)['placement']);

        // Not placed: no destination, and not in the visitor's places.
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');
        $places = $this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places.facilities');
        $this->assertNotContains('facility-id:'.self::TOILETS_EAST, array_column($places, 'place'));
    }

    public function test_a_grant_without_the_editor_role_lists_nothing(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => null])->save();
        $this->register()->assertOk()->assertJsonPath('maps', [])->assertJsonPath('attached', []);

        $this->map->forceFill(['shop_editor_mall_id' => self::OTHER_MALL])->save();
        $this->register(body: $this->facility(2))->assertOk()->assertJsonPath('maps', []);
        $this->assertSame(0, DB::table('map_facility_attachments')->count());
    }

    public function test_two_facilities_with_the_same_name_stay_separate_and_only_the_placed_one_is_routed_to(): void
    {
        $this->register(self::TOILETS_EAST)->assertOk();
        $this->register(self::TOILETS_WEST)->assertOk();
        $this->place(self::TOILETS_EAST, 'G-N0002')->assertOk()->assertJsonPath('data.placement', 'placed')->assertJsonPath('data.node_code', 'G-N0002');

        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertOk()->assertJsonPath('data.to.0.node_code', 'G-N0002');
        $this->routeTo('facility-id:'.self::TOILETS_WEST)->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');
        $this->assertSame('not_placed', $this->listed(self::TOILETS_WEST)['placement']);

        // A rename in the Smart Mall app keeps the id, the link and the route.
        $this->register(self::TOILETS_EAST, $this->facility(2, ['name' => 'Toilets East']))->assertOk()->assertJsonPath('details', 'updated');
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertOk()->assertJsonPath('data.to.0.node_code', 'G-N0002');
        $this->routeTo('facility:Toilets East')->assertOk()->assertJsonPath('data.to.0.node_code', 'G-N0002');
        $places = collect($this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places.facilities'));
        $placed = $places->firstWhere('place', 'facility-id:'.self::TOILETS_EAST);
        $this->assertSame(['Toilets East', 'toilet', 'G', true, true], [$placed['name'], $placed['type'], $placed['floor_code'], $placed['open_now'], $placed['is_accessible']]);
        $this->assertNull($places->firstWhere('place', 'facility-id:'.self::TOILETS_WEST));
    }

    public function test_closed_archived_and_moved_facilities_are_no_destination(): void
    {
        $this->register()->assertOk();
        $this->place(self::TOILETS_EAST, 'G-N0002')->assertOk();
        $toilets = fn (): array => collect($this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->json('data.places.facility_types'))->firstWhere('type', 'toilet');
        // The imported "Toilets G" and "Toilets 1", and ours.
        $this->assertSame(3, $toilets()['count']);

        $this->register(body: $this->facility(2, ['status' => 'temporarily_closed']))->assertOk();
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertUnprocessable()->assertJsonPath('reason', 'closed');
        $this->assertSame(2, $toilets()['count']);
        $this->assertFalse(collect($this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->json('data.places.facilities'))->firstWhere('place', 'facility-id:'.self::TOILETS_EAST)['open_now']);

        // Archived: no destination, but the link stays, so restoring it needs no new placement.
        $this->register(body: $this->facility(3, ['status' => 'archived']))->assertOk();
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');
        $this->assertSame('G-N0002', $this->listed(self::TOILETS_EAST)['node_code']);
        $this->register(body: $this->facility(4))->assertOk();
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertOk()->assertJsonPath('data.to.0.node_code', 'G-N0002');

        // Moved to floor 1 in the Smart Mall app: the editor says so, visitors are not sent to the old floor.
        $this->register(body: $this->facility(5, ['floor_code' => '1']))->assertOk();
        $this->assertSame(['moved', 'G-N0002'], [$this->listed(self::TOILETS_EAST)['placement'], $this->listed(self::TOILETS_EAST)['node_code']]);
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');
        $this->routeTo('facility:Toilets')->assertUnprocessable()->assertJsonPath('reason', 'unknown_place');
        $this->assertSame(2, $toilets()['count']);

        // Placed again on its new floor.
        $this->place(self::TOILETS_EAST, 'G-N0001')->assertUnprocessable()->assertJsonValidationErrors('node_code');
        $this->place(self::TOILETS_EAST, '1-C01')->assertOk()->assertJsonPath('data.placement', 'placed');
        $this->routeTo('facility-id:'.self::TOILETS_EAST)->assertOk()->assertJsonPath('data.to.0.node_code', '1-C01');
    }

    public function test_unlinking_keeps_the_node_its_walkways_and_the_imported_facilities(): void
    {
        $nodes = DB::table('map_nodes')->where('mall_map_id', $this->map->id)->count();
        $edges = DB::table('map_edges')->where('mall_map_id', $this->map->id)->count();
        $anchors = DB::table('map_facility_anchors')->where('mall_map_id', $this->map->id)->orderBy('facility_name')->get(['facility_name', 'facility_type', 'map_node_id'])->toArray();
        $this->register()->assertOk();
        $this->place(self::TOILETS_EAST, 'G-F-Toilets-G')->assertOk();

        // Linked to a node: it cannot be detached until it is unlinked.
        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/facilities/".self::TOILETS_EAST)->assertStatus(409)->assertJsonPath('reason', 'still_linked');
        $this->actingAs(User::factory()->create())->deleteJson(route('admin.maps.facilities.unlink', [$this->map, self::TOILETS_EAST]))->assertOk()->assertJsonPath('data.placement', 'not_placed');

        $this->assertSame($nodes, DB::table('map_nodes')->where('mall_map_id', $this->map->id)->count());
        $this->assertSame($edges, DB::table('map_edges')->where('mall_map_id', $this->map->id)->count());
        $this->assertEquals($anchors, DB::table('map_facility_anchors')->where('mall_map_id', $this->map->id)->orderBy('facility_name')->get(['facility_name', 'facility_type', 'map_node_id'])->toArray());
        $this->routeTo('facility:Toilets G')->assertOk()->assertJsonPath('data.to.0.node_code', 'G-F-Toilets-G');
    }

    public function test_a_facility_detached_on_purpose_stays_off_until_it_is_attached_explicitly(): void
    {
        $this->register()->assertOk();
        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/facilities/".self::TOILETS_EAST)->assertNoContent();

        $this->register(body: $this->facility(2))->assertOk()->assertJsonPath('attached', [])
            ->assertJsonPath('skipped', [['map_id' => $this->map->id, 'reason' => 'detached']]);
        $this->assertSame(0, DB::table('map_facility_attachments')->count());

        $this->withToken($this->key)->putJson("/api/v1/maps/{$this->map->id}/facilities/".self::TOILETS_EAST, $this->facility(2))->assertCreated()->assertJsonPath('attached', true);
        $this->withToken($this->key)->putJson("/api/v1/maps/{$this->map->id}/facilities/".self::TOILETS_EAST, $this->facility(2))->assertOk()->assertJsonPath('attached', false);
        $this->register(body: $this->facility(3))->assertOk()->assertJsonPath('maps', [$this->map->id])->assertJsonPath('skipped', []);
    }

    public function test_only_a_key_with_facilities_sync_for_its_mall_and_maps_may_sync(): void
    {
        // shops:sync and maps:read do not include facilities:sync.
        $shopsOnly = $this->syncKey([$this->map->id], abilities: ['shops:sync', 'maps:read']);
        $this->register(key: $shopsOnly)->assertForbidden()->assertJsonPath('reason', 'missing_ability')->assertJsonPath('ability', 'facilities:sync');
        $this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/facilities")->assertForbidden();

        // Another mall's key with the same map only views; it lists nothing here.
        $other = $this->syncKey([$this->map->id], self::OTHER_MALL);
        $this->register(key: $other)->assertOk()->assertJsonPath('maps', []);
        $this->withToken($other)->putJson("/api/v1/maps/{$this->map->id}/facilities/theirs", $this->facility())->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->withToken($other)->getJson("/api/v1/maps/{$this->map->id}/facilities")->assertOk()->assertJsonPath('editor_mall_id', self::MALL)->assertJsonPath('data', []);

        // A map not granted to the key does not exist for it.
        $elsewhere = $this->pilotMap('other-mall');
        $this->withToken($this->key)->putJson("/api/v1/maps/{$elsewhere->id}/facilities/".self::TOILETS_EAST, $this->facility())->assertNotFound();

        // Bad data is refused and changes nothing.
        $this->register(body: ['facility_type' => 'fountain'])->assertUnprocessable()->assertJsonValidationErrors('facility_type');
        $this->register(body: ['status' => 'gone'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(0, DB::table('map_facility_attachments')->where('mall_map_id', $this->map->id)->count());

        // No key can place a facility: the node link is for a signed-in administrator only.
        $this->register()->assertOk();
        $this->withToken($this->key)->putJson("/admin/maps/{$this->map->id}/facilities/".self::TOILETS_EAST.'/node', ['node_code' => 'G-N0002'])->assertUnauthorized();
        $this->assertSame(0, DB::table('map_facility_links')->count());
    }

    public function test_the_editor_lists_and_places_facilities_and_a_new_map_version_keeps_them(): void
    {
        $this->register(self::TOILETS_EAST)->assertOk();
        $this->register('f-prayer', $this->facility(1, ['name' => 'Prayer room', 'facility_type' => 'prayer_room', 'floor_code' => '1']))->assertOk();
        $this->actingAs(User::factory()->create());

        $this->getJson(route('admin.maps.facilities', $this->map))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Prayer room')->assertJsonPath('data.1.placement', 'not_placed');
        $this->putJson(route('admin.maps.facilities.link', [$this->map, 'f-prayer']), ['node_code' => 'NOPE'])->assertUnprocessable()->assertJsonValidationErrors('node_code');
        $this->putJson(route('admin.maps.facilities.link', [$this->map, 'unknown']), ['node_code' => 'G-N0002'])->assertUnprocessable()->assertJsonValidationErrors('facility');
        $this->putJson(route('admin.maps.facilities.link', [$this->map, 'f-prayer']), ['node_code' => '1-C01'])->assertOk();

        $next = $this->pilotMap(publish: false);
        $this->getJson(route('admin.maps.facilities', $next))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.node_code', '1-C01')->assertJsonPath('data.0.placement', 'placed');

        auth()->logout();
        $this->getJson(route('admin.maps.facilities', $this->map))->assertUnauthorized();
    }

    public function test_the_ability_is_described_and_needs_a_mall_id(): void
    {
        $this->assertArrayHasKey('facilities:sync', ApiKey::ABILITIES);
        $this->get('/docs')->assertOk()->assertSee('facilities:sync')->assertSee('facility-id:', false);
        $this->expectExceptionMessage('A key with facilities:sync needs the Smart Mall app mall id it serves.');
        app(ApiKeyIssuer::class)->issue('No mall', ['facilities:sync'], null, [], [$this->map->id], null);
    }
}

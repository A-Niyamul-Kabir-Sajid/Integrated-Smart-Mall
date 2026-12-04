<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\MapEntranceShop;
use App\Models\MapShop;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-197, D-032: the Smart Mall app keeps its shops on its maps with the
 * shops:sync ability. A key sends only its own mall's shops, only on the
 * maps granted to it; one mall edits a map's shop list and other malls only
 * view it; attaching, updating, assigning and detaching are separate;
 * versions make repeats and late older updates harmless.
 */
class ShopSyncApiTest extends TestCase
{
    use RefreshDatabase;

    private const MALL = '9b0d6f4e-0000-4000-8000-00000000000a';

    private const OTHER_MALL = '9b0d6f4e-0000-4000-8000-00000000000b';

    private const SHOP = '5f1c2a77-0000-4000-8000-000000000001';

    private MallMap $map;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        $this->key = $this->syncKey([$this->map->id]);
    }

    /**
     * @param  list<string>  $mapIds
     * @param  list<string>  $abilities
     */
    private function syncKey(array $mapIds, string $mallId = self::MALL, array $abilities = ['shops:sync']): string
    {
        return app(ApiKeyIssuer::class)->issue('Smart Mall app', $abilities, null, [], $mapIds, $mallId)[1];
    }

    /**
     * A shop as the Smart Mall app sends it.
     *
     * @return array<string, mixed>
     */
    private function shop(int $version = 1, array $overrides = []): array
    {
        return array_replace([
            'name' => 'Tech Galaxy',
            'codes' => ['G-07'],
            'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'],
            'timezone' => 'Asia/Dhaka',
            'version' => $version,
        ], $overrides);
    }

    private function attach(?MallMap $map = null, string $shopId = self::SHOP, array $body = [], ?string $key = null): TestResponse
    {
        return $this->withToken($key ?? $this->key)->putJson('/api/v1/maps/'.($map ?? $this->map)->id."/shops/{$shopId}", $body + $this->shop());
    }

    private function assign(string $nodeCode, string $shopId = self::SHOP, ?MallMap $map = null): TestResponse
    {
        return $this->withToken($this->key)->putJson('/api/v1/maps/'.($map ?? $this->map)->id."/entrances/{$nodeCode}/shop", ['shop_id' => $shopId]);
    }

    public function test_a_map_starts_with_no_shops_and_attaching_is_safe_to_repeat(): void
    {
        $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertOk()->assertExactJson(['data' => [], 'editor_mall_id' => null]);

        $this->attach()->assertCreated()
            ->assertJsonPath('attached', true)
            ->assertJsonPath('details', 'created')
            ->assertJsonPath('data.shop_id', self::SHOP)
            ->assertJsonPath('data.name', 'Tech Galaxy')
            ->assertJsonPath('data.label', 'Tech Galaxy (G-07)')
            ->assertJsonPath('data.hours', 'Every day 10:00–22:00')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.entrances', []);
        $this->attach()->assertOk()->assertJsonPath('attached', false)->assertJsonPath('details', 'unchanged');

        $this->assertSame(1, MapShop::query()->count());
        $this->assertSame(1, DB::table('map_shop_attachments')->count());
        $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Tech Galaxy')
            ->assertJsonPath('editor_mall_id', self::MALL);
    }

    public function test_the_shop_details_are_checked_with_the_shared_schedule_rules(): void
    {
        $this->attach(body: ['schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '10:00']])->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->attach(body: ['schedule' => ['type' => 'daily', 'intervals' => [['opens' => '10:00', 'closes' => '15:00'], ['opens' => '14:00', 'closes' => '18:00']]]])
            ->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->attach(body: ['timezone' => 'Mars/Olympus'])->assertUnprocessable()->assertJsonValidationErrors('timezone');
        $this->attach(body: ['version' => 0])->assertUnprocessable()->assertJsonValidationErrors('version');
        $body = $this->shop();
        unset($body['schedule']);
        $this->withToken($this->key)->putJson("/api/v1/maps/{$this->map->id}/shops/".self::SHOP, $body)->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->assertSame(0, MapShop::query()->count());

        // No hours is null (closed); always open is kept as such.
        $this->attach(body: ['schedule' => null])->assertCreated()->assertJsonPath('data.schedule', null)->assertJsonPath('data.hours', 'No opening hours (closed)')->assertJsonPath('data.open_now', false);
        $this->attach(shopId: 'shop-2', body: ['schedule' => ['type' => 'always']])->assertCreated()->assertJsonPath('data.schedule', ['type' => 'always'])->assertJsonPath('data.open_now', true);
    }

    public function test_only_a_key_with_shops_sync_for_its_mall_and_maps_may_sync(): void
    {
        $this->withToken('')->getJson("/api/v1/maps/{$this->map->id}/shops")->assertUnauthorized();

        // maps:read, annotations:write and graph:write do not include shops:sync.
        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall app', ['maps:read', 'annotations:write', 'graph:write'], null, [], [$this->map->id], self::MALL);
        $this->withToken($plain)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability')->assertJsonPath('ability', 'shops:sync');
        $this->withToken($plain)->putJson("/api/v1/maps/{$this->map->id}/shops/".self::SHOP, $this->shop())->assertForbidden();
        $this->withToken($plain)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop())->assertForbidden();

        // A key that serves no mall may not sync, even with the ability.
        [$noMall, $noMallPlain] = app(ApiKeyIssuer::class)->issue('Old app', ['shops:sync'], null, [], [$this->map->id], self::MALL);
        $noMall->forceFill(['mall_id' => null])->save();
        $this->withToken($noMallPlain)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertForbidden()->assertJsonPath('reason', 'no_mall');

        // A map not granted to the key does not exist for it.
        $other = $this->pilotMap('other-mall');
        $this->attach($other)->assertNotFound();
        $this->assertSame(0, MapShop::query()->count());

        // Revoked and expired keys stay refused.
        [$revoked, $revokedPlain] = app(ApiKeyIssuer::class)->issue('Gone', ['shops:sync'], null, [], [$this->map->id], self::MALL);
        app(ApiKeyIssuer::class)->revoke($revoked);
        $this->withToken($revokedPlain)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertUnauthorized();
        [, $expiredPlain] = app(ApiKeyIssuer::class)->issue('Late', ['shops:sync'], now()->subDay(), [], [$this->map->id], self::MALL);
        $this->withToken($expiredPlain)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertUnauthorized();
    }

    public function test_shops_sync_cannot_move_entrances_change_walkways_or_signs(): void
    {
        $nodes = DB::table('map_nodes')->where('mall_map_id', $this->map->id)->orderBy('node_code')->get(['node_code', 'x_m', 'y_m'])->toArray();
        $edges = DB::table('map_edges')->where('mall_map_id', $this->map->id)->count();

        $this->withToken($this->key)->patchJson("/api/v1/maps/{$this->map->id}/edges", ['from' => 'G-N0001', 'to' => 'G-N0002', 'status' => 'closed'])->assertForbidden();
        $this->withToken($this->key)->postJson("/api/v1/maps/{$this->map->id}/annotations", $this->annotationPayload())->assertForbidden();
        $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}")->assertForbidden();

        $this->attach()->assertCreated();
        $this->assign('E-G-101')->assertOk();
        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/entrances/E-G-101/shop")->assertOk();

        $this->assertEquals($nodes, DB::table('map_nodes')->where('mall_map_id', $this->map->id)->orderBy('node_code')->get(['node_code', 'x_m', 'y_m'])->toArray());
        $this->assertSame($edges, DB::table('map_edges')->where('mall_map_id', $this->map->id)->count());
        $this->assertSame(0, $this->map->annotations()->count());
    }

    public function test_a_key_with_several_maps_works_on_each_and_updates_reach_only_its_maps(): void
    {
        $second = $this->pilotMap('demo-mall-annex');
        $key = $this->syncKey([$this->map->id, $second->id]);

        $this->attach($this->map, key: $key)->assertCreated();
        $this->attach($second, key: $key)->assertCreated()->assertJsonPath('details', 'unchanged');
        $this->withToken($key)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop(2, ['name' => 'Tech Galaxy Plus']))
            ->assertOk()->assertJsonPath('details', 'updated')->assertJsonPath('data.name', 'Tech Galaxy Plus')
            ->assertJsonPath('maps', [$this->map->id, $second->id]);

        // Updating never attaches: a shop attached to one map stays on that map only.
        $this->attach($this->map, 'shop-2', key: $key)->assertCreated();
        $this->withToken($key)->patchJson('/api/v1/shops/shop-2', $this->shop(5))->assertOk()->assertJsonPath('maps', [$this->map->id]);
        $this->assertSame(1, DB::table('map_shop_attachments')->where('map_shop_id', MapShop::query()->where('shop_id', 'shop-2')->value('id'))->count());

        // A shop attached only to a map this key is not granted is not found for it.
        $third = $this->pilotMap('demo-mall-north');
        $this->attach($third, 'shop-3', key: $this->syncKey([$third->id]))->assertCreated();
        $this->withToken($key)->patchJson('/api/v1/shops/shop-3', $this->shop(9, ['name' => 'Taken over']))->assertNotFound()->assertJsonPath('reason', 'not_attached');
        $this->assertSame('Tech Galaxy', MapShop::query()->where('shop_id', 'shop-3')->value('name'));

        // Another mall's key does not reach this mall's shop, even with the same shop id.
        $otherMall = $this->syncKey([$this->map->id], self::OTHER_MALL);
        $this->withToken($otherMall)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop(10, ['name' => 'Hijacked']))->assertNotFound();
        $this->assertSame('Tech Galaxy Plus', MapShop::query()->where('shop_id', self::SHOP)->value('name'));
    }

    public function test_repeats_and_older_updates_arriving_late_change_nothing(): void
    {
        $this->attach()->assertCreated();
        $update = fn (int $version, string $name) => $this->withToken($this->key)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop($version, ['name' => $name]));

        $update(3, 'Tech Galaxy (v3)')->assertOk()->assertJsonPath('details', 'updated');
        $update(2, 'Tech Galaxy (v2)')->assertOk()->assertJsonPath('details', 'stale')->assertJsonPath('data.name', 'Tech Galaxy (v3)');
        $update(3, 'Tech Galaxy (v3)')->assertOk()->assertJsonPath('details', 'unchanged');
        // An attach with an old version attaches but keeps the newer details.
        $this->attach(body: $this->shop(1, ['name' => 'Old name']))->assertOk()->assertJsonPath('details', 'stale');

        $shop = MapShop::query()->sole();
        $this->assertSame('Tech Galaxy (v3)', $shop->name);
        $this->assertSame(3, $shop->synced_version);
    }

    public function test_entrances_are_assigned_and_cleared_and_a_shop_detaches_only_when_none_are_left(): void
    {
        $this->attach()->assertCreated();
        $entrances = $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/entrances")->assertOk()->json('data');
        $this->assertSame(['E-1-205', 'E-G-101', 'E-G-101-B'], array_column($entrances, 'node_code'));
        $this->assertSame('unit G-101 (not linked)', collect($entrances)->firstWhere('node_code', 'E-G-101')['assignment']);

        $this->assign('E-G-101')->assertOk()->assertJsonPath('data.shop_id', self::SHOP)->assertJsonPath('data.main_door', true)->assertJsonPath('data.assignment', 'Tech Galaxy (G-07)');
        $this->assign('E-G-101')->assertOk();
        $this->assign('E-G-101-B')->assertOk()->assertJsonPath('data.main_door', false);
        $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertOk()
            ->assertJsonPath('data.0.entrances', [
                ['node_code' => 'E-G-101', 'floor_code' => 'G', 'main_door' => true],
                ['node_code' => 'E-G-101-B', 'floor_code' => 'G', 'main_door' => false],
            ]);

        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/shops/".self::SHOP)
            ->assertConflict()->assertJsonPath('reason', 'still_assigned')
            ->assertJsonPath('entrances.0.node_code', 'E-G-101')->assertJsonPath('entrances.1.node_code', 'E-G-101-B');

        $edges = DB::table('map_edges')->where('mall_map_id', $this->map->id)->count();
        foreach (['E-G-101', 'E-G-101-B'] as $code) {
            $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/entrances/{$code}/shop")->assertOk()
                ->assertJsonPath('data.shop_id', null)->assertJsonPath('data.unit_code', 'G-101')->assertJsonPath('data.assignment', 'unit G-101 (not linked)');
        }
        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/shops/".self::SHOP)->assertNoContent();
        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/shops/".self::SHOP)->assertNoContent();

        // The entrances and their walkways are still there.
        $this->assertSame($edges, DB::table('map_edges')->where('mall_map_id', $this->map->id)->count());
        $this->assertSame(3, DB::table('map_shop_entrances')->where('mall_map_id', $this->map->id)->count());
        $this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/shops")->assertOk()->assertExactJson(['data' => [], 'editor_mall_id' => self::MALL]);
        $this->assertSame(0, MapEntranceShop::query()->count());
    }

    public function test_a_shop_of_another_map_or_mall_and_a_node_that_is_no_entrance_are_refused(): void
    {
        $second = $this->pilotMap('demo-mall-annex');
        $key = $this->syncKey([$this->map->id, $second->id]);
        $this->attach($second, 'annex-shop', key: $key)->assertCreated();

        $this->withToken($key)->putJson("/api/v1/maps/{$this->map->id}/entrances/E-G-101/shop", ['shop_id' => 'annex-shop'])
            ->assertUnprocessable()->assertJsonPath('reason', 'not_attached');
        $this->attach(key: $key)->assertCreated();
        $this->withToken($key)->putJson("/api/v1/maps/{$this->map->id}/entrances/G-N0001/shop", ['shop_id' => self::SHOP])
            ->assertUnprocessable()->assertJsonPath('reason', 'not_an_entrance');
        $this->withToken($key)->putJson("/api/v1/maps/{$this->map->id}/entrances/NOPE/shop", ['shop_id' => self::SHOP])
            ->assertUnprocessable()->assertJsonPath('reason', 'not_an_entrance');
        $this->assertSame(0, MapEntranceShop::query()->count());
    }

    public function test_one_mall_edits_a_maps_shop_list_and_other_malls_only_view_it(): void
    {
        $this->attach()->assertCreated();
        $this->assign('E-G-101')->assertOk();
        $this->assertSame(self::MALL, $this->map->refresh()->shop_editor_mall_id);
        $shops = "/api/v1/maps/{$this->map->id}/shops";
        $entrance = fn (string $code): string => "/api/v1/maps/{$this->map->id}/entrances/{$code}/shop";

        // Another mall's key with shops:sync for the same map reads the list but changes nothing in it.
        $other = $this->syncKey([$this->map->id], self::OTHER_MALL);
        $this->withToken($other)->getJson($shops)->assertOk()->assertJsonPath('editor_mall_id', self::MALL)->assertJsonPath('data.0.shop_id', self::SHOP);
        $this->attach(shopId: 'their-shop', key: $other)->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->withToken($other)->putJson($entrance('E-G-101-B'), ['shop_id' => self::SHOP])->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->withToken($other)->deleteJson($entrance('E-G-101'))->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->withToken($other)->deleteJson("{$shops}/".self::SHOP)->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->assertSame(1, MapShop::query()->count());
        $this->assertSame('E-G-101', MapEntranceShop::query()->sole()->node_code);

        // A key of that mall made only to view sees the same shop on the visitor map and is routed to it.
        [, $viewer] = app(ApiKeyIssuer::class)->issue('Other mall kiosk', ['maps:read'], null, [], [$this->map->id], self::OTHER_MALL);
        $this->withToken($viewer)->getJson('/api/v1/malls/demo-mall')->assertOk()->assertJsonPath('data.places.shops.0.name', 'Tech Galaxy');
        $this->withToken($viewer)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => 'node:G-C01', 'to' => 'shop:'.self::SHOP]))
            ->assertOk()->assertJsonPath('data.to.0.node_code', 'E-G-101');
        $this->withToken($viewer)->getJson($shops)->assertForbidden()->assertJsonPath('reason', 'missing_ability');

        // An administrator hands the list to the other mall. It keeps its shops; the new editor adds its own and
        // assigns, clears and detaches any of them; the first mall now only views.
        $this->actingAs(User::factory()->create());
        $this->patch(route('admin.maps.shop-editor', $this->map), ['shop_editor_mall_id' => self::OTHER_MALL])->assertRedirect()
            ->assertSessionHas('status', 'Mall '.self::OTHER_MALL.' now edits the shops of “Pilot mall”; its shops and their entrances stayed. Other keys only view them.');
        $this->attach(shopId: 'their-shop', key: $other)->assertCreated();
        $this->withToken($other)->getJson($shops)->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($other)->deleteJson($entrance('E-G-101'))->assertOk()->assertJsonPath('data.shop_id', null);
        $this->withToken($other)->deleteJson("{$shops}/".self::SHOP)->assertNoContent();
        $this->attach(shopId: 'back-again')->assertForbidden()->assertJsonPath('reason', 'not_editor');
        $this->assertSame(['their-shop'], array_column($this->withToken($other)->getJson($shops)->json('data'), 'shop_id'));

        // Cleared, the next mall to change the list takes it; a refused change takes nothing.
        $this->patch(route('admin.maps.shop-editor', $this->map), ['shop_editor_mall_id' => ''])->assertRedirect()
            ->assertSessionHas('status', 'No mall edits the shops of “Pilot mall” now: the next mall to change them takes the list.');
        $this->withToken($this->key)->deleteJson($entrance('NOPE'))->assertUnprocessable()->assertJsonPath('reason', 'not_an_entrance');
        $this->assertNull($this->map->refresh()->shop_editor_mall_id);
        $this->attach(shopId: 'back-again')->assertCreated();
        $this->assertSame(self::MALL, $this->map->refresh()->shop_editor_mall_id);
        $this->patch(route('admin.maps.shop-editor', $this->map), ['shop_editor_mall_id' => 'not a mall id!'])->assertSessionHasErrors('shop_editor_mall_id');
        $this->assertSame(self::MALL, $this->map->refresh()->shop_editor_mall_id);
    }

    public function test_maps_that_already_had_shops_are_edited_by_their_mall(): void
    {
        $this->attach()->assertCreated();
        $empty = $this->pilotMap('demo-mall-annex');
        $migration = require database_path('migrations/2026_12_04_095852_add_shop_editor_mall_id_to_mall_maps_table.php');

        $migration->down();
        $migration->up();

        $this->assertSame(self::MALL, $this->map->refresh()->shop_editor_mall_id);
        $this->assertNull($empty->refresh()->shop_editor_mall_id);
    }

    public function test_the_visitor_map_shows_the_synced_name_and_whether_the_shop_is_open_now(): void
    {
        [, $reader] = $this->apiKey();
        $this->attach()->assertCreated();
        $this->assign('E-1-205')->assertOk();
        DB::table('map_node_settings')->insert(['mall_map_id' => $this->map->id, 'node_code' => 'E-1-205', 'hidden' => false, 'when_closed' => 'show_closed', 'schedule' => null, 'created_at' => now(), 'updated_at' => now()]);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', 'Asia/Dhaka'));
        $this->withToken($reader)->getJson('/api/v1/malls/demo-mall')->assertOk()
            ->assertJsonPath('data.places.shops', [[
                'shop_id' => self::SHOP, 'name' => 'Tech Galaxy', 'codes' => ['G-07'], 'floor_codes' => ['1'],
                'entrances' => 1, 'open_now' => true, 'hours' => 'Every day 10:00–22:00', 'place' => 'shop:'.self::SHOP,
            ]])
            ->assertJsonPath('data.places.units.0.shop_id', self::SHOP);

        // New name and hours: the shop closes at 11:00 now; its door is shown as closed.
        $this->withToken($this->key)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop(2, ['name' => 'Tech Galaxy Plus', 'schedule' => ['type' => 'daily', 'opens' => '08:00', 'closes' => '11:00']]))->assertOk();
        $this->withToken($reader)->getJson('/api/v1/malls/demo-mall')->assertOk()
            ->assertJsonPath('data.places.shops.0.name', 'Tech Galaxy Plus')
            ->assertJsonPath('data.places.shops.0.open_now', false);

        // Routes reach the shop by its id, and by its unit code as before.
        $route = fn (string $to) => $this->withToken($reader)->getJson('/api/v1/malls/demo-mall/routes?'.http_build_query(['from' => 'node:G-C01', 'to' => $to]));
        $route('shop:'.self::SHOP)->assertOk()->assertJsonPath('data.to.0.node_code', 'E-1-205');
        $route('unit:1-205')->assertOk()->assertJsonPath('data.to.0.node_code', 'E-1-205');
        // The shop's synced code finds its doors too, but no door was linked by its name or code.
        $route('unit:G-07')->assertOk()->assertJsonPath('data.to.0.node_code', 'E-1-205');

        // With no hours the shop is closed; its door, set to hide when closed, leaves the visitor map.
        DB::table('map_node_settings')->where('node_code', 'E-1-205')->update(['when_closed' => 'hide']);
        $this->withToken($this->key)->patchJson('/api/v1/shops/'.self::SHOP, $this->shop(3, ['schedule' => null]))->assertOk();
        $this->withToken($reader)->getJson('/api/v1/malls/demo-mall')->assertOk()->assertJsonPath('data.places.shops', []);
        $route('shop:'.self::SHOP)->assertUnprocessable()->assertJsonPath('reason', 'closed');
    }

    public function test_the_ability_and_the_mall_id_are_described_for_administrators(): void
    {
        $this->assertArrayHasKey('shops:sync', ApiKey::ABILITIES);
        $this->get('/docs')->assertOk()->assertSee('shops:sync')->assertSee('/maps/{map}/shops/{shopId}', false)->assertSee('no_mall');
    }
}

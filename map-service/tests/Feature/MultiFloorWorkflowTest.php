<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapFacility;
use App\Models\MapGraphEdit;
use App\Models\MapShop;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\MapEditService;
use App\Services\MapPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\GlbBuilder;
use Tests\TestCase;

class MultiFloorWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
    }

    public function test_raw_two_storey_glb_browses_2d_and_3d_with_zero_walkways_and_routes_only_after_explicit_connector(): void
    {
        $scan = (new GlbBuilder)
            ->floor(0, -4, 24, 0, 0.0)->room(0, -4, 24, 0, 0.0, 3.0)->ceiling(0, -4, 24, 0, 3.0)
            ->floor(0, -4, 24, 0, 3.4)->room(0, -4, 24, 0, 3.4, 6.4)->ceiling(0, -4, 24, 0, 6.4);

        $this->actingAs($this->admin)->post(route('admin.maps.import'), [
            'model' => UploadedFile::fake()->createWithContent('TwoStoreyMall.glb', $scan->bytes()),
            'name' => 'Two Storey Mall',
        ])->assertRedirect();

        $map = MallMap::query()->sole();
        app(MapPublisher::class)->assignMall($map, 'two-storey-mall');
        app(MapPublisher::class)->publish($map);
        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall', ['maps:read'], null, ['http://127.0.0.1:8000']);

        $embedPage = $this->get($this->withToken($plain)->postJson('/api/v1/embed-links', ['mall_ref' => 'two-storey-mall'])->assertCreated()->json('data.url'));
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $embedPage->assertOk()->getContent(), $match);
        $token = json_decode(html_entity_decode($match[1]), true)['token'];

        // Step 1: With 0 walkways, visitor data still provides 2D plans and 3D models for both floors.
        $data = $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $map))->assertOk();
        $this->assertSame(['G', 'F1'], $data->json('data.floors.*.floor_code'));
        $this->assertNotEmpty($data->json('data.floors.0.plan.url'));
        $this->assertNotEmpty($data->json('data.floors.1.plan.url'));
        $this->assertNotEmpty($data->json('data.floors.0.model_url'));
        $this->assertNotEmpty($data->json('data.floors.1.model_url'));
        $this->assertSame([], $data->json('data.edges'));

        // Step 2: Author walkways, QR checkpoint on G, and destination on F1 without a connector yet.
        $edits = app(MapEditService::class);
        $gPath = $edits->createPath($map, 'G', [[2, 2], [12, 2], [20, 2]]);
        $f1Path = $edits->createPath($map, 'F1', [[12, 2], [20, 2]]);
        $qr = $edits->createPoint($map, [
            'kind' => 'checkpoint',
            'name' => 'Ground Entrance QR',
            'floor_code' => 'G',
            'x' => 2.0,
            'y' => 1.2,
            'checkpoint_code' => 'G-C01',
            'qr_yaw' => 90,
        ]);
        $shopEntrance = $edits->createPoint($map, [
            'kind' => 'shop_entrance',
            'name' => 'Upper Bookshop Door',
            'floor_code' => 'F1',
            'x' => 20.0,
            'y' => 2.5,
            'unit_code' => 'F1-201',
            'is_primary' => true,
        ]);

        // Attach synced shop and placed facility so shop: and facility-id: places work too.
        $shop = MapShop::query()->create(['mall_id' => 'two-storey-mall-id', 'shop_id' => 'shop-upper-books', 'name' => 'Upper Bookshop', 'codes' => ['F1-201'], 'schedule' => ['type' => 'always'], 'timezone' => 'Asia/Dhaka', 'synced_version' => 1]);
        $map->shops()->attach($shop->id);
        $shopEntrance->refresh();
        $edits->updatePoint($shopEntrance, ['shop_id' => $shop->shop_id]);
        $facility = MapFacility::query()->create(['mall_id' => 'two-storey-mall-id', 'facility_id' => 'fac-f1-wc', 'name' => 'F1 Washroom', 'facility_type' => 'toilet', 'floor_code' => 'F1', 'status' => 'open', 'is_accessible' => true, 'synced_version' => 1]);
        $map->facilities()->attach($facility->id);
        $f1Codes = $f1Path->cornerCodes();
        $gCodes = $gPath->cornerCodes();
        $this->putJson(route('admin.maps.facilities.link', [$map, $facility->facility_id]), ['node_code' => $f1Codes[1]])->assertOk();

        $slug = Checkpoint::query()->where('checkpoint_code', 'G-C01')->value('public_slug');
        $this->assertNotNull($slug);

        // Before a connector exists, cross-floor routing must fail cleanly (no straight-line jumps across floors).
        $this->withHeader('X-Embed-Token', $token)
            ->getJson(route('embed.route', $map).'?'.http_build_query(['from' => "checkpoint:{$slug}", 'to' => ["shop:{$shop->shop_id}"]]))
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'unreachable');

        // Same-floor connector and bidirectional escalator must be refused.
        $this->postJson(route('admin.maps.graph.store', $map), [
            'action' => 'add_connector', 'from_code' => $gCodes[0], 'to_code' => $gCodes[1], 'connector_type' => 'stairs', 'direction' => 'both',
        ])->assertUnprocessable()->assertJsonValidationErrors('graph');
        $this->postJson(route('admin.maps.graph.store', $map), [
            'action' => 'add_connector', 'from_code' => $gCodes[1], 'to_code' => $f1Codes[0], 'connector_type' => 'escalator', 'direction' => 'both',
        ])->assertUnprocessable()->assertJsonValidationErrors('graph');

        // Step 3: Add stairs connector and elevator connector between G landing ($gCodes[1]) and F1 landing ($f1Codes[0]).
        $stairsResp = $this->postJson(route('admin.maps.graph.store', $map), [
            'action' => 'add_connector',
            'from_code' => $gCodes[1],
            'to_code' => $f1Codes[0],
            'connector_type' => 'stairs',
            'connector_name' => 'Atrium Stairs',
            'direction' => 'both',
        ])->assertCreated();
        $stairsKey = $stairsResp->json('data.key');

        // Non-step-free route succeeds across floors using Atrium Stairs.
        $route = $this->withHeader('X-Embed-Token', $token)
            ->getJson(route('embed.route', $map).'?'.http_build_query(['from' => "checkpoint:{$slug}", 'to' => ["shop:{$shop->shop_id}"]]))
            ->assertOk();
        $this->assertSame(['G', 'F1'], $route->json('data.floors'));
        $connectorStep = collect($route->json('data.steps'))->firstWhere('type', 'connector');
        $this->assertNotNull($connectorStep);
        $this->assertSame('Atrium Stairs', $connectorStep['connector']);

        // Step-free route is unreachable while only stairs exist.
        $this->withHeader('X-Embed-Token', $token)
            ->getJson(route('embed.route', $map).'?'.http_build_query(['from' => "checkpoint:{$slug}", 'to' => ["facility-id:{$facility->facility_id}"], 'step_free' => 1]))
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'unreachable');

        // Undo stairs and add a lift instead (both G -> F1).
        $stairsEdit = MapGraphEdit::query()->where('mall_map_id', $map->id)->where('key', $stairsKey)->firstOrFail();
        $this->deleteJson(route('admin.maps.graph.destroy', [$map, $stairsEdit]))->assertNoContent();
        $this->postJson(route('admin.maps.graph.store', $map), [
            'action' => 'add_connector',
            'from_code' => $gCodes[1],
            'to_code' => $f1Codes[0],
            'connector_type' => 'elevator',
            'connector_name' => 'Central Lift',
            'direction' => 'both',
        ])->assertCreated();

        // Rebuild graph preserves the connector edit.
        $this->artisan('map:rebuild-graph', ['map' => $map->id])->assertSuccessful();

        $stepFreeRoute = $this->withHeader('X-Embed-Token', $token)
            ->getJson(route('embed.route', $map).'?'.http_build_query(['from' => "checkpoint:{$slug}", 'to' => ["facility-id:{$facility->facility_id}"], 'step_free' => 1]))
            ->assertOk();
        $this->assertSame('Central Lift', collect($stepFreeRoute->json('data.steps'))->firstWhere('type', 'connector')['connector']);

        // Step 4: Route context (shop: and facility-id:) carries cleanly into AR launch without exposing API key.
        foreach (["shop:{$shop->shop_id}", "facility-id:{$facility->facility_id}"] as $dest) {
            $arLink = $this->withHeader('X-Embed-Token', $token)
                ->getJson(route('embed.ar-link', $map).'?'.http_build_query([
                    'from' => "checkpoint:{$slug}",
                    'to' => $dest,
                    'step_free' => 1,
                    'lang' => 'en',
                ]))
                ->assertOk()
                ->json('data.url');
            $this->assertStringNotContainsString($plain, $arLink);
            $arPage = $this->get($arLink)->assertOk();
            preg_match('#<script type="application/json" id="ar-config">(.*?)</script>#s', $arPage->getContent(), $arMatch);
            $arConfig = json_decode(html_entity_decode($arMatch[1]), true);
            $this->assertSame($dest, $arConfig['to']);
            $this->assertSame("checkpoint:{$slug}", $arConfig['from']);
            $this->assertTrue($arConfig['stepFree']);
        }
    }
}

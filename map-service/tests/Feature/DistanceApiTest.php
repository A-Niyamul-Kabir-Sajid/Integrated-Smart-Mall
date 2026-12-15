<?php

namespace Tests\Feature;

use App\Exceptions\RouteNotPossible;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapShop;
use App\Services\EdgeStatusService;
use App\Services\Routing\RouteGraph;
use App\Services\Routing\RoutePlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ISM-206: walking distances from one place to many in one call. Every
 * distance must be exactly the length and time of the route the routes
 * endpoint gives for that one destination, so the assistant and the map
 * never disagree.
 */
class DistanceApiTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        [, $this->key] = $this->apiKey();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function slug(string $code): string
    {
        return Checkpoint::query()->where('checkpoint_code', $code)->value('public_slug');
    }

    /**
     * Every place a visitor can ask for on the pilot map: each node, unit,
     * facility type and checkpoint.
     *
     * @return list<string>
     */
    private function everyPlace(): array
    {
        $places = $this->withToken($this->key)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places');
        $nodes = array_map(fn (array $node): string => "node:{$node['code']}", array_values(RouteGraph::load($this->map)->nodes));

        return array_values(array_unique([
            ...$nodes,
            ...array_column($places['units'], 'place'),
            ...array_column($places['facility_types'], 'place'),
            ...array_column($places['checkpoints'], 'place'),
        ]));
    }

    /**
     * Asks for the distances from one start to every place, then asks the
     * route planner for each place on its own, and checks they agree.
     *
     * @param  list<string>  $hiddenFloors
     */
    private function assertDistancesMatchRoutes(string $from, bool $stepFree, string $cost, array $hiddenFloors = []): void
    {
        $planner = app(RoutePlanner::class);
        $places = $this->everyPlace();
        $this->assertGreaterThan(20, count($places));

        foreach (array_chunk($places, 50) as $chunk) {
            $answer = $planner->distances($this->map, $from, $chunk, $stepFree, $cost, $hiddenFloors);
            $this->assertCount(count($chunk), $answer['results']);

            foreach ($chunk as $index => $place) {
                $result = $answer['results'][$index];
                $this->assertSame($place, $result['place']);
                try {
                    $route = $planner->plan($this->map, $from, [$place], $stepFree, $cost, $hiddenFloors);
                } catch (RouteNotPossible $error) {
                    $this->assertSame($error->reason, $result['status'], "{$from} to {$place}");
                    $this->assertNull($result['length_m']);

                    continue;
                }
                $context = "{$from} to {$place} (step-free ".($stepFree ? 'on' : 'off').", by {$cost})";
                $this->assertSame('ok', $result['status'], $context);
                $this->assertEquals($route['total']['length_m'], $result['length_m'], $context);
                $this->assertEquals($route['total']['seconds'], $result['seconds'], $context);
                $this->assertSame($route['total']['minutes'], $result['minutes'], $context);
                $this->assertSame($route['to'][0]['node_code'], $result['node_code'], $context);
            }
        }
    }

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function routeModes(): array
    {
        return [
            'fastest' => [false, 'time'],
            'shortest' => [false, 'distance'],
            'step-free fastest' => [true, 'time'],
            'step-free shortest' => [true, 'distance'],
        ];
    }

    #[DataProvider('routeModes')]
    public function test_every_distance_equals_the_route_from_each_qr_code(bool $stepFree, string $cost): void
    {
        foreach (['G-C01', '1-C01'] as $code) {
            $this->assertDistancesMatchRoutes('checkpoint:'.$this->slug($code), $stepFree, $cost);
        }
    }

    #[DataProvider('routeModes')]
    public function test_every_distance_still_equals_the_route_when_connectors_are_closed(bool $stepFree, string $cost): void
    {
        app(EdgeStatusService::class)->set($this->map, 'G-X-East-Escalator', '1-X-East-Escalator', 'closed', 'Repairs');
        $this->assertDistancesMatchRoutes('node:G-C01', $stepFree, $cost);

        app(EdgeStatusService::class)->set($this->map, 'G-X-Central-Lift', '1-X-Central-Lift', 'closed', 'Broken');
        $this->assertDistancesMatchRoutes('node:G-C01', $stepFree, $cost);
    }

    /**
     * A corridor junction and one shop door that are not step-free: a
     * step-free route may end at such a node but never walk through it.
     */
    #[DataProvider('routeModes')]
    public function test_every_distance_equals_the_route_when_some_nodes_are_not_step_free(bool $stepFree, string $cost): void
    {
        DB::table('map_nodes')->where('mall_map_id', $this->map->id)->whereIn('node_code', ['G-N0001', 'E-G-101-B'])->update(['is_accessible' => false]);

        foreach (['node:G-C01', 'node:1-C01', 'node:G-N0001', 'node:E-G-101-B'] as $from) {
            $this->assertDistancesMatchRoutes($from, $stepFree, $cost);
        }

        if ($stepFree) {
            $toShop = app(RoutePlanner::class)->distances($this->map, 'node:G-C01', ['unit:G-101', 'node:G-N0002'], true, $cost)['results'];
            $this->assertSame('E-G-101-B', $toShop[0]['node_code'], 'the door that is not step-free is still a destination');
            $this->assertSame('unreachable', $toShop[1]['status'], 'but nothing is reached through the junction that is not step-free');
        }
    }

    public function test_every_distance_equals_the_route_with_a_floor_hidden(): void
    {
        $this->assertDistancesMatchRoutes('node:G-C01', false, 'time', ['1']);
    }

    public function test_the_api_answers_by_mall_and_by_map_with_known_figures(): void
    {
        $slug = $this->slug('G-C01');

        $this->withToken($this->key)->getJson('/api/v1/malls/demo-mall/distances?'.http_build_query(['from' => "checkpoint:{$slug}", 'to' => ['unit:1-205', 'unit:G-101']]))
            ->assertOk()
            ->assertJsonPath('data.map_id', $this->map->id)
            ->assertJsonPath('data.mall_ref', 'demo-mall')
            ->assertJsonPath('data.cost', 'time')
            ->assertJsonPath('data.step_free', false)
            ->assertJsonPath('data.from.place', "checkpoint:{$slug}")
            ->assertJsonPath('data.from.floor_code', 'G')
            ->assertJsonPath('data.results.0.place', 'unit:1-205')
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.seconds', 29)
            ->assertJsonPath('data.results.0.node_code', 'E-1-205')
            ->assertJsonPath('data.results.0.floor_code', '1')
            ->assertJsonPath('data.results.1.place', 'unit:G-101')
            ->assertJsonPath('data.results.1.status', 'ok');

        $this->withToken($this->key)->postJson("/api/v1/maps/{$this->map->id}/distances", ['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'step_free' => true, 'cost' => 'distance'])
            ->assertOk()
            ->assertJsonPath('data.step_free', true)
            ->assertJsonPath('data.cost', 'distance')
            ->assertJsonPath('data.results.0.length_m', 37);
    }

    public function test_each_destination_has_its_own_status_and_one_bad_place_does_not_fail_the_rest(): void
    {
        // 07:45 in Khulna: Gadget Hub opens at 10:00.
        Carbon::setTestNow('2026-12-08 01:45:00 UTC');
        $shop = MapShop::query()->create(['mall_id' => 'demo-mall-id', 'shop_id' => 'shop-gadget-hub', 'name' => 'Gadget Hub', 'codes' => ['G-101'], 'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '21:00'], 'timezone' => 'Asia/Dhaka', 'synced_version' => 1]);
        $this->map->shops()->attach($shop->id);
        foreach (['E-G-101', 'E-G-101-B'] as $door) {
            DB::table('map_entrance_shops')->insert(['mall_map_id' => $this->map->id, 'node_code' => $door, 'map_shop_id' => $shop->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        app(EdgeStatusService::class)->set($this->map, 'G-X-Central-Lift', '1-X-Central-Lift', 'closed', 'Broken');

        $results = $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', [
            'from' => 'node:G-C01',
            'to' => ['unit:1-205', 'unit:G-999', 'shop:shop-gadget-hub', 'facility-type:toilet'],
            'step_free' => true,
        ])->assertOk()->json('data.results');

        $this->assertSame(['unreachable', 'unknown_place', 'closed', 'ok'], array_column($results, 'status'));
        $this->assertSame('Shop 1-205', $results[0]['label']);
        $this->assertStringContainsString('no open step-free route', $results[0]['message']);
        $this->assertNull($results[1]['label']);
        $this->assertSame('Gadget Hub is closed or hidden now.', $results[2]['message']);
        $this->assertNull($results[2]['length_m']);
        $this->assertIsFloat($results[3]['length_m'] + 0.0);

        $hidden = $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'hidden_floors' => ['1']])
            ->assertOk()->json('data.results.0');
        $this->assertSame('floor_hidden', $hidden['status']);
    }

    public function test_bad_questions_get_422(): void
    {
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['to' => ['unit:G-101']])
            ->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-C01', 'to' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-C01', 'to' => array_fill(0, 51, 'unit:G-101')])
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-C01', 'to' => ['unit:G-101'], 'cost' => 'cheapest'])
            ->assertUnprocessable()->assertJsonValidationErrors('cost');
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-N9999', 'to' => ['unit:G-101']])
            ->assertUnprocessable()->assertJsonPath('reason', 'unknown_place')->assertJsonValidationErrors('from');
        $this->withToken($this->key)->postJson('/api/v1/malls/demo-mall/distances', ['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'hidden_floors' => ['G']])
            ->assertUnprocessable()->assertJsonPath('reason', 'floor_hidden');
    }

    public function test_distances_need_a_read_key_and_a_published_map(): void
    {
        $this->getJson('/api/v1/malls/demo-mall/distances?from=node:G-C01&to=unit:G-101')->assertUnauthorized();
        [, $writerOnly] = $this->apiKey(['annotations:write']);
        $this->withToken($writerOnly)->getJson('/api/v1/malls/demo-mall/distances?from=node:G-C01&to=unit:G-101')->assertForbidden();
        $this->withToken($this->key)->getJson('/api/v1/malls/no-such-mall/distances?from=node:G-C01&to=unit:G-101')->assertNotFound();

        $draft = $this->pilotMap('draft-mall', publish: false);
        $this->withToken($this->key)->getJson("/api/v1/maps/{$draft->id}/distances?from=node:G-C01&to=unit:G-101")->assertNotFound();
    }

    public function test_the_api_docs_describe_distances(): void
    {
        $this->get('/docs')->assertOk()
            ->assertSee('<h2 id="distances">Distances</h2>', false)
            ->assertSee('/malls/{mall}/distances')
            ->assertSee('floor_hidden');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEdge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-195: the 3D editor reads a map's QR codes and walkways as JSON from
 * the same addresses as the QR codes and Closures pages, and closes or
 * reopens a walkway there. Pilot fixture: QR codes G-C01 and 1-C01.
 */
class EditorListsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['mapservice.qr_url' => 'https://mall.example/malls/{mall}/map/qr/{slug}']);
        $this->admin = User::factory()->create();
        $this->map = $this->pilotMap();
    }

    /**
     * Two nodes joined by an ordinary walkway (no lift or escalator).
     *
     * @return array{0: string, 1: string}
     */
    private function walkwayEnds(): array
    {
        $edge = MapEdge::query()->where('mall_map_id', $this->map->id)->whereNull('map_connector_id')->whereNull('parent_edge_id')->with(['fromNode', 'toNode'])->firstOrFail();

        return [$edge->fromNode->node_code, $edge->toNode->node_code];
    }

    public function test_the_editor_reads_every_walkway_of_its_map_with_both_ends_named(): void
    {
        $pairs = MapEdge::query()->where('mall_map_id', $this->map->id)->whereNull('parent_edge_id')->get()
            ->map(fn (MapEdge $edge): string => min($edge->from_node_id, $edge->to_node_id).'-'.max($edge->from_node_id, $edge->to_node_id))->unique();

        $response = $this->actingAs($this->admin)->getJson(route('admin.maps.closures', $this->map))->assertOk()
            ->assertJsonPath('total', $pairs->count())
            ->assertJsonPath('page_url', route('admin.maps.closures', $this->map))
            ->assertJsonCount($pairs->count(), 'walkways');
        $lift = collect($response->json('walkways'))->firstWhere('connector', 'Central Lift');
        $this->assertNotNull($lift, 'lifts are listed with the walkways');
        $this->assertEqualsCanonicalizing(['G', '1'], [$lift['from_floor'], $lift['to_floor']]);
        $this->assertFalse($lift['closed']);
        $this->assertNull($lift['changed_at']);
        $this->assertGreaterThan(0, $lift['length_m'], 'its length in metres');

        $search = $this->getJson(route('admin.maps.closures', ['mallMap' => $this->map, 'q' => 'Central-Lift']))->assertOk()->json();
        $this->assertSame($pairs->count(), $search['total'], 'the total counts every walkway');
        $this->assertNotEmpty($search['walkways']);
        foreach ($search['walkways'] as $walkway) {
            $this->assertStringContainsStringIgnoringCase('central-lift', $walkway['from'].' '.$walkway['to']);
        }
    }

    public function test_the_editor_closes_a_walkway_with_a_reason_and_reopens_it(): void
    {
        [$from, $to] = $this->walkwayEnds();
        $this->actingAs($this->admin);

        $this->postJson(route('admin.maps.closures.update', $this->map), ['from' => $from, 'to' => $to, 'status' => 'closed', 'reason' => 'Cleaning', 'both_ways' => true])
            ->assertOk()
            ->assertJsonPath('data', ['from' => $from, 'to' => $to, 'status' => 'closed', 'directions' => 2])
            ->assertJsonPath('message', "Both directions between {$from} and {$to} closed; routes now go around.");

        $closed = collect($this->getJson(route('admin.maps.closures', $this->map))->json('walkways'))
            ->first(fn (array $walkway): bool => [$walkway['from'], $walkway['to']] === [$from, $to] || [$walkway['from'], $walkway['to']] === [$to, $from]);
        $this->assertTrue($closed['closed']);
        $this->assertSame('Cleaning', $closed['reason']);
        $this->assertNotNull($closed['changed_at']);
        $this->getJson(route('admin.maps.graph', $this->map))->assertOk()
            ->assertJsonFragment(['from' => $closed['from'], 'to' => $closed['to'], 'closed' => true]);

        $this->postJson(route('admin.maps.closures.update', $this->map), ['from' => $to, 'to' => $from, 'status' => 'open', 'both_ways' => true])
            ->assertOk()->assertJsonPath('message', "Both directions between {$to} and {$from} open again.");
        $this->assertSame(0, $this->map->edges()->where('status', 'closed')->count());
    }

    public function test_a_pair_that_is_no_walkway_is_refused_with_its_reason(): void
    {
        [$from] = $this->walkwayEnds();
        $this->actingAs($this->admin);

        $this->postJson(route('admin.maps.closures.update', $this->map), ['from' => $from, 'to' => 'NOPE', 'status' => 'closed'])
            ->assertUnprocessable()->assertJsonValidationErrors(['to' => "{$from} or NOPE is not a node of this map."]);
        $this->postJson(route('admin.maps.closures.update', $this->map), ['from' => $from, 'to' => $from, 'status' => 'shut'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(0, $this->map->edges()->where('status', 'closed')->count());

        // The Closures page form still goes back with the reason under the field.
        $this->from(route('admin.maps.closures', $this->map))->post(route('admin.maps.closures.update', $this->map), ['from' => $from, 'to' => 'NOPE', 'status' => 'closed'])
            ->assertRedirect(route('admin.maps.closures', $this->map))
            ->assertSessionHasErrors(['to' => "{$from} or NOPE is not a node of this map."])
            ->assertSessionHasInput('to', 'NOPE');
    }

    public function test_the_editor_reads_the_qr_codes_of_its_map_with_their_place_state_and_page(): void
    {
        $retired = Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', '1-C01')->sole();
        $retired->forceFill(['status' => 'retired'])->save();

        $codes = collect($this->actingAs($this->admin)->getJson(route('admin.maps.qr-codes', $this->map))->assertOk()
            ->assertJsonPath('mall_ref', 'demo-mall')
            ->assertJsonPath('page_url', route('admin.maps.qr-codes', $this->map))
            ->json('codes'))->keyBy('checkpoint_code');

        $this->assertSame(['1-C01', 'G-C01'], $codes->keys()->all());
        $entrance = $codes['G-C01'];
        $this->assertSame('active', $entrance['status']);
        $this->assertSame('G', $entrance['floor_code']);
        $this->assertSame('G-C01', $entrance['node_code']);
        $this->assertNotNull($entrance['label']);
        $this->assertStringStartsWith('https://mall.example/malls/demo-mall/map/qr/', $entrance['url']);
        $this->assertEquals(['x' => -0.8, 'y' => 0.0, 'z' => 1.4], $entrance['position'], 'where the code hangs, to go to it');
        $this->assertSame(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']), $entrance['page_url'], 'the page of the code itself (ISM-196)');
        $this->assertSame('retired', $codes['1-C01']['status']);

        $this->get(route('admin.maps.qr-codes', $this->map))->assertOk()->assertSee('id="qr-G-C01"', false);
    }

    public function test_the_codes_of_a_map_without_a_mall_have_no_address_yet(): void
    {
        $annex = $this->pilotMap(null, publish: false);

        $codes = $this->actingAs($this->admin)->getJson(route('admin.maps.qr-codes', $annex))->assertOk()
            ->assertJsonPath('mall_ref', null)->json('codes');

        $this->assertCount(2, $codes);
        foreach ($codes as $code) {
            $this->assertSame('no_address', $code['status']);
            $this->assertNull($code['url']);
        }
    }

    public function test_guests_cannot_read_or_change_the_lists(): void
    {
        [$from, $to] = $this->walkwayEnds();

        $this->getJson(route('admin.maps.closures', $this->map))->assertUnauthorized();
        $this->getJson(route('admin.maps.qr-codes', $this->map))->assertUnauthorized();
        $this->postJson(route('admin.maps.closures.update', $this->map), ['from' => $from, 'to' => $to, 'status' => 'closed'])->assertUnauthorized();
        $this->assertSame(0, $this->map->edges()->where('status', 'closed')->count());
    }
}

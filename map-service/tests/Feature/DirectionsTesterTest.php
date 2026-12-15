<?php

namespace Tests\Feature;

use App\Models\MallMap;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\EdgeStatusService;
use App\Services\EmbedService;
use App\Services\Routing\RoutePlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-204: administrators test directions on published and draft maps in the
 * visitors' viewer, with diagnostics from the visitors' route engine; drafts
 * stay private and guests are refused.
 */
class DirectionsTesterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['email' => 'admin@map.test']);
        $this->map = $this->pilotMap();
    }

    /**
     * @return array<string, mixed>
     */
    private function viewerConfig(TestResponse $page): array
    {
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $page->getContent(), $match);

        return json_decode(html_entity_decode($match[1] ?? '{}'), true);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function diagnostics(array $query): TestResponse
    {
        return $this->actingAs($this->admin)->getJson(route('admin.maps.directions.diagnostics', $this->map).'?'.http_build_query($query));
    }

    public function test_guests_are_refused_everywhere(): void
    {
        $this->get(route('admin.maps.directions', $this->map))->assertRedirect('/login');
        $this->get(route('admin.maps.directions.viewer', $this->map))->assertRedirect('/login');
        $this->getJson(route('admin.maps.directions.diagnostics', $this->map).'?from=node:G-C01&to=unit:1-205')->assertUnauthorized();
    }

    public function test_the_maps_page_links_the_tester_and_the_page_frames_the_visitors_viewer(): void
    {
        $this->actingAs($this->admin)->get('/admin/maps')
            ->assertOk()
            ->assertSee(route('admin.maps.directions', $this->map), false)
            ->assertSee('Test directions');

        $page = $this->actingAs($this->admin)->get(route('admin.maps.directions', $this->map).'?from=node:G-C01&to=unit:1-205')->assertOk();
        $page->assertSee('Test directions: Pilot mall')
            ->assertSee('id="directions-viewer"', false)
            ->assertSee(e(route('admin.maps.directions.viewer', ['mallMap' => $this->map, 'from' => 'node:G-C01', 'to' => 'unit:1-205'])), false)
            ->assertSee('Show diagnostics')
            ->assertDontSee('Visitors cannot open this map');
    }

    public function test_the_viewer_is_the_visitors_page_with_an_administrators_token_and_no_ar(): void
    {
        $viewer = $this->actingAs($this->admin)->get(route('admin.maps.directions.viewer', $this->map).'?from=node:G-C01&to=unit:1-205')->assertOk();

        $viewer->assertSee(asset('embed/embed.js'), false);
        $this->assertStringContainsString("frame-ancestors 'self'", $viewer->headers->get('Content-Security-Policy'));
        $config = $this->viewerConfig($viewer);
        $this->assertNull($config['arLinkUrl']);
        $this->assertSame([preg_replace('#^(https?://[^/]+).*$#', '$1', url('/'))], $config['origins']);
        $this->assertSame('node:G-C01', $config['from']);
        $this->assertSame(['unit:1-205'], $config['to']);

        // The token reads the map and asks the visitors' route endpoint, which gives the planner's route.
        $token = $config['token'];
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertOk()->assertJsonPath('data.map.id', $this->map->id);
        $route = $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.route', $this->map).'?from=node:G-C01&to[]=unit:1-205')->assertOk()->json('data');
        $planned = app(RoutePlanner::class)->plan($this->map, 'node:G-C01', ['unit:1-205']);
        $this->assertSame(array_column($planned['path'], 'node_code'), array_column($route['path'], 'node_code'));

        // No AR links from the tester.
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.ar-link', $this->map).'?to=unit:1-205')
            ->assertForbidden()
            ->assertJsonPath('reason', 'admin_preview');
    }

    public function test_a_draft_map_opens_for_administrators_only(): void
    {
        $draft = $this->pilotMap('draft-mall', publish: false);
        $this->assertFalse($draft->isPublished());

        $this->actingAs($this->admin)->get(route('admin.maps.directions', $draft))
            ->assertOk()
            ->assertSee('Visitors cannot open this map. Only signed-in administrators can test it here.');
        $token = $this->viewerConfig($this->actingAs($this->admin)->get(route('admin.maps.directions.viewer', $draft))->assertOk())['token'];
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $draft))->assertOk();
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.route', $draft).'?from=node:G-C01&to[]=unit:1-205')->assertOk();

        // A visitor's token (an API key's) still refuses the draft, and the visitors' page says it is not available.
        [$key] = app(ApiKeyIssuer::class)->issue('Smart Mall app', ['maps:read'], null, ['http://127.0.0.1:8000']);
        $visitorToken = app(EmbedService::class)->token($key, $draft);
        $this->withHeader('X-Embed-Token', $visitorToken)->getJson(route('embed.data', $draft))->assertUnauthorized();

        // The administrator's token names its map: another map refuses it.
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertUnauthorized();
    }

    public function test_an_administrators_token_ends_with_the_administrator_and_cannot_be_forged(): void
    {
        $token = app(EmbedService::class)->adminToken($this->admin, $this->map);
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertOk();

        $middle = intdiv(strlen($token), 2);
        $tampered = substr_replace($token, $token[$middle] === 'A' ? 'B' : 'A', $middle, 1);
        $this->withHeader('X-Embed-Token', $tampered)->getJson(route('embed.data', $this->map))->assertUnauthorized();
        $this->admin->delete();
        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertUnauthorized();
    }

    public function test_an_administrators_token_expires(): void
    {
        $token = app(EmbedService::class)->adminToken($this->admin, $this->map);
        $this->travel(121)->minutes();

        $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertUnauthorized();
    }

    public function test_diagnostics_describe_the_graph_and_each_segment_of_the_visitors_route(): void
    {
        $data = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205']])->assertOk()->json('data');
        $planned = app(RoutePlanner::class)->plan($this->map, 'node:G-C01', ['unit:1-205']);

        $this->assertNull($data['error']);
        $this->assertSame(array_column($planned['path'], 'node_code'), array_column($data['route']['path'], 'node_code'));
        $this->assertSame(['G-C01', 'G-N0001', 'G-X-East-Escalator', '1-X-East-Escalator', '1-N0002'], array_column($data['segments'], 'from'));
        $this->assertEqualsWithDelta($planned['total']['length_m'], array_sum(array_column($data['segments'], 'length_m')), 0.06);
        $this->assertEqualsWithDelta($planned['total']['seconds'], array_sum(array_column($data['segments'], 'seconds')), 0.3);
        $this->assertSame([['name' => 'East Escalator', 'type' => 'escalator', 'from_floor' => 'G', 'to_floor' => '1']], array_map(
            fn (array $c): array => array_intersect_key($c, array_flip(['name', 'type', 'from_floor', 'to_floor'])),
            $data['connectors_used'],
        ));
        $this->assertSame('East Escalator', $data['segments'][2]['connector']['name']);

        $graph = $data['graph'];
        $this->assertSame('published', $graph['status']);
        $this->assertSame(DB::table('map_nodes')->where('mall_map_id', $this->map->id)->count(), $graph['nodes']);
        $this->assertSame(DB::table('map_edges')->where('mall_map_id', $this->map->id)->count(), $graph['edges_open'] + $graph['edges_closed']);
        $this->assertSame(['G', '1'], array_column($graph['floors'], 'floor_code'));
        $this->assertContains('Central Lift', array_column($graph['connectors'], 'name'));
        $this->assertGreaterThan(0, $graph['qr_codes']);

        // Step-free and by distance are passed to the same engine.
        $stepFree = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'step_free' => 1])->assertOk()->json('data');
        $this->assertSame('Central Lift', $stepFree['connectors_used'][0]['name']);
        $this->assertTrue($stepFree['route']['step_free']);
    }

    public function test_diagnostics_say_why_a_place_cannot_be_reached(): void
    {
        // A closed lift: no step-free way upstairs, and the closed lift is named.
        app(EdgeStatusService::class)->set($this->map, 'G-X-Central-Lift', '1-X-Central-Lift', 'closed', 'Broken');
        $closed = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'step_free' => 1])->assertOk()->json('data.error');
        $this->assertSame('unreachable', $closed['reason']);
        $this->assertStringContainsString('There is no open step-free route', $closed['message']);
        $this->assertStringContainsString('Closed walkways block every way there', implode(' ', $closed['explanation']));
        $this->assertStringContainsString('G-X-Central-Lift → 1-X-Central-Lift (Central Lift)', implode(' ', $closed['explanation']));
        app(EdgeStatusService::class)->set($this->map, 'G-X-Central-Lift', '1-X-Central-Lift', 'open');

        // A lift that is not step-free: only stairs and escalators lead up.
        $lift = DB::table('map_connectors')->where('mall_map_id', $this->map->id)->where('name', 'Central Lift')->value('id');
        DB::table('map_edges')->where('mall_map_id', $this->map->id)->where('map_connector_id', $lift)->update(['is_accessible' => false]);
        $steps = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'step_free' => 1])->assertOk()->json('data.error.explanation');
        $this->assertStringContainsString('Only stairs, escalators or other walkways that are not step-free lead there', implode(' ', $steps));

        // Without the stairs and the lift, the up escalator is the only link: one way.
        $stairs = DB::table('map_connectors')->where('mall_map_id', $this->map->id)->where('name', 'Main Stairs')->value('id');
        DB::table('map_edges')->where('mall_map_id', $this->map->id)->whereIn('map_connector_id', [$lift, $stairs])->delete();
        $oneWay = $this->diagnostics(['from' => 'node:1-C01', 'to' => ['unit:G-101']])->assertOk()->json('data.error.explanation');
        $this->assertStringContainsString('Only one-way walkways', implode(' ', $oneWay));
        $this->assertStringContainsString('on floor 1;', implode(' ', $oneWay));

        // Without the escalator too, the floors are separate parts.
        DB::table('map_edges')->where('mall_map_id', $this->map->id)->whereNotNull('map_connector_id')->delete();
        $apart = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205']])->assertOk()->json('data.error.explanation');
        $this->assertStringContainsString('they are separate parts', implode(' ', $apart));
    }

    public function test_diagnostics_report_other_refusals_and_check_their_input(): void
    {
        $unknown = $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:Z-1']])->assertOk()->json('data.error');
        $this->assertSame('unknown_place', $unknown['reason']);
        $this->assertSame([], $unknown['explanation']);

        $this->diagnostics(['to' => ['unit:1-205']])->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->diagnostics(['from' => 'node:G-C01', 'to' => ['unit:1-205'], 'cost' => 'cheapest'])->assertUnprocessable()->assertJsonValidationErrors('cost');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\MapNodeSetting;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Hiding signs, advertisements, shop doors, facilities and points, and their
 * opening hours. Pilot fixture: shop G-101 has the doors E-G-101 and
 * E-G-101-B on floor G; the prayer room (1-F-Prayer-Room) is on floor 1.
 * The mall's time zone is the default, Asia/Dhaka (UTC+6); it is Monday
 * 2026-12-07 12:00 there (06:00 UTC).
 */
class VisibilityTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    private string $reader;

    private string $writer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['mapservice.timezone' => 'Asia/Dhaka']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 06:00', 'UTC'));
        $this->map = $this->pilotMap();
        [, $this->reader] = $this->apiKey(['maps:read']);
        [, $this->writer] = $this->apiKey(['maps:read', 'annotations:write']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function annotation(array $overrides): TestResponse
    {
        return $this->withToken($this->writer)->postJson("/api/v1/maps/{$this->map->id}/annotations", $this->annotationPayload(['id' => null] + $overrides));
    }

    /**
     * @return list<string>
     */
    private function publicTexts(string $query = ''): array
    {
        return collect($this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/annotations{$query}")->assertOk()->json('data'))->pluck('text')->sort()->values()->all();
    }

    private function route(string $to): TestResponse
    {
        return $this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/routes?from=node:G-C01&to={$to}");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function setting(string $node, array $data): TestResponse
    {
        return $this->actingAs(User::factory()->create())->postJson(route('admin.maps.node-settings', $this->map), ['node_code' => $node] + $data);
    }

    public function test_hidden_and_closed_signs_and_advertisements_leave_what_visitors_see(): void
    {
        $this->annotation(['text' => 'Always'])->assertCreated()
            ->assertJsonPath('data.hidden', false)->assertJsonPath('data.schedule', null)
            ->assertJsonPath('data.availability', ['state' => 'open', 'visible' => true, 'open_now' => true, 'hours' => 'Always on']);
        $this->annotation(['text' => 'Hidden', 'hidden' => true])->assertCreated()->assertJsonPath('data.availability.state', 'hidden');
        $this->annotation(['text' => 'Evening sale', 'kind' => 'advertisement', 'unit_code' => null, 'schedule' => ['type' => 'daily', 'opens' => '18:00', 'closes' => '23:00']])
            ->assertCreated()->assertJsonPath('data.availability.state', 'closed')->assertJsonPath('data.availability.visible', false);
        $this->annotation(['text' => 'Weekend only', 'kind' => 'advertisement', 'unit_code' => null, 'when_closed' => 'show_closed', 'schedule' => ['type' => 'weekly', 'days' => [5, 6], 'opens' => '10:00', 'closes' => '22:00']])
            ->assertCreated()->assertJsonPath('data.availability.state', 'closed')->assertJsonPath('data.availability.visible', true)
            ->assertJsonPath('data.availability.hours', 'Fri, Sat 10:00–22:00');

        $this->assertSame(['Always', 'Weekend only'], $this->publicTexts());
        $this->assertSame(['Always', 'Evening sale', 'Hidden', 'Weekend only'], $this->publicTexts('?all=1'), 'all=1 lists every one, for apps that manage them');
        $this->actingAs(User::factory()->create())->getJson(route('admin.maps.annotations', $this->map))->assertOk()
            ->assertJsonPath('timezone', 'Asia/Dhaka')->assertJsonCount(4, 'annotations');

        $this->travelTo(CarbonImmutable::parse('2026-12-07 13:00', 'UTC')); // 19:00 in Dhaka
        $this->assertSame(['Always', 'Evening sale', 'Weekend only'], $this->publicTexts());
    }

    public function test_a_wrong_schedule_or_when_closed_is_refused_by_field(): void
    {
        $this->annotation(['schedule' => ['type' => 'daily', 'opens' => '22:00']])->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->annotation(['schedule' => ['type' => 'monthly']])->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->annotation(['when_closed' => 'grey'])->assertUnprocessable()->assertJsonValidationErrors('when_closed');
        $this->annotation(['hidden' => 'perhaps'])->assertUnprocessable()->assertJsonValidationErrors('hidden');
        $this->assertSame(0, Annotation::query()->count());
    }

    public function test_the_editor_saves_hide_and_hours_with_the_other_signs(): void
    {
        $this->actingAs(User::factory()->create());
        $sign = $this->annotationPayload(['hidden' => true, 'when_closed' => 'show_closed', 'schedule' => ['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00']]);

        $this->putJson(route('admin.maps.annotations.save', $this->map), ['annotations' => [$sign], 'revision' => (int) $this->map->refresh()->annotation_revision])
            ->assertOk()
            ->assertJsonPath('annotations.0.hidden', true)
            ->assertJsonPath('annotations.0.when_closed', 'show_closed')
            ->assertJsonPath('annotations.0.schedule', ['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00'])
            ->assertJsonPath('annotations.0.availability.state', 'hidden');

        $bad = $this->annotationPayload(['schedule' => ['type' => 'once', 'start' => '2026-12-20T09:00', 'end' => '2026-12-10T09:00']]);
        $this->putJson(route('admin.maps.annotations.save', $this->map), ['annotations' => [$bad], 'revision' => (int) $this->map->refresh()->annotation_revision])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.schedule');
    }

    public function test_a_hidden_shop_cannot_be_routed_to_nor_found_and_comes_back_when_shown(): void
    {
        $this->route('unit:G-101')->assertOk();
        $this->setting('E-G-101', ['hidden' => true])->assertOk()->assertJsonPath('data.state', 'hidden');
        $this->route('unit:G-101')->assertOk()->assertJsonPath('data.to.0.node_code', 'E-G-101-B');

        $this->setting('E-G-101-B', ['hidden' => true])->assertOk();
        $this->route('unit:G-101')->assertUnprocessable()->assertJsonPath('reason', 'closed');
        $this->route('node:E-G-101')->assertUnprocessable()->assertJsonPath('reason', 'closed');
        $this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/routes?from=node:E-G-101&to=node:G-C01")->assertOk();
        $units = collect($this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->assertOk()->json('data.places.units'))->pluck('unit_code');
        $this->assertNotContains('G-101', $units);

        $this->setting('E-G-101', [])->assertOk()->assertJsonPath('data.state', 'open');
        $this->assertDatabaseMissing('map_node_settings', ['node_code' => 'E-G-101']);
        $this->route('unit:G-101')->assertOk();
    }

    public function test_a_closed_facility_shown_as_closed_is_still_found_but_one_hidden_when_closed_is_not(): void
    {
        $friday = ['type' => 'weekly', 'days' => [5], 'opens' => '12:00', 'closes' => '14:00'];
        $this->setting('1-F-Prayer-Room', ['schedule' => $friday, 'when_closed' => 'show_closed'])->assertOk()
            ->assertJsonPath('data.state', 'closed')->assertJsonPath('data.visible', true)->assertJsonPath('data.hours', 'Fri 12:00–14:00');
        $this->route('facility:Prayer room')->assertOk();
        $prayer = collect($this->withToken($this->reader)->getJson('/api/v1/malls/demo-mall')->json('data.places.facilities'))->firstWhere('name', 'Prayer room');
        $this->assertFalse($prayer['open_now']);

        $this->setting('1-F-Prayer-Room', ['schedule' => $friday, 'when_closed' => 'hide'])->assertOk()->assertJsonPath('data.visible', false);
        $this->route('facility:Prayer room')->assertUnprocessable()->assertJsonPath('reason', 'closed');

        $this->travelTo(CarbonImmutable::parse('2026-12-11 06:30', 'UTC')); // Friday 12:30 in Dhaka
        $this->route('facility:Prayer room')->assertOk();
    }

    public function test_only_doors_facilities_and_points_take_settings(): void
    {
        $this->setting('G-N0001', ['hidden' => true])->assertUnprocessable()->assertJsonValidationErrors('node_code');
        $this->setting('NOPE', ['hidden' => true])->assertUnprocessable()->assertJsonValidationErrors('node_code');
        $this->setting('E-G-101', ['schedule' => ['type' => 'daily', 'opens' => 'noon', 'closes' => '22:00']])->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->setting('E-G-101', ['when_closed' => 'grey'])->assertUnprocessable()->assertJsonValidationErrors('when_closed');
        auth()->logout();
        $this->postJson(route('admin.maps.node-settings', $this->map), ['node_code' => 'E-G-101', 'hidden' => true])->assertUnauthorized();
        $this->assertSame(0, MapNodeSetting::query()->count());

        $graph = $this->actingAs(User::factory()->create())->getJson(route('admin.maps.graph', $this->map))->assertOk();
        $nodes = collect($graph->json('nodes'))->keyBy('code');
        $this->assertNull($nodes['G-N0001']['visibility'], 'a junction has none');
        $this->assertSame('open', $nodes['1-F-Prayer-Room']['visibility']['state']);
        $this->assertSame('Asia/Dhaka', $graph->json('timezone'));
    }

    public function test_the_embedded_map_leaves_out_hidden_places_and_marks_closed_ones(): void
    {
        $this->setting('E-G-101', ['hidden' => true]);
        $this->setting('1-F-Prayer-Room', ['when_closed' => 'show_closed', 'schedule' => ['type' => 'daily', 'opens' => '18:00', 'closes' => '20:00']]);
        [, $plain] = app(ApiKeyIssuer::class)->issue('Smart Mall app', ['maps:read'], null, ['http://127.0.0.1:8000']);
        $url = $this->withToken($plain)->postJson('/api/v1/embed-links', ['mall_ref' => 'demo-mall'])->assertCreated()->json('data.url');
        preg_match('#<script type="application/json" id="embed-config">(.*?)</script>#s', $this->get($url)->getContent(), $match);
        $token = json_decode(html_entity_decode($match[1]), true)['token'];

        $data = $this->withHeader('X-Embed-Token', $token)->getJson(route('embed.data', $this->map))->assertOk()->json('data');
        $this->assertArrayNotHasKey('E-G-101', $data['labels']);
        $this->assertSame('G-101', $data['labels']['E-G-101-B']);
        $this->assertSame(['1-F-Prayer-Room'], $data['closed']);
    }

    public function test_settings_survive_a_rebuild_and_move_with_the_time_zone_to_a_new_map_version(): void
    {
        $this->setting('E-G-101', ['hidden' => true])->assertOk();
        $this->patch(route('admin.maps.timezone', $this->map), ['timezone' => 'Europe/London'])->assertRedirect();
        $other = $this->pilotMap('other-mall');
        $this->assertSame('Europe/London', $this->map->refresh()->timezone);
        $this->assertNull($other->refresh()->timezone, 'another mall keeps its own');

        $this->artisan('map:rebuild-graph', ['map' => $this->map->id])->assertSuccessful();
        $this->route('node:E-G-101')->assertUnprocessable()->assertJsonPath('reason', 'closed');

        $version = $this->pilotMap('demo-mall');
        $this->assertTrue(MapNodeSetting::query()->where('mall_map_id', $version->id)->where('node_code', 'E-G-101')->sole()->hidden);
        $this->assertSame('Europe/London', $version->refresh()->timezone);
        $this->assertSame(0, MapNodeSetting::query()->where('mall_map_id', $other->id)->count());
    }

    public function test_the_time_zone_is_the_malls_and_decides_what_is_open(): void
    {
        $this->actingAs(User::factory()->create());
        $second = MallMap::factory()->create(['mall_ref' => 'demo-mall', 'status' => 'draft']);
        $this->patch(route('admin.maps.timezone', $this->map), ['timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
        $this->setting('E-G-101', ['schedule' => ['type' => 'daily', 'opens' => '09:00', 'closes' => '11:00']])->assertJsonPath('data.state', 'closed');

        $this->patch(route('admin.maps.timezone', $this->map), ['timezone' => 'Europe/London'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('Europe/London', $second->refresh()->timezone, 'every map of the mall');
        $this->setting('E-G-101', ['schedule' => ['type' => 'daily', 'opens' => '09:00', 'closes' => '11:00']])->assertJsonPath('data.state', 'closed', '06:00 in London');
        $this->setting('E-G-101', ['schedule' => ['type' => 'daily', 'opens' => '05:00', 'closes' => '07:00']])->assertJsonPath('data.state', 'open');

        $this->patch(route('admin.maps.timezone', $this->map), ['timezone' => ''])->assertRedirect();
        $this->assertNull($this->map->refresh()->timezone);
        $this->get(route('admin.maps.index'))->assertOk()->assertSee('Set time zone')->assertSee('Asia/Dhaka (default)');
    }
}

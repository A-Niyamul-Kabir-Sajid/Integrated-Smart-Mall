<?php

namespace Tests\Feature\Modules\MapsNavigation;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallShopDirectory\Events\FacilityDirectoryChanged;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Services\FacilityService;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Listeners\SyncFacilityToMapService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * ISM-94, D-033: a facility created or changed in the Smart Mall app is
 * registered with the map service after the change commits, through a
 * queued, retried listener that is safe to repeat; only the mall's own key
 * sends it, and the local record never depends on the map service.
 */
class FacilitySyncTest extends TestCase
{
    use RefreshDatabase;

    private const MAP_KEY = 'ism_readmapsreadmapsreadmapsreadmapsread';

    private const MALL_KEY = 'ism_mallkeymallkeymallkeymallkeymallkey1';

    private Mall $mall;

    private Floor $ground;

    private Floor $first;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->mall = Mall::factory()->create(['slug' => 'harbour-mall']);
        $this->ground = Floor::factory()->for($this->mall)->create(['code' => 'G', 'name' => 'Ground Floor', 'sort_order' => 0]);
        $this->first = Floor::factory()->for($this->mall)->create(['code' => '1', 'name' => 'First Floor', 'sort_order' => 1]);
        config(['services.map_service' => [
            'url' => 'http://map-service.test',
            'key' => self::MAP_KEY,
            'timeout' => 5,
            'mall_keys' => [$this->mall->getKey() => self::MALL_KEY],
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return ['floor_id' => $this->ground->getKey(), 'name' => 'Washroom', 'facility_type' => 'toilet', 'is_accessible' => true, 'location_note' => 'Near the lift', ...$overrides];
    }

    /**
     * Registrations sent (PUT /api/v1/facilities/{id}).
     *
     * @return list<Request>
     */
    private function sent(): array
    {
        return Http::recorded(fn (Request $request): bool => $request->method() === 'PUT' && str_contains($request->url(), '/api/v1/facilities/'))
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    private function registered(): void
    {
        Http::fake(['map-service.test/api/v1/facilities/*' => Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []])]);
    }

    public function test_a_new_facility_is_registered_with_the_malls_key_after_the_commit(): void
    {
        $this->registered();

        $facility = app(FacilityService::class)->create($this->mall, $this->input());

        $this->assertCount(1, $this->sent());
        $request = $this->sent()[0];
        $this->assertSame('http://map-service.test/api/v1/facilities/'.$facility->getKey(), $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::MALL_KEY));
        $this->assertSame([
            'name' => 'Washroom',
            'facility_type' => 'toilet',
            'floor_code' => 'G',
            'is_accessible' => true,
            'status' => 'open',
            'location_note' => 'Near the lift',
            'version' => 1,
        ], $request->data());
    }

    public function test_each_change_raises_the_version_and_is_sent_and_saving_nothing_new_sends_nothing(): void
    {
        $this->registered();
        $facilities = app(FacilityService::class);
        $facility = $facilities->create($this->mall, $this->input());
        $current = $this->input(['status' => 'open']);
        $update = function (array $changes) use (&$current, $facilities, $facility): void {
            $current = [...$current, ...$changes];
            $facilities->update($this->mall, $facility, $current);
        };

        $update(['name' => 'Washroom East']);
        $update(['floor_id' => $this->first->getKey()]);
        $update(['status' => 'temporarily_closed']);
        $update(['status' => 'archived']);
        $update(['status' => 'archived']);

        $this->assertSame([1, 2, 3, 4, 5], array_map(fn (Request $request): int => $request['version'], $this->sent()));
        $this->assertSame(['Washroom', 'Washroom East', 'Washroom East', 'Washroom East', 'Washroom East'], array_map(fn (Request $request): string => $request['name'], $this->sent()));
        $this->assertSame(['G', 'G', '1', '1', '1'], array_map(fn (Request $request): string => $request['floor_code'], $this->sent()));
        // An archived facility is sent as archived: it stops being a destination and keeps its placement.
        $this->assertSame('archived', $this->sent()[4]['status']);
        $this->assertSame(5, $facility->refresh()->directory_version);
    }

    public function test_a_mall_administrator_adding_a_facility_on_the_admin_page_registers_it(): void
    {
        $this->registered();
        $admin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($admin, $this->mall, RoleCode::MallAdmin);

        $this->actingAs($admin)->post(route('facilities.admin.store', $this->mall), [
            'floor_id' => $this->first->getKey(), 'name' => 'Prayer room', 'facility_type' => 'prayer_room', 'is_accessible' => '1',
        ])->assertRedirect(route('facilities.admin.index', $this->mall));

        $this->assertSame(['Prayer room', 'prayer_room', '1'], [$this->sent()[0]['name'], $this->sent()[0]['facility_type'], $this->sent()[0]['floor_code']]);
    }

    public function test_a_change_rolled_back_with_its_transaction_sends_nothing(): void
    {
        Http::fake();

        try {
            DB::transaction(function (): void {
                app(FacilityService::class)->create($this->mall, $this->input());

                throw new RuntimeException('Something else failed.');
            });
        } catch (RuntimeException) {
        }

        Http::assertNothingSent();
        $this->assertSame(0, Facility::query()->count());
    }

    public function test_the_change_is_queued_with_retries_and_nothing_is_queued_without_a_key(): void
    {
        Queue::fake();

        app(FacilityService::class)->create($this->mall, $this->input());

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === SyncFacilityToMapService::class
            && $job->tries === 6
            && $job->backoff === [10, 60, 300, 900, 3600]
            && $job->data[0]->version === 1);

        config(['services.map_service.mall_keys' => []]);
        app(FacilityService::class)->create($this->mall, $this->input(['name' => 'Second']));

        Queue::assertPushed(CallQueuedListener::class, 1);
        Http::assertNothingSent();
    }

    public function test_the_local_record_survives_an_outage_and_refusals_late_jobs_and_a_view_only_key_are_handled(): void
    {
        Queue::fake();
        $facility = app(FacilityService::class)->create($this->mall, $this->input());
        $facility->forceFill(['directory_version' => 3])->save();
        Http::fake(['map-service.test/*' => Http::sequence()
            ->push(['message' => 'Down for maintenance.'], 503)
            ->push(['data' => [], 'details' => 'created', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['message' => 'This API key may not do this (needs facilities:sync).', 'reason' => 'missing_ability', 'ability' => 'facilities:sync'], 403)
            ->push(['message' => 'The API key is unknown, revoked or expired.'], 401)]);
        $event = new FacilityDirectoryChanged($facility->getKey(), $this->mall->getKey(), 3);

        // The map service is down: the job is retried; the facility is saved whatever happens.
        try {
            app(SyncFacilityToMapService::class)->handle($event);
            $this->fail('An outage must be thrown so the queue retries the job.');
        } catch (MapServiceUnavailable $error) {
            $this->assertSame(503, $error->status);
        }
        $this->assertSame('Washroom', Facility::query()->sole()->name);

        // The retry sends it; a job for an older version sends nothing.
        app(SyncFacilityToMapService::class)->handle($event);
        app(SyncFacilityToMapService::class)->handle(new FacilityDirectoryChanged($facility->getKey(), $this->mall->getKey(), 2));
        $this->assertCount(2, $this->sent());
        $this->assertSame(3, $this->sent()[1]['version']);

        // A key without facilities:sync is done, not failed; a refused key fails at once.
        $viewOnly = app(SyncFacilityToMapService::class)->withFakeQueueInteractions();
        $viewOnly->handle($event);
        $viewOnly->assertNotFailed();
        $refused = app(SyncFacilityToMapService::class)->withFakeQueueInteractions();
        $refused->handle($event);
        $refused->assertFailed();
    }

    public function test_the_backfill_registers_facilities_that_are_not_archived_and_is_safe_to_run_twice(): void
    {
        Queue::fake();
        $facilities = app(FacilityService::class);
        $washroom = $facilities->create($this->mall, $this->input());
        $old = $facilities->create($this->mall, $this->input(['name' => 'Old kiosk', 'facility_type' => 'information']));
        $facilities->update($this->mall, $old, $this->input(['name' => 'Old kiosk', 'facility_type' => 'information', 'status' => 'archived']));
        Http::fake(['map-service.test/api/v1/facilities/*' => Http::sequence()
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []])]);

        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['facilities']])
            ->expectsOutputToContain('| Washroom | '.$washroom->getKey().' | attached to 1 map ')->assertSuccessful();
        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['facilities']])
            ->expectsOutputToContain('| Washroom | '.$washroom->getKey().' | already on 1 map ')->assertSuccessful();

        $this->assertCount(2, $this->sent());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), $old->getKey()) || isset($request['mall_id']));
    }
}

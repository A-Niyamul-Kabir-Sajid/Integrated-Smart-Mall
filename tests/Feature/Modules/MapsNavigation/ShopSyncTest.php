<?php

namespace Tests\Feature\Modules\MapsNavigation;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallOwnerAdmin\Services\TenantAdministrationService;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\MallShopDirectory\Services\ShopService;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Listeners\SyncShopToMapService;
use App\Modules\ShopOwnerOperations\Services\ShopApplicationService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * ISM-197, D-032: shop changes in the Smart Mall app reach the map service
 * after they commit, through a queued, retried listener that is safe to
 * repeat; shop calls use only the shop's own mall's key (MAP_SERVICE_KEYS),
 * and a mall whose key only views sends nothing. An active shop is
 * registered (D-033), so the map service attaches it to the maps its mall
 * edits; maps:register sends the existing ones and is safe to run again.
 */
class ShopSyncTest extends TestCase
{
    use RefreshDatabase;

    private const MAP_KEY = 'ism_readmapsreadmapsreadmapsreadmapsread';

    private const MALL_KEY = 'ism_mallkeymallkeymallkeymallkeymallkey1';

    private Mall $mall;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->mall = Mall::factory()->create(['slug' => 'harbour-mall', 'timezone' => 'Asia/Dhaka']);
        $floor = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'G']);
        $this->shop = Shop::factory()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Cafe Aroma', 'slug' => 'cafe-aroma']);
        ShopUnit::factory()->create(['shop_id' => $this->shop->getKey(), 'floor_id' => $floor->getKey(), 'unit_code' => 'G-07']);
        ShopUnit::factory()->create(['shop_id' => $this->shop->getKey(), 'floor_id' => $floor->getKey(), 'unit_code' => 'G-08', 'status' => 'archived']);
        config(['services.map_service' => [
            'url' => 'http://map-service.test',
            'key' => self::MAP_KEY,
            'timeout' => 5,
            'mall_keys' => [$this->mall->getKey() => self::MALL_KEY],
        ]]);
    }

    /**
     * The last shop sent: registered (PUT, an active shop) or updated (PATCH, any other).
     */
    private function sentShop(): ?Request
    {
        return Http::recorded(fn (Request $request): bool => in_array($request->method(), ['PUT', 'PATCH'], true) && str_contains($request->url(), '/api/v1/shops/'))->last()[0] ?? null;
    }

    /**
     * Registrations sent (PUT /api/v1/shops/{id}).
     *
     * @return list<Request>
     */
    private function registrations(): array
    {
        return Http::recorded(fn (Request $request): bool => $request->method() === 'PUT' && str_contains($request->url(), '/api/v1/shops/'))
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    private function mallAdmin(): User
    {
        $admin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($admin, $this->mall, RoleCode::MallAdmin);

        return $admin;
    }

    /**
     * The map service's answer to a registration.
     *
     * @param  list<string>  $maps
     * @param  list<string>  $attached
     */
    private function registered(array $maps = ['map-1'], array $attached = ['map-1'], string $details = 'created'): PromiseInterface
    {
        return Http::response(['data' => [], 'details' => $details, 'maps' => $maps, 'attached' => $attached, 'skipped' => []]);
    }

    public function test_approving_a_shop_registers_it_once_after_the_commit_and_a_pending_one_sends_nothing(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => $this->registered()]);
        $category = ShopCategory::factory()->create();
        $applications = app(ShopApplicationService::class);

        $application = $applications->apply(User::factory()->create(), $this->mall, $category, ['name' => 'Corner Books']);
        Http::assertNothingSent();

        $applications->approve($this->mallAdmin(), $application);

        $this->assertCount(1, $this->registrations());
        $request = $this->registrations()[0];
        $this->assertSame('http://map-service.test/api/v1/shops/'.$application->shop_id, $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::MALL_KEY));
        $this->assertSame('Corner Books', $request['name']);
        $this->assertSame(Shop::query()->find($application->shop_id)->directory_version, $request['version']);
        Http::assertSentCount(1);
    }

    public function test_a_rejected_application_is_never_registered(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::response(['message' => 'Not attached.', 'reason' => 'not_attached'], 404)]);
        $applications = app(ShopApplicationService::class);
        $application = $applications->apply(User::factory()->create(), $this->mall, ShopCategory::factory()->create(), ['name' => 'Corner Books']);

        $applications->reject($this->mallAdmin(), $application, 'No unit free.');

        // Only an update for maps it might already be on, with no hours; never a registration.
        $this->assertSame([], $this->registrations());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && $request['schedule'] === null);
    }

    public function test_the_mall_office_activating_a_shop_registers_it(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => $this->registered()]);
        Notification::fake();
        $admin = $this->mallAdmin();
        $draft = Shop::factory()->draft()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Spice Route']);
        app(MembershipService::class)->grantShopRole(User::factory()->create(), $draft, RoleCode::ShopOwner);

        app(TenantAdministrationService::class)->activate($admin, $this->mall, $draft);

        $this->assertCount(1, $this->registrations());
        $this->assertSame('Spice Route', $this->registrations()[0]['name']);

        // Suspending it later only updates it (closed, no hours) and registers nothing new.
        app(ShopService::class)->changeStatus($draft->refresh(), ShopStatus::Closed, 'Renovation');
        $this->assertCount(1, $this->registrations());
        $this->assertNull($this->sentShop()['schedule']);
    }

    public function test_a_change_rolled_back_with_its_transaction_sends_nothing(): void
    {
        Http::fake();
        $draft = Shop::factory()->draft()->create(['mall_id' => $this->mall->getKey()]);

        try {
            DB::transaction(function () use ($draft): void {
                app(ShopService::class)->changeStatus($draft, ShopStatus::Active);

                throw new RuntimeException('Something else in the approval failed.');
            });
        } catch (RuntimeException) {
        }

        Http::assertNothingSent();
        $this->assertSame(ShopStatus::Draft, $draft->refresh()->status);
    }

    public function test_a_shop_renamed_before_any_map_is_connected_reaches_the_map_with_its_newest_name(): void
    {
        // No map is connected yet: the map service keeps the details and attaches the shop nowhere.
        Http::fake(['map-service.test/api/v1/shops/*' => Http::sequence()
            ->push(['data' => [], 'details' => 'updated', 'maps' => [], 'attached' => [], 'skipped' => []])
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])]);

        app(ShopService::class)->updateProfile($this->shop, ['name' => 'Aroma Coffee House']);
        $this->assertSame(['Aroma Coffee House', 2], [$this->registrations()[0]['name'], $this->registrations()[0]['version']]);
        $this->assertSame('Aroma Coffee House', $this->shop->refresh()->name);

        // Once the map is connected, the backfill sends the same newest version and the shop is attached.
        $this->artisan('maps:register', ['mall' => 'harbour-mall'])->expectsOutputToContain('attached to 1 map')->assertSuccessful();
        $this->assertSame(['Aroma Coffee House', 2], [$this->registrations()[1]['name'], $this->registrations()[1]['version']]);
    }

    public function test_a_duplicate_delivery_and_an_outage_followed_by_a_retry_are_harmless(): void
    {
        $this->shop->forceFill(['directory_version' => 4])->save();
        Http::fake(['map-service.test/api/v1/shops/*' => Http::sequence()
            ->push(['message' => 'Down for maintenance.'], 503)
            ->push(['data' => [], 'details' => 'created', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []])]);
        $event = new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 4);

        try {
            app(SyncShopToMapService::class)->handle($event);
            $this->fail('An outage must be thrown so the queue retries the job.');
        } catch (MapServiceUnavailable $error) {
            $this->assertSame(503, $error->status);
        }
        // The retry, then the same event delivered twice.
        foreach ([1, 2] as $delivery) {
            $listener = app(SyncShopToMapService::class)->withFakeQueueInteractions();
            $listener->handle($event);
            $listener->assertNotFailed();
        }

        $this->assertCount(3, $this->registrations());
        $this->assertSame([4, 4, 4], array_map(fn (Request $request): int => $request['version'], $this->registrations()));
    }

    public function test_a_key_that_only_views_registers_nothing_and_is_not_a_failure(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::response(['message' => 'This API key may not do this (needs shops:sync).', 'reason' => 'missing_ability', 'ability' => 'shops:sync'], 403)]);

        $listener = app(SyncShopToMapService::class)->withFakeQueueInteractions();
        $listener->handle(new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 1));
        $listener->assertNotFailed();

        $this->artisan('maps:register', ['mall' => 'harbour-mall'])->expectsOutputToContain('only views its map')->assertSuccessful();
    }

    public function test_the_backfill_registers_active_shops_and_is_safe_to_run_twice(): void
    {
        Shop::factory()->draft()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Not Yet Open']);
        Shop::factory()->closed()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Closed For Now']);
        Http::fake(['map-service.test/api/v1/shops/*' => Http::sequence()
            ->push(['data' => [], 'details' => 'created', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => [], 'skipped' => [['map_id' => 'map-2', 'reason' => 'detached']]])]);

        $this->artisan('maps:register', ['mall' => 'harbour-mall'])
            ->expectsOutputToContain('Mall “'.$this->mall->name.'”, id '.$this->mall->getKey())
            ->expectsOutputToContain('| Cafe Aroma | '.$this->shop->getKey().' | attached to 1 map ')->assertSuccessful();
        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['shops']])
            ->expectsOutputToContain('already on 1 map; kept off 1 map it was detached from')->assertSuccessful();

        // Only the active shop is registered; draft and closed ones are not, and the mall id is not sent.
        $this->assertCount(2, $this->registrations());
        $this->assertSame([$this->shop->getKey()], array_values(array_unique(array_map(fn (Request $request): string => basename($request->url()), $this->registrations()))));
        Http::assertNotSent(fn (Request $request): bool => isset($request['mall_id']) || isset($request['active']));
    }

    public function test_the_backfill_explains_what_it_cannot_do(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::sequence()
            ->push(['data' => [], 'details' => 'created', 'maps' => [], 'attached' => [], 'skipped' => []])
            ->push(['message' => 'The API key is unknown, revoked or expired.'], 401)]);

        $this->artisan('maps:register', ['mall' => 'harbour-mall'])->expectsOutputToContain('the mall edits no map yet (Set shop editor')->assertSuccessful();
        $this->artisan('maps:register', ['mall' => 'harbour-mall'])->expectsOutputToContain('refused the API key')->assertFailed();
        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['signs']])->expectsOutputToContain('Unknown kind signs')->assertFailed();
        $this->artisan('maps:register', ['mall' => 'no-such-mall'])->expectsOutputToContain('No active mall')->assertFailed();

        config(['services.map_service.mall_keys' => []]);
        $this->artisan('maps:register', ['mall' => 'harbour-mall'])->expectsOutputToContain('no map service key of its own')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_saved_hours_are_sent_with_the_malls_key_after_the_commit(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1']])]);

        app(ShopService::class)->setOpeningSchedule($this->shop, ['type' => 'daily', 'intervals' => [['opens' => '17:00', 'closes' => '01:00'], ['opens' => '11:00', 'closes' => '15:00']]]);

        $request = $this->sentShop();
        $this->assertNotNull($request);
        $this->assertSame('http://map-service.test/api/v1/shops/'.$this->shop->getKey(), $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::MALL_KEY));
        $this->assertSame([
            'name' => 'Cafe Aroma',
            'codes' => ['G-07'],
            'schedule' => ['type' => 'daily', 'intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '17:00', 'closes' => '01:00']]],
            'timezone' => 'Asia/Dhaka',
            'version' => 2,
        ], $request->data());
    }

    public function test_a_new_name_a_unit_and_a_status_change_are_sent_and_a_closed_shop_has_no_hours(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::response(['details' => 'updated', 'maps' => ['map-1']])]);
        $shops = app(ShopService::class);
        $shops->setOpeningSchedule($this->shop, ['type' => 'always']);

        $shops->updateProfile($this->shop, ['name' => 'Aroma Coffee House']);
        $this->assertSame(['Aroma Coffee House', 3, ['type' => 'always']], [$this->sentShop()['name'], $this->sentShop()['version'], $this->sentShop()['schedule']]);

        $shops->assignUnit($this->shop, Floor::query()->sole(), 'G-09');
        $this->assertSame(['G-07', 'G-09'], $this->sentShop()['codes']);

        $shops->changeStatus($this->shop, ShopStatus::Closed, 'Renovation');
        $this->assertSame([5, null], [$this->sentShop()['version'], $this->sentShop()['schedule']]);
        Http::assertSentCount(4);
    }

    public function test_the_change_is_queued_with_retries_and_nothing_is_queued_without_a_key(): void
    {
        Queue::fake();

        app(ShopService::class)->setOpeningSchedule($this->shop, ['type' => 'always']);

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === SyncShopToMapService::class
            && $job->tries === 6
            && $job->backoff === [10, 60, 300, 900, 3600]
            && $job->data[0]->version === 2);

        config(['services.map_service.mall_keys' => []]);
        app(ShopService::class)->setOpeningSchedule($this->shop, null);

        Queue::assertPushed(CallQueuedListener::class, 1);
        Http::assertNothingSent();
    }

    public function test_a_retry_resends_the_current_details_and_a_late_older_job_sends_nothing(): void
    {
        Http::fake(['map-service.test/api/v1/shops/*' => Http::sequence()
            ->push(['details' => 'updated', 'maps' => ['map-1']])
            ->push(['details' => 'unchanged', 'maps' => ['map-1']])]);
        $this->shop->forceFill(['directory_version' => 7, 'opening_schedule' => ['type' => 'always']])->save();
        $listener = app(SyncShopToMapService::class);

        $listener->handle(new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 7));
        $listener->handle(new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 7));
        $listener->handle(new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 6));

        Http::assertSentCount(2);
        $this->assertSame(7, $this->sentShop()['version']);
    }

    public function test_a_shop_on_no_map_or_a_view_only_key_is_done_a_refusal_fails_and_an_outage_is_retried(): void
    {
        $event = new ShopDirectoryChanged($this->shop->getKey(), $this->mall->getKey(), 1);
        $answers = Http::sequence()
            ->push(['message' => 'The shop is not attached to any map of this key. Attach it to a map first.', 'reason' => 'not_attached'], 404)
            ->push(['message' => 'This API key may not do this (needs shops:sync).', 'reason' => 'missing_ability', 'ability' => 'shops:sync'], 403)
            ->push(['message' => 'The API key is unknown, revoked or expired.'], 401)
            ->push(['message' => 'The schedule is not valid.'], 422)
            ->push(['message' => 'Down for maintenance.'], 503)
            // The client itself tries a refused connection twice before giving up.
            ->pushFailedConnection()
            ->pushFailedConnection();
        Http::fake(['map-service.test/*' => $answers]);

        // Attached to no map, or a mall whose key only views its map: nothing to keep in step, no failure.
        foreach (['not attached', 'view only'] as $done) {
            $listener = app(SyncShopToMapService::class)->withFakeQueueInteractions();
            $listener->handle($event);
            $listener->assertNotFailed();
        }

        foreach (['revoked key', 'invalid schedule'] as $refusal) {
            $refused = app(SyncShopToMapService::class)->withFakeQueueInteractions();
            $refused->handle($event);
            $refused->assertFailed();
        }

        foreach (['answered HTTP 503', 'not reachable'] as $outage) {
            try {
                app(SyncShopToMapService::class)->handle($event);
                $this->fail('An outage must be thrown so the queue retries the job.');
            } catch (MapServiceUnavailable $error) {
                $this->assertStringContainsString($outage, $error->getMessage());
            }
        }
    }

    public function test_the_gateway_attaches_detaches_and_lists_with_the_malls_key_only(): void
    {
        $otherMallId = Mall::factory()->create(['slug' => 'another-mall'])->getKey();
        Http::fake([
            'map-service.test/api/v1/maps/map-1/shops/*' => fn (Request $request) => $request->method() === 'PUT'
                ? Http::response(['data' => ['shop_id' => $this->shop->getKey()], 'attached' => true, 'details' => 'created'], 201)
                : Http::response(['message' => 'Clear its 1 assigned entrance first: G-07 main door.', 'reason' => 'still_assigned', 'entrances' => [['node_code' => 'G-E01']]], 409),
            'map-service.test/api/v1/maps/map-1/shops' => Http::response(['data' => [['shop_id' => $this->shop->getKey(), 'name' => 'Cafe Aroma']], 'editor_mall_id' => $otherMallId]),
        ]);
        $gateway = app(MapServiceGateway::class);
        $details = ['name' => 'Cafe Aroma', 'codes' => ['G-07'], 'schedule' => null, 'timezone' => 'Asia/Dhaka', 'version' => 1];

        $this->assertSame(['attached' => true, 'details' => 'created', 'shop' => ['shop_id' => $this->shop->getKey()]], $gateway->attachShop($this->mall->getKey(), 'map-1', $this->shop->getKey(), $details));
        $listed = $gateway->mapShops($this->mall->getKey(), 'map-1');
        $this->assertSame(['Cafe Aroma', $otherMallId], [$listed['shops'][0]['name'], $listed['editor_mall_id']]);

        try {
            $gateway->detachShop($this->mall->getKey(), 'map-1', $this->shop->getKey());
            $this->fail('A shop with assigned entrances must not be detached.');
        } catch (MapServiceUnavailable $error) {
            $this->assertSame([409, 'still_assigned'], [$error->status, $error->reason]);
            $this->assertStringContainsString('G-07 main door', $error->getMessage());
        }

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->hasHeader('Authorization', 'Bearer '.self::MALL_KEY) && $request['version'] === 1);
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.self::MAP_KEY));

        // A mall without its own key sends no shops, not even with MAP_SERVICE_KEY.
        $this->assertFalse($gateway->hasMallKey($otherMallId));
        $this->expectExceptionMessage('MAP_SERVICE_KEYS');
        $gateway->syncShop($otherMallId, $this->shop->getKey(), $details);
    }

    public function test_the_command_attaches_the_malls_listed_shops_and_lists_them(): void
    {
        Shop::factory()->draft()->create(['mall_id' => $this->mall->getKey(), 'name' => 'Not Yet Open']);
        $this->shop->forceFill(['opening_schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00']])->save();
        Http::fake([
            'map-service.test/api/v1/maps/map-1/shops/*' => Http::sequence()
                ->push(['data' => [], 'attached' => true, 'details' => 'created'], 201)
                ->push(['data' => [], 'attached' => false, 'details' => 'unchanged']),
            'map-service.test/api/v1/maps/map-1/shops' => Http::sequence()
                ->push(['data' => [['shop_id' => $this->shop->getKey(), 'name' => 'Cafe Aroma', 'codes' => ['G-07'], 'hours' => 'Every day 10:00–22:00', 'version' => 1, 'entrances' => []]], 'editor_mall_id' => $this->mall->getKey()])
                ->push(['data' => [], 'editor_mall_id' => 'another-mall']),
        ]);

        $this->artisan('maps:shops', ['action' => 'attach', 'map' => 'map-1', 'mall' => 'harbour-mall'])
            ->expectsOutputToContain('| Cafe Aroma | '.$this->shop->getKey().' | attached | created ')->assertSuccessful();
        $this->artisan('maps:shops', ['action' => 'attach', 'map' => 'map-1', 'mall' => 'harbour-mall', '--shop' => ['cafe-aroma', 'no-such-shop']])
            ->expectsOutputToContain('no listed shop with the slug no-such-shop')->expectsOutputToContain('already attached')->assertSuccessful();
        $this->artisan('maps:shops', ['action' => 'list', 'map' => 'map-1', 'mall' => 'harbour-mall'])
            ->expectsOutputToContain('Mall “'.$this->mall->name.'”, id '.$this->mall->getKey())
            ->expectsOutputToContain("This mall edits this map's shops.")
            ->expectsOutputToContain('Every day 10:00–22:00')->assertSuccessful();
        $this->artisan('maps:shops', ['action' => 'list', 'map' => 'map-1', 'mall' => 'harbour-mall'])
            ->expectsOutputToContain("Mall another-mall edits this map's shops; this mall only views them.")->assertSuccessful();
        $this->artisan('maps:shops', ['action' => 'detach', 'map' => 'map-1', 'mall' => 'harbour-mall'])
            ->expectsOutputToContain('Name the shops to detach')->assertFailed();
        $this->artisan('maps:shops', ['action' => 'attach', 'map' => 'map-1', 'mall' => 'no-such-mall'])
            ->expectsOutputToContain('No active mall')->assertFailed();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === 'http://map-service.test/api/v1/maps/map-1/shops/'.$this->shop->getKey()
            && $request['schedule'] === ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00']
            && $request['codes'] === ['G-07']
            && ! isset($request['mall_id']));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'not-yet-open') || ($request['name'] ?? null) === 'Not Yet Open');
    }
}

<?php

namespace Tests\Feature\Modules\MapsNavigation;

use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\MallShopDirectory\Services\ShopService;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Listeners\SyncShopToMapService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ISM-197, D-032: shop changes in the Smart Mall app reach the map service
 * after they commit, through a queued, retried listener that is safe to
 * repeat; shop calls use only the shop's own mall's key (MAP_SERVICE_KEYS),
 * and a mall whose key only views sends nothing.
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

    private function sentShop(): ?Request
    {
        return Http::recorded(fn (Request $request): bool => $request->method() === 'PATCH')->last()[0] ?? null;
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
        Http::fake([
            'map-service.test/api/v1/maps/map-1/shops/*' => fn (Request $request) => $request->method() === 'PUT'
                ? Http::response(['data' => ['shop_id' => $this->shop->getKey()], 'attached' => true, 'details' => 'created'], 201)
                : Http::response(['message' => 'Clear its 1 assigned entrance first: G-07 main door.', 'reason' => 'still_assigned', 'entrances' => [['node_code' => 'G-E01']]], 409),
            'map-service.test/api/v1/maps/map-1/shops' => Http::response(['data' => [['shop_id' => $this->shop->getKey(), 'name' => 'Cafe Aroma']], 'editor_mall_id' => 'another-mall']),
        ]);
        $gateway = app(MapServiceGateway::class);
        $details = ['name' => 'Cafe Aroma', 'codes' => ['G-07'], 'schedule' => null, 'timezone' => 'Asia/Dhaka', 'version' => 1];

        $this->assertSame(['attached' => true, 'details' => 'created', 'shop' => ['shop_id' => $this->shop->getKey()]], $gateway->attachShop($this->mall->getKey(), 'map-1', $this->shop->getKey(), $details));
        $listed = $gateway->mapShops($this->mall->getKey(), 'map-1');
        $this->assertSame(['Cafe Aroma', 'another-mall'], [$listed['shops'][0]['name'], $listed['editor_mall_id']]);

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
        $this->assertFalse($gateway->hasMallKey('another-mall'));
        $this->expectExceptionMessage('MAP_SERVICE_KEYS');
        $gateway->syncShop('another-mall', $this->shop->getKey(), $details);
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

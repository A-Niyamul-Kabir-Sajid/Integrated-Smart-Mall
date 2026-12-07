<?php

namespace Tests\Feature\Modules\MallOwnerAdmin;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallOwnerAdmin\Events\MapDisplayChanged;
use App\Modules\MallOwnerAdmin\Listeners\SyncMapDisplayToMapService;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * ISM-198, D-033: mall administrators keep their mall's ads and signs for its indoor maps;
 * each change is sent to the map service after the commit, with the mall's own key, through
 * a queued, retried listener that is safe to repeat. Placing them is done in the map service.
 */
class MapDisplayAdminTest extends TestCase
{
    use RefreshDatabase;

    private const MALL_KEY = 'ism_mallkeymallkeymallkeymallkeymallkey1';

    private Mall $mall;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('public');
        $this->mall = Mall::factory()->create(['slug' => 'harbour-mall']);
        $this->admin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($this->admin, $this->mall, RoleCode::MallAdmin);
        config(['services.map_service' => [
            'url' => 'http://map-service.test',
            'key' => 'ism_readmapsreadmapsreadmapsreadmapsread',
            'timeout' => 5,
            'mall_keys' => [$this->mall->getKey() => self::MALL_KEY],
        ]]);
    }

    /**
     * A small real PNG, made without GD.
     */
    private function png(int $width = 2): string
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, 1, 8, 2, 0, 0, 0)).$chunk('IDAT', (string) gzcompress("\0".str_repeat("\xff\x00\x00", $width))).$chunk('IEND', '');
    }

    private function picture(int $width = 2): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("ad-{$width}.png", $this->png($width));
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['kind' => 'advertisement', 'text' => 'Winter sale', 'subtitle' => 'Level 1, all week', 'shown' => 'daily', 'opens' => '10:00', 'closes' => '21:00', ...$overrides];
    }

    private function registered(): void
    {
        Http::fake([
            'map-service.test/api/v1/displays/*' => fn (Request $request) => $request->method() === 'DELETE'
                ? Http::response(null, 204)
                : Http::response(['data' => [], 'details' => 'updated', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []]),
        ]);
    }

    /**
     * @return list<Request>
     */
    private function sent(string $method = 'PUT'): array
    {
        return Http::recorded(fn (Request $request): bool => $request->method() === $method && str_contains($request->url(), '/api/v1/displays/'))
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    public function test_an_administrator_adds_an_ad_with_a_picture_and_it_is_registered_with_the_malls_key(): void
    {
        $this->registered();

        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.store', $this->mall), $this->form(['picture' => $this->picture()]))
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))->assertSessionHas('status');

        $display = MapDisplay::query()->sole();
        Storage::disk('public')->assertExists($display->picture_path);
        $this->assertCount(1, $this->sent());
        $request = $this->sent()[0];
        $this->assertSame('http://map-service.test/api/v1/displays/'.$display->getKey(), $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::MALL_KEY));
        $this->assertSame([
            'kind' => 'advertisement',
            'shop_id' => null,
            'text' => 'Winter sale',
            'subtitle' => 'Level 1, all week',
            'picture' => 'data:image/png;base64,'.base64_encode($this->png()),
            'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '21:00'],
            'hidden' => false,
            'version' => 1,
        ], $request->data());

        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))->assertOk()
            ->assertSee('Winter sale')->assertSee('Every day 10:00–21:00')->assertSee('Map ads &amp; signs', false);
    }

    public function test_each_change_raises_the_version_replaces_or_removes_the_picture_and_saving_nothing_new_sends_nothing(): void
    {
        $this->registered();
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.store', $this->mall), $this->form(['picture' => $this->picture(2)]));
        $display = MapDisplay::query()->sole();
        $first = $display->picture_path;
        $update = fn (array $form) => $this->actingAs($this->admin)->put(route('mall-admin.map-displays.update', [$this->mall, $display]), $form)->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $update($this->form(['picture' => $this->picture(3), 'shown' => 'once', 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-20T21:00']));
        $update($this->form(['shown' => 'once', 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-20T21:00']))
            ->assertSessionHas('status', 'No changes to save for “Winter sale”.');
        $update($this->form(['remove_picture' => '1', 'shown' => 'always', 'hidden' => '1']));

        Storage::disk('public')->assertMissing($first);
        $this->assertSame([1, 2, 3], array_map(fn (Request $request): int => $request['version'], $this->sent()));
        $this->assertSame('data:image/png;base64,'.base64_encode($this->png(3)), $this->sent()[1]['picture']);
        $this->assertSame(['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00'], $this->sent()[1]['schedule']);
        $this->assertSame([null, null, true], [$this->sent()[2]['picture'], $this->sent()[2]['schedule'], $this->sent()[2]['hidden']]);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(3, $display->refresh()->content_version);
    }

    public function test_removing_takes_it_off_every_map_and_it_can_no_longer_be_changed(): void
    {
        $this->registered();
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.store', $this->mall), $this->form(['picture' => $this->picture()]));
        $display = MapDisplay::query()->sole();

        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.remove', [$this->mall, $display]))->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $this->assertCount(1, $this->sent('DELETE'));
        $this->assertSame('http://map-service.test/api/v1/displays/'.$display->getKey(), $this->sent('DELETE')[0]->url());
        $this->assertNotNull($display->refresh()->removed_at);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.edit', [$this->mall, $display]))->assertNotFound();
        $this->actingAs($this->admin)->put(route('mall-admin.map-displays.update', [$this->mall, $display]), $this->form())->assertSessionHasErrors('business');
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.visibility', [$this->mall, $display]))->assertSessionHasErrors('business');
        $this->assertFalse($display->refresh()->hidden);
        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))->assertOk()->assertSee('Removed')
            ->assertDontSee(route('mall-admin.map-displays.visibility', [$this->mall, $display]));
        $this->assertCount(1, $this->sent());
    }

    public function test_only_the_malls_administrators_reach_its_displays(): void
    {
        $other = Mall::factory()->create();
        $theirs = MapDisplay::factory()->create(['mall_id' => $other->getKey()]);
        $outsider = User::factory()->create();
        app(MembershipService::class)->grantMallRole($outsider, $other, RoleCode::MallAdmin);

        $this->get(route('mall-admin.map-displays.index', $this->mall))->assertRedirect(route('login'));
        $this->post(route('mall-admin.map-displays.visibility', [$other, $theirs]))->assertRedirect(route('login'));
        $this->actingAs($outsider)->get(route('mall-admin.map-displays.index', $this->mall))->assertForbidden();
        $this->actingAs($outsider)->post(route('mall-admin.map-displays.store', $this->mall), $this->form())->assertForbidden();
        // Another mall's display through this mall's URL is not found.
        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.edit', [$this->mall, $theirs]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.remove', [$this->mall, $theirs]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.visibility', [$this->mall, $theirs]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.visibility', [$other, $theirs]))->assertForbidden();
        $this->assertNull($theirs->refresh()->removed_at);
        $this->assertFalse($theirs->refresh()->hidden);
        Http::assertNothingSent();
    }

    public function test_the_content_is_checked(): void
    {
        $post = fn (array $form) => $this->actingAs($this->admin)->from(route('mall-admin.map-displays.create', $this->mall))->post(route('mall-admin.map-displays.store', $this->mall), $form);

        $post($this->form(['text' => '', 'kind' => 'banner']))->assertSessionHasErrors(['text', 'kind']);
        $post($this->form(['text' => str_repeat('a', 61), 'subtitle' => str_repeat('b', 81)]))->assertSessionHasErrors(['text', 'subtitle']);
        $post($this->form(['picture' => UploadedFile::fake()->createWithContent('notes.png', 'not a picture')]))->assertSessionHasErrors('picture');
        $post($this->form(['picture' => UploadedFile::fake()->createWithContent('big.png', $this->png())->size(MapDisplayService::MAX_PICTURE_KB + 1)]))->assertSessionHasErrors('picture');
        $post($this->form(['opens' => '', 'closes' => '25:00']))->assertSessionHasErrors(['opens', 'closes']);
        $post($this->form(['shown' => 'once', 'starts_at' => '2026-12-20T09:00', 'ends_at' => '2026-12-10T09:00']))->assertSessionHasErrors('ends_at');

        $this->assertSame(0, MapDisplay::query()->count());
    }

    public function test_a_change_rolled_back_or_without_the_malls_key_sends_nothing_and_the_job_is_queued_with_retries(): void
    {
        Http::fake();
        $service = app(MapDisplayService::class);

        try {
            DB::transaction(function () use ($service): void {
                $service->create($this->admin, $this->mall, ['kind' => 'advertisement', 'text' => 'Rolled back']);

                throw new RuntimeException('Something else failed.');
            });
        } catch (RuntimeException) {
        }
        Http::assertNothingSent();
        $this->assertSame(0, MapDisplay::query()->count());

        Queue::fake();
        $service->create($this->admin, $this->mall, ['kind' => 'shop_sign', 'text' => 'Gadget Hub']);
        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === SyncMapDisplayToMapService::class
            && $job->tries === 6 && $job->backoff === [10, 60, 300, 900, 3600] && $job->data[0]->version === 1);

        config(['services.map_service.mall_keys' => []]);
        $service->create($this->admin, $this->mall, ['kind' => 'shop_sign', 'text' => 'No key']);
        Queue::assertPushed(CallQueuedListener::class, 1);
    }

    public function test_the_listener_retries_an_outage_ignores_late_jobs_and_handles_refusals(): void
    {
        Queue::fake();
        $display = app(MapDisplayService::class)->create($this->admin, $this->mall, ['kind' => 'advertisement', 'text' => 'Winter sale']);
        $display->forceFill(['content_version' => 3])->save();
        Http::fake(['map-service.test/*' => Http::sequence()
            ->push(['message' => 'Down for maintenance.'], 503)
            ->push(['data' => [], 'details' => 'created', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['message' => 'This API key may not do this (needs displays:sync).', 'reason' => 'missing_ability'], 403)
            ->push(['message' => 'This ad or sign was removed.', 'reason' => 'removed'], 409)
            ->push(['message' => 'The API key is unknown, revoked or expired.'], 401)]);
        $event = new MapDisplayChanged($display->getKey(), $this->mall->getKey(), 3);

        try {
            app(SyncMapDisplayToMapService::class)->handle($event);
            $this->fail('An outage must be thrown so the queue retries the job.');
        } catch (MapServiceUnavailable $error) {
            $this->assertSame(503, $error->status);
        }

        app(SyncMapDisplayToMapService::class)->handle($event);
        app(SyncMapDisplayToMapService::class)->handle(new MapDisplayChanged($display->getKey(), $this->mall->getKey(), 2));
        $this->assertCount(2, $this->sent());

        foreach (['missing_ability', 'removed'] as $done) {
            $job = app(SyncMapDisplayToMapService::class)->withFakeQueueInteractions();
            $job->handle($event);
            $job->assertNotFailed();
        }
        $refused = app(SyncMapDisplayToMapService::class)->withFakeQueueInteractions();
        $refused->handle($event);
        $refused->assertFailed();
    }

    public function test_the_backfill_registers_the_displays_in_use_and_is_safe_to_run_twice(): void
    {
        Queue::fake();
        $service = app(MapDisplayService::class);
        $sale = $service->create($this->admin, $this->mall, ['kind' => 'advertisement', 'text' => 'Winter sale']);
        $old = $service->create($this->admin, $this->mall, ['kind' => 'advertisement', 'text' => 'Old offer']);
        $service->remove($this->admin, $this->mall, $old);
        Http::fake(['map-service.test/api/v1/displays/*' => Http::sequence()
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => ['map-1'], 'skipped' => []])
            ->push(['data' => [], 'details' => 'unchanged', 'maps' => ['map-1'], 'attached' => [], 'skipped' => []])]);

        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['displays']])
            ->expectsOutputToContain('| Winter sale | '.$sale->getKey().' | attached to 1 map ')->assertSuccessful();
        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['displays']])
            ->expectsOutputToContain('| Winter sale | '.$sale->getKey().' | already on 1 map ')->assertSuccessful();
        $this->artisan('maps:register', ['mall' => 'harbour-mall', '--only' => ['banners']])
            ->expectsOutputToContain('Choose from: shops, facilities, displays.')->assertFailed();

        $this->assertCount(2, $this->sent());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), $old->getKey()));
    }

    public function test_editing_and_toggling_visibility_syncs_immediately_under_database_queue_and_shows_schedule_when_hidden(): void
    {
        config(['queue.default' => 'database']);
        $this->registered();

        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.store', $this->mall), $this->form([
            'text' => 'New releases every Friday',
            'shown' => 'daily',
            'opens' => '08:00',
            'closes' => '22:00',
            'hidden' => '1',
        ]))->assertRedirect(route('mall-admin.map-displays.index', $this->mall));

        $display = MapDisplay::query()->sole();
        $this->assertTrue($display->hidden);
        // Synced immediately to map-service without needing a separate queue worker.
        $this->assertCount(1, $this->sent());
        $this->assertTrue($this->sent()[0]['hidden']);

        // The index page shows BOTH the Hidden badge AND the saved schedule.
        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('New releases every Friday')
            ->assertSee('Hidden')
            ->assertSee('Every day 08:00–22:00');

        // 1-click Show toggle flips hidden to false and syncs immediately.
        $this->actingAs($this->admin)->post(route('mall-admin.map-displays.visibility', [$this->mall, $display]))
            ->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHas('status');

        $this->assertFalse($display->refresh()->hidden);
        $this->assertSame(2, $display->content_version);
        $this->assertCount(2, $this->sent());
        $this->assertFalse($this->sent()[1]['hidden']);

        $this->actingAs($this->admin)->get(route('mall-admin.map-displays.index', $this->mall))
            ->assertOk()
            ->assertSee('Visible')
            ->assertSee('Every day 08:00–22:00');
    }

    public function test_saving_succeeds_and_queues_retry_when_map_service_returns_503_under_database_queue(): void
    {
        config(['queue.default' => 'database']);
        Http::fake(['map-service.test/api/v1/displays/*' => Http::response(['message' => 'Down'], 503)]);

        $display = MapDisplay::factory()->create(['mall_id' => $this->mall->getKey(), 'text' => 'Old headline']);

        $this->actingAs($this->admin)->put(route('mall-admin.map-displays.update', [$this->mall, $display]), $this->form([
            'text' => 'Friday premieres',
            'shown' => 'daily',
            'opens' => '09:00',
            'closes' => '23:00',
        ]))->assertRedirect(route('mall-admin.map-displays.index', $this->mall))
            ->assertSessionHas('status', '“Friday premieres” was saved. Map sync is queued and will retry automatically.');

        $this->assertSame('Friday premieres', $display->refresh()->text);
    }
}

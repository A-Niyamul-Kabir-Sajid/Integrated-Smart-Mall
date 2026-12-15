<?php

namespace Tests\Feature\Modules\MapsNavigation;

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Models\MallMapHiddenFloor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-205 Set My Location: a visitor scans the QR code on a location sign
 * and the place it names, checked by the map service, is kept in their
 * session for that mall. A refused scan keeps the place they had; the map
 * starts there unless the address names a start.
 */
class VisitorLocationTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'ism_abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN';

    private const EMBED = 'http://map-service.test/embed/maps/map-1?expires=1&signature=abc';

    private const SIGN = 'http://127.0.0.1:8000/malls/demo-mall/map/qr/k3j9x2m1q8wa';

    private Mall $mall;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.map_service' => ['url' => 'http://map-service.test', 'key' => self::KEY, 'timeout' => 5]]);
        $this->mall = Mall::factory()->create(['slug' => 'demo-mall', 'name' => 'Demo Mall']);
        // 14:05 in the mall (Asia/Dhaka), where the visitor's pages show their times.
        $this->travelTo(now('Asia/Dhaka')->setTime(14, 5));
    }

    /**
     * @return array<string, mixed>
     */
    private function checkpoint(string $slug = 'k3j9x2m1q8wa', string $label = 'Main entrance', string $floor = 'G', string $mall = 'demo-mall'): array
    {
        return ['data' => ['slug' => $slug, 'checkpoint_code' => 'G-C01', 'label' => $label, 'mall_ref' => $mall, 'map_id' => 'map-1', 'floor_code' => $floor, 'start' => 'checkpoint:'.$slug]];
    }

    private function scan(string $code, string $mall = 'demo-mall'): TestResponse
    {
        return $this->postJson(route('maps.location.store', ['publicMall' => $mall]), ['code' => $code]);
    }

    private function setMainEntrance(): void
    {
        Http::fake(['map-service.test/api/v1/checkpoints/k3j9x2m1q8wa' => Http::response($this->checkpoint())]);
        $this->scan(self::SIGN)->assertOk();
    }

    public function test_a_scanned_sign_sets_the_place_checked_by_the_map_service(): void
    {
        Http::fake(['map-service.test/api/v1/checkpoints/k3j9x2m1q8wa' => Http::response($this->checkpoint())]);

        $this->scan(self::SIGN)
            ->assertOk()
            ->assertJsonPath('message', 'Your location is set to Main entrance.')
            ->assertJsonPath('data.text', 'Main entrance, floor G')
            ->assertJsonPath('data.label', 'Main entrance')
            ->assertJsonPath('data.floor_code', 'G')
            ->assertJsonPath('data.start', 'checkpoint:k3j9x2m1q8wa')
            ->assertJsonPath('data.set_at_label', '14:05')
            ->assertJsonPath('data.map_url', route('maps.show', ['publicMall' => 'demo-mall', 'from' => 'checkpoint:k3j9x2m1q8wa']));

        // Only the code's slug goes to the map service, with the mall's key; nothing the browser could invent.
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://map-service.test/api/v1/checkpoints/k3j9x2m1q8wa'
            && $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY));
        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertOk()->assertJsonPath('data.start', 'checkpoint:k3j9x2m1q8wa');
    }

    public function test_the_slug_alone_is_read_too(): void
    {
        Http::fake(['map-service.test/api/v1/checkpoints/k3j9x2m1q8wa' => Http::response($this->checkpoint())]);

        $this->scan('  k3j9x2m1q8wa ')->assertOk()->assertJsonPath('data.label', 'Main entrance');
    }

    public function test_a_code_that_is_no_location_sign_is_refused_without_asking_the_map_service(): void
    {
        $this->setMainEntrance();
        Http::fake();

        foreach ([
            'https://example.com/some/page',
            'javascript:alert(1)',
            'http://127.0.0.1:8000/malls/demo-mall/map',
            'http://127.0.0.1:8000/malls/demo-mall/map/qr/K3J9X2M1Q8WA',
            'ftp://127.0.0.1/malls/demo-mall/map/qr/k3j9x2m1q8wa',
            'node:G-N0001',
            '{"x": 12.5, "y": 3}',
        ] as $text) {
            $this->scan($text)
                ->assertUnprocessable()
                ->assertJsonPath('reason', 'not_a_location_code')
                ->assertJsonPath('data.label', 'Main entrance');
        }
        $this->scan(str_repeat('a', 501))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('maps.location.store', ['publicMall' => 'demo-mall']), [])->assertUnprocessable()->assertJsonValidationErrors('code');

        Http::assertNothingSent();
    }

    public function test_another_malls_sign_is_refused_and_the_previous_place_stays(): void
    {
        $this->setMainEntrance();

        // Another mall's address is refused before asking; a code the map service places in another mall after.
        $this->scan('http://127.0.0.1:8000/malls/other-mall/map/qr/z9z9z9z9z9z9')->assertUnprocessable()->assertJsonPath('reason', 'other_mall')->assertJsonPath('data.label', 'Main entrance');
        Http::fake(['map-service.test/api/v1/checkpoints/*' => Http::response($this->checkpoint('q1q1q1q1q1q1', 'Their entrance', 'G', 'other-mall'))]);
        $this->scan('q1q1q1q1q1q1')
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'other_mall')
            ->assertJsonPath('message', 'This QR code belongs to another mall.')
            ->assertJsonPath('data.label', 'Main entrance');
    }

    public function test_unknown_retired_and_hidden_floor_codes_are_refused_and_the_previous_place_stays(): void
    {
        $this->setMainEntrance();
        MallMapHiddenFloor::query()->create(['mall_id' => $this->mall->getKey(), 'floor_code' => '1']);
        Http::fake([
            'map-service.test/api/v1/checkpoints/nosuchcode12' => Http::response(['message' => 'This QR code is not known.', 'reason' => 'unknown'], 404),
            'map-service.test/api/v1/checkpoints/oldcode00000' => Http::response(['message' => 'This QR code is no longer in use.', 'reason' => 'retired'], 410),
            'map-service.test/api/v1/checkpoints/upstairs0000' => Http::response($this->checkpoint('upstairs0000', 'First floor lift', '1')),
        ]);

        $this->scan('nosuchcode12')->assertUnprocessable()->assertJsonPath('reason', 'unknown')->assertJsonPath('data.label', 'Main entrance');
        $this->scan('oldcode00000')->assertUnprocessable()->assertJsonPath('reason', 'retired')->assertJsonPath('data.label', 'Main entrance');
        $this->scan('upstairs0000')->assertUnprocessable()->assertJsonPath('reason', 'floor_hidden')->assertJsonPath('data.label', 'Main entrance');
        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertJsonPath('data.start', 'checkpoint:k3j9x2m1q8wa');
    }

    public function test_an_unreachable_map_service_changes_nothing(): void
    {
        $this->setMainEntrance();
        Http::fake(['map-service.test/*' => Http::response('down', 500)]);

        $this->scan('a1b2c3d4e5f6')
            ->assertStatus(503)
            ->assertJsonPath('reason', 'unavailable')
            ->assertJsonPath('data.label', 'Main entrance');
    }

    public function test_a_new_scan_replaces_the_place_and_clear_removes_it(): void
    {
        $this->setMainEntrance();
        Http::fake(['map-service.test/api/v1/checkpoints/f00d00f00d00' => Http::response($this->checkpoint('f00d00f00d00', 'Food court', '1'))]);

        $this->scan('f00d00f00d00')->assertOk()->assertJsonPath('data.text', 'Food court, floor 1');
        $this->deleteJson(route('maps.location.destroy', ['publicMall' => 'demo-mall']))->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', 'Your location is cleared.');
        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertOk()->assertJsonPath('data', null);
    }

    public function test_each_mall_keeps_its_own_place(): void
    {
        Mall::factory()->create(['slug' => 'other-mall']);
        $this->setMainEntrance();

        $this->getJson(route('maps.location.show', ['publicMall' => 'other-mall']))->assertJsonPath('data', null);
        $this->deleteJson(route('maps.location.destroy', ['publicMall' => 'other-mall']))->assertOk();
        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertJsonPath('data.label', 'Main entrance');
    }

    public function test_the_map_starts_at_the_saved_place_unless_the_address_names_a_start(): void
    {
        $this->setMainEntrance();
        Http::fake(['map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201)]);

        $page = $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-101']))
            ->assertOk()
            ->assertSee('Start at Main entrance.')
            ->assertSee('Main entrance, floor G')
            ->assertSee('Set at 14:05');
        // The page's own search and links leave the start to the session, so clearing it is not undone by an old link.
        $page->assertDontSee('<input type="hidden" name="from"', false);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/embed-links') && $request['from'] === 'checkpoint:k3j9x2m1q8wa' && $request['to'] === ['unit:G-101']);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'from' => 'unit:G-102']))->assertOk();
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/embed-links') && $request['from'] === 'unit:G-102');
    }

    public function test_a_saved_place_no_longer_on_the_map_is_forgotten(): void
    {
        $this->setMainEntrance();
        Http::fake(['map-service.test/api/v1/embed-links' => Http::sequence()
            ->push(['message' => 'checkpoint:k3j9x2m1q8wa is not on this map.', 'reason' => 'unknown_place', 'field' => 'from'], 422)
            ->push(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201)]);

        $this->get(route('maps.show', ['publicMall' => 'demo-mall', 'to' => 'unit:G-101']))
            ->assertOk()
            ->assertSee('Your saved location is no longer on the map. Scan a QR code again to set it.');
        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertJsonPath('data', null);
    }

    public function test_opening_a_signs_address_sets_the_place_too(): void
    {
        Http::fake([
            'map-service.test/api/v1/checkpoints/k3j9x2m1q8wa' => Http::response($this->checkpoint()),
            'map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201),
        ]);

        $this->get(route('maps.qr', ['publicMall' => 'demo-mall', 'slug' => 'k3j9x2m1q8wa']))->assertOk();

        $this->getJson(route('maps.location.show', ['publicMall' => 'demo-mall']))->assertJsonPath('data.label', 'Main entrance');
    }

    public function test_the_mall_map_and_assistant_pages_show_the_place_and_its_actions(): void
    {
        Http::fake(['map-service.test/api/v1/embed-links' => Http::response(['data' => ['url' => self::EMBED, 'expires_at' => 'x', 'map_id' => 'map-1', 'mall_ref' => 'demo-mall']], 201)]);
        $pages = [route('malls.show', ['publicMall' => 'demo-mall']), route('maps.show', ['publicMall' => 'demo-mall']), route('assistant.show', ['publicMall' => 'demo-mall'])];

        foreach ($pages as $page) {
            $this->get($page)->assertOk()
                ->assertSee('Your location')
                ->assertSee('Not set. Scan a QR location sign so directions start where you are.')
                ->assertSee('Set my location')
                ->assertSee('This is where you scanned, not live tracking.')
                ->assertSee(str_replace('/', '\\/', route('maps.location.store', ['publicMall' => 'demo-mall'])), false);
        }

        $this->setMainEntrance();
        foreach ($pages as $page) {
            $this->get($page)->assertOk()
                ->assertSee('Main entrance, floor G')
                ->assertSee('Set at 14:05')
                ->assertSee('Scan again')
                ->assertSee('View on map')
                ->assertSee(e(route('maps.show', ['publicMall' => 'demo-mall', 'from' => 'checkpoint:k3j9x2m1q8wa'])), false);
        }
    }

    public function test_the_card_has_every_hook_the_scanner_uses(): void
    {
        // resources/js/location-scanner.js and its browser test (tests/js/location-scanner.test.mjs) rely on these.
        $page = $this->get(route('malls.show', ['publicMall' => 'demo-mall']))->assertOk();

        foreach (['data-my-location', 'data-my-location-config', 'data-location-text', 'data-location-time', 'data-location-scan', 'data-location-scan-label', 'data-location-map',
            'data-location-clear', 'data-location-status', 'data-location-dialog', 'data-location-video', 'data-location-dialog-status', 'data-location-photo', 'data-location-cancel'] as $hook) {
            $page->assertSee($hook, false);
        }
        $page->assertSee('accept="image/*" capture="environment"', false);
    }

    public function test_scans_are_rate_limited(): void
    {
        Http::fake(['map-service.test/api/v1/checkpoints/*' => Http::response($this->checkpoint())]);

        for ($i = 0; $i < 20; $i++) {
            $this->scan('k3j9x2m1q8wa')->assertOk();
        }
        $this->scan('k3j9x2m1q8wa')->assertTooManyRequests();
    }
}

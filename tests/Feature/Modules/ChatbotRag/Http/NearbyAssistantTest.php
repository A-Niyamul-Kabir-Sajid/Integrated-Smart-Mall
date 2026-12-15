<?php

namespace Tests\Feature\Modules\ChatbotRag\Http;

use App\Modules\ChatbotRag\Enums\AccessScope;
use App\Modules\ChatbotRag\Models\ChatMessage;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MapsNavigation\Models\MallMapHiddenFloor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Modules\ChatbotRag\BuildsAssistantMall;
use Tests\Fixtures\Assistant\FakeAnswerGenerator;
use Tests\TestCase;

/**
 * ISM-206 location-aware assistant: "near me" questions in English and
 * Bangla get a "Near your location" section ranked by the walking distance
 * the map service measured from the QR code the visitor set, next to the
 * usual answer. Without a place the visitor is asked to set one and the
 * question is asked again; when the map service is down the answer still
 * comes and no distance is made up.
 */
class NearbyAssistantTest extends TestCase
{
    use BuildsAssistantMall, RefreshDatabase;

    private const KEY = 'ism_abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN';

    private const DISTANCES = 'map-service.test/api/v1/malls/harbour-mall/distances';

    private const START = 'checkpoint:k3j9x2m1q8wa';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.map_service' => ['url' => 'http://map-service.test', 'key' => self::KEY, 'timeout' => 5]]);
        $this->buildMall();
    }

    private function page(): string
    {
        return route('assistant.show', ['publicMall' => 'harbour-mall']);
    }

    private function send(string $message): TestResponse
    {
        return $this->post(route('assistant.messages.store', ['publicMall' => 'harbour-mall']), ['message' => $message]);
    }

    /**
     * The visitor's place, as Set My Location keeps it after the map service checked the code.
     */
    private function atMainEntrance(): void
    {
        $this->withSession(['maps.visitor_location.'.$this->mall->getKey() => [
            'slug' => 'k3j9x2m1q8wa', 'checkpoint_code' => 'G-C01', 'label' => 'Main entrance', 'floor_code' => 'G',
            'start' => self::START, 'map_id' => 'map-1', 'set_at' => now()->toIso8601String(),
        ]]);
    }

    /**
     * The map service's answer: a measured route for each place given, a status for the rest.
     *
     * @param  array<string, array{0: float, 1: float}|string>  $byPlace  place => [metres, seconds] or a status
     */
    private function mapMeasures(array $byPlace): void
    {
        Http::fake([self::DISTANCES => fn (Request $request) => Http::response(['data' => [
            'from' => ['place' => $request['from'], 'label' => 'Main entrance', 'floor_code' => 'G'],
            'results' => array_map(function (string $place) use ($byPlace): array {
                $known = $byPlace[$place] ?? 'unknown_place';

                return is_array($known)
                    ? ['place' => $place, 'label' => $place, 'status' => 'ok', 'message' => null, 'length_m' => $known[0], 'seconds' => $known[1], 'minutes' => max(1, (int) ceil($known[1] / 60)), 'node_code' => 'E', 'floor_code' => 'G']
                    : ['place' => $place, 'label' => null, 'status' => $known, 'message' => 'Not routable.', 'length_m' => null, 'seconds' => null, 'minutes' => null, 'node_code' => null, 'floor_code' => null];
            }, $request['to']),
            'computed_at' => now()->toIso8601String(),
        ]])]);
    }

    private function washroom(): Facility
    {
        return Facility::query()->where('name', 'Washroom')->where('location_note', 'Behind the escalator')->sole();
    }

    public function test_a_general_question_does_not_ask_the_map(): void
    {
        $this->atMainEntrance();

        $this->send('What does parking cost?');

        $this->get($this->page())->assertOk()->assertSee('Parking costs BDT 30')->assertDontSee('Near your location');
        Http::assertNothingSent();
    }

    public function test_nearest_shops_are_ranked_by_the_walking_time_the_map_measured(): void
    {
        $this->atMainEntrance();
        // Book Nook is upstairs but the lift makes it quicker than Fresh Mart's long corridor.
        $this->mapMeasures(['unit:G-01' => [12.4, 10.3], 'unit:G-02' => [64.0, 95.0], 'unit:F1-01' => [37.0, 61.7]]);

        $this->send('Which shops are nearest to me?');

        $page = $this->get($this->page())->assertOk()
            ->assertSee('Here are the shops nearest to you, measured along the mall&#039;s walkways.', false)
            ->assertSee('Near your location')
            ->assertSee('Walking distances from Main entrance, floor G, set at 12:00.')
            ->assertSeeInOrder(['Cafe Brew', '12 m · about 1 min walk', 'Book Nook', '37 m · about 2 min walk', 'Fresh Mart', '64 m · about 2 min walk'])
            ->getContent();

        $this->assertStringContainsString(e(route('maps.show', ['publicMall' => 'harbour-mall', 'from' => self::START, 'to' => 'unit:G-01'])), $page);
        $this->assertSame(3, substr_count($page, 'Get directions'));

        // Only the saved place and the shops' own unit codes go to the map service.
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://'.self::DISTANCES
            && $request['from'] === self::START
            && $request['to'] === ['unit:F1-01', 'unit:G-01', 'unit:G-02']
            && ! isset($request['hidden_floors'])
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_the_nearest_facility_of_a_type_is_found_among_every_open_one(): void
    {
        $this->atMainEntrance();
        $washroom = $this->washroom();
        $this->mapMeasures(['facility-id:'.$washroom->getKey() => [18.0, 15.0]]);

        $this->send('Where is the nearest washroom?');

        $this->get($this->page())->assertOk()
            ->assertSee('Washroom')
            ->assertSee('18 m · about 1 min walk')
            ->assertSee(e(route('maps.show', ['publicMall' => 'harbour-mall', 'from' => self::START, 'to' => 'facility-id:'.$washroom->getKey()])), false);

        // The temporarily closed washroom upstairs is not measured at all.
        Http::assertSent(fn (Request $request): bool => $request['to'] === ['facility-id:'.$washroom->getKey()]);
    }

    public function test_a_mixed_question_keeps_the_usual_answer_and_adds_the_nearest_places(): void
    {
        $this->atMainEntrance();
        $model = $this->useModel(FakeAnswerGenerator::answering('Here is one suggestion.'));
        $this->mapMeasures(['unit:G-01' => [12.4, 10.3], 'unit:G-02' => [64.0, 95.0]]);

        $this->send('Where can I get a cold drink near me?');

        $this->get($this->page())->assertOk()
            ->assertSee('Cola Soft Drink')
            ->assertSee('Near your location')
            ->assertSeeInOrder(['Cafe Brew', '12 m', 'Fresh Mart', '64 m']);

        // Lists are formatted by the app and no model is asked; nothing about distance reaches one.
        $this->assertSame([], $model->requests);
        $reply = ChatMessage::query()->where('role', 'assistant')->sole();
        $this->assertStringNotContainsString(' m ', $reply->content);
        $this->assertSame('product_search', $reply->meta['tool']);
    }

    public function test_the_model_is_given_the_question_without_the_location_words(): void
    {
        $this->atMainEntrance();
        $model = $this->useModel(FakeAnswerGenerator::answering('Cafe Brew sells coffee and fresh pastries on the Ground Floor, unit G-01.'));
        $this->captureMallRecords();
        $this->mapMeasures(['unit:G-01' => [12.4, 10.3]]);

        $this->send('How far is the coffee shop Cafe Brew?');

        $this->assertNotEmpty($model->requests);
        $this->assertSame('the coffee shop cafe brew', $model->requests[0]->question);
        $this->get($this->page())->assertOk()
            ->assertSee('Cafe Brew sells coffee and fresh pastries on the Ground Floor, unit G-01.')
            ->assertSeeInOrder(['Near your location', 'Cafe Brew', '12 m · about 1 min walk']);
    }

    public function test_a_bangla_question_is_answered_with_bangla_labels(): void
    {
        $this->atMainEntrance();
        $this->mapMeasures(['unit:G-01' => [12.4, 10.3], 'unit:G-02' => [64.0, 95.0], 'unit:F1-01' => [37.0, 61.7]]);

        $this->withHeader('Accept-Language', 'bn')->send('আমার কাছে কোন দোকান আছে?');

        $reply = ChatMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame('nearby_places', $reply->meta['tool']);
        $this->assertSame('bn', $reply->meta['language']);
        $this->assertSame(['Cafe Brew', 'Book Nook', 'Fresh Mart'], array_column($reply->meta['nearby']['items'], 'label'));
        $this->assertSame(__('Here are the shops nearest to you, measured along the mall\'s walkways.', [], 'bn'), $reply->content);
        $this->assertNotSame('Here are the shops nearest to you, measured along the mall\'s walkways.', $reply->content);
    }

    public function test_a_bangla_facility_question_measures_the_facilities_of_that_type(): void
    {
        $this->atMainEntrance();
        $washroom = $this->washroom();
        $this->mapMeasures(['facility-id:'.$washroom->getKey() => [18.0, 15.0]]);

        $this->send('নিকটতম টয়লেট কোথায়?');

        $reply = ChatMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame('facility_lookup', $reply->meta['tool']);
        $this->assertSame(['Washroom'], array_column($reply->meta['nearby']['items'], 'label'));
        $this->assertEquals(18.0, $reply->meta['nearby']['items'][0]['length_m']);
    }

    public function test_places_that_cannot_be_reached_or_measured_say_so_and_get_no_figure(): void
    {
        $this->atMainEntrance();
        $this->mapMeasures(['unit:G-01' => 'unreachable', 'unit:G-02' => [64.0, 95.0], 'unit:F1-01' => 'floor_hidden']);

        $this->send('Which shops are near me?');

        $page = $this->get($this->page())->assertOk()
            ->assertSeeInOrder(['Fresh Mart', '64 m · about 2 min walk', 'Cafe Brew', 'Currently unreachable', 'Book Nook', 'Distance unavailable'])
            ->getContent();
        $this->assertSame(1, substr_count($page, 'Get directions'), 'only a measured place links to directions');
    }

    public function test_floors_hidden_from_visitors_are_sent_with_the_question(): void
    {
        $this->atMainEntrance();
        MallMapHiddenFloor::query()->create(['mall_id' => $this->mall->getKey(), 'map_id' => 'map-1', 'floor_code' => 'F1']);
        $this->mapMeasures(['unit:G-01' => [12.4, 10.3]]);

        $this->send('Which shops are nearest?');

        Http::assertSent(fn (Request $request): bool => $request['hidden_floors'] === ['F1']);
    }

    public function test_without_a_location_the_visitor_is_asked_to_set_one_and_the_question_waits(): void
    {
        $this->send('Where is the nearest washroom?');

        $this->get($this->page())->assertOk()
            ->assertSee('Washroom')
            ->assertSee('Set your location to see which of these places are nearest to you.')
            ->assertSee('data-nearby-set-location', false)
            ->assertSee('data-nearby-reask="Where is the nearest washroom?"', false)
            ->assertSee('Once your location is set, I will answer this question again.')
            ->assertDontSee('Get directions');
        Http::assertNothingSent();
    }

    public function test_only_the_latest_answer_waits_for_a_location(): void
    {
        $this->send('Which shops are nearest?');
        $this->send('What does parking cost?');

        $this->get($this->page())->assertOk()
            ->assertSee('Set your location first: scan the QR code on the nearest location sign, and I will list the shops nearest to you.')
            ->assertDontSee('data-nearby-reask="', false);
    }

    public function test_a_location_no_longer_on_the_map_is_cleared_and_must_be_set_again(): void
    {
        $this->atMainEntrance();
        Http::fake([self::DISTANCES => Http::response(['message' => 'There is no QR code k3j9x2m1q8wa on this map.', 'reason' => 'unknown_place', 'errors' => ['from' => ['x']]], 422)]);

        $this->send('Which shops are nearest?');

        $this->get($this->page())->assertOk()
            ->assertSee('Your saved location is no longer on the map. Scan a QR code again to set it, and I will list the shops nearest to you.')
            ->assertSee('data-nearby-reask="Which shops are nearest?"', false)
            ->assertSessionMissing('maps.visitor_location.'.$this->mall->getKey());
    }

    public function test_when_the_map_service_is_down_the_answer_still_comes_without_distances(): void
    {
        $this->atMainEntrance();
        Http::fake([self::DISTANCES => Http::response(['message' => 'Server error'], 500)]);

        $this->send('Where is the nearest washroom?');

        $page = $this->get($this->page())->assertOk()
            ->assertSee('Washroom')
            ->assertSee('Behind the escalator')
            ->assertSee('Distances are unavailable right now because the map is not answering.')
            ->assertSee('Distance unavailable')
            ->getContent();
        $this->assertStringNotContainsString('min walk', $page);
        $this->assertStringNotContainsString('Get directions', $page);
    }

    public function test_an_unreachable_map_service_is_asked_once_while_the_visitor_waits(): void
    {
        $this->atMainEntrance();
        $calls = 0;
        Http::fake([self::DISTANCES => function () use (&$calls) {
            $calls++;

            return Http::failedConnection();
        }]);

        $this->send('Where is the nearest washroom?');

        $this->assertSame(1, $calls, 'no retry: the visitor gets the answer at once');
        $this->get($this->page())->assertOk()->assertSee('Distances are unavailable right now because the map is not answering.');
    }

    public function test_an_answer_with_no_place_to_measure_has_no_location_section(): void
    {
        $this->atMainEntrance();

        $this->send('What does parking cost near me?');

        $this->get($this->page())->assertOk()->assertSee('Parking costs BDT 30')->assertDontSee('Near your location');
        Http::assertNothingSent();
    }

    public function test_the_administrators_assistant_never_reads_a_visitors_location(): void
    {
        $this->app['session']->put('maps.visitor_location.'.$this->mall->getKey(), ['start' => self::START, 'label' => 'Main entrance', 'floor_code' => 'G', 'map_id' => 'map-1', 'set_at' => now()->toIso8601String()]);

        $reply = $this->ask('Which shops are nearest?', AccessScope::MallAdmin);

        $this->assertArrayNotHasKey('nearby', $reply->meta);
        Http::assertNothingSent();
    }

    public function test_the_assistant_page_carries_what_the_ask_again_script_needs(): void
    {
        $this->get($this->page())->assertOk()
            ->assertSee('data-assistant-questions', false)
            ->assertSee('id="assistant-message"', false)
            ->assertSee('data-my-location', false)
            ->assertSee('data-location-scan', false);

        // Tests render pages without Vite, so the script is checked where the page loads it.
        $this->assertStringContainsString("@vite('resources/js/assistant-nearby.js')", (string) file_get_contents(resource_path('views/customer/assistant/show.blade.php')));
    }
}

<?php

namespace Tests\Feature\Modules\MallShopDirectory\Http;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\FavouritesPreferences\Services\FavouriteService;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\ParkingFacilities\Models\ParkingZone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The mall home of the UI refresh: a schematic floor preview built from the listed shops,
 * opening labels from the opening hours, parking floors and save buttons.
 */
class MallHomeTest extends TestCase
{
    use RefreshDatabase;

    private Mall $mall;

    private Floor $ground;

    private Shop $cafe;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-11-02 is a Monday; noon in the mall's time zone.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00', 'Asia/Dhaka'));

        $this->mall = Mall::factory()->create(['name' => 'Harbour Mall', 'slug' => 'harbour-mall']);
        $this->ground = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'G', 'name' => 'Ground Floor', 'sort_order' => 0]);
        $this->cafe = $this->shopAt('Harbour Cafe', 'G-01', ['08:00', '23:00', false]);
        $this->shopAt('All Night Pharmacy', 'G-02', ['00:00', '00:00', true]);
        $this->shopAt('Weekend Books', 'G-03', null);
    }

    /**
     * @param  array{0: string, 1: string, 2: bool}|null  $hours  opening every day, or never
     */
    private function shopAt(string $name, string $unitCode, ?array $hours): Shop
    {
        $shop = Shop::factory()->create(['mall_id' => $this->mall->getKey(), 'name' => $name]);
        ShopUnit::factory()->create(['shop_id' => $shop->getKey(), 'floor_id' => $this->ground->getKey(), 'unit_code' => $unitCode]);

        foreach ($hours === null ? [] : range(1, 7) as $weekday) {
            $shop->openingHours()->create(['weekday' => $weekday, 'interval_no' => 1, 'opens_at' => $hours[0], 'closes_at' => $hours[1], 'closes_next_day' => $hours[2]]);
        }

        return $shop;
    }

    public function test_the_floor_preview_places_the_listed_shops_and_routes_to_an_open_one(): void
    {
        $page = $this->get(route('malls.show', ['publicMall' => 'harbour-mall']))->assertOk();

        $page->assertSeeInOrder(['Ground Floor', 'Harbour Cafe', 'G-01', 'All Night Pharmacy', 'G-02', 'Weekend Books', 'G-03'])
            ->assertSee('Checkpoint')
            ->assertSee(e(route('maps.show', ['publicMall' => 'harbour-mall', 'to' => 'unit:G-02'])), false)
            ->assertSee('2 of 3 shops open now');
    }

    public function test_open_shops_say_until_when_they_are_open(): void
    {
        $this->get(route('malls.show', ['publicMall' => 'harbour-mall']))
            ->assertOk()
            ->assertSeeInOrder(['All Night Pharmacy', 'Open 24 hours'])
            ->assertSeeInOrder(['Harbour Cafe', 'Open until 23:00'])
            ->assertDontSee('Weekend Books</a>', false);
    }

    public function test_a_parking_floor_shows_its_zones_and_spaces_and_offers_the_parking_saver(): void
    {
        $basement = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'B1', 'name' => 'Basement Parking', 'sort_order' => -1]);
        ParkingZone::factory()->count(2)->create(['floor_id' => $basement->getKey(), 'capacity' => 70]);

        $this->get(route('malls.show', ['publicMall' => 'harbour-mall']))
            ->assertOk()
            ->assertSeeInOrder(['Ground Floor', '3 shops', 'Basement Parking', '2 zones · 140 spaces'])
            ->assertSee('Save my parking spot')
            ->assertSee(route('facilities.index', ['publicMall' => 'harbour-mall']).'#parking', false);
    }

    public function test_the_save_button_shows_what_the_visitor_has_saved(): void
    {
        $this->get(route('malls.show', ['publicMall' => 'harbour-mall']))->assertOk()->assertSee('Sign in to save Harbour Cafe');

        $visitor = User::factory()->create();
        app(FavouriteService::class)->saveShop($visitor->getKey(), $this->cafe);

        $this->actingAs($visitor)->get(route('malls.show', ['publicMall' => 'harbour-mall']))
            ->assertOk()
            ->assertSee(route('favourites.shops.destroy', $this->cafe->getKey()), false)
            ->assertSee('Remove Harbour Cafe from saved')
            ->assertSee('Save All Night Pharmacy');
    }

    public function test_the_example_questions_are_asked_straight_away(): void
    {
        $this->get(route('malls.show', ['publicMall' => 'harbour-mall']))
            ->assertOk()
            ->assertSee('action="'.route('assistant.messages.store', ['publicMall' => 'harbour-mall']).'"', false)
            ->assertSee('name="message" value="Where is the prayer room?"', false);
    }
}

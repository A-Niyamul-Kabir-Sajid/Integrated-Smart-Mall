<?php

namespace Tests\Feature\Modules\MallShopDirectory;

use App\Modules\MallShopDirectory\Enums\MallStatus;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\MallShopDirectory\Services\DemoMallImporter;
use App\Modules\MallShopDirectory\Services\OsmMallFetcher;
use App\Modules\MallShopDirectory\Services\OsmOpeningHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ISM-190: a real mall's shops fetched once from OpenStreetMap into a file,
 * imported from that file so they read like the real directory (with the
 * licence's credit and a hidden marker), and taken off the site again.
 */
class OsmDemoMallTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ism-osm-'.Str::random(8);
        File::ensureDirectoryExists($this->folder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /**
     * What Overpass answers for the mall and the places inside it.
     *
     * @return list<array<string, mixed>>
     */
    private function overpassPlaces(): array
    {
        return [
            ['type' => 'way', 'id' => 100, 'tags' => ['shop' => 'mall', 'name' => 'Future Park', 'addr:street' => 'Pragati Sarani', 'addr:city' => 'Dhaka', 'website' => 'https://future.example']],
            ['type' => 'node', 'id' => 1, 'tags' => ['shop' => 'clothes', 'name' => 'Aarong', 'level' => '1', 'addr:unit' => '1-23', 'phone' => '01712345678', 'opening_hours' => 'Sa-Th 10:00-21:00; Fr 15:00-21:00', 'wheelchair' => 'yes']],
            ['type' => 'node', 'id' => 2, 'tags' => ['amenity' => 'cafe', 'name' => 'Cafe Mango', 'opening_hours' => 'Mo-Su 10:00-22:00; PH off', 'phone' => '12345']],
            ['type' => 'way', 'id' => 3, 'tags' => ['shop' => 'toys', 'name' => 'Toy Corner', 'level' => '-1']],
            ['type' => 'node', 'id' => 4, 'tags' => ['shop' => 'mobile_phone', 'name' => 'Phone Hub', 'name:en' => 'Phone Hub BD', 'level' => '0;1']],
            ['type' => 'node', 'id' => 5, 'tags' => ['shop' => 'clothes', 'name' => 'Aarong', 'level' => '1', 'addr:unit' => '1-23']],
            ['type' => 'node', 'id' => 6, 'tags' => ['shop' => 'vacant']],
        ];
    }

    private function snapshotFile(): string
    {
        Http::fake(['*' => Http::response(['elements' => $this->overpassPlaces()])]);
        $snapshot = (new OsmMallFetcher(['https://overpass.test/api/interpreter']))->fetch('way/100');
        $file = $this->folder.DIRECTORY_SEPARATOR.'future-park.json';
        File::put($file, (string) json_encode($snapshot));

        return $file;
    }

    public function test_simple_opening_hours_of_openstreetmap_are_read_and_others_are_left_alone(): void
    {
        $days = fn (?array $hours): array => array_map(fn (array $interval): string => "{$interval['weekday']} {$interval['opens_at']}-{$interval['closes_at']}".($interval['closes_next_day'] ? '+' : ''), $hours ?? []);

        $this->assertSame(['1 10:00-22:00', '2 10:00-22:00', '3 10:00-22:00', '4 10:00-22:00', '5 10:00-22:00', '6 10:00-22:00', '7 10:00-22:00'], $days(OsmOpeningHours::parse('Mo-Su 10:00-22:00')));
        $this->assertSame(['1 09:00-18:00', '2 09:00-18:00', '3 09:00-18:00', '4 09:00-18:00', '5 09:00-18:00', '6 10:00-14:00'], $days(OsmOpeningHours::parse('Mo-Fr 09:00-18:00; Sa 10:00-14:00; Su off')));
        $this->assertSame(['1 10:00-21:00', '2 10:00-21:00', '3 10:00-21:00', '4 10:00-21:00', '5 15:00-21:00', '6 10:00-21:00', '7 10:00-21:00'], $days(OsmOpeningHours::parse('Sa-Th 10:00-21:00; Fr 15:00-21:00')), 'Saturday to Thursday wraps over the weekend; Friday is replaced');
        $this->assertSame(['1 18:00-02:00+'], array_slice($days(OsmOpeningHours::parse('18:00-02:00')), 0, 1));
        $this->assertSame(['7 00:00-00:00+'], array_slice($days(OsmOpeningHours::parse('24/7')), 6, 1));
        $this->assertCount(10, OsmOpeningHours::parse('Mo-Th,Sa 10:00-14:00,16:00-21:00'));
        $this->assertSame(['1 10:00-00:00+'], array_slice($days(OsmOpeningHours::parse('Mo 10:00-24:00')), 0, 1));

        foreach (['Mo-Fr 10:00-22:00; PH off', 'sunrise-sunset', 'Mo-Fr 10-22', 'Jan-Mar Mo 10:00-12:00', '', null] as $unsupported) {
            $this->assertNull(OsmOpeningHours::parse($unsupported), "“{$unsupported}” should be left alone");
        }
    }

    public function test_a_mall_is_fetched_once_into_a_file_trying_the_next_server_when_one_is_busy(): void
    {
        Sleep::fake();
        Http::fake([
            'overpass-api.de/*' => Http::response('# 502 Gateway Timeout', 502),
            'overpass.kumi.systems/*' => fn (Request $request) => Http::response(['elements' => str_contains($request['data'], 'map_to_area')
                ? $this->overpassPlaces()
                : [['type' => 'way', 'id' => 100, 'tags' => ['shop' => 'mall', 'name' => 'Future Park', 'addr:city' => 'Dhaka']]]]),
        ]);
        $file = $this->folder.DIRECTORY_SEPARATOR.'out.json';

        $this->artisan('mall:osm-fetch', ['name' => 'future park', '--out' => $file])
            ->expectsOutputToContain('Saved Future Park (way/100) with 5 places')
            ->expectsOutputToContain('Floor given for 4, opening hours for 2, phone for 2.')
            ->assertSuccessful();

        $snapshot = json_decode(File::get($file), true);
        $this->assertSame('ism-osm-mall', $snapshot['format']);
        $this->assertSame('© OpenStreetMap contributors', $snapshot['attribution']);
        $this->assertSame(['osm' => 'way/100', 'name' => 'Future Park', 'address' => 'Pragati Sarani, Dhaka', 'city' => 'Dhaka', 'website' => 'https://future.example'], $snapshot['mall']);
        $this->assertSame(['osm', 'shop', 'name', 'level', 'addr:unit', 'phone', 'opening_hours'], array_keys($snapshot['places'][0]), 'only the tags the import needs are kept');
        // Finding the mall and fetching its places each try the busy server twice before the mirror.
        Sleep::assertSlept(fn ($duration): bool => $duration->totalSeconds >= 5, 4);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'IntegratedSmartMall-demo-import/1.0 (Laravel)'));
    }

    public function test_fetching_asks_which_mall_when_several_match_and_says_when_none_does(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['elements' => [['type' => 'way', 'id' => 1, 'tags' => ['name' => 'City Centre', 'addr:city' => 'Khulna']], ['type' => 'relation', 'id' => 2, 'tags' => ['name' => 'City Centre Mall']]]])
            ->push(['elements' => []])]);

        $this->artisan('mall:osm-fetch', ['name' => 'City Centre'])
            ->expectsOutputToContain('Several malls match')
            ->expectsTable(['--osm', 'Name', 'City'], [['way/1', 'City Centre', 'Khulna'], ['relation/2', 'City Centre Mall', '']])
            ->assertFailed();
        $this->artisan('mall:osm-fetch', ['name' => 'Nowhere'])->expectsOutputToContain('OpenStreetMap has no mall')->assertFailed();
        $this->artisan('mall:osm-fetch', ['--osm' => 'node/5'])->expectsOutputToContain('way/<id> or relation/<id>')->assertFailed();
    }

    public function test_a_server_that_timed_out_is_not_taken_for_no_mall(): void
    {
        Sleep::fake();
        Http::fake(['*' => Http::response(['elements' => [], 'remark' => 'runtime error: Query timed out in "query" at line 1 after 61 seconds.'])]);

        $this->artisan('mall:osm-fetch', ['name' => 'Bashundhara City'])
            ->expectsOutputToContain('The Overpass servers did not answer')
            ->doesntExpectOutputToContain('OpenStreetMap has no mall')
            ->assertFailed();
    }

    public function test_the_file_is_imported_so_it_reads_like_the_real_directory(): void
    {
        $file = $this->snapshotFile();

        $this->artisan('mall:demo-import', ['file' => $file])
            ->expectsOutputToContain('Imported Future Park as future-park: 3 floors, 5 shops (1 with opening hours).')
            ->assertSuccessful();

        $mall = Mall::query()->where('slug', 'future-park')->sole();
        $this->assertSame(['Future Park', 'Pragati Sarani, Dhaka', 'Dhaka', 'Asia/Dhaka', MallStatus::Active], [$mall->name, $mall->address, $mall->city, $mall->timezone, $mall->status]);
        $this->assertEqualsCanonicalizing(['G Ground Floor', 'F1 First Floor', 'B1 Basement'], $mall->floors()->get()->map(fn ($floor): string => "{$floor->code} {$floor->name}")->all());
        $this->assertTrue(app(DemoMallImporter::class)->isImported($mall), 'the audit log marks it as imported');

        $aarong = Shop::query()->where('slug', 'aarong')->sole();
        $this->assertSame('fashion', $aarong->category->slug);
        $this->assertSame('+8801712345678', $aarong->contact_phone);
        $this->assertSame(['1-23', 'F1'], [$aarong->units()->sole()->unit_code, $aarong->units()->sole()->floor->code]);
        $this->assertCount(7, $aarong->openingHours);
        $this->assertSame('Aarong is a clothing store on the First Floor. Source: © OpenStreetMap contributors.', $aarong->description);

        $twin = Shop::query()->where('slug', 'aarong-2')->sole();
        $this->assertSame('F1-01', $twin->units()->sole()->unit_code, 'a unit already taken gets the next free number');

        $cafe = Shop::query()->where('slug', 'cafe-mango')->sole();
        $this->assertSame('food-drinks', $cafe->category->slug);
        $this->assertNull($cafe->contact_phone, 'a number that is not a phone number is left out');
        $this->assertCount(0, $cafe->openingHours, 'opening hours the directory cannot read are left out');
        $this->assertSame('Cafe Mango is a café on the Ground Floor. Source: © OpenStreetMap contributors.', $cafe->description);
        $this->assertSame('G-01', $cafe->units()->sole()->unit_code);

        $toys = Shop::query()->where('slug', 'toy-corner')->sole();
        $this->assertSame(['other', 'B1', 'Toy Corner is a toy shop in the Basement. Source: © OpenStreetMap contributors.'], [$toys->category->slug, $toys->units()->sole()->floor->code, $toys->description]);
        $this->assertSame('electronics', Shop::query()->where('slug', 'phone-hub-bd')->sole()->category->slug, 'the English name is used when there is one');

        $this->get(route('malls.show', ['publicMall' => 'future-park']))->assertOk()->assertSee('Future Park')->assertDontSee('demo');
        $this->get(route('shops.show', ['publicMall' => 'future-park', 'publicShop' => 'aarong']))->assertOk()->assertSee('© OpenStreetMap contributors');
    }

    public function test_importing_again_needs_fresh_and_only_imported_malls_can_be_taken_off_the_site(): void
    {
        $file = $this->snapshotFile();
        $this->artisan('mall:demo-import', ['file' => $file])->assertSuccessful();

        $this->artisan('mall:demo-import', ['file' => $file])->expectsOutputToContain('already imported as future-park. Add --fresh')->assertFailed();
        $this->artisan('mall:demo-import', ['file' => $file, '--fresh' => true])->assertSuccessful();
        $current = Mall::query()->where('slug', 'future-park')->sole();
        $this->assertSame(5, $current->shops()->count());
        $this->assertSame([MallStatus::Archived], Mall::query()->where('slug', 'like', 'future-park-removed-%')->get()->pluck('status')->all(), 'the first import was archived under another slug');

        $this->artisan('mall:demo-import', ['file' => $file, '--remove' => true])->expectsOutputToContain('Removed the demo mall future-park from the site')->assertSuccessful();
        $this->assertFalse(Mall::query()->where('slug', 'future-park')->exists());
        $this->assertSame(MallStatus::Archived, $current->refresh()->status);
        $this->get('/malls/'.$current->slug)->assertNotFound();
        $this->get('/malls/future-park')->assertNotFound();
        $this->artisan('mall:demo-import', ['file' => $file, '--remove' => true])->expectsOutputToContain('nothing to remove')->assertSuccessful();

        // A mall that was not imported is never replaced or removed.
        $real = Mall::factory()->create(['slug' => 'future-park', 'name' => 'Future Park']);
        $this->artisan('mall:demo-import', ['file' => $file, '--fresh' => true])->expectsOutputToContain('was not imported by this command; nothing was changed')->assertFailed();
        $this->artisan('mall:demo-import', ['file' => $file, '--remove' => true])->expectsOutputToContain('was not imported from OpenStreetMap')->assertFailed();
        $this->assertSame('future-park', $real->refresh()->slug);
    }

    public function test_a_mall_without_a_city_needs_one(): void
    {
        $file = $this->snapshotFile();
        $snapshot = json_decode(File::get($file), true);
        $snapshot['mall']['city'] = null;
        $snapshot['mall']['address'] = null;
        File::put($file, (string) json_encode($snapshot));

        $this->artisan('mall:demo-import', ['file' => $file])->expectsOutputToContain('Add it, for example --city=Dhaka.')->assertFailed();
        $this->artisan('mall:demo-import', ['file' => $file, '--city' => 'Khulna'])->assertSuccessful();
        $this->assertSame(['Future Park, Khulna', 'Khulna'], [Mall::query()->sole()->address, Mall::query()->sole()->city]);
    }

    public function test_shops_can_be_added_to_an_existing_mall_on_its_own_floors(): void
    {
        $mall = Mall::factory()->create(['slug' => 'niagara-city-mall', 'name' => 'Niagara City Mall', 'status' => MallStatus::Active]);
        $basement = Floor::factory()->for($mall)->create(['code' => 'B1', 'name' => 'Basement Parking', 'sort_order' => -1, 'elevation_m' => -4]);
        $ground = Floor::factory()->for($mall)->create(['code' => 'G', 'name' => 'Ground Floor', 'sort_order' => 0, 'elevation_m' => 0]);
        $first = Floor::factory()->for($mall)->create(['code' => 'F1', 'name' => 'First Floor', 'sort_order' => 1, 'elevation_m' => 4.5]);
        $own = Shop::factory()->for($mall)->create(['slug' => 'aarong', 'name' => 'Aarong Old']);
        ShopUnit::factory()->for($own)->for($ground)->create(['unit_code' => 'G-01']);
        $file = $this->snapshotFile();

        $this->artisan('mall:demo-import', ['file' => $file, '--into' => 'niagara-city-mall'])
            ->expectsOutputToContain('Added 5 shops to Niagara City Mall (1 with opening hours), on its own floors.')
            ->assertSuccessful();

        $this->assertSame(['Niagara City Mall', 1, 3], [$mall->refresh()->name, Mall::query()->count(), $mall->floors()->count()], 'the mall, its name and its floors stay');
        $where = fn (string $slug): array => [Shop::query()->where('slug', $slug)->sole()->units()->sole()->floor->code, Shop::query()->where('slug', $slug)->sole()->units()->sole()->unit_code];
        $this->assertSame(['F1', '1-23'], $where('aarong-2'), 'its own shop keeps the slug aarong');
        $this->assertSame(['G', 'G-02'], $where('cafe-mango'), 'G-01 is taken by the mall\'s own shop');
        $this->assertSame(['G', 'G-03'], $where('toy-corner'), 'a basement shop goes on the ground floor, not the parking');
        $this->assertSame(['F1', 'F1-01'], $where('aarong-3'));
        $this->assertSame('Toy Corner is a toy shop on the Ground Floor. Source: © OpenStreetMap contributors.', Shop::query()->where('slug', 'toy-corner')->sole()->description);
        $this->assertNotSame($basement->getKey(), Shop::query()->where('slug', 'toy-corner')->sole()->units()->sole()->floor_id);

        $this->artisan('mall:demo-import', ['file' => $file, '--into' => 'niagara-city-mall'])->expectsOutputToContain('already has shops from this import. Add --fresh')->assertFailed();
        $this->artisan('mall:demo-import', ['file' => $file, '--into' => 'niagara-city-mall', '--fresh' => true])->assertSuccessful();
        $this->assertSame(5, app(DemoMallImporter::class)->importedShops($mall)->count());
        $this->artisan('mall:demo-import', ['file' => $file, '--into' => 'niagara-city-mall', '--remove' => true])->expectsOutputToContain('Took 5 imported shops of Niagara City Mall off the site')->assertSuccessful();
        $this->assertSame(0, app(DemoMallImporter::class)->importedShops($mall)->count());
        $this->assertSame('Aarong Old', $own->refresh()->name, 'the mall\'s own shops are never touched');
        $this->artisan('mall:demo-import', ['file' => $file, '--into' => 'no-such-mall'])->expectsOutputToContain('There is no mall no-such-mall')->assertFailed();
    }

    public function test_bad_files_and_production_are_refused(): void
    {
        $this->artisan('mall:demo-import', ['file' => 'database/demo/osm/missing.json'])->expectsOutputToContain('There is no file')->assertFailed();
        $bad = $this->folder.DIRECTORY_SEPARATOR.'bad.json';
        File::put($bad, '{"mall": {"name": "X"}, "places": []}');
        $this->artisan('mall:demo-import', ['file' => $bad])->expectsOutputToContain('This is not a mall snapshot')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('mall:demo-import', ['file' => $bad])->expectsOutputToContain('not imported in production')->assertFailed();
    }
}

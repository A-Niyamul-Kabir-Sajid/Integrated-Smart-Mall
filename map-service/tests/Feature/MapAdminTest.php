<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEdge;
use App\Models\MapEntranceShop;
use App\Models\MapShop;
use App\Models\User;
use App\Services\ShopDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-193: the Maps page imports a .glb file as a draft map, renames maps
 * (names are unique), searches them, leads to each map's QR codes and
 * closures, and the closures page lists every walkway of its map.
 */
class MapAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
    }

    public function test_a_glb_file_becomes_a_draft_map_with_one_floor_and_no_walkways(): void
    {
        $bytes = $this->glb();

        $this->actingAs($this->admin)->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('Atrium scan.glb', $bytes), 'name' => '  Atrium scan '])
            ->assertRedirect(route('admin.maps.index'))
            ->assertSessionHas('status', 'Imported “Atrium scan” as a draft with one floor, G. Automatic floor detection was inconclusive: it has no meshes. Open it in the 3D editor to draw its walkways.');

        $map = MallMap::query()->sole();
        $this->assertSame('Atrium scan', $map->name);
        $this->assertSame('draft', $map->status);
        $this->assertNull($map->mall_ref);
        $this->assertSame(['G'], $map->floor_codes);
        $this->assertSame(0, $map->nodes()->count());
        $this->assertSame(0, $map->edges()->count());
        Storage::disk('local')->assertExists($map->storage_dir.'/floors/G_model.glb');
        $this->assertSame($bytes, Storage::disk('local')->get($map->storage_dir.'/floors/G_model.glb'));

        $package = $this->actingAs($this->admin)->getJson(route('admin.maps.package', $map))->assertOk();
        $package->assertJsonPath('floors.0.floor_code', 'G')->assertJsonPath('floors.0.elevation_m', 0)->assertJsonPath('scans.G.source_file', 'Atrium scan.glb');
        $this->assertNotNull($package->json('floors.0.model.url'));
        $this->assertNull($package->json('floors.0.plan'));
    }

    public function test_only_a_binary_gltf_file_with_a_new_name_is_imported(): void
    {
        MallMap::factory()->create(['name' => 'Atrium']);
        $this->actingAs($this->admin);

        $this->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('plan.png', $this->glb()), 'name' => 'From a png'])
            ->assertSessionHasErrors(['model' => 'Choose a .glb file.']);
        $this->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('renamed.glb', 'PK not a model at all'), 'name' => 'Renamed text'])
            ->assertSessionHasErrors(['model' => 'This is not a binary glTF 2 file (.glb).']);
        $this->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('Atrium.glb', $this->glb()), 'name' => 'Atrium'])
            ->assertSessionHasErrors(['name' => 'Another map already has this name.']);
        $this->post(route('admin.maps.import'), ['name' => 'No file'])->assertSessionHasErrors(['model' => 'Choose a .glb file.']);
        $this->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('Big.glb', $this->glb())->size(65537), 'name' => 'Too big'])
            ->assertSessionHasErrors(['model' => 'The file is larger than 64 MB.']);

        $existing = MallMap::query()->sole();
        $this->assertSame('Atrium', $existing->name);
        $this->assertSame([$existing->storage_dir], Storage::disk('local')->directories('maps'));
    }

    public function test_guests_cannot_import_or_rename(): void
    {
        $map = MallMap::factory()->create(['name' => 'Atrium']);

        $this->post(route('admin.maps.import'), ['model' => UploadedFile::fake()->createWithContent('Hall.glb', $this->glb()), 'name' => 'Hall'])->assertRedirect(route('login'));
        $this->patch(route('admin.maps.rename', $map), ['name' => 'Taken over'])->assertRedirect(route('login'));
        $this->assertSame(['Atrium'], MallMap::query()->pluck('name')->all());
    }

    public function test_an_administrator_renames_a_map_to_a_name_no_other_map_has(): void
    {
        $map = MallMap::factory()->create(['name' => 'Atrium']);
        MallMap::factory()->create(['name' => 'Food court']);
        $this->actingAs($this->admin);

        $this->patch(route('admin.maps.rename', $map), ['name' => 'Food court'])->assertSessionHasErrors(['name' => 'Another map already has this name.']);
        $this->patch(route('admin.maps.rename', $map), ['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame('Atrium', $map->fresh()->name);

        // Keeping its own name is allowed.
        $this->patch(route('admin.maps.rename', $map), ['name' => 'Atrium'])->assertSessionHasNoErrors();
        $this->patch(route('admin.maps.rename', $map), ['name' => 'Atrium hall'])->assertSessionHas('status', '“Atrium” is now called “Atrium hall”.');
        $this->assertSame('Atrium hall', $map->fresh()->name);
    }

    public function test_each_map_row_offers_its_editor_qr_codes_and_closures_but_not_points_and_paths(): void
    {
        $map = $this->pilotMap();

        $html = $this->actingAs($this->admin)->get(route('admin.maps.index'))->assertOk()
            ->assertSee(route('admin.maps.show', $map))
            ->assertSee(route('admin.maps.qr-codes', $map))
            ->assertSee(route('admin.maps.closures', $map))
            ->assertSee(route('admin.maps.update', $map))
            ->assertDontSee(route('admin.maps.end-points', $map))
            ->assertDontSee('Points and paths')
            ->assertDontSee('Publish to the API now')
            ->assertDontSee('Set mall')
            ->assertDontSee('Set time zone')
            ->assertDontSee('Set shop editor')
            ->assertDontSee('class="edit-name"', false)
            ->assertSee('accept=".glb,model/gltf-binary"', false)
            ->getContent();

        $xpath = $this->xpath($html);
        // Collapsed row has exactly two visible actions: Open 3D editor and Edit.
        $summaryActions = $xpath->query("//tr[@data-map-row='{$map->id}']/td[contains(@class, 'actions')]/*[self::a or self::button]");
        $this->assertSame(2, $summaryActions->length);
        $this->assertSame('Open 3D editor', trim($summaryActions->item(0)->textContent));
        $this->assertSame('Edit', trim($summaryActions->item(1)->textContent));
        $this->assertSame('false', $summaryActions->item(1)->getAttribute('aria-expanded'));
        $this->assertSame("map-editor-{$map->id}", $summaryActions->item(1)->getAttribute('aria-controls'));

        // Expanded editor row starts hidden and holds the settings form plus separate secondary actions.
        $detail = $xpath->query("//tr[@id='map-editor-{$map->id}']")->item(0);
        $this->assertNotNull($detail);
        $this->assertTrue($detail->hasAttribute('hidden'));
        $this->assertSame(1, $xpath->query(".//form[@data-map-settings-form='{$map->id}']", $detail)->length);
        $this->assertSame(0, $xpath->query(".//form[@data-map-settings-form='{$map->id}']//form", $detail)->length);
        $this->assertSame(1, $xpath->query(".//div[contains(@class, 'map-secondary-actions')]//a[text()='QR codes']", $detail)->length);
        $this->assertSame(1, $xpath->query(".//div[contains(@class, 'map-secondary-actions')]//a[text()='Closures']", $detail)->length);

        // The Points and paths page itself stays, for the 3D editor and exact coordinates.
        $this->get(route('admin.maps.end-points', $map))->assertOk();
    }

    public function test_guests_cannot_save_row_settings(): void
    {
        $map = MallMap::factory()->create(['name' => 'Atrium', 'mall_ref' => 'demo-mall', 'timezone' => null, 'shop_editor_mall_id' => null]);

        $this->patch(route('admin.maps.update', $map), [
            'name' => 'Hijacked',
            'mall_ref' => 'other-mall',
            'timezone' => 'Europe/London',
            'shop_editor_mall_id' => 'mall-99',
        ])->assertRedirect(route('login'));

        $map->refresh();
        $this->assertSame('Atrium', $map->name);
        $this->assertSame('demo-mall', $map->mall_ref);
        $this->assertNull($map->timezone);
        $this->assertNull($map->shop_editor_mall_id);
    }

    public function test_editing_the_second_map_in_one_save_updates_all_four_fields_and_leaves_the_first_untouched(): void
    {
        $first = MallMap::factory()->create([
            'status' => 'published',
            'name' => 'First Mall Map',
            'mall_ref' => 'first-mall',
            'timezone' => 'Asia/Tokyo',
            'shop_editor_mall_id' => 'mall-first-01',
        ]);
        $second = MallMap::factory()->draft()->create([
            'name' => 'Second Mall Map',
            'mall_ref' => null,
            'timezone' => null,
            'shop_editor_mall_id' => null,
        ]);
        $this->actingAs($this->admin);

        // Both rows render their own editor panels populated with their own saved values.
        $xpath = $this->xpath($this->get(route('admin.maps.index'))->assertOk()->getContent());
        $this->assertSame('First Mall Map', $xpath->query("//input[@id='map-name-{$first->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('first-mall', $xpath->query("//select[@id='map-mall-{$first->id}']/option[@selected]")->item(0)?->getAttribute('value'));
        $this->assertSame('Asia/Tokyo', $xpath->query("//input[@id='map-timezone-{$first->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('mall-first-01', $xpath->query("//input[@id='map-shop-editor-{$first->id}']")->item(0)?->getAttribute('value'));

        $this->assertSame('Second Mall Map', $xpath->query("//input[@id='map-name-{$second->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('', $xpath->query("//select[@id='map-mall-{$second->id}']/option[@selected]")->item(0)?->getAttribute('value'));
        $this->assertSame('', $xpath->query("//input[@id='map-timezone-{$second->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('', $xpath->query("//input[@id='map-shop-editor-{$second->id}']")->item(0)?->getAttribute('value'));

        // Save all four settings on the second map in one request.
        $this->patch(route('admin.maps.update', $second), [
            '_editing_map' => $second->id,
            'original_shop_editor_mall_id' => '',
            'name' => 'Second Mall Updated',
            'mall_ref' => 'second-mall',
            'timezone' => 'Europe/London',
            'shop_editor_mall_id' => 'mall-second-02',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasNoErrors()->assertSessionHas('status');

        $second->refresh();
        $this->assertSame('Second Mall Updated', $second->name);
        $this->assertSame('second-mall', $second->mall_ref);
        $this->assertSame('Europe/London', $second->timezone);
        $this->assertSame('mall-second-02', $second->shop_editor_mall_id);

        // First map is completely untouched.
        $first->refresh();
        $this->assertSame('First Mall Map', $first->name);
        $this->assertSame('first-mall', $first->mall_ref);
        $this->assertSame('Asia/Tokyo', $first->timezone);
        $this->assertSame('mall-first-01', $first->shop_editor_mall_id);
    }

    public function test_an_invalid_field_aborts_the_entire_atomic_save_leaving_all_stored_values_unchanged(): void
    {
        $other = MallMap::factory()->create(['name' => 'Taken Name', 'mall_ref' => 'other-mall']);
        $map = MallMap::factory()->draft()->create([
            'name' => 'Original Map',
            'mall_ref' => 'orig-mall',
            'timezone' => 'Asia/Dhaka',
            'shop_editor_mall_id' => 'mall-orig',
        ]);
        $this->actingAs($this->admin);

        // Duplicate name alongside valid mall, timezone and shop editor changes persists nothing.
        $this->patch(route('admin.maps.update', $map), [
            '_editing_map' => $map->id,
            'original_shop_editor_mall_id' => 'mall-orig',
            'name' => $other->name,
            'mall_ref' => 'new-mall',
            'timezone' => 'Europe/London',
            'shop_editor_mall_id' => 'mall-new',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasErrors(['name' => 'Another map already has this name.']);

        $map->refresh();
        $this->assertSame('Original Map', $map->name);
        $this->assertSame('orig-mall', $map->mall_ref);
        $this->assertSame('Asia/Dhaka', $map->timezone);
        $this->assertSame('mall-orig', $map->shop_editor_mall_id);

        // Invalid time zone alongside valid name, mall and shop editor changes persists nothing.
        $this->patch(route('admin.maps.update', $map), [
            '_editing_map' => $map->id,
            'original_shop_editor_mall_id' => 'mall-orig',
            'name' => 'Renamed Map',
            'mall_ref' => 'new-mall',
            'timezone' => 'Mars/Olympus',
            'shop_editor_mall_id' => 'mall-new',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasErrors('timezone');

        $map->refresh();
        $this->assertSame('Original Map', $map->name);
        $this->assertSame('orig-mall', $map->mall_ref);
        $this->assertSame('Asia/Dhaka', $map->timezone);
        $this->assertSame('mall-orig', $map->shop_editor_mall_id);
    }

    public function test_saving_only_a_name_preserves_untouched_defaults_and_existing_shop_editor_and_handover_keeps_shops(): void
    {
        // Draft map with no mall, inherited time zone (null), and unset shop editor (null).
        $draft = MallMap::factory()->draft()->create([
            'name' => 'Loose Draft',
            'mall_ref' => null,
            'timezone' => null,
            'shop_editor_mall_id' => null,
        ]);
        $this->actingAs($this->admin);

        $this->patch(route('admin.maps.update', $draft), [
            '_editing_map' => $draft->id,
            'original_shop_editor_mall_id' => '',
            'name' => 'Loose Draft v2',
            'mall_ref' => '',
            'timezone' => '',
            'shop_editor_mall_id' => '',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasNoErrors();

        $draft->refresh();
        $this->assertSame('Loose Draft v2', $draft->name);
        $this->assertNull($draft->mall_ref);
        $this->assertNull($draft->timezone);
        $this->assertNull($draft->shop_editor_mall_id);

        // If another mall attached a shop concurrently while the form had no editor, saving only a name change does not clear it.
        $draft->forceFill(['shop_editor_mall_id' => 'mall-claimed-concurrently'])->save();
        $this->patch(route('admin.maps.update', $draft), [
            '_editing_map' => $draft->id,
            'original_shop_editor_mall_id' => '',
            'name' => 'Loose Draft v3',
            'mall_ref' => '',
            'timezone' => '',
            'shop_editor_mall_id' => '',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasNoErrors();
        $this->assertSame('mall-claimed-concurrently', $draft->refresh()->shop_editor_mall_id);

        // On a map with attached shops and assigned entrances, renaming keeps the shop editor,
        // and a deliberate handover preserves shops and entrances.
        $pilot = $this->pilotMap('demo-mall');
        $shops = app(ShopDirectory::class);
        $attached = $shops->attach($pilot, 'mall-alpha', 'shop-01', [
            'name' => 'Tech Galaxy',
            'codes' => ['G-101'],
            'schedule' => null,
            'timezone' => 'Asia/Dhaka',
        ], 1);
        $shops->assign($pilot, 'E-G-101', $attached['shop']);
        $this->assertSame('mall-alpha', $pilot->refresh()->shop_editor_mall_id);

        $this->patch(route('admin.maps.update', $pilot), [
            '_editing_map' => $pilot->id,
            'original_shop_editor_mall_id' => 'mall-alpha',
            'name' => 'Pilot Renamed',
            'mall_ref' => 'demo-mall',
            'timezone' => '',
            'shop_editor_mall_id' => 'mall-alpha',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasNoErrors();
        $this->assertSame('mall-alpha', $pilot->refresh()->shop_editor_mall_id);
        $this->assertNull($pilot->timezone);

        // Deliberate handover to mall-beta preserves shops and entrance assignments.
        $this->patch(route('admin.maps.update', $pilot), [
            '_editing_map' => $pilot->id,
            'original_shop_editor_mall_id' => 'mall-alpha',
            'name' => 'Pilot Renamed',
            'mall_ref' => 'demo-mall',
            'timezone' => '',
            'shop_editor_mall_id' => 'mall-beta',
        ])->assertRedirect(route('admin.maps.index'))->assertSessionHasNoErrors();
        $this->assertSame('mall-beta', $pilot->refresh()->shop_editor_mall_id);
        $this->assertSame(1, MapShop::query()->count());
        $this->assertSame(1, $pilot->shops()->count());
        $this->assertSame('E-G-101', MapEntranceShop::query()->where('mall_map_id', $pilot->id)->sole()->node_code);
    }

    public function test_failed_save_under_active_search_reopens_only_that_row_retains_values_and_keeps_other_rows_clean(): void
    {
        $first = MallMap::factory()->create(['name' => 'Alpha North', 'mall_ref' => 'alpha-mall', 'timezone' => 'Asia/Dhaka', 'shop_editor_mall_id' => 'mall-1']);
        $second = MallMap::factory()->create(['name' => 'Alpha South', 'mall_ref' => 'alpha-south', 'timezone' => null, 'shop_editor_mall_id' => null]);
        $this->actingAs($this->admin);

        $response = $this->followingRedirects()->patch(route('admin.maps.update', $second), [
            '_editing_map' => $second->id,
            'q' => 'Alpha',
            'original_shop_editor_mall_id' => '',
            'name' => 'Alpha South Attempted',
            'mall_ref' => '',
            'timezone' => 'Mars/Olympus',
            'shop_editor_mall_id' => 'mall-2',
        ]);

        $response->assertOk();
        $this->assertSame(route('admin.maps.index', ['q' => 'Alpha']), url()->full());
        $xpath = $this->xpath($response->getContent());

        // Active search query is preserved.
        $this->assertSame('Alpha', $xpath->query("//input[@name='q' and @type='search']")->item(0)?->getAttribute('value'));

        // Failed row is reopened with attempted values and field error beside timezone.
        $secondDetail = $xpath->query("//tr[@id='map-editor-{$second->id}']")->item(0);
        $this->assertNotNull($secondDetail);
        $this->assertFalse($secondDetail->hasAttribute('hidden'));
        $this->assertSame('true', $xpath->query("//button[@data-map-edit-toggle='{$second->id}']")->item(0)?->getAttribute('aria-expanded'));
        $this->assertSame('Alpha South Attempted', $xpath->query("//input[@id='map-name-{$second->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('', $xpath->query("//select[@id='map-mall-{$second->id}']/option[@selected]")->item(0)?->getAttribute('value'));
        $this->assertSame('alpha-south', $xpath->query("//select[@id='map-mall-{$second->id}']")->item(0)?->getAttribute('data-saved-value'));
        $this->assertSame('Mars/Olympus', $xpath->query("//input[@id='map-timezone-{$second->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('true', $xpath->query("//input[@id='map-timezone-{$second->id}']")->item(0)?->getAttribute('aria-invalid'));
        $this->assertSame(1, $xpath->query("//p[@id='map-timezone-error-{$second->id}']")->length);
        $this->assertSame('mall-2', $xpath->query("//input[@id='map-shop-editor-{$second->id}']")->item(0)?->getAttribute('value'));

        // First row stays collapsed with its own saved values and no errors.
        $firstDetail = $xpath->query("//tr[@id='map-editor-{$first->id}']")->item(0);
        $this->assertNotNull($firstDetail);
        $this->assertTrue($firstDetail->hasAttribute('hidden'));
        $this->assertSame('false', $xpath->query("//button[@data-map-edit-toggle='{$first->id}']")->item(0)?->getAttribute('aria-expanded'));
        $this->assertSame('Alpha North', $xpath->query("//input[@id='map-name-{$first->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame('alpha-mall', $xpath->query("//select[@id='map-mall-{$first->id}']/option[@selected]")->item(0)?->getAttribute('value'));
        $this->assertSame('Asia/Dhaka', $xpath->query("//input[@id='map-timezone-{$first->id}']")->item(0)?->getAttribute('value'));
        $this->assertSame(0, $xpath->query(".//p[contains(@class, 'field-error')]", $firstDetail)->length);

        // Import form's Map name field is not polluted by the failed row edit.
        $this->assertSame('', $xpath->query("//form[@id='import-form']//input[@name='name']")->item(0)?->getAttribute('value'));

        // Valid save also preserves the active search query.
        $this->patch(route('admin.maps.update', $second), [
            '_editing_map' => $second->id,
            'q' => 'Alpha',
            'original_shop_editor_mall_id' => '',
            'name' => 'Alpha South Saved',
            'mall_ref' => 'alpha-south',
            'timezone' => '',
            'shop_editor_mall_id' => '',
        ])->assertRedirect(route('admin.maps.index', ['q' => 'Alpha']))->assertSessionHasNoErrors();
    }

    public function test_the_search_narrows_the_maps_by_name_mall_or_id(): void
    {
        $atrium = MallMap::factory()->create(['name' => 'Atrium', 'mall_ref' => 'kuet-city-mall']);
        $hall = MallMap::factory()->create(['name' => 'Food hall', 'mall_ref' => null]);
        $this->actingAs($this->admin);

        $this->get(route('admin.maps.index', ['q' => 'atri']))->assertOk()->assertSee('Atrium')->assertDontSee('Food hall');
        $this->get(route('admin.maps.index', ['q' => 'city-mall']))->assertSee('Atrium')->assertDontSee('Food hall');
        $this->get(route('admin.maps.index', ['q' => $hall->id]))->assertSee('Food hall')->assertDontSee($atrium->id);
        $this->get(route('admin.maps.index', ['q' => 'nothing like it']))->assertSee('No map matches “nothing like it”.');
    }

    public function test_the_old_qr_codes_page_leads_to_maps_and_each_map_lists_only_its_own_codes(): void
    {
        $pilot = $this->pilotMap();
        $other = MallMap::factory()->create(['name' => 'Annex', 'mall_ref' => null]);
        $this->actingAs($this->admin);

        $this->get('/admin/checkpoints')->assertRedirect('/admin/maps');
        $this->get(route('admin.maps.qr-codes', $pilot))->assertOk()->assertSee('G-C01')->assertSee('1-C01')->assertSee('Main entrance, pillar facing the doors');
        $this->get(route('admin.maps.qr-codes', $other))->assertOk()->assertDontSee('G-C01')->assertSee('No QR codes in this map yet.')->assertSee('no mall');
    }

    public function test_a_draft_map_of_a_mall_gives_its_codes_addresses_before_it_is_published(): void
    {
        config(['mapservice.qr_url' => 'https://mall.example/malls/{mall}/map/qr/{slug}']);
        $draft = $this->pilotMap('annex-mall', publish: false);

        $this->actingAs($this->admin)->get(route('admin.maps.qr-codes', $draft))->assertOk()->assertSee('https://mall.example/malls/annex-mall/map/qr/', false);
        $this->assertDatabaseHas('checkpoints', ['mall_ref' => 'annex-mall', 'checkpoint_code' => 'G-C01', 'status' => 'active']);
        $this->assertSame(2, $draft->checkpointAnchors()->count());
        $this->assertDatabaseCount('checkpoints', 2);

        // Opening the page again keeps the addresses.
        $slugs = Checkpoint::query()->orderBy('id')->pluck('public_slug')->all();
        $this->get(route('admin.maps.qr-codes', $draft))->assertOk();
        $this->assertSame($slugs, Checkpoint::query()->orderBy('id')->pluck('public_slug')->all());
    }

    public function test_the_closures_page_lists_every_walkway_of_its_map_by_start_and_end(): void
    {
        $map = $this->pilotMap();
        $pairs = MapEdge::query()->where('mall_map_id', $map->id)->get()
            ->map(fn (MapEdge $edge): string => min($edge->from_node_id, $edge->to_node_id).'-'.max($edge->from_node_id, $edge->to_node_id))->unique();

        $html = $this->actingAs($this->admin)->get(route('admin.maps.closures', $map))->assertOk()
            ->assertSee("({$pairs->count()} in all)", false)
            ->assertSee('Central Lift')
            ->getContent();
        $this->assertSame($pairs->count(), substr_count($html, '<tr data-search='));
        // One Close per walkway, plus the Close and Reopen of the form above the list.
        $this->assertSame($pairs->count() + 1, substr_count($html, 'value="closed">Close</button>'));
        $this->assertSame(1, substr_count($html, 'value="open">Reopen</button>'));
    }

    public function test_closing_a_walkway_from_the_list_closes_both_directions_and_the_row_offers_reopen(): void
    {
        $map = $this->pilotMap();
        $edge = MapEdge::query()->where('mall_map_id', $map->id)->whereNull('map_connector_id')->with(['fromNode', 'toNode'])->firstOrFail();
        [$from, $to] = [$edge->fromNode->node_code, $edge->toNode->node_code];
        $this->actingAs($this->admin);

        $this->post(route('admin.maps.closures.update', $map), ['from' => $from, 'to' => $to, 'both_ways' => '1', 'status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertSame(0, $map->edges()->whereIn('from_node_id', [$edge->from_node_id, $edge->to_node_id])->whereIn('to_node_id', [$edge->from_node_id, $edge->to_node_id])->where('status', 'open')->count());

        $html = $this->get(route('admin.maps.closures', ['mallMap' => $map, 'q' => $from]))->assertOk()->getContent();
        $this->assertStringContainsString('value="open">Reopen</button>', $html);
    }

    public function test_the_closure_search_keeps_only_walkways_touching_the_node(): void
    {
        $map = $this->pilotMap();
        $this->actingAs($this->admin);

        $html = $this->get(route('admin.maps.closures', ['mallMap' => $map, 'q' => 'Central-Lift']))->assertOk()->getContent();
        preg_match_all('/<tr data-search="([^"]*)"/', $html, $rows);
        $this->assertNotEmpty($rows[1]);
        foreach ($rows[1] as $row) {
            $this->assertStringContainsStringIgnoringCase('central-lift', $row);
        }
        $this->get(route('admin.maps.closures', ['mallMap' => $map, 'q' => 'no-such-node']))->assertSee('No walkway matches “no-such-node”.');
    }

    /**
     * The smallest binary glTF 2 file: its 12-byte header and an empty JSON chunk.
     */
    private function glb(): string
    {
        $json = str_pad('{"asset":{"version":"2.0"}}', 28, ' ');

        return 'glTF'.pack('V', 2).pack('V', 12 + 8 + strlen($json)).pack('V', strlen($json)).'JSON'.$json;
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }
}

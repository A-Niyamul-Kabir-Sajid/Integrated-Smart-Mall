<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEdge;
use App\Models\User;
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
            ->assertSessionHas('status', 'Imported “Atrium scan” as a draft. Open it in the 3D editor to draw its walkways.');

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

        $this->actingAs($this->admin)->get(route('admin.maps.index'))->assertOk()
            ->assertSee(route('admin.maps.show', $map))
            ->assertSee(route('admin.maps.qr-codes', $map))
            ->assertSee(route('admin.maps.closures', $map))
            ->assertSee(route('admin.maps.rename', $map))
            ->assertDontSee(route('admin.maps.end-points', $map))
            ->assertDontSee('Points and paths')
            ->assertDontSee('Publish to the API now')
            ->assertSee('accept=".glb,model/gltf-binary"', false);
        // The Points and paths page itself stays, for the 3D editor and exact coordinates.
        $this->get(route('admin.maps.end-points', $map))->assertOk();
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
}

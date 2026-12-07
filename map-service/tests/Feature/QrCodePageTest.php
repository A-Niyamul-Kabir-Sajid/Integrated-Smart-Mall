<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MallSetting;
use App\Models\MapNodeName;
use App\Models\User;
use App\Services\MapEditService;
use Database\Factories\MallMapFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-196: the QR codes of one map. A printed code is new until an
 * administrator checks it, moved when a map places it elsewhere since;
 * the mall gives its codes a background colour and a code may have its own;
 * a code has a page of its own to print and download it; renaming a code
 * renames its node in the 3D editor and its scans. Names and colours never
 * change a code's address. Pilot fixture: G-C01 hangs at (-0.8, 0, 1.4)
 * facing 0° on floor G, 1-C01 on floor 1.
 */
class QrCodePageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['mapservice.qr_url' => 'https://mall.example/malls/{mall}/map/qr/{slug}']);
        $this->admin = User::factory()->create();
        $this->map = $this->pilotMap();
    }

    private function checkpoint(string $code): Checkpoint
    {
        return Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', $code)->sole();
    }

    /**
     * The placement of each code of a map as the 3D editor reads it.
     *
     * @return array<string, string|null>
     */
    private function placements(MallMap $map): array
    {
        return collect($this->actingAs($this->admin)->getJson(route('admin.maps.qr-codes', $map))->assertOk()->json('codes'))
            ->pluck('placement', 'checkpoint_code')->all();
    }

    /**
     * A new published version of the pilot mall with G-C01's sign placed elsewhere.
     *
     * @param  array<string, float>  $qr
     */
    private function versionWithEntranceCode(array $qr): MallMap
    {
        $package = MallMapFactory::pilotPackage();
        $package['checkpoints'][0]['qr'] = array_replace($package['checkpoints'][0]['qr'], $qr);

        return $this->pilotMap(overrides: ['checkpoints' => $package['checkpoints']]);
    }

    public function test_a_code_is_new_until_checked_and_moved_when_a_later_map_places_it_elsewhere(): void
    {
        $this->assertSame(['1-C01' => 'new', 'G-C01' => 'new'], $this->placements($this->map), 'codes that were never checked are new');
        $this->get(route('admin.maps.qr-codes', $this->map))->assertOk()
            ->assertSee('data-placement="new"', false)
            ->assertSee('2 working codes are new or moved.');

        $this->from(route('admin.maps.qr-codes', $this->map))->post(route('admin.maps.qr-codes.check', [$this->map, 'G-C01']))
            ->assertRedirect(route('admin.maps.qr-codes', $this->map))
            ->assertSessionHas('status', 'QR code G-C01 is checked: it hangs where this map places it.');
        $checkpoint = $this->checkpoint('G-C01');
        $this->assertNotNull($checkpoint->checked_at);
        $this->assertEquals(['floor' => 'G', 'x' => -0.8, 'y' => 0.0, 'z' => 1.4, 'yaw' => 0.0], $checkpoint->checked_pose);
        $this->assertSame(['1-C01' => 'new', 'G-C01' => 'checked'], $this->placements($this->map));

        // Within 5 cm and 2° the sign still hangs where it was checked.
        $nudged = $this->versionWithEntranceCode(['x_m' => -0.83, 'yaw_deg' => 1.5]);
        $this->assertSame('checked', $this->placements($nudged)['G-C01']);

        // Half a metre along the wall and turned: the sign must be checked again.
        $moved = $this->versionWithEntranceCode(['x_m' => -0.3, 'yaw_deg' => 15.0]);
        $this->assertSame('moved', $this->placements($moved)['G-C01']);
        $this->get(route('admin.maps.qr-codes.show', [$moved, 'G-C01']))->assertOk()
            ->assertSee('data-placement="moved"', false)
            ->assertSee('the map now places it 0.50 m away, turned 15°', false);
        // The map it was checked in still places it there.
        $this->assertSame('checked', $this->placements($this->map)['G-C01']);

        // Checked on another floor: moved, whatever the distance.
        $checkpoint->refresh()->forceFill(['checked_pose' => ['floor' => '1'] + $checkpoint->checked_pose])->save();
        $this->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))->assertOk()
            ->assertSee('on floor 1; the map now places it on floor G', false);
    }

    public function test_mark_all_checked_marks_the_working_codes_that_are_new_or_moved(): void
    {
        $retired = $this->checkpoint('1-C01');
        $retired->forceFill(['status' => 'retired'])->save();
        $this->actingAs($this->admin)->from(route('admin.maps.qr-codes', $this->map));

        $this->post(route('admin.maps.qr-codes.check-all', $this->map))->assertRedirect(route('admin.maps.qr-codes', $this->map))
            ->assertSessionHas('status', '1 QR code marked checked: G-C01.');
        $this->assertNotNull($this->checkpoint('G-C01')->checked_at);
        $this->assertNull($retired->refresh()->checked_at, 'a retired code is not hanging, so it is not checked');

        $this->post(route('admin.maps.qr-codes.check-all', $this->map))
            ->assertSessionHas('status', 'Every working QR code of this map was checked already.');
        $this->get(route('admin.maps.qr-codes', $this->map))->assertSee('Every working code of this map is checked.');

        $this->post(route('admin.maps.qr-codes.check', [$this->map, '1-C01']))
            ->assertSessionHasErrors(['code' => 'QR code 1-C01 is retired: reactivate it before you check it.']);
        $this->assertNull($retired->refresh()->checked_at);

        // Both codes of a version that moved them are marked at once.
        $retired->forceFill(['status' => 'active'])->save();
        $moved = $this->versionWithEntranceCode(['y_m' => 0.4]);
        $this->from(route('admin.maps.qr-codes', $moved))->post(route('admin.maps.qr-codes.check-all', $moved))
            ->assertSessionHas('status', '2 QR codes marked checked: 1-C01, G-C01.');
        $this->assertSame(['1-C01' => 'checked', 'G-C01' => 'checked'], $this->placements($moved));
    }

    public function test_a_new_address_makes_a_code_new_again_and_retiring_keeps_its_check(): void
    {
        $checkpoint = $this->checkpoint('G-C01');
        $this->actingAs($this->admin)->post(route('admin.maps.qr-codes.check', [$this->map, 'G-C01']));

        $this->post(route('admin.checkpoints.retire', $checkpoint));
        $this->post(route('admin.checkpoints.reactivate', $checkpoint));
        $this->assertSame('checked', $this->placements($this->map)['G-C01'], 'the sign did not move');

        $this->post(route('admin.checkpoints.replace', $checkpoint))
            ->assertSessionHas('status', 'QR code G-C01 has a new address. Print it again (the old code no longer works) and mark it checked once it hangs.');
        $this->assertNull($checkpoint->refresh()->checked_pose);
        $this->assertSame('new', $this->placements($this->map)['G-C01']);
    }

    public function test_the_mall_colour_and_a_codes_own_colour_change_the_print_but_not_the_address(): void
    {
        [, $key] = $this->apiKey();
        $slug = $this->checkpoint('G-C01')->public_slug;
        $scan = $this->withToken($key)->getJson("/api/v1/checkpoints/{$slug}")->assertOk()->json('data');
        $draft = $this->pilotMap(publish: false);
        $this->actingAs($this->admin)->from(route('admin.maps.qr-codes', $this->map));

        $this->patch(route('admin.maps.qr-background', $this->map), ['qr_background' => '#FFF4D6'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'QR codes of mall demo-mall print on #fff4d6 (codes with their own colour keep it). Addresses are the same: codes already printed keep working.');
        $this->assertSame('#fff4d6', MallSetting::query()->where('mall_ref', 'demo-mall')->value('qr_background'));

        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => '#e0f7ff'])
            ->assertSessionHas('status', 'QR code G-C01 prints on #e0f7ff. Its address is the same: codes already printed keep working.');
        $codes = collect($this->getJson(route('admin.maps.qr-codes', $this->map))->json('codes'))->pluck('background', 'checkpoint_code');
        $this->assertSame(['1-C01' => '#fff4d6', 'G-C01' => '#e0f7ff'], $codes->all());
        // Every map of the mall shares the mall's colour, and the code's own.
        $this->get(route('admin.maps.qr-codes', $draft))->assertOk()
            ->assertSee('data-background="#e0f7ff"', false)
            ->assertSee('data-background="#fff4d6"', false);
        $this->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))->assertSee('#e0f7ff (its own colour)');

        $this->assertSame($slug, $this->checkpoint('G-C01')->public_slug);
        $this->withToken($key)->getJson("/api/v1/checkpoints/{$slug}")->assertOk()->assertExactJson(['data' => $scan]);

        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => ''])
            ->assertSessionHas('status', "QR code G-C01 prints on the mall's colour again.");
        $this->patch(route('admin.maps.qr-background', $this->map), ['qr_background' => null])
            ->assertSessionHas('status', 'QR codes of mall demo-mall print on white again (codes with their own colour keep it).');
        $this->assertSame(['1-C01' => '#ffffff', 'G-C01' => '#ffffff'], collect($this->getJson(route('admin.maps.qr-codes', $this->map))->json('codes'))->pluck('background', 'checkpoint_code')->all());
    }

    public function test_dark_or_malformed_colours_and_colours_without_an_address_are_refused(): void
    {
        $this->actingAs($this->admin)->from(route('admin.maps.qr-codes', $this->map));

        $this->patch(route('admin.maps.qr-background', $this->map), ['qr_background' => '#ff0000'])
            ->assertSessionHasErrors(['qr_background' => 'Choose a lighter colour: #ff0000 has a contrast of 5.2:1 with the black squares, and phones need at least 10:1 to read a code reliably.']);
        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => '#808080'])->assertSessionHasErrors('qr_background');
        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => 'yellow'])
            ->assertSessionHasErrors(['qr_background' => 'Give the colour as #rrggbb, for example #fff4d6.']);
        $this->assertSame(0, MallSetting::query()->count());
        $this->assertNull($this->checkpoint('G-C01')->qr_background);

        // Light colours pass, orange just so.
        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => '#ffa500'])->assertSessionHasNoErrors();

        $annex = $this->pilotMap(null, publish: false);
        $this->from(route('admin.maps.qr-codes', $annex))->patch(route('admin.maps.qr-background', $annex), ['qr_background' => '#fff4d6'])
            ->assertSessionHasErrors(['qr_background' => 'This map has no mall yet: give it one with Set mall on the Maps page.']);
        $this->patch(route('admin.maps.qr-codes.background', [$annex, 'G-C01']), ['qr_background' => '#fff4d6'])
            ->assertSessionHasErrors(['qr_background' => 'This code has no address yet: give the map a mall with Set mall on the Maps page.']);
        $this->post(route('admin.maps.qr-codes.check', [$annex, 'G-C01']))->assertSessionHasErrors('code');
        $this->assertSame(0, MallSetting::query()->count());
    }

    public function test_renaming_a_code_renames_its_node_in_the_editor_and_its_scans_but_keeps_its_address(): void
    {
        [, $key] = $this->apiKey();
        $slug = $this->checkpoint('G-C01')->public_slug;
        $this->actingAs($this->admin)->from(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']));

        $this->patch(route('admin.maps.qr-codes.rename', [$this->map, 'G-C01']), ['name' => 'Main doors, left pillar'])
            ->assertRedirect(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))
            ->assertSessionHas('status', 'QR code G-C01 is now called “Main doors, left pillar”.');

        $this->assertSame('Main doors, left pillar', MapNodeName::query()->where('mall_map_id', $this->map->id)->where('node_code', 'G-C01')->value('name'));
        $this->getJson(route('admin.maps.graph', $this->map))->assertOk()->assertJsonFragment(['code' => 'G-C01', 'name' => 'Main doors, left pillar']);
        $this->assertSame('Main doors, left pillar', $this->checkpoint('G-C01')->label);
        $this->assertSame($slug, $this->checkpoint('G-C01')->public_slug);
        $this->withToken($key)->getJson("/api/v1/checkpoints/{$slug}")->assertOk()
            ->assertJsonPath('data.label', 'Main doors, left pillar')
            ->assertJsonPath('data.node.node_code', 'G-C01');
        $this->withToken($key)->getJson("/api/v1/maps/{$this->map->id}/places")->assertOk()
            ->assertJsonFragment(['checkpoint_code' => 'G-C01', 'label' => 'Main doors, left pillar', 'place' => "checkpoint:{$slug}"]);

        // A new version keeps the name.
        $this->pilotMap();
        $this->assertSame('Main doors, left pillar', $this->checkpoint('G-C01')->label);

        // An empty name gives back the package's.
        $this->patch(route('admin.maps.qr-codes.rename', [MallMap::publishedFor('demo-mall'), 'G-C01']), ['name' => ''])
            ->assertSessionHas('status', 'QR code G-C01 is now called “Main entrance, pillar facing the doors”.');
        $this->assertSame('Main entrance, pillar facing the doors', $this->checkpoint('G-C01')->label);

        $this->patch(route('admin.maps.qr-codes.rename', [$this->map, 'G-C01']), ['name' => str_repeat('x', 121)])->assertSessionHasErrors('name');
    }

    public function test_a_draft_names_its_codes_for_scans_when_it_is_published(): void
    {
        $draft = $this->pilotMap(publish: false);
        $this->actingAs($this->admin)->from(route('admin.maps.qr-codes', $draft));

        $this->patch(route('admin.maps.qr-codes.rename', [$draft, 'G-C01']), ['name' => 'Entrance, new pillar'])
            ->assertSessionHas('status', 'QR code G-C01 is now called “Entrance, new pillar”. Scans show the name once this map is published.');
        $this->assertSame('Main entrance, pillar facing the doors', $this->checkpoint('G-C01')->label, 'visitors keep the published name');

        $this->patch(route('admin.maps.status', $draft), ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertSame('Entrance, new pillar', $this->checkpoint('G-C01')->label);
    }

    public function test_renaming_a_qr_node_in_the_3d_editor_renames_the_code_and_a_code_placed_in_the_editor_renames_its_point(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(route('admin.maps.node-names', $this->map), ['node_code' => '1-C01', 'name' => 'Lift lobby, west wall'])->assertOk();
        $this->assertSame('Lift lobby, west wall', $this->checkpoint('1-C01')->label);
        $this->get(route('admin.maps.qr-codes', $this->map))->assertSee('Lift lobby, west wall');

        $point = app(MapEditService::class)->createPoint($this->map, ['kind' => 'checkpoint', 'name' => 'Corridor wall', 'checkpoint_code' => 'G-C10', 'floor_code' => 'G', 'x' => 12.0, 'y' => -0.5, 'qr_height' => 1.4, 'qr_yaw' => 90]);
        $this->from(route('admin.maps.qr-codes.show', [$this->map, 'G-C10']))
            ->patch(route('admin.maps.qr-codes.rename', [$this->map, 'G-C10']), ['name' => 'Corridor wall, north'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Corridor wall, north', $point->refresh()->name);
        $this->assertSame('Corridor wall, north', $this->checkpoint('G-C10')->label);
        $this->patch(route('admin.maps.qr-codes.rename', [$this->map, 'G-C10']), ['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame('Corridor wall, north', $point->refresh()->name, 'a point always keeps a name');
    }

    public function test_a_code_has_a_page_to_print_and_download_it(): void
    {
        $slug = $this->checkpoint('G-C01')->public_slug;

        $this->actingAs($this->admin)->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))->assertOk()
            ->assertSee('QR code G-C01: Main entrance, pillar facing the doors')
            ->assertSee('data-qr-item', false)
            ->assertSee('data-url="https://mall.example/malls/demo-mall/map/qr/'.$slug.'"', false)
            ->assertSee('data-background="#ffffff"', false)
            ->assertSee('data-width-cm="18"', false)
            ->assertSee('data-mall="demo-mall"', false)
            ->assertSee('data-qr-action="print"', false)
            ->assertSee('data-qr-action="svg"', false)
            ->assertSee('data-qr-action="png"', false)
            ->assertSee('class="sign" data-code="G-C01"', false)
            ->assertSee('theme/qr.js', false);
        // Each row of the QR codes page prints and downloads its code too.
        $this->get(route('admin.maps.qr-codes', $this->map))->assertOk()
            ->assertSee(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']), false)
            ->assertSee('data-code="1-C01"', false);

        $this->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C99']))->assertNotFound();

        $this->checkpoint('G-C01')->forceFill(['status' => 'retired'])->save();
        $this->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))->assertOk()
            ->assertSee('Reactivate')
            ->assertDontSee('data-qr-action="png"', false)
            ->assertDontSee('class="sign"', false);

        $annex = $this->pilotMap(null, publish: false);
        $this->get(route('admin.maps.qr-codes.show', [$annex, 'G-C01']))->assertOk()->assertSee('no address')->assertDontSee('data-qr-item', false);
    }

    public function test_the_editor_reads_each_codes_placement_colour_and_page(): void
    {
        $this->actingAs($this->admin)->post(route('admin.maps.qr-codes.check', [$this->map, 'G-C01']));

        $codes = collect($this->getJson(route('admin.maps.qr-codes', $this->map))->assertOk()->json('codes'))->keyBy('checkpoint_code');
        $this->assertSame('checked', $codes['G-C01']['placement']);
        $this->assertNotNull($codes['G-C01']['checked_at']);
        $this->assertSame('new', $codes['1-C01']['placement']);
        $this->assertNull($codes['1-C01']['checked_at']);
        $this->assertSame('#ffffff', $codes['G-C01']['background']);
        $this->assertSame(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']), $codes['G-C01']['page_url']);

        $annex = $this->pilotMap(null, publish: false);
        $this->assertSame([null, null], collect($this->getJson(route('admin.maps.qr-codes', $annex))->json('codes'))->pluck('placement')->all(), 'codes without an address have no placement');
    }

    public function test_guests_cannot_check_name_colour_or_open_codes(): void
    {
        $this->get(route('admin.maps.qr-codes.show', [$this->map, 'G-C01']))->assertRedirect(route('login'));
        $this->post(route('admin.maps.qr-codes.check', [$this->map, 'G-C01']))->assertRedirect(route('login'));
        $this->post(route('admin.maps.qr-codes.check-all', $this->map))->assertRedirect(route('login'));
        $this->patch(route('admin.maps.qr-codes.rename', [$this->map, 'G-C01']), ['name' => 'Taken'])->assertRedirect(route('login'));
        $this->patch(route('admin.maps.qr-codes.background', [$this->map, 'G-C01']), ['qr_background' => '#fff4d6'])->assertRedirect(route('login'));
        $this->patch(route('admin.maps.qr-background', $this->map), ['qr_background' => '#fff4d6'])->assertRedirect(route('login'));
        $this->delete(route('admin.maps.qr-codes.destroy', [$this->map, 'G-C01']))->assertRedirect(route('login'));

        $checkpoint = $this->checkpoint('G-C01');
        $this->assertNull($checkpoint->checked_at);
        $this->assertNull($checkpoint->qr_background);
        $this->assertSame('Main entrance, pillar facing the doors', $checkpoint->label);
        $this->assertSame(0, MallSetting::query()->count());
        $this->assertSame(0, MapNodeName::query()->count());
    }

    public function test_qr_code_rows_group_secondary_actions_in_menu_and_deleting_removes_package_and_editor_codes(): void
    {
        [, $apiKey] = $this->apiKey();
        $slug1 = $this->checkpoint('1-C01')->public_slug;

        // Compact row actions: Open + Actions menu containing print/download/retire/new address/delete
        $page = $this->actingAs($this->admin)->get(route('admin.maps.qr-codes', $this->map))->assertOk();
        $page->assertSee('data-qr-menu', false)
            ->assertSee('aria-label="More actions for 1-C01"', false)
            ->assertSee(route('admin.maps.qr-codes.destroy', [$this->map, '1-C01']), false);

        // Delete a package-imported QR code (1-C01)
        $this->delete(route('admin.maps.qr-codes.destroy', [$this->map, '1-C01']))
            ->assertRedirect(route('admin.maps.qr-codes', $this->map))
            ->assertSessionHas('status', "Deleted QR code 1-C01 from “{$this->map->name}”.");

        // Reloading the QR codes page does not bring it back, and its old scan URL is unknown
        $this->get(route('admin.maps.qr-codes', $this->map))
            ->assertOk()
            ->assertDontSee('id="qr-1-C01"', false)
            ->assertSee('id="qr-G-C01"', false);
        $this->assertNull(Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', '1-C01')->first());
        $this->withToken($apiKey)->getJson("/api/v1/checkpoints/{$slug1}")->assertNotFound()->assertJsonPath('reason', 'unknown');

        // Delete an editor-added QR point (G-C10)
        $point = app(MapEditService::class)->createPoint($this->map, [
            'kind' => 'checkpoint',
            'name' => 'Temporary kiosk wall',
            'checkpoint_code' => 'G-C10',
            'floor_code' => 'G',
            'x' => 12.0,
            'y' => -0.5,
            'qr_height' => 1.4,
            'qr_yaw' => 90,
        ]);
        $this->assertNotNull($this->checkpoint('G-C10'));

        $this->delete(route('admin.maps.qr-codes.destroy', [$this->map, 'G-C10']))
            ->assertRedirect(route('admin.maps.qr-codes', $this->map))
            ->assertSessionHas('status', "Deleted QR code G-C10 from “{$this->map->name}”.");

        $this->assertDatabaseMissing('map_end_points', ['id' => $point->id]);
        $this->assertNull(Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', 'G-C10')->first());

        // When another map of the same mall also uses G-C01, deleting G-C01 from a draft keeps the mall's Checkpoint intact
        $draft = $this->pilotMap(publish: false);
        $gSlug = $this->checkpoint('G-C01')->public_slug;
        $this->delete(route('admin.maps.qr-codes.destroy', [$draft, 'G-C01']))
            ->assertRedirect(route('admin.maps.qr-codes', $draft));
        $this->assertNotNull(Checkpoint::query()->where('mall_ref', 'demo-mall')->where('checkpoint_code', 'G-C01')->first());
        $this->withToken($apiKey)->getJson("/api/v1/checkpoints/{$gSlug}")->assertOk();
    }
}

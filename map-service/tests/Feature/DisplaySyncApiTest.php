<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\MapDisplay;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ISM-198, D-033: the Smart Mall app registers its ads and signs with the
 * displays:sync ability; the map service lists them on the maps the mall
 * edits, an administrator places them in the 3D editor, and visitors see
 * only a placed one, with the content the app gave it. App updates never
 * move a placement; editor saves never change the content.
 */
class DisplaySyncApiTest extends TestCase
{
    use RefreshDatabase;

    private const MALL = '9b0d6f4e-0000-4000-8000-00000000000a';

    private const OTHER_MALL = '9b0d6f4e-0000-4000-8000-00000000000b';

    private const WINTER_SALE = '3f0b7c1e-2a4d-4f7a-9d61-0c5e8a1b2c3d';

    private MallMap $map;

    private string $key;

    private string $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // 12:00 in Dhaka, inside 10:00-21:00.
        $this->travelTo(Carbon::parse('2026-12-07 12:00', 'Asia/Dhaka'));
        $this->map = $this->pilotMap();
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL])->save();
        $this->key = $this->syncKey([$this->map->id]);
        $this->reader = $this->apiKey()[1];
    }

    /**
     * @param  list<string>  $mapIds
     * @param  list<string>  $abilities
     */
    private function syncKey(array $mapIds, string $mallId = self::MALL, array $abilities = ['displays:sync']): string
    {
        return app(ApiKeyIssuer::class)->issue('Smart Mall app', $abilities, null, [], $mapIds, $mallId)[1];
    }

    /**
     * A display as the Smart Mall app sends it.
     *
     * @return array<string, mixed>
     */
    private function display(int $version = 1, array $overrides = []): array
    {
        return array_replace([
            'kind' => 'advertisement',
            'text' => 'Winter sale',
            'subtitle' => 'Level 1, all week',
            'picture' => null,
            'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '21:00'],
            'hidden' => false,
            'version' => $version,
        ], $overrides);
    }

    private function register(array $body = [], string $displayId = self::WINTER_SALE, ?string $key = null): TestResponse
    {
        return $this->withToken($key ?? $this->key)->putJson("/api/v1/displays/{$displayId}", $body + $this->display());
    }

    /**
     * The editor's save of every annotation of the map, as the 3D editor sends it.
     *
     * @param  list<array<string, mixed>>  $annotations
     */
    private function editorSave(array $annotations, ?int $revision = null): TestResponse
    {
        return $this->actingAs(User::factory()->create())->putJson(route('admin.maps.annotations.save', $this->map), [
            'revision' => $revision ?? (int) $this->map->refresh()->annotation_revision,
            'annotations' => $annotations,
        ]);
    }

    /**
     * An editor item placing the display: the editor's own placement, and stale content it holds.
     *
     * @return array<string, mixed>
     */
    private function placement(array $overrides = []): array
    {
        return $this->annotationPayload(array_replace([
            'id' => 'ann-0001',
            'display_id' => self::WINTER_SALE,
            'kind' => 'shop_sign',
            'unit_code' => null,
            'text' => 'Typed in the editor',
            'subtitle' => 'Also typed in the editor',
            'background' => '#123456',
            'position' => ['x' => 3.8, 'y' => 6.4, 'z' => 1.5],
            'hidden' => true,
        ], $overrides));
    }

    /**
     * What a visitor's app sees now.
     *
     * @return list<array<string, mixed>>
     */
    private function visitorSigns(string $query = ''): array
    {
        return $this->withToken($this->reader)->getJson("/api/v1/maps/{$this->map->id}/annotations{$query}")->assertOk()->json('data');
    }

    private function listed(string $displayId = self::WINTER_SALE): ?array
    {
        return collect($this->withToken($this->key)->getJson("/api/v1/maps/{$this->map->id}/displays")->assertOk()->json('data'))->firstWhere('display_id', $displayId);
    }

    /**
     * A PNG of the given width (1 px high), made without GD.
     */
    private function png(int $width): string
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $raw = "\0".str_repeat("\xff\x00\x00", $width);
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, 1, 8, 2, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($raw)).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    public function test_a_registered_display_is_listed_once_for_the_editor_and_invisible_to_visitors_until_placed(): void
    {
        $this->register()->assertOk()
            ->assertJsonPath('details', 'created')->assertJsonPath('maps', [$this->map->id])->assertJsonPath('attached', [$this->map->id])
            ->assertJsonPath('data.text', 'Winter sale')->assertJsonPath('data.placement', 'not_placed')->assertJsonPath('data.annotation_id', null);
        $this->register()->assertOk()->assertJsonPath('details', 'unchanged')->assertJsonPath('attached', []);

        $this->assertSame(1, MapDisplay::query()->count());
        $this->assertSame(1, DB::table('map_display_attachments')->count());
        $this->assertSame(0, Annotation::query()->count());
        $this->assertSame([], $this->visitorSigns('?all=1'));

        $editor = $this->actingAs(User::factory()->create())->getJson(route('admin.maps.displays', $this->map))->assertOk()->json('data');
        $this->assertSame([['Winter sale', 'not_placed']], array_map(fn (array $display): array => [$display['text'], $display['placement']], $editor));
    }

    public function test_a_grant_without_the_editor_role_lists_nothing(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => null])->save();
        $this->register()->assertOk()->assertJsonPath('maps', [])->assertJsonPath('attached', []);

        $this->map->forceFill(['shop_editor_mall_id' => self::OTHER_MALL])->save();
        $this->register($this->display(2))->assertOk()->assertJsonPath('maps', []);
        $this->assertSame(0, DB::table('map_display_attachments')->count());
    }

    public function test_placing_in_the_editor_keeps_the_editors_placement_and_the_malls_content(): void
    {
        $this->register()->assertOk();

        $saved = $this->editorSave([$this->placement()])->assertOk()->json('annotations.0');

        $this->assertSame(self::WINTER_SALE, $saved['display_id']);
        $this->assertSame(['advertisement', 'Winter sale', 'Level 1, all week', false, 'hide'], [$saved['kind'], $saved['text'], $saved['subtitle'], $saved['hidden'], $saved['when_closed']]);
        $this->assertSame(['#123456', 3.8, 6.4], [$saved['background'], $saved['position']['x'], $saved['position']['y']]);
        $this->assertSame(['placed', 'ann-0001', 'G'], [$this->listed()['placement'], $this->listed()['annotation_id'], $this->listed()['floor_code']]);
        $this->assertSame(['Winter sale'], array_column($this->visitorSigns(), 'text'));

        // annotations:write changes only the placement of a display's annotation.
        $writer = $this->apiKey(['annotations:write'])[1];
        $this->withToken($writer)->putJson("/api/v1/maps/{$this->map->id}/annotations/ann-0001", $this->placement(['text' => 'Changed by the API', 'width_m' => 3]))->assertOk()
            ->assertJsonPath('data.text', 'Winter sale')->assertJsonPath('data.width_m', 3)->assertJsonPath('data.display_id', self::WINTER_SALE);
    }

    public function test_a_content_update_keeps_the_placement_and_a_stale_editor_tab_cannot_undo_it(): void
    {
        $this->register()->assertOk();
        $this->editorSave([$this->placement()])->assertOk();
        $loaded = $this->actingAs(User::factory()->create())->getJson(route('admin.maps.annotations', $this->map))->assertOk()->json();
        $before = Annotation::query()->sole();

        // The mall replaces the text and the picture while the editor tab is open.
        $this->register($this->display(2, ['text' => 'Winter sale: 30% off', 'picture' => $this->png(2)]))->assertOk()->assertJsonPath('details', 'updated');

        $after = Annotation::query()->sole();
        $this->assertSame($loaded['revision'], (int) $this->map->refresh()->annotation_revision);
        $this->assertSame([$before->x_m, $before->y_m, $before->node_code, $before->code], [$after->x_m, $after->y_m, $after->node_code, $after->code]);
        $this->assertSame('Winter sale: 30% off', $this->visitorSigns()[0]['text']);
        $picture = $this->visitorSigns()[0]['image'];
        $this->assertNotNull($picture);
        $this->get($picture)->assertOk()->assertHeader('Content-Type', 'image/png');

        // The tab saves what it loaded (old text, no picture): the new content stays.
        $stale = $loaded['annotations'][0];
        $this->editorSave([$stale], $loaded['revision'])->assertOk()
            ->assertJsonPath('annotations.0.text', 'Winter sale: 30% off')->assertJsonPath('annotations.0.display_id', self::WINTER_SALE);
        $this->assertNotNull($this->visitorSigns()[0]['image']);
    }

    public function test_a_picture_is_stored_once_kept_when_sent_again_and_replaced_or_removed(): void
    {
        $this->register($this->display(1, ['picture' => $this->png(2)]))->assertOk();
        $first = MapDisplay::query()->sole()->picture_path;
        $this->assertTrue(Storage::disk('local')->exists($first));

        $this->register($this->display(2, ['picture' => $this->png(2), 'text' => 'Renamed']))->assertOk();
        $this->assertSame($first, MapDisplay::query()->sole()->picture_path);

        $this->register($this->display(3, ['picture' => $this->png(3)]))->assertOk();
        $second = MapDisplay::query()->sole()->picture_path;
        $this->assertNotSame($first, $second);
        $this->assertFalse(Storage::disk('local')->exists($first));
        $this->assertCount(1, Storage::disk('local')->allFiles('displays'));

        $this->register($this->display(4, ['picture' => null]))->assertOk()->assertJsonPath('data.picture', null);
        $this->assertSame([], Storage::disk('local')->allFiles('displays'));

        $this->register($this->display(5, ['picture' => 'data:image/png;base64,bm90IGEgcGljdHVyZQ==']))->assertUnprocessable()->assertJsonValidationErrors('picture');
        $this->register($this->display(5, ['schedule' => ['type' => 'monthly']]))->assertUnprocessable()->assertJsonValidationErrors('schedule');
    }

    public function test_hidden_and_outside_its_schedule_a_placed_display_is_not_shown_and_comes_back_in_the_same_place(): void
    {
        $this->register()->assertOk();
        $this->editorSave([$this->placement()])->assertOk();

        $this->register($this->display(2, ['hidden' => true]))->assertOk();
        $this->assertSame([], $this->visitorSigns());
        $this->assertSame('Winter sale', $this->visitorSigns('?all=1')[0]['text']);

        $this->register($this->display(3))->assertOk();
        $this->assertSame([3.8, 6.4], [$this->visitorSigns()[0]['position']['x'], $this->visitorSigns()[0]['position']['y']]);

        $this->travelTo(Carbon::parse('2026-12-07 22:00', 'Asia/Dhaka'));
        $this->assertSame([], $this->visitorSigns());
    }

    public function test_unplacing_keeps_the_listing_and_a_placed_display_cannot_be_detached(): void
    {
        $this->register()->assertOk();
        $this->editorSave([$this->placement()])->assertOk();

        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/displays/".self::WINTER_SALE)->assertConflict()->assertJsonPath('reason', 'still_placed');

        $this->editorSave([])->assertOk();
        $this->assertSame(['not_placed', null], [$this->listed()['placement'], $this->listed()['annotation_id']]);
        $this->assertSame([], $this->visitorSigns('?all=1'));

        $this->withToken($this->key)->deleteJson("/api/v1/maps/{$this->map->id}/displays/".self::WINTER_SALE)->assertNoContent();
        $this->register($this->display(2))->assertOk()->assertJsonPath('maps', [])->assertJsonPath('skipped.0.reason', 'detached');
        $this->assertNull($this->listed());

        // Only an explicit attach brings it back.
        $this->withToken($this->key)->putJson("/api/v1/maps/{$this->map->id}/displays/".self::WINTER_SALE, $this->display(2))->assertCreated()->assertJsonPath('data.placement', 'not_placed');
        $this->register($this->display(3))->assertOk()->assertJsonPath('maps', [$this->map->id]);
    }

    public function test_an_editor_save_places_a_display_at_most_once_and_leaves_out_one_no_longer_listed(): void
    {
        $this->register()->assertOk();

        $this->editorSave([$this->placement(), $this->placement(['id' => 'ann-0002'])])->assertUnprocessable()->assertJsonValidationErrors('annotations.1.display_id');
        $this->editorSave([$this->placement(), $this->placement(['id' => 'ann-0002', 'display_id' => 'not-listed-here'])])->assertOk()->assertJsonCount(1, 'annotations');

        // Unplaced and placed again under another code in the same save.
        $this->editorSave([$this->placement(['id' => 'ann-0007'])])->assertOk()->assertJsonPath('annotations.0.id', 'ann-0007');
        $this->assertSame(1, Annotation::query()->count());
    }

    public function test_removing_takes_it_off_every_map_and_it_is_never_registered_again(): void
    {
        $this->register($this->display(1, ['picture' => $this->png(2)]))->assertOk();
        $this->editorSave([$this->placement()])->assertOk();
        $revision = (int) $this->map->refresh()->annotation_revision;

        $this->withToken($this->key)->deleteJson('/api/v1/displays/'.self::WINTER_SALE)->assertNoContent();
        $this->withToken($this->key)->deleteJson('/api/v1/displays/'.self::WINTER_SALE)->assertNoContent();

        $this->assertSame(0, Annotation::query()->count());
        $this->assertSame(0, DB::table('map_display_attachments')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('displays'));
        $this->assertNull($this->listed());
        $this->assertSame([], $this->visitorSigns('?all=1'));
        $this->register($this->display(9))->assertConflict()->assertJsonPath('reason', 'removed');

        // A stale editor tab still holding it saves the rest of its work.
        $this->editorSave([$this->placement(), $this->annotationPayload(['id' => 'ann-0002'])], $revision)->assertOk()
            ->assertJsonCount(1, 'annotations')->assertJsonPath('annotations.0.text', 'Cafe Aroma');

        // An id the map service never saw is remembered as removed too.
        $this->withToken($this->key)->deleteJson('/api/v1/displays/never-sent')->assertNoContent();
        $this->register([], 'never-sent')->assertConflict()->assertJsonPath('reason', 'removed');
    }

    public function test_stale_updates_other_malls_and_keys_without_the_ability_change_nothing(): void
    {
        $this->register($this->display(3))->assertOk();
        $this->editorSave([$this->placement()])->assertOk();

        $this->register($this->display(2, ['text' => 'Older']))->assertOk()->assertJsonPath('details', 'stale');
        $this->assertSame('Winter sale', $this->visitorSigns()[0]['text']);

        // Another mall's key with the same display id keeps its own copy, listed nowhere here.
        $other = $this->syncKey([$this->map->id], self::OTHER_MALL);
        $this->register($this->display(9, ['text' => 'Not ours']), key: $other)->assertOk()->assertJsonPath('maps', []);
        $this->withToken($other)->deleteJson('/api/v1/displays/'.self::WINTER_SALE)->assertNoContent();
        $this->assertSame('Winter sale', $this->visitorSigns()[0]['text']);
        $this->assertSame('placed', $this->listed()['placement']);

        $this->withToken($this->reader)->putJson('/api/v1/displays/'.self::WINTER_SALE, $this->display(10))->assertForbidden();
        $this->withToken($this->syncKey([$this->map->id], self::MALL, ['facilities:sync']))->putJson('/api/v1/displays/'.self::WINTER_SALE, $this->display(10))->assertForbidden();
        $this->register($this->display(10, ['version' => null]))->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame(3, MapDisplay::query()->where('mall_id', self::MALL)->sole()->synced_version);
    }

    public function test_a_new_version_of_the_map_keeps_the_listing_and_lists_it_as_not_placed(): void
    {
        $this->register()->assertOk();
        $this->editorSave([$this->placement()])->assertOk();

        $next = $this->pilotMap(publish: false);

        $this->assertSame([$this->map->id, $next->id], DB::table('map_display_attachments')->orderBy('id')->pluck('mall_map_id')->all());
        $this->assertSame(0, $next->annotations()->count());
    }
}

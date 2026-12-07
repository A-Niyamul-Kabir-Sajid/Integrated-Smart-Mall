<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\MapEntranceShop;
use App\Models\MapShop;
use App\Models\User;
use App\Services\ApiKeyIssuer;
use App\Services\ContentDetachments;
use App\Services\ShopDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Mall-aware shop picker for shop signs in the 3D editor and annotation API:
 * mall isolation on shared maps, eligible synced directory including shops
 * without placed entrances or map attachments, multi-unit choices, shops with
 * no unit code, provisional entries, preservation of legacy manual codes and
 * unavailable selections, and strict server-side validation.
 */
class ShopSignPickerTest extends TestCase
{
    use RefreshDatabase;

    private const MALL_A = '9b0d6f4e-0000-4000-8000-00000000000a';

    private const MALL_B = '9b0d6f4e-0000-4000-8000-00000000000b';

    private MallMap $map;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
    }

    /**
     * @param  list<string>|null  $codes
     */
    private function syncShop(string $mallId, string $shopId, string $name, ?array $codes, int $version = 1): MapShop
    {
        return MapShop::query()->updateOrCreate(
            ['mall_id' => $mallId, 'shop_id' => $shopId],
            [
                'name' => $name,
                'codes' => $codes,
                'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'],
                'timezone' => 'Asia/Dhaka',
                'synced_version' => $version,
                'synced_at' => now(),
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $annotations
     */
    private function saveEditorAnnotations(array $annotations, ?MallMap $map = null): TestResponse
    {
        $target = $map ?? $this->map;

        return $this->putJson(route('admin.maps.annotations.save', $target), [
            'revision' => (int) $target->refresh()->annotation_revision,
            'annotations' => $annotations,
        ]);
    }

    public function test_directory_resolves_designated_mall_shops_without_cross_mall_leaks_or_attachment_side_effects(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_A])->save();

        // Both malls are granted access to the shared map.
        app(ApiKeyIssuer::class)->issue('Mall A', ['maps:read', 'shops:sync'], null, [], [$this->map->id], self::MALL_A);
        app(ApiKeyIssuer::class)->issue('Mall B', ['maps:read', 'shops:sync'], null, [], [$this->map->id], self::MALL_B);

        // Mall A: one attached shop, one unattached shop with two units, one similar-name shop, one with no code, one detached.
        $shops = app(ShopDirectory::class);
        $shops->attach($this->map, self::MALL_A, 'cafe-1', ['name' => 'Café Example', 'codes' => ['G-101'], 'schedule' => ['type' => 'always'], 'timezone' => 'Asia/Dhaka'], 1);
        $this->syncShop(self::MALL_A, 'cafe-2', 'Café Example Express', ['F1-202']);
        $this->syncShop(self::MALL_A, 'book-1', 'Bookshop Example', ['G-102', 'F1-204']);
        $this->syncShop(self::MALL_A, 'kiosk-1', 'Kiosk Example', null);
        $this->syncShop(self::MALL_A, 'detached-1', 'Detached Boutique', ['G-199']);
        app(ContentDetachments::class)->record($this->map, self::MALL_A, ContentDetachments::SHOP, 'detached-1');

        // Mall B: shops on the same shared map's sibling mall, including an identical unit code.
        $otherMap = $this->pilotMap('other-mall');
        $shops->attach($otherMap, self::MALL_B, 'other-cafe', ['name' => 'Other Mall Café', 'codes' => ['G-101'], 'schedule' => ['type' => 'always'], 'timezone' => 'Asia/Dhaka'], 1);
        $this->syncShop(self::MALL_B, 'other-books', 'Other Mall Books', ['F1-204']);

        $attachmentsBefore = DB::table('map_shop_attachments')->count();
        $detachmentsBefore = DB::table('map_content_detachments')->count();

        $response = $this->getJson(route('admin.maps.shops', $this->map))->assertOk();
        $response->assertJsonPath('editor_mall_id', self::MALL_A);

        // Entrance picker (data) still returns only shops attached to this map.
        $this->assertSame(['cafe-1'], array_column($response->json('data'), 'shop_id'));

        // Mall directory (directory) returns all eligible synced shops of Mall A (including unattached/unplaced ones), excluding detached and Mall B.
        $directory = collect($response->json('directory'))->keyBy('shop_id');
        $this->assertSame(['book-1', 'cafe-1', 'cafe-2', 'kiosk-1'], $directory->keys()->sort()->values()->all());
        $this->assertSame(['G-102', 'F1-204'], $directory['book-1']['codes']);
        $this->assertSame([], $directory['kiosk-1']['codes']);
        $this->assertFalse($directory->has('detached-1'));
        $this->assertFalse($directory->has('other-cafe'));
        $this->assertFalse($directory->has('other-books'));

        // Opening the picker must not alter attachments or detachments.
        $this->assertSame($attachmentsBefore, DB::table('map_shop_attachments')->count());
        $this->assertSame($detachmentsBefore, DB::table('map_content_detachments')->count());
    }

    public function test_map_without_designated_mall_returns_empty_directory_and_allows_provisional_only(): void
    {
        $this->assertNull($this->map->shop_editor_mall_id);
        $this->syncShop(self::MALL_A, 'cafe-1', 'Café Example', ['G-101']);

        $this->getJson(route('admin.maps.shops', $this->map))->assertOk()
            ->assertJsonPath('editor_mall_id', null)
            ->assertJsonPath('directory', []);

        // Forged/unassigned directory link is refused.
        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => 'ann-0001', 'shop_id' => 'cafe-1', 'unit_code' => 'G-101']),
        ])->assertUnprocessable()->assertJsonValidationErrors('annotations.0.shop_id');

        // Provisional entry still works and normalizes to uppercase.
        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => 'ann-0001', 'shop_id' => null, 'unit_code' => ' f1-205 ']),
        ])->assertOk()
            ->assertJsonPath('annotations.0.shop_id', null)
            ->assertJsonPath('annotations.0.unit_code', 'F1-205');
    }

    public function test_selecting_unplaced_multi_unit_and_no_code_shops_persists_without_placing_entrances(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_A])->save();
        $this->syncShop(self::MALL_A, 'book-1', 'Bookshop Example', ['G-102', 'F1-204']);
        $this->syncShop(self::MALL_A, 'kiosk-1', 'Kiosk Example', null);

        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => 'ann-0001', 'shop_id' => 'book-1', 'unit_code' => 'F1-204', 'text' => 'Bookshop North', 'subtitle' => 'Level 1', 'node_code' => 'G-N0002']),
            $this->annotationPayload(['id' => 'ann-0002', 'shop_id' => 'kiosk-1', 'unit_code' => null, 'text' => 'Pop-up Kiosk', 'subtitle' => '', 'node_code' => 'G-N0001']),
        ])->assertOk()
            ->assertJsonPath('annotations.0.shop_id', 'book-1')
            ->assertJsonPath('annotations.0.shop_name', 'Bookshop Example')
            ->assertJsonPath('annotations.0.unit_code', 'F1-204')
            ->assertJsonPath('annotations.0.node_code', 'G-N0002')
            ->assertJsonPath('annotations.1.shop_id', 'kiosk-1')
            ->assertJsonPath('annotations.1.shop_name', 'Kiosk Example')
            ->assertJsonPath('annotations.1.unit_code', null);

        // Reload confirms exact persistence and zero entrance/attachment side effects.
        $this->getJson(route('admin.maps.annotations', $this->map))->assertOk()
            ->assertJsonPath('annotations.0.shop_id', 'book-1')
            ->assertJsonPath('annotations.0.unit_code', 'F1-204')
            ->assertJsonPath('annotations.1.shop_id', 'kiosk-1')
            ->assertJsonPath('annotations.1.unit_code', null);
        $this->assertSame(0, MapEntranceShop::query()->count());
        $this->assertSame(0, DB::table('map_shop_attachments')->count());
    }

    public function test_provisional_code_saves_reloads_and_replaces_with_directory_choice_preserving_all_properties(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_A])->save();

        $schedule = ['type' => 'daily', 'opens' => '09:00', 'closes' => '21:00'];
        $baseSign = $this->annotationPayload([
            'id' => 'ann-0001',
            'kind' => 'shop_sign',
            'floor_code' => 'G',
            'shop_id' => null,
            'unit_code' => ' f1-205 ',
            'node_code' => 'G-N0002',
            'text' => 'Future Café',
            'subtitle' => 'Opening soon',
            'background' => '#112233',
            'color' => '#ffeeaa',
            'width_m' => 3.1,
            'lift_m' => 0.45,
            'mount' => 'wall',
            'position' => ['x' => 4.25, 'y' => 5.5, 'z' => 1.8],
            'yaw_deg' => 135,
            'hidden' => true,
            'when_closed' => 'show_closed',
            'schedule' => $schedule,
        ]);

        // 1. Save provisional code: no shop created, attached, or assigned.
        $this->saveEditorAnnotations([$baseSign])->assertOk()
            ->assertJsonPath('annotations.0.shop_id', null)
            ->assertJsonPath('annotations.0.unit_code', 'F1-205');
        $this->assertSame(0, MapShop::query()->count());
        $this->assertSame(0, MapEntranceShop::query()->count());

        // 2. Later a real shop syncs with the same unit code: must NOT silently link on reload!
        $this->syncShop(self::MALL_A, 'cafe-new', 'Real Café', ['F1-205']);
        $loaded = $this->getJson(route('admin.maps.annotations', $this->map))->assertOk()->json('annotations.0');
        $this->assertNull($loaded['shop_id']);
        $this->assertSame('F1-205', $loaded['unit_code']);

        // 3. Admin explicitly replaces provisional code with the synced shop/unit choice; all unrelated properties survive.
        $linkedSign = array_replace($baseSign, ['shop_id' => 'cafe-new', 'unit_code' => 'F1-205']);
        $this->saveEditorAnnotations([$linkedSign])->assertOk();

        $reloaded = $this->getJson(route('admin.maps.annotations', $this->map))->assertOk()->json('annotations.0');
        $this->assertSame('cafe-new', $reloaded['shop_id']);
        $this->assertSame('Real Café', $reloaded['shop_name']);
        $this->assertSame('F1-205', $reloaded['unit_code']);
        $this->assertSame('Future Café', $reloaded['text']);
        $this->assertSame('Opening soon', $reloaded['subtitle']);
        $this->assertSame('G-N0002', $reloaded['node_code']);
        $this->assertSame('#112233', $reloaded['background']);
        $this->assertSame('#ffeeaa', $reloaded['color']);
        $this->assertEquals(3.1, $reloaded['width_m']);
        $this->assertEquals(0.45, $reloaded['lift_m']);
        $this->assertSame('wall', $reloaded['mount']);
        $this->assertEquals(['x' => 4.25, 'y' => 5.5, 'z' => 1.8], $reloaded['position']);
        $this->assertEquals(135, $reloaded['yaw_deg']);
        $this->assertTrue($reloaded['hidden']);
        $this->assertSame('show_closed', $reloaded['when_closed']);
        $this->assertSame($schedule, $reloaded['schedule']);

        // 4. Clearing selection keeps shop_id and unit_code empty while preserving all other fields.
        $clearedSign = array_replace($linkedSign, ['shop_id' => null, 'unit_code' => null]);
        $this->saveEditorAnnotations([$clearedSign])->assertOk();
        $afterClear = $this->getJson(route('admin.maps.annotations', $this->map))->assertOk()->json('annotations.0');
        $this->assertNull($afterClear['shop_id']);
        $this->assertNull($afterClear['unit_code']);
        $this->assertSame('Future Café', $afterClear['text']);
        $this->assertSame('Opening soon', $afterClear['subtitle']);
        $this->assertSame('G-N0002', $afterClear['node_code']);
    }

    public function test_legacy_manual_code_and_unavailable_directory_choice_survive_unrelated_edits(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_A])->save();
        $cafe = $this->syncShop(self::MALL_A, 'cafe-1', 'Café Example', ['G-101']);

        // Older free-text sign with a space (would fail strict new provisional validation).
        $legacy = Annotation::factory()->for($this->map)->create([
            'code' => 'ann-0001',
            'kind' => 'shop_sign',
            'unit_code' => 'G 01',
            'text' => 'Legacy Sign',
            'color' => '#ffffff',
        ]);
        // Linked sign whose shop/unit will later become unavailable.
        $linked = Annotation::factory()->for($this->map)->create([
            'code' => 'ann-0002',
            'kind' => 'shop_sign',
            'map_shop_id' => $cafe->id,
            'unit_code' => 'G-101',
            'text' => 'Linked Sign',
            'color' => '#ffffff',
        ]);

        // Now remove G-101 from the shop AND hand the map's editor mall to Mall B.
        $cafe->forceFill(['codes' => ['G-999']])->save();
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_B])->save();
        $mallBShop = $this->syncShop(self::MALL_B, 'b-shop', 'Mall B Shop', ['B-101']);

        // Edit only the colour on both signs: exact legacy code and unavailable link must survive.
        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => $legacy->code, 'shop_id' => null, 'unit_code' => 'G 01', 'text' => 'Legacy Sign', 'color' => '#00ff00']),
            $this->annotationPayload(['id' => $linked->code, 'shop_id' => 'cafe-1', 'unit_code' => 'G-101', 'text' => 'Linked Sign', 'color' => '#0000ff']),
        ])->assertOk()
            ->assertJsonPath('annotations.0.shop_id', null)
            ->assertJsonPath('annotations.0.unit_code', 'G 01')
            ->assertJsonPath('annotations.0.color', '#00ff00')
            ->assertJsonPath('annotations.1.shop_id', 'cafe-1')
            ->assertJsonPath('annotations.1.shop_name', 'Café Example')
            ->assertJsonPath('annotations.1.unit_code', 'G-101')
            ->assertJsonPath('annotations.1.color', '#0000ff');

        // Explicitly re-linking either sign to a current Mall B shop succeeds.
        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => $legacy->code, 'shop_id' => $mallBShop->shop_id, 'unit_code' => 'B-101', 'text' => 'Legacy Sign', 'color' => '#00ff00']),
            $this->annotationPayload(['id' => $linked->code, 'shop_id' => null, 'unit_code' => null, 'text' => 'Linked Sign', 'color' => '#0000ff']),
        ])->assertOk()
            ->assertJsonPath('annotations.0.shop_id', 'b-shop')
            ->assertJsonPath('annotations.0.unit_code', 'B-101')
            ->assertJsonPath('annotations.1.shop_id', null)
            ->assertJsonPath('annotations.1.unit_code', null);
    }

    public function test_server_rejects_invalid_shop_and_unit_combinations_on_editor_and_api(): void
    {
        $this->map->forceFill(['shop_editor_mall_id' => self::MALL_A])->save();
        $this->syncShop(self::MALL_A, 'cafe-1', 'Café Example', ['G-101', 'G-102']);
        $this->syncShop(self::MALL_A, 'kiosk-1', 'Kiosk Example', null);
        $this->syncShop(self::MALL_A, 'detached-1', 'Detached Shop', ['G-199']);
        app(ContentDetachments::class)->record($this->map, self::MALL_A, ContentDetachments::SHOP, 'detached-1');
        $this->syncShop(self::MALL_B, 'other-shop', 'Other Mall Shop', ['G-101']);

        // Cross-mall forged shop_id
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => 'other-shop', 'unit_code' => 'G-101'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.shop_id');

        // Detached shop of the same mall
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => 'detached-1', 'unit_code' => 'G-199'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.shop_id');

        // Mismatched shop/code pair
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => 'cafe-1', 'unit_code' => 'F1-999'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');

        // Shop with codes, missing unit_code
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => 'cafe-1', 'unit_code' => null])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');

        // Shop without codes, fabricated unit_code
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => 'kiosk-1', 'unit_code' => 'G-999'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');

        // Invalid provisional code format / length
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => null, 'unit_code' => 'BAD CODE!'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => null, 'unit_code' => '-G101'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');
        $this->saveEditorAnnotations([$this->annotationPayload(['shop_id' => null, 'unit_code' => str_repeat('A', 41)])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.unit_code');

        // Linking a shop on an advertisement is supported (marks it as a shop advertisement; unlinked is a mall advertisement).
        // Unknown shops on an advertisement are still refused.
        $this->saveEditorAnnotations([$this->annotationPayload(['kind' => 'advertisement', 'shop_id' => 'unknown-shop', 'unit_code' => 'G-101'])])
            ->assertUnprocessable()->assertJsonValidationErrors('annotations.0.shop_id');

        $this->saveEditorAnnotations([
            $this->annotationPayload(['id' => 'ad-01-shop', 'kind' => 'advertisement', 'shop_id' => 'cafe-1', 'unit_code' => 'G-101']),
            $this->annotationPayload(['id' => 'ad-02-mall', 'kind' => 'advertisement', 'shop_id' => null, 'unit_code' => null]),
        ])
            ->assertOk()
            ->assertJsonPath('annotations.0.shop_id', 'cafe-1')
            ->assertJsonPath('annotations.0.shop_name', 'Café Example')
            ->assertJsonPath('annotations.0.ad_scope', 'shop')
            ->assertJsonPath('annotations.1.shop_id', null)
            ->assertJsonPath('annotations.1.ad_scope', 'mall');

        // Same rules apply on the v1 API create and update endpoints.
        [, $writer] = $this->apiKey(['maps:read', 'annotations:write'], [$this->map->id]);
        $apiUrl = "/api/v1/maps/{$this->map->id}/annotations";

        $this->withToken($writer)->postJson($apiUrl, $this->annotationPayload(['id' => null, 'shop_id' => 'other-shop', 'unit_code' => 'G-101']))
            ->assertUnprocessable()->assertJsonValidationErrors('shop_id');
        $this->withToken($writer)->postJson($apiUrl, $this->annotationPayload(['id' => null, 'shop_id' => 'cafe-1', 'unit_code' => 'WRONG-1']))
            ->assertUnprocessable()->assertJsonValidationErrors('unit_code');

        $created = $this->withToken($writer)->postJson($apiUrl, $this->annotationPayload(['id' => null, 'shop_id' => 'cafe-1', 'unit_code' => 'G-102']))
            ->assertCreated()
            ->assertJsonPath('data.shop_id', 'cafe-1')
            ->assertJsonPath('data.shop_name', 'Café Example')
            ->assertJsonPath('data.unit_code', 'G-102');

        $code = $created->json('data.id');
        $this->withToken($writer)->putJson("{$apiUrl}/{$code}", $this->annotationPayload(['shop_id' => null, 'unit_code' => 'f1-205']))
            ->assertOk()
            ->assertJsonPath('data.shop_id', null)
            ->assertJsonPath('data.unit_code', 'F1-205');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\User;
use App\Services\MapEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every shop sign and advertisement is tied to a node of its floor. Pilot
 * fixture (MallMapFactory::pilotPackage()): on floor G, G-C01 (0,0), G-N0001
 * (10,0), G-N0002 (20,0), G-N0003 (10,9); shop G-101's main door E-G-101
 * (20,3) and side door E-G-101-B (12,9).
 */
class AnnotationNodeTieTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    private string $writer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = $this->pilotMap();
        [, $this->writer] = $this->apiKey(['maps:read', 'annotations:write']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function tiedNode(array $overrides): ?string
    {
        return $this->withToken($this->writer)->postJson("/api/v1/maps/{$this->map->id}/annotations", $this->annotationPayload(['id' => null] + $overrides))
            ->assertCreated()->json('data.node_code');
    }

    public function test_a_sign_is_tied_to_the_nearest_door_of_its_unit_and_an_advertisement_to_the_nearest_node(): void
    {
        $this->assertSame('E-G-101-B', $this->tiedNode(['unit_code' => 'G-101', 'position' => ['x' => 13, 'y' => 8, 'z' => 1.5]]));
        $this->assertSame('E-G-101', $this->tiedNode(['unit_code' => 'G-101', 'position' => ['x' => 19, 'y' => 0.5, 'z' => 1.5]]), 'its unit door, even when G-N0002 is nearer');
        $this->assertSame('G-N0001', $this->tiedNode(['kind' => 'advertisement', 'unit_code' => null, 'position' => ['x' => 9.5, 'y' => 0.4, 'z' => 1]]));
        $this->assertSame('G-N0001', $this->tiedNode(['unit_code' => 'Z-999', 'position' => ['x' => 9.5, 'y' => 0.4, 'z' => 1]]), 'a unit without a door on the floor: the nearest node');
    }

    public function test_a_chosen_node_is_kept_only_while_it_is_on_the_signs_floor(): void
    {
        $this->assertSame('G-C01', $this->tiedNode(['unit_code' => 'G-101', 'node_code' => 'G-C01', 'position' => ['x' => 13, 'y' => 8, 'z' => 1.5]]));
        $this->assertSame('E-G-101-B', $this->tiedNode(['unit_code' => 'G-101', 'node_code' => 'NOPE-1', 'position' => ['x' => 13, 'y' => 8, 'z' => 1.5]]));
        $this->assertSame('E-G-101-B', $this->tiedNode(['unit_code' => 'G-101', 'node_code' => '1-X-Central-Lift', 'position' => ['x' => 13, 'y' => 8, 'z' => 1.5]]), 'a node of another floor');
        $this->withToken($this->writer)->postJson("/api/v1/maps/{$this->map->id}/annotations", $this->annotationPayload(['id' => null, 'node_code' => str_repeat('x', 81)]))
            ->assertUnprocessable()->assertJsonValidationErrors('node_code');
    }

    public function test_signs_placed_before_and_signs_whose_node_was_removed_are_tied_when_read(): void
    {
        Annotation::factory()->for($this->map)->create(['code' => 'ann-0001', 'unit_code' => 'G-101', 'x_m' => 19, 'y_m' => 2, 'node_code' => null]);
        Annotation::factory()->for($this->map)->advertisement()->create(['code' => 'ann-0002', 'x_m' => 0.5, 'y_m' => 0.5, 'node_code' => null]);
        $url = "/api/v1/maps/{$this->map->id}/annotations";

        $this->withToken($this->writer)->getJson($url)->assertOk()
            ->assertJsonPath('data.0.node_code', 'E-G-101')
            ->assertJsonPath('data.1.node_code', 'G-C01');

        app(MapEditService::class)->createGraphEdit($this->map, ['action' => 'remove_node', 'node_code' => 'E-G-101', 'force' => true]);
        $this->withToken($this->writer)->getJson($url)->assertOk()->assertJsonPath('data.0.node_code', 'E-G-101-B');
    }

    public function test_the_editor_saves_and_reads_the_tie(): void
    {
        $this->actingAs(User::factory()->create());
        $sign = $this->annotationPayload(['unit_code' => 'G-101', 'node_code' => 'G-N0002', 'position' => ['x' => 13, 'y' => 8, 'z' => 1.5]]);

        $this->putJson(route('admin.maps.annotations.save', $this->map), ['annotations' => [$sign], 'revision' => (int) $this->map->refresh()->annotation_revision])->assertOk();
        $this->assertSame('G-N0002', Annotation::query()->where('mall_map_id', $this->map->id)->sole()->node_code);
        $this->getJson(route('admin.maps.annotations', $this->map))->assertOk()->assertJsonPath('annotations.0.node_code', 'G-N0002');
    }
}

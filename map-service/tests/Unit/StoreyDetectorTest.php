<?php

namespace Tests\Unit;

use App\Services\Glb\GlbFile;
use App\Services\Glb\StoreyDetection;
use App\Services\Glb\StoreyDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\GlbBuilder;

/**
 * Floor detection of raw .glb scans: storeys are found from level, upward
 * surfaces in world space, and ceilings, furniture, stairs, landings, roofs
 * and sparse or split-level scans are not taken for storeys.
 * Elevations are compared within 3 cm.
 */
class StoreyDetectorTest extends TestCase
{
    private const TOLERANCE_M = 0.03;

    public function test_one_storey_with_a_ceiling_tables_and_shelves_is_one_floor(): void
    {
        $scan = (new GlbBuilder)->floor(0, 0, 20, 10, 0)->room(0, 0, 20, 10, 0, 3)->ceiling(0, 0, 20, 10, 3);
        foreach ([[2, 2], [6, 2], [10, 2], [14, 2]] as [$x, $z]) {
            $scan->floor($x, $z, $x + 2, $z + 1, 0.75)->room($x, $z, $x + 2, $z + 1, 0, 0.75);
        }
        $scan->floor(1, 8, 9, 9, 1.8)->floor(11, 8, 19, 9, 2.1);

        $detection = $this->detect($scan);

        $this->assertSame(StoreyDetection::SINGLE, $detection->outcome);
        $this->assertEqualsWithDelta([0.0], $detection->elevations, self::TOLERANCE_M);
    }

    public function test_two_stacked_corridors_in_one_mesh_are_two_floors(): void
    {
        $detection = $this->detect($this->corridors(0.0, 3.4));

        $this->assertSame(StoreyDetection::MULTIPLE, $detection->outcome);
        $this->assertEqualsWithDelta([0.0, 3.4], $detection->elevations, self::TOLERANCE_M);
        $this->assertEqualsWithDelta([2.9], $detection->boundaries(), self::TOLERANCE_M, 'The cut runs 0.5 m under the upper floor.');
    }

    public function test_storeys_of_unequal_height_are_all_found(): void
    {
        $scan = (new GlbBuilder)->floor(0, 0, 12, 8, 0)->room(0, 0, 12, 8, 0, 4.3)->ceiling(0, 0, 12, 8, 4.3)
            ->floor(0, 0, 12, 8, 4.5)->room(0, 0, 12, 8, 4.5, 7.4)->ceiling(0, 0, 12, 8, 7.4)
            ->floor(0, 0, 12, 8, 7.6)->room(0, 0, 12, 8, 7.6, 10.2);

        $this->assertEqualsWithDelta([0.0, 4.5, 7.6], $this->detect($scan)->elevations, self::TOLERANCE_M);
    }

    public function test_meshes_placed_by_node_transforms_are_read_in_world_space(): void
    {
        $scan = new GlbBuilder;
        // The lower storey is modelled in centimetres and scaled to metres, turned and moved down 1 m.
        $scan->mesh('lower')->cellSize(100)->floor(0, 0, 1500, 600, 0)->room(0, 0, 1500, 600, 0, 280)->cellSize(1);
        // The upper storey is modelled at 0 m, mirrored (which turns its triangles' winding round) and lifted by its parent.
        $scan->mesh('upper')->floor(0, 0, 15, 6, 0)->room(0, 0, 15, 6, 0, 2.8);
        $lower = $scan->node('lower', ['translation' => [3, -1, 2], 'rotation' => [0, 0.7071068, 0, 0.7071068], 'scale' => [0.01, 0.01, 0.01]]);
        $mirrored = $scan->node('upper', ['scale' => [-1, 1, 1]]);
        $parent = $scan->node(null, ['translation' => [0, 2.6, 0]], [$mirrored]);
        $scan->scene([$lower, $parent]);

        $detection = $this->detect($scan);

        $this->assertSame(StoreyDetection::MULTIPLE, $detection->outcome);
        $this->assertEqualsWithDelta([-1.0, 2.6], $detection->elevations, self::TOLERANCE_M);
    }

    public function test_a_staircase_and_its_landing_do_not_become_a_floor(): void
    {
        $scan = $this->corridors(0.0, 3.6);
        for ($step = 1; $step < 10; $step++) {
            $scan->floor(26 + $step * 0.3, 0.5, 26.3 + $step * 0.3, 1.7, $step * 0.18)->wall(26 + $step * 0.3, 0.5, 26 + $step * 0.3, 1.7, ($step - 1) * 0.18, $step * 0.18);
        }
        $scan->floor(26, 0, 29, 2, 1.8)->wall(26, 2, 29, 2, 1.8, 3.0);
        for ($step = 11; $step < 20; $step++) {
            $scan->floor(29 - ($step - 10) * 0.3, 1.8, 29.3 - ($step - 10) * 0.3, 2.9, $step * 0.18);
        }

        $detection = $this->detect($scan);

        $this->assertSame(StoreyDetection::MULTIPLE, $detection->outcome);
        $this->assertEqualsWithDelta([0.0, 3.6], $detection->elevations, self::TOLERANCE_M);
    }

    public function test_a_roof_seen_from_above_is_not_a_storey(): void
    {
        $scan = (new GlbBuilder)->floor(0, 0, 12, 8, 0)->room(0, 0, 12, 8, 0, 3)->ceiling(0, 0, 12, 8, 3)->floor(0, 0, 12, 8, 3.25);

        $detection = $this->detect($scan);

        $this->assertSame(StoreyDetection::SINGLE, $detection->outcome);
        $this->assertEqualsWithDelta([0.0], $detection->elevations, self::TOLERANCE_M);
    }

    /**
     * @return array<string, array{0: GlbBuilder, 1: string}>
     */
    public static function inconclusiveScans(): array
    {
        return [
            'a sparse scan' => [(new GlbBuilder)->floor(0, 0, 1, 1, 0)->wall(0, 0, 1, 0, 0, 2), 'too little level floor was found (1.0 m²)'],
            'a split level' => [(new GlbBuilder)->floor(0, 0, 10, 8, 0)->room(0, 0, 10, 8, 0, 2.6)->floor(10, 0, 20, 8, 1.2)->room(10, 0, 20, 8, 1.2, 3.8), 'two large level floors are only 1.20 m apart (0.00 m and 1.20 m), like a split level or a mezzanine'],
            'floors with no walls' => [(new GlbBuilder)->floor(0, 0, 10, 10, 0), 'no level floor has walls standing on it'],
            'flat bits at many heights' => [self::terraces(), 'level surfaces are spread over many heights (the clearest floors hold 36% of them)'],
            'no meshes' => [new GlbBuilder, 'it has no meshes'],
            'Draco-compressed meshes' => [(new GlbBuilder)->floor(0, 0, 10, 10, 0)->requireExtension('KHR_draco_mesh_compression'), 'its meshes are Draco-compressed'],
        ];
    }

    #[DataProvider('inconclusiveScans')]
    public function test_weak_or_unreadable_evidence_is_inconclusive_with_a_reason(GlbBuilder $scan, string $reason): void
    {
        $detection = $this->detect($scan);

        $this->assertSame(StoreyDetection::INCONCLUSIVE, $detection->outcome);
        $this->assertSame([], $detection->elevations);
        $this->assertSame($reason, $detection->reason);
    }

    public function test_a_buffer_cut_short_is_inconclusive(): void
    {
        $bytes = (new GlbBuilder)->floor(0, 0, 10, 10, 0)->room(0, 0, 10, 10, 0, 3)->bytes();
        $json = unpack('V', $bytes, 12)[1];
        $cut = substr($bytes, 0, 20 + $json + 8 + 64);
        $cut = substr_replace($cut, pack('V', 64), 20 + $json, 4);
        $cut = substr_replace($cut, pack('V', strlen($cut)), 8, 4);

        $detection = (new StoreyDetector)->detect(GlbFile::fromBytes($cut));

        $this->assertSame(StoreyDetection::INCONCLUSIVE, $detection->outcome);
        $this->assertSame('an accessor runs past the end of its buffer', $detection->reason);
    }

    public function test_triangles_are_given_to_the_storey_below_the_cut_or_above_it(): void
    {
        $boundaries = (new StoreyDetection(StoreyDetection::MULTIPLE, [0.0, 3.4, 6.5]))->boundaries();

        $this->assertEqualsWithDelta([2.9, 6.0], $boundaries, 1e-9);
        $this->assertSame([0, 0, 1, 1, 2], array_map(fn (float $h): int => StoreyDetection::storeyAt($h, $boundaries), [-0.5, 2.89, 2.9, 5.99, 9.0]));
    }

    /**
     * Two corridors, one above the other: walls, the slab's underside and a roof's underside.
     */
    private function corridors(float $lower, float $upper): GlbBuilder
    {
        return (new GlbBuilder)
            ->floor(0, 0, 30, 3, $lower)->room(0, 0, 30, 3, $lower, $upper - 0.2)->ceiling(0, 0, 30, 3, $upper - 0.2)
            ->floor(0, 0, 30, 3, $upper)->room(0, 0, 30, 3, $upper, $upper + 3)->ceiling(0, 0, 30, 3, $upper + 3);
    }

    /**
     * A small room and many small level patches at heights 10 cm apart, like a scan of stepped seating or rubble.
     */
    private static function terraces(): GlbBuilder
    {
        $scan = (new GlbBuilder)->floor(0, 0, 4, 3, 0)->room(0, 0, 4, 3, 0, 2.5);
        for ($k = 0; $k < 36; $k++) {
            $scan->floor(5 + $k, 0, 5.8 + $k, 0.8, 0.3 + 0.1 * $k);
        }

        return $scan;
    }

    private function detect(GlbBuilder $scan): StoreyDetection
    {
        return (new StoreyDetector)->detect(GlbFile::fromBytes($scan->bytes()));
    }
}

<?php

namespace Tests\Unit;

use App\Services\Glb\GlbFile;
use App\Services\Glb\GlbFloorSplitter;
use App\Services\Glb\Matrix;
use App\Services\Glb\StoreyDetector;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\GlbBuilder;

/**
 * A scan with two storeys is cut into one .glb per storey: every triangle
 * goes to exactly one of them by its height in world space, in its original
 * position, and the files keep the nodes, materials and textures.
 */
class GlbFloorSplitterTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/glb-split-test-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    public function test_each_storey_gets_its_own_triangles_in_their_original_world_position(): void
    {
        $scan = new GlbBuilder;
        $scan->mesh('lower')->cellSize(100)->floor(0, 0, 1500, 600, 0)->room(0, 0, 1500, 600, 0, 300)->ceiling(0, 0, 1500, 600, 300)->cellSize(1);
        $scan->mesh('upper')->floor(0, 0, 15, 6, 0)->room(0, 0, 15, 6, 0, 2.8);
        $lower = $scan->node('lower', ['translation' => [3, -1, 2], 'rotation' => [0, 0.7071068, 0, 0.7071068], 'scale' => [0.01, 0.01, 0.01]]);
        $mirrored = $scan->node('upper', ['scale' => [-1, 1, 1]]);
        $parent = $scan->node(null, ['translation' => [0, 2.2, 0]], [$mirrored]);
        $scan->scene([$lower, $parent]);
        $glb = GlbFile::fromBytes($scan->bytes());
        $detection = (new StoreyDetector)->detect($glb);
        $this->assertEqualsWithDelta([-1.0, 2.2], $detection->elevations, 0.03);

        $paths = [$this->folder.'/G.glb', $this->folder.'/F1.glb'];
        $counts = (new GlbFloorSplitter)->split($glb, $detection, $paths);

        $this->assertSame($scan->triangleCount(), array_sum($counts), 'Every triangle is in exactly one storey.');
        [$boundary] = $detection->boundaries();
        $ground = $this->centroidHeights(GlbFile::open($paths[0]));
        $first = $this->centroidHeights(GlbFile::open($paths[1]));
        $this->assertCount($counts[0], $ground);
        $this->assertCount($counts[1], $first);
        $this->assertLessThan($boundary, max($ground));
        $this->assertGreaterThanOrEqual($boundary, min($first));
        $this->assertEqualsWithDelta(-1.0, min($ground), 1e-4, 'The lower floor stays where it was.');
        $original = $this->centroidHeights($glb);
        $together = [...$ground, ...$first];
        sort($original);
        sort($together);
        $this->assertEqualsWithDelta($original, $together, 1e-4, 'Together the storeys are the whole scan, in its original position.');
        $rounded = fn (array $heights): array => array_map(fn (float $h): float => round($h, 2), $heights);
        $this->assertContains(2.0, $rounded($first), 'The ceiling of the lower storey (2 m) is above the cut (1.7 m), so it goes with the upper storey.');
        $this->assertNotContains(2.0, $rounded($ground), 'Seen alone, the lower storey has no ceiling over it.');
    }

    public function test_the_storey_files_keep_nodes_materials_textures_and_valid_bounds(): void
    {
        $scan = (new GlbBuilder)->floor(0, 0, 30, 3, 0)->room(0, 0, 30, 3, 0, 3.2)->ceiling(0, 0, 30, 3, 3.2)
            ->floor(0, 0, 30, 3, 3.4)->room(0, 0, 30, 3, 3.4, 6.4);
        $glb = GlbFile::fromBytes($scan->bytes());
        $paths = [$this->folder.'/G.glb', $this->folder.'/F1.glb'];

        (new GlbFloorSplitter)->split($glb, (new StoreyDetector)->detect($glb), $paths);

        foreach ($paths as $path) {
            $part = GlbFile::open($path);
            $this->assertNull($part->unsupportedReason());
            $this->assertSame($glb->json['materials'], $part->json['materials']);
            $this->assertSame($glb->json['nodes'][0]['name'], $part->json['nodes'][0]['name']);
            $this->assertStringContainsString('"extras":{}', $part->jsonText, 'Empty JSON objects stay objects.');
            $image = $part->json['bufferViews'][$part->json['images'][0]['bufferView']];
            $this->assertStringStartsWith("\x89PNG", substr($part->bin, $image['byteOffset'] ?? 0, $image['byteLength']));
            $primitive = $part->json['meshes'][0]['primitives'][0];
            $this->assertSame(['POSITION', 'TEXCOORD_0'], array_keys($primitive['attributes']));
            $position = $part->json['accessors'][$primitive['attributes']['POSITION']];
            $values = $part->values($primitive['attributes']['POSITION']);
            $heights = array_values(array_filter($values, fn (int $i): bool => $i % 3 === 1, ARRAY_FILTER_USE_KEY));
            $this->assertEqualsWithDelta([min($heights), max($heights)], [$position['min'][1], $position['max'][1]], 1e-6);
            $this->assertSame(0, filesize($path) % 4);
            $this->assertSame(filesize($path), unpack('V', (string) file_get_contents($path), 8)[1]);
        }
    }

    /**
     * The world height of every triangle's centre.
     *
     * @return list<float>
     */
    private function centroidHeights(GlbFile $glb): array
    {
        $heights = [];
        foreach ($glb->meshInstances() as $instance) {
            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] as $primitive) {
                $p = Matrix::transformPoints($glb->values($primitive['attributes']['POSITION']), $instance['matrix']);
                $indices = $glb->triangleIndices($primitive);
                for ($t = 0; $t < count($indices); $t += 3) {
                    $heights[] = ($p[$indices[$t] * 3 + 1] + $p[$indices[$t + 1] * 3 + 1] + $p[$indices[$t + 2] * 3 + 1]) / 3;
                }
            }
        }

        return $heights;
    }
}

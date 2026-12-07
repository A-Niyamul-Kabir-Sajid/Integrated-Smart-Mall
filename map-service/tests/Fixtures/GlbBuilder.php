<?php

namespace Tests\Fixtures;

/**
 * Writes small binary glTF 2 scans for tests: level floors (facing up),
 * ceilings (facing down) and walls, cut into 1 m squares like a scan's mesh,
 * with texture coordinates and one textured material. glTF is Y-up and in
 * metres, so y is the height.
 */
final class GlbBuilder
{
    /** A 1 x 1 PNG, the texture every material uses. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /** @var array<string, array{p: list<float>, i: list<int>}> */
    private array $meshes = [];

    private string $current = 'scan';

    /** The largest square the surfaces are cut into, in model units. */
    private float $cell = 1.0;

    /** @var list<array<string, mixed>> */
    private array $nodes = [];

    /** @var list<int>|null */
    private ?array $roots = null;

    /** @var list<string> */
    private array $extensionsUsed = [];

    /**
     * Add the next geometry to this mesh.
     */
    public function mesh(string $name): self
    {
        $this->current = $name;
        $this->meshes[$name] ??= ['p' => [], 'i' => []];

        return $this;
    }

    /**
     * Cut the next surfaces into squares of this size (model units), for a model not in metres.
     */
    public function cellSize(float $size): self
    {
        $this->cell = $size;

        return $this;
    }

    /**
     * A level surface facing up at height $y.
     */
    public function floor(float $x0, float $z0, float $x1, float $z1, float $y): self
    {
        return $this->grid($x0, $z0, $x1, $z1, fn (float $x, float $z): array => [$x, $y, $z], false);
    }

    /**
     * A level surface facing down at height $y (a ceiling, the underside of a slab).
     */
    public function ceiling(float $x0, float $z0, float $x1, float $z1, float $y): self
    {
        return $this->grid($x0, $z0, $x1, $z1, fn (float $x, float $z): array => [$x, $y, $z], true);
    }

    /**
     * An upright wall from ($x0, $z0) to ($x1, $z1) between two heights.
     */
    public function wall(float $x0, float $z0, float $x1, float $z1, float $bottom, float $top): self
    {
        $length = hypot($x1 - $x0, $z1 - $z0);

        return $this->grid(0, $bottom, $length, $top, fn (float $s, float $h): array => [$x0 + ($x1 - $x0) * $s / $length, $h, $z0 + ($z1 - $z0) * $s / $length], false);
    }

    /**
     * Four walls around a rectangle.
     */
    public function room(float $x0, float $z0, float $x1, float $z1, float $bottom, float $top): self
    {
        return $this->wall($x0, $z0, $x1, $z0, $bottom, $top)->wall($x1, $z0, $x1, $z1, $bottom, $top)
            ->wall($x1, $z1, $x0, $z1, $bottom, $top)->wall($x0, $z1, $x0, $z0, $bottom, $top);
    }

    /**
     * A node; returns its index. $transform holds glTF's translation, rotation, scale or matrix.
     *
     * @param  array<string, mixed>  $transform
     * @param  list<int>  $children
     */
    public function node(?string $mesh, array $transform = [], array $children = []): int
    {
        $node = $transform;
        if ($mesh !== null) {
            $node['mesh'] = array_search($mesh, array_keys($this->meshes), true);
        }
        if ($children !== []) {
            $node['children'] = $children;
        }
        $this->nodes[] = $node;

        return count($this->nodes) - 1;
    }

    /**
     * @param  list<int>  $roots
     */
    public function scene(array $roots): self
    {
        $this->roots = $roots;

        return $this;
    }

    public function requireExtension(string $name): self
    {
        $this->extensionsUsed[] = $name;

        return $this;
    }

    public function triangleCount(): int
    {
        return array_sum(array_map(fn (array $mesh): int => intdiv(count($mesh['i']), 3), $this->meshes));
    }

    public function bytes(): string
    {
        $nodes = $this->nodes;
        $roots = $this->roots;
        if ($nodes === []) {
            foreach (array_keys($this->meshes) as $index => $name) {
                $nodes[] = ['name' => $name, 'mesh' => $index];
            }
            $roots = array_keys($nodes);
        }

        $bin = '';
        $views = [];
        $accessors = [];
        $add = function (string $bytes, ?int $target = null) use (&$bin, &$views): int {
            $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
            $views[] = array_filter(['buffer' => 0, 'byteOffset' => strlen($bin), 'byteLength' => strlen($bytes), 'target' => $target], fn (mixed $v): bool => $v !== null);
            $bin .= $bytes;

            return count($views) - 1;
        };

        $meshes = [];
        foreach ($this->meshes as $name => $mesh) {
            $p = $mesh['p'];
            $count = intdiv(count($p), 3);
            $min = [INF, INF, INF];
            $max = [-INF, -INF, -INF];
            $uv = [];
            for ($v = 0; $v < $count; $v++) {
                for ($c = 0; $c < 3; $c++) {
                    $min[$c] = min($min[$c], $p[$v * 3 + $c]);
                    $max[$c] = max($max[$c], $p[$v * 3 + $c]);
                }
                array_push($uv, $p[$v * 3] / 10, $p[$v * 3 + 2] / 10);
            }
            $wide = $count > 65535;
            $accessors[] = ['bufferView' => $add(pack('g*', ...$p), 34962), 'componentType' => 5126, 'count' => $count, 'type' => 'VEC3', 'min' => $min, 'max' => $max];
            $accessors[] = ['bufferView' => $add(pack('g*', ...$uv), 34962), 'componentType' => 5126, 'count' => $count, 'type' => 'VEC2'];
            $accessors[] = ['bufferView' => $add(pack($wide ? 'V*' : 'v*', ...$mesh['i']), 34963), 'componentType' => $wide ? 5125 : 5123, 'count' => count($mesh['i']), 'type' => 'SCALAR'];
            $base = count($accessors) - 3;
            $meshes[] = ['name' => $name, 'primitives' => [['attributes' => ['POSITION' => $base, 'TEXCOORD_0' => $base + 1], 'indices' => $base + 2, 'material' => 0]]];
        }
        $image = $add((string) base64_decode(self::PNG));

        $json = [
            'asset' => ['version' => '2.0', 'generator' => 'map-service tests'],
            'scene' => 0,
            'scenes' => [['nodes' => $roots]],
            'nodes' => $nodes,
            'meshes' => $meshes,
            'materials' => [['name' => 'scan', 'pbrMetallicRoughness' => ['baseColorTexture' => ['index' => 0], 'metallicFactor' => 0], 'extras' => new \stdClass]],
            'textures' => [['source' => 0]],
            'images' => [['bufferView' => $image, 'mimeType' => 'image/png']],
            'accessors' => $accessors,
            'bufferViews' => $views,
            'buffers' => [['byteLength' => strlen($bin) + (4 - strlen($bin) % 4) % 4]],
        ];
        if ($this->extensionsUsed !== []) {
            $json['extensionsUsed'] = $this->extensionsUsed;
            $json['extensionsRequired'] = $this->extensionsUsed;
        }

        $text = (string) json_encode($json, JSON_UNESCAPED_SLASHES);
        $text .= str_repeat(' ', (4 - strlen($text) % 4) % 4);
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);

        return 'glTF'.pack('V', 2).pack('V', 12 + 8 + strlen($text) + 8 + strlen($bin))
            .pack('V', strlen($text)).'JSON'.$text
            .pack('V', strlen($bin))."BIN\0".$bin;
    }

    /**
     * A surface cut into squares of at most one cell.
     *
     * @param  callable(float, float): array{0: float, 1: float, 2: float}  $at  (s, t) => [x, y, z]
     */
    private function grid(float $s0, float $t0, float $s1, float $t1, callable $at, bool $down): self
    {
        $this->meshes[$this->current] ??= ['p' => [], 'i' => []];
        $mesh = &$this->meshes[$this->current];
        $steps = [max(1, (int) ceil(abs($s1 - $s0) / $this->cell)), max(1, (int) ceil(abs($t1 - $t0) / $this->cell))];
        for ($i = 0; $i < $steps[0]; $i++) {
            for ($j = 0; $j < $steps[1]; $j++) {
                $sa = $s0 + ($s1 - $s0) * $i / $steps[0];
                $sb = $s0 + ($s1 - $s0) * ($i + 1) / $steps[0];
                $ta = $t0 + ($t1 - $t0) * $j / $steps[1];
                $tb = $t0 + ($t1 - $t0) * ($j + 1) / $steps[1];
                $first = intdiv(count($mesh['p']), 3);
                foreach ([[$sa, $ta], [$sa, $tb], [$sb, $tb], [$sb, $ta]] as [$s, $t]) {
                    array_push($mesh['p'], ...$at($s, $t));
                }
                // (a, b, c) and (a, c, d) face up (+Y) for a floor; reversed they face down.
                $triangles = $down ? [0, 2, 1, 0, 3, 2] : [0, 1, 2, 0, 2, 3];
                foreach ($triangles as $corner) {
                    $mesh['i'][] = $first + $corner;
                }
            }
        }

        return $this;
    }
}

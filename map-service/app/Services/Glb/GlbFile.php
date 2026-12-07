<?php

namespace App\Services\Glb;

/**
 * A binary glTF 2 file read into memory: its JSON chunk, its BIN chunk, the
 * world matrix of every node of the shown scene and the values of any
 * accessor. Only what floor detection and splitting need.
 *
 * glTF is Y-up and in metres: world Y is the height (the map's z).
 */
class GlbFile
{
    /** Required extensions whose geometry PHP cannot decode or that the splitter cannot rewrite. */
    private const UNSUPPORTED_EXTENSIONS = [
        'KHR_draco_mesh_compression' => 'its meshes are Draco-compressed',
        'EXT_meshopt_compression' => 'its meshes are meshopt-compressed',
        'EXT_mesh_gpu_instancing' => 'it draws meshes with GPU instancing',
    ];

    /** Component type => [unpack code, bytes, signed range for normalisation or null]. */
    private const COMPONENTS = [
        5120 => ['C', 1, 127],
        5121 => ['C', 1, 255],
        5122 => ['v', 2, 32767],
        5123 => ['v', 2, 65535],
        5125 => ['V', 4, null],
        5126 => ['g', 4, null],
    ];

    private const COMPONENT_COUNTS = ['SCALAR' => 1, 'VEC2' => 2, 'VEC3' => 3, 'VEC4' => 4, 'MAT2' => 4, 'MAT3' => 9, 'MAT4' => 16];

    /**
     * @param  array<string, mixed>  $json  the JSON chunk as arrays, for reading
     * @param  string  $jsonText  the JSON chunk as written, for rewriting with empty objects intact
     */
    private function __construct(public readonly array $json, public readonly string $bin, public readonly string $jsonText) {}

    /**
     * Read a .glb file. A file that is not a well-formed binary glTF 2 throws.
     *
     * @throws UnsupportedGlb
     */
    public static function open(string $path): self
    {
        return self::fromBytes((string) file_get_contents($path));
    }

    /**
     * @throws UnsupportedGlb
     */
    public static function fromBytes(string $bytes): self
    {
        if (strlen($bytes) < 20 || substr($bytes, 0, 4) !== 'glTF' || unpack('V', $bytes, 4)[1] !== 2) {
            throw new UnsupportedGlb('it is not a binary glTF 2 file');
        }
        $length = min(unpack('V', $bytes, 8)[1], strlen($bytes));
        $offset = 12;
        $json = null;
        $jsonText = '';
        $bin = '';
        while ($offset + 8 <= $length) {
            $chunkLength = unpack('V', $bytes, $offset)[1];
            $chunkType = substr($bytes, $offset + 4, 4);
            if ($offset + 8 + $chunkLength > $length) {
                throw new UnsupportedGlb('a chunk runs past the end of the file');
            }
            if ($chunkType === 'JSON' && $json === null) {
                $jsonText = substr($bytes, $offset + 8, $chunkLength);
                $json = json_decode($jsonText, true);
            } elseif ($chunkType === "BIN\0" && $bin === '') {
                $bin = substr($bytes, $offset + 8, $chunkLength);
            }
            $offset += 8 + $chunkLength;
        }
        if (! is_array($json)) {
            throw new UnsupportedGlb('its JSON chunk cannot be read');
        }

        return new self($json, $bin, $jsonText);
    }

    /**
     * Why the geometry cannot be read and split, or null when it can.
     */
    public function unsupportedReason(): ?string
    {
        foreach (self::UNSUPPORTED_EXTENSIONS as $extension => $reason) {
            if (in_array($extension, $this->json['extensionsUsed'] ?? [], true)) {
                return $reason;
            }
        }
        foreach ($this->json['buffers'] ?? [] as $index => $buffer) {
            if ($index > 0 || isset($buffer['uri'])) {
                return 'its geometry is in an external or second buffer';
            }
        }
        if (($this->json['skins'] ?? []) !== []) {
            return 'it has skinned (animated) meshes';
        }
        foreach ($this->json['meshes'] ?? [] as $mesh) {
            foreach ($mesh['primitives'] ?? [] as $primitive) {
                if (($primitive['mode'] ?? 4) !== 4) {
                    return 'it has points, lines or strips instead of a triangle list';
                }
                if (isset($primitive['targets'])) {
                    return 'it has morph targets';
                }
                if (! isset($primitive['attributes']['POSITION'])) {
                    return 'a mesh has no vertex positions';
                }
            }
        }
        foreach ($this->json['accessors'] ?? [] as $accessor) {
            if (isset($accessor['sparse'])) {
                return 'it uses sparse accessors';
            }
            if (! isset(self::COMPONENTS[$accessor['componentType'] ?? 0], self::COMPONENT_COUNTS[$accessor['type'] ?? ''])) {
                return 'an accessor has an unknown type';
            }
        }

        return null;
    }

    /**
     * Every drawn mesh: the node that draws it, the mesh index and the node's
     * world matrix (column-major, as glTF writes it), for the scene the file shows.
     *
     * @return list<array{node: int, mesh: int, matrix: list<float>}>
     */
    public function meshInstances(): array
    {
        $nodes = $this->json['nodes'] ?? [];
        $scenes = $this->json['scenes'] ?? [];
        if ($scenes !== []) {
            $roots = $scenes[$this->json['scene'] ?? 0]['nodes'] ?? [];
        } else {
            $children = array_merge(...array_map(fn (array $node): array => $node['children'] ?? [], $nodes ?: [[]]));
            $roots = array_values(array_diff(array_keys($nodes), $children));
        }

        $instances = [];
        $stack = array_map(fn (int $root): array => [$root, Matrix::identity(), 0], array_reverse($roots));
        while ($stack !== []) {
            [$index, $parent, $depth] = array_pop($stack);
            $node = $nodes[$index] ?? null;
            if ($node === null || $depth > 64) {
                continue;
            }
            $world = Matrix::multiply($parent, Matrix::ofNode($node));
            if (isset($node['mesh'])) {
                $instances[] = ['node' => $index, 'mesh' => (int) $node['mesh'], 'matrix' => $world];
            }
            foreach (array_reverse($node['children'] ?? []) as $child) {
                $stack[] = [(int) $child, $world, $depth + 1];
            }
        }

        return $instances;
    }

    /**
     * The accessor's values, flat, as floats (normalised integers scaled to
     * 0..1 or -1..1 unless $normalise is false) or as integers.
     *
     * @return list<int|float>
     */
    public function values(int $accessorIndex, bool $normalise = true): array
    {
        $accessor = $this->json['accessors'][$accessorIndex];
        [$code, $bytes, $range] = self::COMPONENTS[$accessor['componentType']];
        $components = self::COMPONENT_COUNTS[$accessor['type']];
        $count = (int) $accessor['count'];
        if (! isset($accessor['bufferView'])) {
            return array_fill(0, $count * $components, 0);
        }

        [$start, $stride] = $this->layout($accessorIndex);
        $elementBytes = $bytes * $components;
        if ($stride === $elementBytes) {
            $values = array_values(unpack($code.'*', substr($this->bin, $start, $count * $elementBytes)));
        } else {
            $values = [];
            for ($i = 0; $i < $count; $i++) {
                array_push($values, ...array_values(unpack($code.$components, $this->bin, $start + $i * $stride)));
            }
        }
        if (count($values) !== $count * $components) {
            throw new UnsupportedGlb('an accessor runs past the end of its buffer');
        }

        $signed = in_array($accessor['componentType'], [5120, 5122], true);
        if ($signed) {
            $wrap = $bytes === 1 ? 256 : 65536;
            foreach ($values as $i => $value) {
                if ($value >= $wrap / 2) {
                    $values[$i] = $value - $wrap;
                }
            }
        }
        if ($normalise && ($accessor['normalized'] ?? false) && $range !== null) {
            foreach ($values as $i => $value) {
                $values[$i] = max($value / $range, -1.0);
            }
        }

        return $values;
    }

    /**
     * The raw bytes of each listed element of an accessor, padded to a
     * multiple of 4 bytes so they can be a vertex attribute of their own.
     *
     * @param  list<int>  $elements
     * @return array{bytes: string, stride: int, element: int}
     */
    public function elementBytes(int $accessorIndex, array $elements): array
    {
        $accessor = $this->json['accessors'][$accessorIndex];
        $element = self::COMPONENTS[$accessor['componentType']][1] * self::COMPONENT_COUNTS[$accessor['type']];
        $padded = (int) (ceil($element / 4) * 4);
        $padding = str_repeat("\0", $padded - $element);
        if (! isset($accessor['bufferView'])) {
            return ['bytes' => str_repeat(str_repeat("\0", $padded), count($elements)), 'stride' => $padded, 'element' => $element];
        }
        [$start, $stride] = $this->layout($accessorIndex);
        $parts = [];
        foreach ($elements as $i) {
            $parts[] = substr($this->bin, $start + $i * $stride, $element).$padding;
        }

        return ['bytes' => implode('', $parts), 'stride' => $padded, 'element' => $element];
    }

    /**
     * The triangle list of a primitive, as vertex indices (three per triangle).
     *
     * @param  array<string, mixed>  $primitive
     * @return list<int>
     */
    public function triangleIndices(array $primitive): array
    {
        $indices = isset($primitive['indices'])
            ? $this->values((int) $primitive['indices'])
            : range(0, (int) $this->json['accessors'][$primitive['attributes']['POSITION']]['count'] - 1);

        return array_slice($indices, 0, count($indices) - count($indices) % 3);
    }

    /**
     * Where an accessor's first element starts in the BIN chunk and the step between elements.
     *
     * @return array{0: int, 1: int}
     */
    private function layout(int $accessorIndex): array
    {
        $accessor = $this->json['accessors'][$accessorIndex];
        $view = $this->json['bufferViews'][$accessor['bufferView']] ?? null;
        if ($view === null || ($view['buffer'] ?? 0) !== 0) {
            throw new UnsupportedGlb('an accessor points to a missing buffer view');
        }
        $element = self::COMPONENTS[$accessor['componentType']][1] * self::COMPONENT_COUNTS[$accessor['type']];
        $start = (int) ($view['byteOffset'] ?? 0) + (int) ($accessor['byteOffset'] ?? 0);
        $stride = (int) ($view['byteStride'] ?? $element);
        if ($accessor['count'] > 0 && $start + ($accessor['count'] - 1) * $stride + $element > strlen($this->bin)) {
            throw new UnsupportedGlb('an accessor runs past the end of its buffer');
        }

        return [$start, $stride];
    }
}

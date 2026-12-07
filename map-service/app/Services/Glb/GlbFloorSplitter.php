<?php

namespace App\Services\Glb;

use stdClass;

/**
 * Cuts a scan into one .glb per storey. Every triangle goes to exactly one
 * storey, by the height of its centre in world space (StoreyDetection
 * boundaries), so the storeys together are the whole scan and each keeps its
 * original position. Nodes, transforms, materials, textures and animations
 * are kept; each storey's file holds only its own triangles and the vertices
 * they use. A wall that crosses a boundary is cut along its triangles.
 */
class GlbFloorSplitter
{
    /**
     * Write one file per storey, lowest first, to the given paths. Returns
     * the number of triangles in each.
     *
     * @param  list<string>  $paths  one per storey of $detection
     * @return list<int>
     */
    public function split(GlbFile $glb, StoreyDetection $detection, array $paths): array
    {
        $boundaries = $detection->boundaries();
        $instances = $glb->meshInstances();

        /** @var array<int, array<int, array<int, list<int>>>> $parts storey => instance => primitive => vertex indices */
        $parts = array_fill(0, count($paths), []);
        foreach ($instances as $k => $instance) {
            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] ?? [] as $pi => $primitive) {
                $p = Matrix::transformPoints($glb->values((int) $primitive['attributes']['POSITION']), $instance['matrix']);
                $indices = $glb->triangleIndices($primitive);
                for ($t = 0, $n = count($indices); $t < $n; $t += 3) {
                    [$a, $b, $c] = [$indices[$t], $indices[$t + 1], $indices[$t + 2]];
                    $storey = StoreyDetection::storeyAt(($p[$a * 3 + 1] + $p[$b * 3 + 1] + $p[$c * 3 + 1]) / 3, $boundaries);
                    $parts[$storey][$k][$pi][] = $a;
                    $parts[$storey][$k][$pi][] = $b;
                    $parts[$storey][$k][$pi][] = $c;
                }
                unset($p, $indices);
            }
        }

        $triangles = [];
        foreach ($paths as $storey => $path) {
            $triangles[] = $this->write($glb, $instances, $parts[$storey], $path);
            unset($parts[$storey]);
        }

        return $triangles;
    }

    /**
     * Write the scan with only the given triangles; returns how many there are.
     *
     * @param  list<array{node: int, mesh: int, matrix: list<float>}>  $instances
     * @param  array<int, array<int, list<int>>>  $keep  instance => primitive => vertex indices
     */
    private function write(GlbFile $glb, array $instances, array $keep, string $path): int
    {
        $doc = json_decode($glb->jsonText);
        $bin = new BinBuilder;
        $views = [];
        $accessors = [];
        $viewMap = [];
        $accessorMap = [];

        $copyView = function (int $old) use ($doc, $glb, $bin, &$views, &$viewMap): int {
            if (! isset($viewMap[$old])) {
                $view = clone $doc->bufferViews[$old];
                $view->buffer = 0;
                $view->byteOffset = $bin->add(substr($glb->bin, (int) ($view->byteOffset ?? 0), (int) $view->byteLength));
                $viewMap[$old] = count($views);
                $views[] = $view;
            }

            return $viewMap[$old];
        };

        // Accessors that are not mesh geometry (animations, for example) are kept as they are.
        $geometry = [];
        foreach ($glb->json['meshes'] ?? [] as $mesh) {
            foreach ($mesh['primitives'] ?? [] as $primitive) {
                foreach ([...array_values($primitive['attributes']), $primitive['indices'] ?? null] as $accessor) {
                    if ($accessor !== null) {
                        $geometry[(int) $accessor] = true;
                    }
                }
            }
        }
        foreach ($doc->accessors ?? [] as $old => $accessor) {
            if (isset($geometry[$old])) {
                continue;
            }
            $accessor = clone $accessor;
            if (isset($accessor->bufferView)) {
                $accessor->bufferView = $copyView((int) $accessor->bufferView);
            }
            $accessorMap[$old] = count($accessors);
            $accessors[] = $accessor;
        }
        foreach ($doc->images ?? [] as $image) {
            if (isset($image->bufferView)) {
                $image->bufferView = $copyView((int) $image->bufferView);
            }
        }
        foreach ($doc->animations ?? [] as $animation) {
            foreach ($animation->samplers ?? [] as $sampler) {
                $sampler->input = $accessorMap[$sampler->input];
                $sampler->output = $accessorMap[$sampler->output];
            }
        }

        $addView = function (string $bytes, int $target, ?int $stride = null) use ($bin, &$views): int {
            $view = (object) ['buffer' => 0, 'byteOffset' => $bin->add($bytes), 'byteLength' => strlen($bytes), 'target' => $target];
            if ($stride !== null) {
                $view->byteStride = $stride;
            }
            $views[] = $view;

            return count($views) - 1;
        };

        $meshes = [];
        $triangles = 0;
        foreach ($doc->nodes ?? [] as $node) {
            unset($node->mesh);
        }
        foreach ($instances as $k => $instance) {
            $primitives = [];
            foreach ($doc->meshes[$instance['mesh']]->primitives as $pi => $original) {
                $indices = $keep[$k][$pi] ?? [];
                if ($indices === []) {
                    continue;
                }
                $order = [];
                $remap = [];
                foreach ($indices as $i => $vertex) {
                    if (! isset($remap[$vertex])) {
                        $remap[$vertex] = count($order);
                        $order[] = $vertex;
                    }
                    $indices[$i] = $remap[$vertex];
                }

                $primitive = clone $original;
                $primitive->attributes = new stdClass;
                foreach ((array) $original->attributes as $name => $old) {
                    $element = $glb->elementBytes((int) $old, $order);
                    $accessor = clone $doc->accessors[$old];
                    unset($accessor->byteOffset, $accessor->min, $accessor->max);
                    $accessor->bufferView = $addView($element['bytes'], 34962, $element['stride'] !== $element['element'] ? $element['stride'] : null);
                    $accessor->count = count($order);
                    if ($name === 'POSITION') {
                        [$accessor->min, $accessor->max] = $this->bounds($glb->values((int) $old, false), $order);
                    }
                    $primitive->attributes->{$name} = count($accessors);
                    $accessors[] = $accessor;
                }

                $primitive->indices = count($accessors);
                $accessors[] = (object) [
                    'bufferView' => $addView($this->packIndices($indices), 34963),
                    'componentType' => 5125,
                    'count' => count($indices),
                    'type' => 'SCALAR',
                ];
                $primitives[] = $primitive;
                $triangles += intdiv(count($indices), 3);
            }
            if ($primitives !== []) {
                $mesh = clone $doc->meshes[$instance['mesh']];
                $mesh->primitives = $primitives;
                $doc->nodes[$instance['node']]->mesh = count($meshes);
                $meshes[] = $mesh;
            }
        }

        $doc->meshes = $meshes;
        $doc->accessors = $accessors;
        $doc->bufferViews = $views;
        $doc->buffers = [(object) ['byteLength' => $bin->length()]];
        foreach (['meshes', 'accessors', 'bufferViews'] as $key) {
            if ($doc->{$key} === []) {
                unset($doc->{$key});
            }
        }

        $this->writeGlb($path, (string) json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $bin);

        return $triangles;
    }

    /**
     * The per-component minimum and maximum of the listed elements of a VEC3 accessor, as stored.
     *
     * @param  list<int|float>  $values
     * @param  list<int>  $elements
     * @return array{0: list<int|float>, 1: list<int|float>}
     */
    private function bounds(array $values, array $elements): array
    {
        $min = [INF, INF, INF];
        $max = [-INF, -INF, -INF];
        foreach ($elements as $element) {
            for ($c = 0; $c < 3; $c++) {
                $value = $values[$element * 3 + $c];
                $min[$c] = min($min[$c], $value);
                $max[$c] = max($max[$c], $value);
            }
        }

        return [$min, $max];
    }

    /**
     * @param  list<int>  $indices
     */
    private function packIndices(array $indices): string
    {
        $chunks = [];
        foreach (array_chunk($indices, 65536) as $chunk) {
            $chunks[] = pack('V*', ...$chunk);
        }

        return implode('', $chunks);
    }

    private function writeGlb(string $path, string $json, BinBuilder $bin): void
    {
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);
        $binLength = $bin->length();
        $total = 12 + 8 + strlen($json) + ($binLength > 0 ? 8 + $binLength : 0);

        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException("Cannot write {$path}.");
        }
        try {
            fwrite($handle, 'glTF'.pack('V', 2).pack('V', $total).pack('V', strlen($json)).'JSON'.$json);
            if ($binLength > 0) {
                fwrite($handle, pack('V', $binLength)."BIN\0");
                $bin->writeTo($handle);
            }
        } finally {
            fclose($handle);
        }
    }
}

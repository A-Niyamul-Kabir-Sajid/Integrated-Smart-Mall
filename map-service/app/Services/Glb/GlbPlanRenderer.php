<?php

namespace App\Services\Glb;

use GdImage;
use Illuminate\Support\Str;

/**
 * Renders one top-down 2D plan PNG per floor directly from a raw .glb scan,
 * using the exact ism-mall-local-v1 coordinate frame and plan transform as
 * tools/blender/ism_map.py and EmbedController / embed.js.
 */
class GlbPlanRenderer
{
    public const RENDERER_VERSION = 1;

    public const DEFAULT_METRES_PER_PIXEL = 0.05;

    private const MAX_IMAGE_DIM_PX = 2048;

    private const MARGIN_M = 1.0;

    private const FLOOR_BAND_M = 0.30;

    private const MIN_FLOOR_NORMAL_Y = 0.75;

    private const MIN_NON_CEILING_NORMAL_Y = -0.5;

    private const SLICE_HEIGHTS_M = [0.50, 1.00, 1.50];

    /**
     * Fingerprint of the 3D geometry and elevation parameters that produced a
     * rendered 2D plan, used to detect when a floor plan is stale.
     */
    public static function modelFingerprint(string $glbAbs, float $elevationM, ?float $upperBoundaryM, bool $inconclusive): string
    {
        return sha1((string) json_encode([
            self::RENDERER_VERSION,
            is_file($glbAbs) ? (int) @filesize($glbAbs) : 0,
            is_file($glbAbs) ? (int) @filemtime($glbAbs) : 0,
            round($elevationM, 4),
            $upperBoundaryM !== null ? round($upperBoundaryM, 4) : null,
            $inconclusive,
        ]));
    }

    /**
     * Render per-floor 2D plan PNGs to $paths and return one plan metadata
     * array per floor (or null for a floor that could not be rendered).
     *
     * @param  list<float|int>  $elevations  per-floor elevation in metres, lowest first
     * @param  list<array{file: string, abs: string}>  $paths  relative and absolute PNG paths per floor
     * @return list<array<string, mixed>|null>
     */
    public function render(GlbFile $glb, StoreyDetection $detection, array $elevations, array $paths): array
    {
        $count = count($paths);
        if ($count === 0 || ! extension_loaded('gd') || $glb->unsupportedReason() !== null) {
            return array_fill(0, $count, null);
        }

        $instances = $glb->meshInstances();
        if ($instances === []) {
            return array_fill(0, $count, null);
        }

        $bounds = $this->mallBounds($glb, $instances);
        if ($bounds === null) {
            return array_fill(0, $count, null);
        }

        [$x0, $y1, $mpp, $width, $height] = $this->layout($bounds);

        $boundaries = $detection->isMultiple() ? $detection->boundaries() : [];
        $inconclusive = $detection->outcome === StoreyDetection::INCONCLUSIVE;
        $spanZ = $bounds[5] - $bounds[4];

        $sliceHeights = [];
        for ($s = 0; $s < $count; $s++) {
            $sliceHeights[$s] = $this->sliceHeightsForFloor(
                (float) ($elevations[$s] ?? 0.0),
                isset($boundaries[$s]) ? (float) $boundaries[$s] : null,
                $inconclusive,
                $bounds[4],
                $spanZ,
            );
        }

        /** @var array<int, list<array{float, float, float, float, float, float}>> $floorTris */
        $floorTris = array_fill(0, $count, []);
        /** @var array<int, list<array{float, float, float, float}>> $wallSegments */
        $wallSegments = array_fill(0, $count, []);

        foreach ($instances as $instance) {
            $mirrors = Matrix::mirrors($instance['matrix']);
            $up = $mirrors ? -1.0 : 1.0;

            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] ?? [] as $primitive) {
                $p = Matrix::transformPoints($glb->values((int) $primitive['attributes']['POSITION']), $instance['matrix']);
                $indices = $glb->triangleIndices($primitive);
                $vertices = intdiv(count($p), 3);

                for ($t = 0, $n = count($indices); $t < $n; $t += 3) {
                    [$ia, $ib, $ic] = [$indices[$t], $indices[$t + 1], $indices[$t + 2]];
                    if ($ia >= $vertices || $ib >= $vertices || $ic >= $vertices) {
                        continue;
                    }
                    $a = $ia * 3;
                    $b = $ib * 3;
                    $c = $ic * 3;

                    $ux = $p[$b] - $p[$a];
                    $uy = $p[$b + 1] - $p[$a + 1];
                    $uz = $p[$b + 2] - $p[$a + 2];
                    $vx = $p[$c] - $p[$a];
                    $vy = $p[$c + 1] - $p[$a + 1];
                    $vz = $p[$c + 2] - $p[$a + 2];
                    $nx = $uy * $vz - $uz * $vy;
                    $ny = $uz * $vx - $ux * $vz;
                    $nz = $ux * $vy - $uy * $vx;
                    $length = sqrt($nx * $nx + $ny * $ny + $nz * $nz);
                    if ($length <= 0.0) {
                        continue;
                    }
                    $facing = $up * $ny / $length;
                    if ($facing <= self::MIN_NON_CEILING_NORMAL_Y) {
                        continue;
                    }

                    $ax = (float) $p[$a];
                    $ay = -(float) $p[$a + 2];
                    $az = (float) $p[$a + 1];
                    $bx = (float) $p[$b];
                    $by = -(float) $p[$b + 2];
                    $bz = (float) $p[$b + 1];
                    $cx = (float) $p[$c];
                    $cy = -(float) $p[$c + 2];
                    $cz = (float) $p[$c + 1];

                    $centZ = ($az + $bz + $cz) / 3.0;
                    $s = $boundaries === [] ? 0 : min($count - 1, StoreyDetection::storeyAt($centZ, $boundaries));

                    $isFloor = false;
                    if ($facing >= self::MIN_FLOOR_NORMAL_Y) {
                        if ($inconclusive) {
                            $isFloor = $spanZ <= 1.5 || $centZ <= $bounds[4] + 0.75 * $spanZ;
                        } else {
                            $e = (float) ($elevations[$s] ?? 0.0);
                            $isFloor = abs($centZ - $e) <= self::FLOOR_BAND_M;
                        }
                    }

                    if ($isFloor) {
                        $floorTris[$s][] = [
                            ($ax - $x0) / $mpp, ($y1 - $ay) / $mpp,
                            ($bx - $x0) / $mpp, ($y1 - $by) / $mpp,
                            ($cx - $x0) / $mpp, ($y1 - $cy) / $mpp,
                        ];
                    }

                    $triMinZ = min($az, $bz, $cz);
                    $triMaxZ = max($az, $bz, $cz);
                    if ($triMaxZ - $triMinZ > 0.01) {
                        foreach ($sliceHeights[$s] as $h) {
                            if ($triMinZ <= $h && $triMaxZ >= $h) {
                                $seg = $this->sliceTriangle($ax, $ay, $az, $bx, $by, $bz, $cx, $cy, $cz, $h);
                                if ($seg !== null) {
                                    $wallSegments[$s][] = [
                                        ($seg[0] - $x0) / $mpp, ($y1 - $seg[1]) / $mpp,
                                        ($seg[2] - $x0) / $mpp, ($y1 - $seg[3]) / $mpp,
                                    ];
                                }
                            }
                        }
                    }
                }
                unset($p, $indices);
            }
        }

        $results = [];
        for ($s = 0; $s < $count; $s++) {
            $ok = $this->writePng($paths[$s]['abs'], $width, $height, $floorTris[$s], $wallSegments[$s]);
            unset($floorTris[$s], $wallSegments[$s]);
            $results[] = $ok ? $this->planMetadata($paths[$s]['file'], $width, $height, $mpp, $x0, $y1) : null;
        }

        return $results;
    }

    /**
     * Render aligned per-floor 2D plan PNGs directly from already-split floor
     * `.glb` models, sharing one consistent XY coordinate frame across floors.
     *
     * @param  list<array{glb_abs: string, elevation_m: float, upper_boundary_m: ?float, inconclusive: bool, file: string, abs: string, fingerprint: string}>  $floorSpecs
     * @return list<array<string, mixed>|null>
     */
    public function renderFloorModels(array $floorSpecs): array
    {
        $count = count($floorSpecs);
        if ($count === 0 || ! extension_loaded('gd')) {
            return array_fill(0, $count, null);
        }

        $minX = INF;
        $minY = INF;
        $maxX = -INF;
        $maxY = -INF;
        $minZ = INF;
        $maxZ = -INF;
        /** @var array<int, array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}|null> $floorBounds */
        $floorBounds = [];

        foreach ($floorSpecs as $i => $spec) {
            $floorBounds[$i] = null;
            if (! is_file($spec['glb_abs'])) {
                continue;
            }
            try {
                $glb = GlbFile::open($spec['glb_abs']);
                if ($glb->unsupportedReason() !== null) {
                    continue;
                }
                $instances = $glb->meshInstances();
                if ($instances === []) {
                    continue;
                }
                $b = $this->mallBounds($glb, $instances);
                unset($glb, $instances);
                if ($b === null) {
                    continue;
                }
                $floorBounds[$i] = $b;
                $minX = min($minX, $b[0]);
                $minY = min($minY, $b[1]);
                $maxX = max($maxX, $b[2]);
                $maxY = max($maxY, $b[3]);
                $minZ = min($minZ, $b[4]);
                $maxZ = max($maxZ, $b[5]);
            } catch (\Throwable) {
                continue;
            }
        }

        if (! is_finite($minX) || ! is_finite($minY) || ! is_finite($maxX) || ! is_finite($maxY)) {
            return array_fill(0, $count, null);
        }

        [$x0, $y1, $mpp, $width, $height] = $this->layout([$minX, $minY, $maxX, $maxY, $minZ, $maxZ]);

        $results = [];
        foreach ($floorSpecs as $i => $spec) {
            $b = $floorBounds[$i] ?? null;
            if ($b === null) {
                $results[] = null;

                continue;
            }

            try {
                $glb = GlbFile::open($spec['glb_abs']);
                $instances = $glb->meshInstances();
                $spanZ = $b[5] - $b[4];
                $sliceHeights = $this->sliceHeightsForFloor(
                    $spec['elevation_m'],
                    $spec['upper_boundary_m'],
                    $spec['inconclusive'],
                    $b[4],
                    $spanZ,
                );

                $floorTris = [];
                $lowFallbackTris = [];
                $wallSegments = [];

                foreach ($instances as $instance) {
                    $up = Matrix::mirrors($instance['matrix']) ? -1.0 : 1.0;

                    foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] ?? [] as $primitive) {
                        $p = Matrix::transformPoints($glb->values((int) $primitive['attributes']['POSITION']), $instance['matrix']);
                        $indices = $glb->triangleIndices($primitive);
                        $vertices = intdiv(count($p), 3);

                        for ($t = 0, $n = count($indices); $t < $n; $t += 3) {
                            [$ia, $ib, $ic] = [$indices[$t], $indices[$t + 1], $indices[$t + 2]];
                            if ($ia >= $vertices || $ib >= $vertices || $ic >= $vertices) {
                                continue;
                            }
                            $a = $ia * 3;
                            $bIdx = $ib * 3;
                            $cIdx = $ic * 3;

                            $ux = $p[$bIdx] - $p[$a];
                            $uy = $p[$bIdx + 1] - $p[$a + 1];
                            $uz = $p[$bIdx + 2] - $p[$a + 2];
                            $vx = $p[$cIdx] - $p[$a];
                            $vy = $p[$cIdx + 1] - $p[$a + 1];
                            $vz = $p[$cIdx + 2] - $p[$a + 2];
                            $nx = $uy * $vz - $uz * $vy;
                            $ny = $uz * $vx - $ux * $vz;
                            $nz = $ux * $vy - $uy * $vx;
                            $length = sqrt($nx * $nx + $ny * $ny + $nz * $nz);
                            if ($length <= 0.0) {
                                continue;
                            }
                            $facing = $up * $ny / $length;
                            if ($facing <= self::MIN_NON_CEILING_NORMAL_Y) {
                                continue;
                            }

                            $ax = (float) $p[$a];
                            $ay = -(float) $p[$a + 2];
                            $az = (float) $p[$a + 1];
                            $bx = (float) $p[$bIdx];
                            $by = -(float) $p[$bIdx + 2];
                            $bz = (float) $p[$bIdx + 1];
                            $cx = (float) $p[$cIdx];
                            $cy = -(float) $p[$cIdx + 2];
                            $cz = (float) $p[$cIdx + 1];

                            if ($facing >= self::MIN_FLOOR_NORMAL_Y) {
                                $centZ = ($az + $bz + $cz) / 3.0;
                                $triPx = [
                                    ($ax - $x0) / $mpp, ($y1 - $ay) / $mpp,
                                    ($bx - $x0) / $mpp, ($y1 - $by) / $mpp,
                                    ($cx - $x0) / $mpp, ($y1 - $cy) / $mpp,
                                ];

                                if ($spec['inconclusive']) {
                                    if ($spanZ <= 1.5 || $centZ <= $b[4] + 0.75 * $spanZ) {
                                        $floorTris[] = $triPx;
                                    }
                                } elseif (abs($centZ - $spec['elevation_m']) <= self::FLOOR_BAND_M) {
                                    $floorTris[] = $triPx;
                                } elseif ($centZ <= $b[4] + 0.45) {
                                    $lowFallbackTris[] = $triPx;
                                }
                            }

                            $triMinZ = min($az, $bz, $cz);
                            $triMaxZ = max($az, $bz, $cz);
                            if ($triMaxZ - $triMinZ > 0.01) {
                                foreach ($sliceHeights as $h) {
                                    if ($triMinZ <= $h && $triMaxZ >= $h) {
                                        $seg = $this->sliceTriangle($ax, $ay, $az, $bx, $by, $bz, $cx, $cy, $cz, $h);
                                        if ($seg !== null) {
                                            $wallSegments[] = [
                                                ($seg[0] - $x0) / $mpp, ($y1 - $seg[1]) / $mpp,
                                                ($seg[2] - $x0) / $mpp, ($y1 - $seg[3]) / $mpp,
                                            ];
                                        }
                                    }
                                }
                            }
                        }
                        unset($p, $indices);
                    }
                }
                unset($glb, $instances);

                if ($floorTris === [] && $lowFallbackTris !== []) {
                    $floorTris = $lowFallbackTris;
                }
                unset($lowFallbackTris);

                $ok = $this->writePng($spec['abs'], $width, $height, $floorTris, $wallSegments);
                unset($floorTris, $wallSegments);

                $results[] = $ok
                    ? $this->planMetadata($spec['file'], $width, $height, $mpp, $x0, $y1, $spec['fingerprint'])
                    : null;
            } catch (\Throwable) {
                $results[] = null;
            }
        }

        return $results;
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}  $bounds
     * @return array{0: float, 1: float, 2: float, 3: int, 4: int}
     */
    private function layout(array $bounds): array
    {
        [$minX, $minY, $maxX, $maxY] = $bounds;
        $x0 = round($minX - self::MARGIN_M, 4);
        $y1 = round($maxY + self::MARGIN_M, 4);
        $spanX = max(0.5, ($maxX + self::MARGIN_M) - $x0);
        $spanY = max(0.5, $y1 - ($minY - self::MARGIN_M));

        $mpp = self::DEFAULT_METRES_PER_PIXEL;
        $maxSpan = max($spanX, $spanY);
        if ($maxSpan / $mpp > self::MAX_IMAGE_DIM_PX) {
            $mpp = round($maxSpan / self::MAX_IMAGE_DIM_PX, 4) + 0.0001;
        }

        $width = max(16, (int) ceil($spanX / $mpp));
        $height = max(16, (int) ceil($spanY / $mpp));

        return [$x0, $y1, $mpp, $width, $height];
    }

    /**
     * @return list<float>
     */
    private function sliceHeightsForFloor(float $elevationM, ?float $upperBoundaryM, bool $inconclusive, float $minZ, float $spanZ): array
    {
        if ($inconclusive) {
            return $spanZ > 0.6
                ? [$minZ + 0.25 * $spanZ, $minZ + 0.55 * $spanZ]
                : [$minZ + 0.30];
        }

        $maxAllowed = $upperBoundaryM !== null ? $upperBoundaryM - 0.05 : INF;
        $heights = array_values(array_filter(
            array_map(fn (float $offset): float => $elevationM + $offset, self::SLICE_HEIGHTS_M),
            fn (float $h): bool => $h < $maxAllowed,
        ));

        return $heights !== [] ? $heights : [$elevationM + 0.30];
    }

    /**
     * @return array<string, mixed>
     */
    private function planMetadata(string $file, int $width, int $height, float $mpp, float $x0, float $y1, ?string $fingerprint = null): array
    {
        $plan = [
            'source' => 'glb',
            'file' => $file,
            'width_px' => $width,
            'height_px' => $height,
            'pixel_origin_x' => 0,
            'pixel_origin_y' => 0,
            'metres_per_pixel' => $mpp,
            'rotation_deg' => 0,
            'world_origin_x_m' => $x0,
            'world_origin_y_m' => $y1,
        ];
        if ($fingerprint !== null) {
            $plan['model_fingerprint'] = $fingerprint;
        }

        return $plan;
    }

    /**
     * @param  list<array{node: int, mesh: int, matrix: list<float>}>  $instances
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}|null
     */
    private function mallBounds(GlbFile $glb, array $instances): ?array
    {
        $minX = INF;
        $minY = INF;
        $maxX = -INF;
        $maxY = -INF;
        $minZ = INF;
        $maxZ = -INF;
        $found = false;

        foreach ($instances as $instance) {
            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] ?? [] as $primitive) {
                $p = Matrix::transformPoints($glb->values((int) $primitive['attributes']['POSITION']), $instance['matrix']);
                for ($i = 0, $n = count($p); $i < $n; $i += 3) {
                    $x = (float) $p[$i];
                    $y = -(float) $p[$i + 2];
                    $z = (float) $p[$i + 1];
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                    $minZ = min($minZ, $z);
                    $maxZ = max($maxZ, $z);
                    $found = true;
                }
                unset($p);
            }
        }

        return $found ? [$minX, $minY, $maxX, $maxY, $minZ, $maxZ] : null;
    }

    /**
     * Intersect a triangle with the horizontal plane z = $h, returning the
     * 2D mall segment [x1, y1, x2, y2] or null when it does not cross cleanly.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function sliceTriangle(
        float $ax, float $ay, float $az,
        float $bx, float $by, float $bz,
        float $cx, float $cy, float $cz,
        float $h,
    ): ?array {
        $pts = [];
        $edges = [
            [$ax, $ay, $az, $bx, $by, $bz],
            [$bx, $by, $bz, $cx, $cy, $cz],
            [$cx, $cy, $cz, $ax, $ay, $az],
        ];
        foreach ($edges as [$x1, $y1, $z1, $x2, $y2, $z2]) {
            $d1 = $z1 - $h;
            $d2 = $z2 - $h;
            if (($d1 > 0 && $d2 > 0) || ($d1 < 0 && $d2 < 0)) {
                continue;
            }
            if (abs($z2 - $z1) < 1e-9) {
                continue;
            }
            $t = ($h - $z1) / ($z2 - $z1);
            if ($t < -1e-6 || $t > 1 + 1e-6) {
                continue;
            }
            $t = max(0.0, min(1.0, $t));
            $px = $x1 + $t * ($x2 - $x1);
            $py = $y1 + $t * ($y2 - $y1);
            $dup = false;
            foreach ($pts as [$ex, $ey]) {
                if (hypot($px - $ex, $py - $ey) < 1e-5) {
                    $dup = true;
                    break;
                }
            }
            if (! $dup) {
                $pts[] = [$px, $py];
            }
        }

        if (count($pts) < 2) {
            return null;
        }

        return [$pts[0][0], $pts[0][1], $pts[1][0], $pts[1][1]];
    }

    /**
     * @param  list<array{float, float, float, float, float, float}>  $floorTris
     * @param  list<array{float, float, float, float}>  $wallSegments
     */
    private function writePng(string $path, int $width, int $height, array $floorTris, array $wallSegments): bool
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $im = imagecreatetruecolor($width, $height);
        if (! $im instanceof GdImage) {
            return false;
        }

        $tmp = $path.'.tmp.'.Str::random(6);

        try {
            imagealphablending($im, false);
            $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
            imagefill($im, 0, 0, $transparent);
            imagealphablending($im, true);
            imagesavealpha($im, true);

            $floorColour = imagecolorallocate($im, 244, 241, 234);
            $wallColour = imagecolorallocate($im, 58, 63, 71);

            foreach ($floorTris as $tri) {
                $pts = [
                    (int) round($tri[0]), (int) round($tri[1]),
                    (int) round($tri[2]), (int) round($tri[3]),
                    (int) round($tri[4]), (int) round($tri[5]),
                ];
                imagefilledpolygon($im, $pts, $floorColour);
                imageline($im, $pts[0], $pts[1], $pts[2], $pts[3], $floorColour);
                imageline($im, $pts[2], $pts[3], $pts[4], $pts[5], $floorColour);
                imageline($im, $pts[4], $pts[5], $pts[0], $pts[1], $floorColour);
            }

            imagesetthickness($im, 2);
            foreach ($wallSegments as $seg) {
                imageline(
                    $im,
                    (int) round($seg[0]), (int) round($seg[1]),
                    (int) round($seg[2]), (int) round($seg[3]),
                    $wallColour,
                );
            }
            imagesetthickness($im, 1);

            if (! imagepng($im, $tmp, 6)) {
                @unlink($tmp);

                return false;
            }

            if (! @rename($tmp, $path)) {
                @unlink($tmp);

                return false;
            }

            return true;
        } finally {
            imagedestroy($im);
        }
    }
}

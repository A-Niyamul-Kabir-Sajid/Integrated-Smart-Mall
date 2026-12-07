<?php

namespace App\Services\Glb;

/**
 * Finds the storeys of a raw .glb scan from its geometry.
 *
 * Every triangle is taken in world space (node transforms applied; glTF is
 * Y-up and in metres, so world Y is the height). A triangle that faces up and
 * lies within 15° of level is "floor-like"; its area is added to a histogram
 * of heights in 5 cm bins. A storey is a height where a lot of floor-like
 * area gathers within ±15 cm, has walls or other upright geometry above it,
 * and lies at least 2.2 m from every other storey. The largest such surfaces
 * are taken first. Because it measures area at one height, it is not fooled by
 * - ceilings and the underside of slabs: they face down;
 * - tabletops, shelves, stair treads and landings: they are small next to a
 *   floor (under a quarter of the largest storey) or too close to one;
 * - ramps: their area is spread over many heights;
 * - a roof seen from above: nothing upright stands on it.
 * It assumes neither a number of storeys nor equal storey heights. A missing
 * staircase does not matter: storeys are found from their floors alone.
 *
 * The method is deterministic. When the evidence is weak it reports
 * "inconclusive" with the reason instead of guessing.
 */
class StoreyDetector
{
    public const METHOD = 'upward-surface histogram v1';

    /** Height histogram bin (m). */
    private const BIN_M = 0.05;

    /** A scanned floor is about this thick around its height: noise and slight slopes (m). */
    private const BAND_BINS = 3;

    /** Cosine of 15°: a triangle this close to level, facing up, is floor-like. */
    private const FLAT_COS = 0.9659;

    /** A triangle steeper than 60° (|normal·up| < 0.5) is upright: walls, doors, columns. */
    private const UPRIGHT_COS = 0.5;

    /** The least floor-to-floor height of two storeys: 2 m of headroom and a slab (m). */
    private const MIN_STOREY_GAP_M = 2.2;

    /** Two surfaces closer than this are one floor seen twice, not two (m). */
    private const SAME_SURFACE_M = 0.6;

    /** A storey's floor covers at least this much (m²). */
    private const MIN_LEVEL_AREA_M2 = 3.0;

    /** ...and at least this share of the largest storey's floor. */
    private const MIN_LEVEL_SHARE = 0.25;

    /** A rival surface this large and 0.6 to 2.2 m from a storey makes the result ambiguous (split level, mezzanine). */
    private const AMBIGUOUS_SHARE = 0.6;

    /** The storeys must hold at least this share of all floor-like area. */
    private const MIN_EXPLAINED_SHARE = 0.4;

    /** Upright area between 0.3 m and 2 m above a storey, as a share of its floor area. */
    private const MIN_HEADROOM_SHARE = 0.1;

    public function detect(GlbFile $glb): StoreyDetection
    {
        $reason = $glb->unsupportedReason();
        if ($reason !== null) {
            return StoreyDetection::inconclusive($reason);
        }

        if ($glb->meshInstances() === []) {
            return StoreyDetection::inconclusive('it has no meshes');
        }

        try {
            [$flat, $flatHeight, $upright, $totalFlat] = $this->histograms($glb);
        } catch (UnsupportedGlb $error) {
            return StoreyDetection::inconclusive($error->getMessage());
        }
        if ($totalFlat < self::MIN_LEVEL_AREA_M2) {
            return StoreyDetection::inconclusive(sprintf('too little level floor was found (%.1f m²)', $totalFlat));
        }

        $candidates = array_values(array_filter(
            $this->candidates($flat, $flatHeight),
            fn (array $candidate): bool => $this->uprightArea($upright, $candidate['elevation'] + 0.3, $candidate['elevation'] + 2.0) >= self::MIN_HEADROOM_SHARE * $candidate['area'],
        ));
        if ($candidates === []) {
            return StoreyDetection::inconclusive('no level floor has walls standing on it');
        }

        $largest = max(array_column($candidates, 'area'));
        if ($largest < self::MIN_LEVEL_AREA_M2) {
            return StoreyDetection::inconclusive(sprintf('the largest level floor is only %.1f m²', $largest));
        }

        $storeys = [];
        foreach ($candidates as $candidate) {
            if ($candidate['area'] < max(self::MIN_LEVEL_AREA_M2, self::MIN_LEVEL_SHARE * $largest)) {
                continue;
            }
            foreach ($storeys as $storey) {
                $gap = abs($candidate['elevation'] - $storey['elevation']);
                if ($gap < self::MIN_STOREY_GAP_M) {
                    if ($gap >= self::SAME_SURFACE_M && $candidate['area'] >= self::AMBIGUOUS_SHARE * $storey['area']) {
                        return StoreyDetection::inconclusive(sprintf(
                            'two large level floors are only %.2f m apart (%.2f m and %.2f m), like a split level or a mezzanine',
                            $gap, min($candidate['elevation'], $storey['elevation']), max($candidate['elevation'], $storey['elevation']),
                        ));
                    }

                    continue 2;
                }
            }
            $storeys[] = $candidate;
        }

        $explained = array_sum(array_column($storeys, 'area'));
        if ($explained < self::MIN_EXPLAINED_SHARE * $totalFlat) {
            return StoreyDetection::inconclusive(sprintf('level surfaces are spread over many heights (the clearest floors hold %d%% of them)', (int) round(100 * $explained / $totalFlat)));
        }

        $elevations = array_map(fn (array $storey): float => round($storey['elevation'], 2) + 0.0 ?: 0.0, $storeys);
        sort($elevations);

        return new StoreyDetection(count($elevations) > 1 ? StoreyDetection::MULTIPLE : StoreyDetection::SINGLE, $elevations);
    }

    /**
     * Floor-like area per height bin (and area x height, for the mean height),
     * upright area per bin, and all floor-like area.
     *
     * @return array{0: array<int, float>, 1: array<int, float>, 2: array<int, float>, 3: float}
     */
    private function histograms(GlbFile $glb): array
    {
        $flat = [];
        $flatHeight = [];
        $upright = [];
        $totalFlat = 0.0;

        foreach ($glb->meshInstances() as $instance) {
            foreach ($glb->json['meshes'][$instance['mesh']]['primitives'] ?? [] as $primitive) {
                $p = Matrix::transformPoints($glb->values((int) $primitive['attributes']['POSITION']), $instance['matrix']);
                $indices = $glb->triangleIndices($primitive);
                $up = Matrix::mirrors($instance['matrix']) ? -1.0 : 1.0;
                $vertices = intdiv(count($p), 3);

                for ($t = 0, $n = count($indices); $t < $n; $t += 3) {
                    [$a, $b, $c] = [$indices[$t], $indices[$t + 1], $indices[$t + 2]];
                    if ($a >= $vertices || $b >= $vertices || $c >= $vertices) {
                        throw new UnsupportedGlb('a triangle points past the end of its vertices');
                    }
                    [$a, $b, $c] = [$a * 3, $b * 3, $c * 3];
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
                    $area = $length / 2;
                    $height = ($p[$a + 1] + $p[$b + 1] + $p[$c + 1]) / 3;
                    $bin = (int) floor($height / self::BIN_M);
                    $facing = $up * $ny / $length;
                    if ($facing >= self::FLAT_COS) {
                        $flat[$bin] = ($flat[$bin] ?? 0.0) + $area;
                        $flatHeight[$bin] = ($flatHeight[$bin] ?? 0.0) + $area * $height;
                        $totalFlat += $area;
                    } elseif (abs($facing) < self::UPRIGHT_COS) {
                        $upright[$bin] = ($upright[$bin] ?? 0.0) + $area;
                    }
                }
            }
        }

        return [$flat, $flatHeight, $upright, $totalFlat];
    }

    /**
     * Heights where floor-like area gathers, largest first: the peak of the
     * area within ±15 cm, then the next peak at least 30 cm away, and so on.
     *
     * @param  array<int, float>  $flat
     * @param  array<int, float>  $flatHeight
     * @return list<array{elevation: float, area: float}>
     */
    private function candidates(array $flat, array $flatHeight): array
    {
        $window = [];
        foreach (array_keys($flat) as $bin) {
            for ($i = $bin - self::BAND_BINS; $i <= $bin + self::BAND_BINS; $i++) {
                $window[$i] = ($window[$i] ?? 0.0) + $flat[$bin];
            }
        }

        $candidates = [];
        while ($window !== [] && count($candidates) < 16) {
            $peak = array_search(max($window), $window, true);
            if ($window[$peak] < self::MIN_LEVEL_AREA_M2 / 2) {
                break;
            }
            $area = 0.0;
            $weighted = 0.0;
            for ($i = $peak - self::BAND_BINS; $i <= $peak + self::BAND_BINS; $i++) {
                $area += $flat[$i] ?? 0.0;
                $weighted += $flatHeight[$i] ?? 0.0;
            }
            $candidates[] = ['elevation' => $weighted / $area, 'area' => $area];
            for ($i = $peak - 2 * self::BAND_BINS; $i <= $peak + 2 * self::BAND_BINS; $i++) {
                unset($window[$i]);
            }
        }

        return $candidates;
    }

    /**
     * Upright area whose centres lie between two heights.
     *
     * @param  array<int, float>  $upright
     */
    private function uprightArea(array $upright, float $from, float $to): float
    {
        $sum = 0.0;
        foreach ($upright as $bin => $area) {
            $height = ($bin + 0.5) * self::BIN_M;
            if ($height >= $from && $height <= $to) {
                $sum += $area;
            }
        }

        return $sum;
    }
}

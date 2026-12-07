<?php

namespace App\Services;

use App\Models\MallMap;
use App\Services\Glb\GlbPlanRenderer;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Keeps each floor's 2D plan PNG automatically aligned with its 3D `.glb`
 * model so the visitor 2D viewer stays up to date after raw GLB imports,
 * older upgrades, floor edits, or replaced floor geometry.
 *
 * Authored (non-GLB) floor plans imported from prepared packages are never
 * overwritten.
 */
class FloorPlanSync
{
    private const PLAN_TRANSFORM = 'pixel (0,0) is the top-left corner of the image; x = world_origin_x_m + (px - pixel_origin_x) * metres_per_pixel; y = world_origin_y_m - (py - pixel_origin_y) * metres_per_pixel';

    private const RENDER_MEMORY = '1024M';

    public function __construct(private GlbPlanRenderer $plans) {}

    /**
     * Ensure every floor with a `.glb` model and no authored plan has an
     * up-to-date 2D plan PNG matching its current `.glb` and floor elevation.
     *
     * @param  array<string, mixed>  $package
     * @return array<string, mixed>
     */
    public function ensureUpToDate(MallMap $map, array $package): array
    {
        if (! extension_loaded('gd') || empty($package['floors']) || ! is_array($package['floors'])) {
            return $package;
        }

        $disk = Storage::disk('local');
        $boundaries = is_array($package['floor_detection']['boundaries_m'] ?? null)
            ? array_values($package['floor_detection']['boundaries_m'])
            : [];
        $inconclusive = ($package['floor_detection']['outcome'] ?? null) === 'inconclusive';

        $floors = array_values($package['floors']);
        $specs = [];
        $specFloorIndices = [];
        $needsSync = false;

        foreach ($floors as $i => $floor) {
            if (! is_array($floor)) {
                continue;
            }

            $modelFile = $floor['model']['file'] ?? null;
            if (! is_string($modelFile) || ! str_ends_with(strtolower($modelFile), '.glb')) {
                continue;
            }
            $modelRel = $map->storage_dir.'/'.$modelFile;
            if (! $disk->exists($modelRel)) {
                continue;
            }

            $existingPlan = is_array($floor['plan'] ?? null) ? $floor['plan'] : null;
            $existingPlanFile = is_string($existingPlan['file'] ?? null) ? $existingPlan['file'] : null;

            // Never overwrite an authored (non-GLB) floor plan that exists on disk.
            if ($existingPlanFile !== null && $disk->exists($map->storage_dir.'/'.$existingPlanFile) && ($existingPlan['source'] ?? null) !== 'glb') {
                continue;
            }

            $elevation = (float) ($floor['elevation_m'] ?? 0.0);
            $upperBoundary = $this->upperBoundary($floors, $boundaries, $i, $elevation);
            $glbAbs = $disk->path($modelRel);
            $fingerprint = GlbPlanRenderer::modelFingerprint($glbAbs, $elevation, $upperBoundary, $inconclusive);

            $safeCode = preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) ($floor['floor_code'] ?? 'G')) ?: 'G';
            $targetPlanFile = 'floors/'.$safeCode.'_plan.png';

            $isFresh = $existingPlan !== null
                && $existingPlanFile === $targetPlanFile
                && $disk->exists($map->storage_dir.'/'.$existingPlanFile)
                && ($existingPlan['source'] ?? null) === 'glb'
                && ($existingPlan['model_fingerprint'] ?? null) === $fingerprint;

            if (! $isFresh) {
                $needsSync = true;
            }

            $specs[] = [
                'glb_abs' => $glbAbs,
                'elevation_m' => $elevation,
                'upper_boundary_m' => $upperBoundary,
                'inconclusive' => $inconclusive,
                'file' => $targetPlanFile,
                'abs' => $disk->path($map->storage_dir.'/'.$targetPlanFile),
                'fingerprint' => $fingerprint,
            ];
            $specFloorIndices[] = $i;
        }

        if (! $needsSync || $specs === []) {
            return $package;
        }

        $this->allowRenderMemory();

        try {
            $rendered = $this->plans->renderFloorModels($specs);
        } catch (Throwable $error) {
            report($error);

            return $package;
        }

        $changed = false;
        foreach ($rendered as $idx => $plan) {
            if ($plan === null) {
                continue;
            }
            $floorIdx = $specFloorIndices[$idx];
            $package['floors'][$floorIdx]['plan'] = $plan;
            $changed = true;
        }

        if (! $changed) {
            return $package;
        }

        if (! isset($package['plan_transform'])) {
            $package['plan_transform'] = self::PLAN_TRANSFORM;
        }

        $disk->put(
            $map->storage_dir.'/map_package.json',
            (string) json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        return $package;
    }

    /**
     * @param  list<array<string, mixed>>  $floors
     * @param  list<mixed>  $boundaries
     */
    private function upperBoundary(array $floors, array $boundaries, int $index, float $elevation): ?float
    {
        if (isset($boundaries[$index]) && is_numeric($boundaries[$index])) {
            return (float) $boundaries[$index];
        }

        $next = $floors[$index + 1]['elevation_m'] ?? null;
        if (is_numeric($next) && (float) $next > $elevation + 0.5) {
            return ($elevation + (float) $next) / 2.0;
        }

        return null;
    }

    private function allowRenderMemory(): void
    {
        $current = (string) ini_get('memory_limit');
        if ($current !== '-1' && $this->bytes($current) < $this->bytes(self::RENDER_MEMORY)) {
            @ini_set('memory_limit', self::RENDER_MEMORY);
        }
    }

    private function bytes(string $limit): int
    {
        $number = (int) $limit;

        return match (strtoupper(substr(trim($limit), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}

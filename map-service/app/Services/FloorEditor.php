<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Change a floor of a map after import: its name, its code and the height of
 * its walking surface. Floor detection names floors G, F1… by their order;
 * an administrator can give them the codes the Smart Mall app uses (B1, G,
 * F1…) and their own names, and correct a height.
 *
 * The name can always change. The code and the height change only while the
 * map is a draft: apps, routes and printed QR signs use a published map's
 * floors. Everything on the floor goes with a new code (added points, drawn
 * paths, signs, the package's nodes, QR codes, doors and facilities); a new
 * height moves the points, the graph and the package's QR codes up or down
 * with the floor. The 3D model does not move, and signs stay on its walls.
 * Node codes, node names, settings and shop and facility links are by node
 * code and are not touched.
 */
class FloorEditor
{
    public const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9-]{0,19}$/';

    public const MAX_NAME = 60;

    public const MIN_ELEVATION = -100.0;

    public const MAX_ELEVATION = 1000.0;

    public function __construct(private MapEditService $edits, private FloorPlanSync $planSync) {}

    /**
     * @param  array{floor_code?: mixed, name?: mixed, elevation_m?: mixed}  $changes
     * @return array<string, mixed> the floor as the package has it now
     *
     * @throws InvalidArgumentException when the floor does not exist or a change is not allowed
     */
    public function update(MallMap $map, string $floorCode, array $changes): array
    {
        $package = $map->package();
        $index = array_search($floorCode, array_column($package['floors'], 'floor_code'), true);
        if ($index === false) {
            throw new InvalidArgumentException("This map has no floor {$floorCode}.");
        }
        $floor = $package['floors'][$index];

        $name = trim((string) ($changes['name'] ?? $floor['name'] ?? $floorCode));
        $code = trim((string) ($changes['floor_code'] ?? $floorCode));
        $elevation = $changes['elevation_m'] ?? $floor['elevation_m'];
        $this->check($package, $floorCode, $name, $code, $elevation);
        $elevation = round((float) $elevation, 2) + 0.0;

        $delta = $elevation - (float) $floor['elevation_m'];
        $codeChanged = $code !== $floorCode;
        $heightChanged = abs($delta) >= 0.005;
        $oldPlanFile = is_string($floor['plan']['file'] ?? null) ? $floor['plan']['file'] : null;
        $wasGlbPlan = ($floor['plan']['source'] ?? null) === 'glb';
        if (($codeChanged || $heightChanged) && $map->isPublished()) {
            throw new InvalidArgumentException('The code and height of a published map’s floor cannot change: apps, routes and printed QR signs use them. Change the name only, or unpublish the map first.');
        }
        if (! $codeChanged && ! $heightChanged && $name === ($floor['name'] ?? '')) {
            return $floor;
        }

        $package = $this->rewrite($package, $index, $floorCode, $code, $name, $heightChanged ? $elevation : (float) $floor['elevation_m'], $heightChanged ? $delta : 0.0, $codeChanged, $heightChanged);
        $disk = Storage::disk('local');
        $path = $map->storage_dir.'/map_package.json';
        $before = (string) $disk->get($path);

        try {
            DB::transaction(function () use ($map, $package, $floorCode, $code, $codeChanged, $heightChanged, $elevation, $disk, $path): void {
                if ($codeChanged) {
                    MapEndPoint::query()->where('mall_map_id', $map->id)->where('floor_code', $floorCode)->update(['floor_code' => $code]);
                    MapPath::query()->where('mall_map_id', $map->id)->where('floor_code', $floorCode)->update(['floor_code' => $code]);
                    $signs = DB::table('annotations')->where('mall_map_id', $map->id)->where('floor_code', $floorCode)->update(['floor_code' => $code]);
                    if ($signs > 0) {
                        // An editor that loaded the signs before must reload them.
                        MallMap::query()->whereKey($map->id)->increment('annotation_revision');
                    }
                }
                if ($heightChanged) {
                    MapEndPoint::query()->where('mall_map_id', $map->id)->where('floor_code', $code)->update(['z_m' => $elevation]);
                }
                $map->forceFill(['floor_codes' => array_column($package['floors'], 'floor_code')])->save();
                $disk->put($path, (string) json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->edits->applyAll($map, $package);
            });
        } catch (Throwable $error) {
            $disk->put($path, $before);

            throw $error;
        }

        if ($codeChanged || $heightChanged) {
            $package = $this->planSync->ensureUpToDate($map, $package);
            $newPlanFile = is_string($package['floors'][$index]['plan']['file'] ?? null) ? $package['floors'][$index]['plan']['file'] : null;
            if ($codeChanged && $wasGlbPlan && $oldPlanFile !== null && $oldPlanFile !== $newPlanFile) {
                $disk->delete($map->storage_dir.'/'.$oldPlanFile);
            }
        }

        return $package['floors'][$index];
    }

    /**
     * @param  array<string, mixed>  $package
     *
     * @throws InvalidArgumentException
     */
    private function check(array $package, string $floorCode, string $name, string $code, mixed $elevation): void
    {
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new InvalidArgumentException('Give the floor a name of 1 to '.self::MAX_NAME.' characters.');
        }
        if (! preg_match(self::CODE_PATTERN, $code)) {
            throw new InvalidArgumentException('A floor code is 1 to 20 letters, digits or hyphens, starting with a letter or digit, such as B1, G or F1.');
        }
        foreach (array_column($package['floors'], 'floor_code') as $other) {
            if ($other !== $floorCode && strcasecmp($other, $code) === 0) {
                throw new InvalidArgumentException("This map already has a floor {$other}.");
            }
        }
        if (! is_numeric($elevation) || (float) $elevation < self::MIN_ELEVATION || (float) $elevation > self::MAX_ELEVATION) {
            throw new InvalidArgumentException('The floor height is a number of metres between '.(int) self::MIN_ELEVATION.' and '.(int) self::MAX_ELEVATION.'.');
        }
    }

    /**
     * The package with the floor renamed and moved: every floor code of it in
     * nodes, lifts and stairs, QR codes, doors and facilities, and the heights
     * of its nodes and QR codes.
     *
     * @param  array<string, mixed>  $package
     * @return array<string, mixed>
     */
    private function rewrite(array $package, int $index, string $old, string $new, string $name, float $elevation, float $delta, bool $codeChanged = false, bool $heightChanged = false): array
    {
        $updated = array_merge($package['floors'][$index], ['floor_code' => $new, 'name' => $name, 'elevation_m' => $elevation]);
        if (($codeChanged || $heightChanged) && isset($updated['plan']) && is_array($updated['plan']) && ($updated['plan']['source'] ?? null) === 'glb') {
            unset($updated['plan']['model_fingerprint']);
        }
        $package['floors'][$index] = $updated;

        foreach ($package['nodes'] ?? [] as $i => $node) {
            if (($node['floor_code'] ?? null) === $old) {
                $package['nodes'][$i]['floor_code'] = $new;
                if ($delta !== 0.0 && isset($node['z_m'])) {
                    $package['nodes'][$i]['z_m'] = round((float) $node['z_m'] + $delta, 4);
                }
            }
        }
        foreach ($package['checkpoints'] ?? [] as $i => $checkpoint) {
            if (($checkpoint['floor_code'] ?? null) === $old) {
                $package['checkpoints'][$i]['floor_code'] = $new;
                if ($delta !== 0.0 && isset($checkpoint['qr']['z_m'])) {
                    $package['checkpoints'][$i]['qr']['z_m'] = round((float) $checkpoint['qr']['z_m'] + $delta, 4);
                }
            }
        }
        foreach (['shop_entrances', 'facility_anchors'] as $list) {
            foreach ($package[$list] ?? [] as $i => $item) {
                if (($item['floor_code'] ?? null) === $old) {
                    $package[$list][$i]['floor_code'] = $new;
                }
            }
        }
        foreach ($package['connectors'] ?? [] as $i => $connector) {
            foreach ($connector['stops'] ?? [] as $j => $stop) {
                if (($stop['floor_code'] ?? null) === $old) {
                    $package['connectors'][$i]['stops'][$j]['floor_code'] = $new;
                }
            }
        }
        if ($old !== $new && isset($package['scans'][$old])) {
            $scans = [];
            foreach ($package['scans'] as $key => $scan) {
                $scans[$key === $old ? $new : $key] = $scan;
            }
            $package['scans'] = $scans;
        }

        return $package;
    }
}

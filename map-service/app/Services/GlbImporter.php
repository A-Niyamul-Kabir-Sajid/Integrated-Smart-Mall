<?php

namespace App\Services;

use App\Services\Glb\GlbFile;
use App\Services\Glb\GlbFloorSplitter;
use App\Services\Glb\GlbImportResult;
use App\Services\Glb\GlbPlanRenderer;
use App\Services\Glb\StoreyDetection;
use App\Services\Glb\StoreyDetector;
use App\Services\Glb\UnsupportedGlb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Turns a raw .glb scan chosen on the Maps page into a draft map (ISM-193,
 * decision D-030) with no plan image and an empty navigation graph. Walkways,
 * points and QR codes are added afterwards in the 3D editor.
 *
 * The scan's storeys are found from its geometry (StoreyDetector). A scan
 * with several storeys is cut into one model per storey (GlbFloorSplitter),
 * floors G, F1, F2… at the heights of their floors, so the editor's floor
 * selector shows one storey at a time and "All floors" the whole scan. A scan
 * with one storey keeps its file as floor G at its floor's height. When the
 * geometry gives no reliable answer the scan is one floor G at 0 m, as before.
 * Only new imports are analysed: an existing map is never rewritten.
 *
 * The map is written as a map package and imported through the
 * PackageImporter, so it is stored and checked like any Blender package.
 */
class GlbImporter
{
    public const FLOOR_CODE = 'G';

    public const MODEL_FILE = 'floors/G_model.glb';

    /**
     * Memory for reading the largest accepted upload (64 MB): about six times
     * the file while its geometry is held as PHP arrays.
     */
    private const ANALYSIS_MEMORY = '1024M';

    /** Seconds the analysis may take; a 21 MB scan takes about 2 s. */
    private const ANALYSIS_SECONDS = 120;

    private const ORDINALS = ['First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth'];

    public function __construct(
        private PackageImporter $packages,
        private StoreyDetector $detector,
        private GlbFloorSplitter $splitter,
        private GlbPlanRenderer $plans,
    ) {}

    /**
     * The default name of a map made from $fileName: the file name without its extension.
     */
    public static function nameFrom(string $fileName): string
    {
        return Str::limit(trim((string) preg_replace('/\.glb$/i', '', basename($fileName))), 120, '');
    }

    /**
     * The floor code of the storey $index above the lowest (0 is G).
     */
    public static function floorCode(int $index): string
    {
        return $index === 0 ? self::FLOOR_CODE : 'F'.$index;
    }

    /**
     * @throws InvalidArgumentException when the file is not a binary glTF (.glb),
     *                                  or its storeys were found but their models could not be written
     */
    public function import(UploadedFile $file, string $name): GlbImportResult
    {
        $handle = fopen($file->getRealPath(), 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 12);
        if ($handle !== false) {
            fclose($handle);
        }
        if (strlen($header) < 12 || substr($header, 0, 4) !== 'glTF' || unpack('V', substr($header, 4, 4))[1] !== 2) {
            throw new InvalidArgumentException('This is not a binary glTF 2 file (.glb).');
        }

        $this->allowAnalysis();
        $folder = storage_path('app/glb-import-'.Str::random(16));
        File::ensureDirectoryExists($folder.'/floors');

        try {
            [$detection, $floors] = $this->writeModels($file->getRealPath(), $folder);
            $codes = array_column($floors, 'floor_code');
            File::put($folder.'/map_package.json', (string) json_encode(
                $this->package($file->getClientOriginalName(), $floors, $detection),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ));

            return new GlbImportResult($this->packages->import($folder, $name), $detection, $codes);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /**
     * Find the storeys and write each floor's model into $folder.
     *
     * @return array{0: StoreyDetection, 1: list<array<string, mixed>>}
     */
    private function writeModels(string $source, string $folder): array
    {
        $glb = null;
        try {
            $glb = GlbFile::open($source);
            $detection = $this->detector->detect($glb);
        } catch (UnsupportedGlb $error) {
            $detection = StoreyDetection::inconclusive($error->getMessage());
        } catch (Throwable $error) {
            report($error);
            $detection = StoreyDetection::inconclusive('the geometry could not be analysed');
        }

        if ($glb === null || ! $detection->isMultiple()) {
            $elevation = $detection->outcome === StoreyDetection::SINGLE ? $detection->elevations[0] : 0;
            $plan = $this->renderPlans($glb, $detection, [$elevation], $folder, [self::FLOOR_CODE])[0];
            unset($glb);
            File::copy($source, $folder.'/'.self::MODEL_FILE);
            if ($plan !== null) {
                $plan['source'] = 'glb';
                $plan['model_fingerprint'] = GlbPlanRenderer::modelFingerprint(
                    $folder.'/'.self::MODEL_FILE,
                    (float) $elevation,
                    null,
                    $detection->outcome === StoreyDetection::INCONCLUSIVE,
                );
            }

            return [$detection, [$this->floor(0, $elevation, ['file' => self::MODEL_FILE], $plan)]];
        }

        $codes = array_map(fn (int $index): string => self::floorCode($index), array_keys($detection->elevations));
        $files = array_map(fn (string $code): string => 'floors/'.$code.'_model.glb', $codes);
        $plans = $this->renderPlans($glb, $detection, $detection->elevations, $folder, $codes);
        $count = count($files);
        try {
            $triangles = $this->splitter->split($glb, $detection, array_map(fn (string $file): string => $folder.'/'.$file, $files));
            unset($glb);
            foreach ($files as $index => $file) {
                $part = GlbFile::open($folder.'/'.$file);
                if ($triangles[$index] < 1 || $part->unsupportedReason() !== null || $part->meshInstances() === []) {
                    throw new UnsupportedGlb("the model of floor {$this->floorCode($index)} is empty or unreadable");
                }
            }
        } catch (Throwable $error) {
            report($error);

            throw new InvalidArgumentException("The scan has {$count} floors, but their models could not be written. Nothing was imported; try again, or tell the developers.");
        }

        $boundaries = $detection->boundaries();
        $floors = [];
        foreach ($detection->elevations as $index => $elevation) {
            $plan = $plans[$index];
            if ($plan !== null) {
                $plan['source'] = 'glb';
                $plan['model_fingerprint'] = GlbPlanRenderer::modelFingerprint(
                    $folder.'/'.$files[$index],
                    (float) $elevation,
                    isset($boundaries[$index]) ? (float) $boundaries[$index] : null,
                    false,
                );
            }
            $floors[] = $this->floor($index, $elevation, ['file' => $files[$index], 'triangles' => $triangles[$index]], $plan);
        }

        return [$detection, $floors];
    }

    /**
     * Render per-floor 2D plans without failing the import if plan generation fails.
     *
     * @param  list<float|int>  $elevations
     * @param  list<string>  $codes
     * @return list<array<string, mixed>|null>
     */
    private function renderPlans(?GlbFile $glb, StoreyDetection $detection, array $elevations, string $folder, array $codes): array
    {
        if ($glb === null) {
            return array_fill(0, count($codes), null);
        }

        $paths = array_map(function (string $code) use ($folder): array {
            $file = 'floors/'.$code.'_plan.png';

            return ['file' => $file, 'abs' => $folder.'/'.$file];
        }, $codes);

        try {
            return $this->plans->render($glb, $detection, $elevations, $paths);
        } catch (Throwable $error) {
            report($error);

            return array_fill(0, count($codes), null);
        }
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, mixed>|null  $plan
     * @return array<string, mixed>
     */
    private function floor(int $index, float|int $elevation, array $model, ?array $plan = null): array
    {
        $floor = [
            'floor_code' => self::floorCode($index),
            'name' => $index === 0 ? 'Ground floor' : (self::ORDINALS[$index - 1] ?? 'Level '.$index).' floor',
            'elevation_m' => $elevation,
            'model' => $model,
        ];
        if ($plan !== null) {
            $floor['plan'] = $plan;
        }

        return $floor;
    }

    /**
     * Give the analysis of a large scan enough memory and time; never lowers a higher limit.
     */
    private function allowAnalysis(): void
    {
        $current = ini_get('memory_limit');
        if ($current !== '-1' && $this->bytes((string) $current) < $this->bytes(self::ANALYSIS_MEMORY)) {
            ini_set('memory_limit', self::ANALYSIS_MEMORY);
        }
        $seconds = (int) ini_get('max_execution_time');
        if ($seconds > 0 && $seconds < self::ANALYSIS_SECONDS) {
            set_time_limit(self::ANALYSIS_SECONDS);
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

    /**
     * A map package around the floor models, in the coordinate frame of the
     * Blender export. It records what floor detection found.
     *
     * @param  list<array<string, mixed>>  $floors
     * @return array<string, mixed>
     */
    private function package(string $sourceFile, array $floors, StoreyDetection $detection): array
    {
        $scans = [];
        foreach ($floors as $floor) {
            $scans[$floor['floor_code']] = ['source_file' => basename($sourceFile)];
        }

        return [
            'format' => 'ism-map-package',
            'format_version' => 1,
            'generated_at' => now()->toIso8601String(),
            'generator' => ['tool' => 'map-service GLB import', 'version' => '1.1.0'],
            'coordinate_frame' => 'ism-mall-local-v1: metres; right-handed; x and y horizontal, z up; yaw in degrees counterclockwise from +x about z, 0 to 360',
            'glb_axes' => 'glTF Y-up: (gltf_x, gltf_y, gltf_z) = (x, z, -y)',
            'plan_transform' => 'pixel (0,0) is the top-left corner of the image; x = world_origin_x_m + (px - pixel_origin_x) * metres_per_pixel; y = world_origin_y_m - (py - pixel_origin_y) * metres_per_pixel',
            'settings' => [],
            'floors' => $floors,
            'floor_detection' => $detection->toArray(),
            'nodes' => [],
            'edges' => [],
            'connectors' => [],
            'checkpoints' => [],
            'shop_entrances' => [],
            'facility_anchors' => [],
            'scans' => $scans,
            'stats' => ['floors' => count($floors), 'nodes' => 0, 'edges' => 0, 'checkpoints' => 0, 'shop_entrances' => 0, 'facility_anchors' => 0, 'connectors' => 0],
        ];
    }
}

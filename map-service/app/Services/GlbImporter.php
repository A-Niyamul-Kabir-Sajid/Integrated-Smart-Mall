<?php

namespace App\Services;

use App\Models\MallMap;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Turns a raw .glb scan chosen on the Maps page into a draft map (ISM-193,
 * decision D-030): one floor "G" at 0 m whose 3D model is the file, no plan
 * image and an empty navigation graph. Walkways, points and QR codes are
 * added afterwards in the 3D editor. The map is written as a one-floor map
 * package and imported through the PackageImporter, so it is stored and
 * checked like any Blender package.
 */
class GlbImporter
{
    public const FLOOR_CODE = 'G';

    public const MODEL_FILE = 'floors/G_model.glb';

    public function __construct(private PackageImporter $packages) {}

    /**
     * The default name of a map made from $fileName: the file name without its extension.
     */
    public static function nameFrom(string $fileName): string
    {
        return Str::limit(trim((string) preg_replace('/\.glb$/i', '', basename($fileName))), 120, '');
    }

    /**
     * @throws InvalidArgumentException when the file is not a binary glTF (.glb)
     */
    public function import(UploadedFile $file, string $name): MallMap
    {
        $handle = fopen($file->getRealPath(), 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 12);
        if ($handle !== false) {
            fclose($handle);
        }
        if (strlen($header) < 12 || substr($header, 0, 4) !== 'glTF' || unpack('V', substr($header, 4, 4))[1] !== 2) {
            throw new InvalidArgumentException('This is not a binary glTF 2 file (.glb).');
        }

        $folder = storage_path('app/glb-import-'.Str::random(16));
        File::ensureDirectoryExists($folder.'/floors');

        try {
            File::copy($file->getRealPath(), $folder.'/'.self::MODEL_FILE);
            File::put($folder.'/map_package.json', (string) json_encode($this->package($file->getClientOriginalName()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $this->packages->import($folder, $name);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /**
     * A one-floor map package around the model, in the coordinate frame of
     * the Blender export.
     *
     * @return array<string, mixed>
     */
    private function package(string $sourceFile): array
    {
        return [
            'format' => 'ism-map-package',
            'format_version' => 1,
            'generated_at' => now()->toIso8601String(),
            'generator' => ['tool' => 'map-service GLB import', 'version' => '1.0.0'],
            'coordinate_frame' => 'ism-mall-local-v1: metres; right-handed; x and y horizontal, z up; yaw in degrees counterclockwise from +x about z, 0 to 360',
            'glb_axes' => 'glTF Y-up: (gltf_x, gltf_y, gltf_z) = (x, z, -y)',
            'settings' => [],
            'floors' => [[
                'floor_code' => self::FLOOR_CODE,
                'name' => 'Ground floor',
                'elevation_m' => 0,
                'model' => ['file' => self::MODEL_FILE],
            ]],
            'nodes' => [],
            'edges' => [],
            'connectors' => [],
            'checkpoints' => [],
            'shop_entrances' => [],
            'facility_anchors' => [],
            'scans' => [self::FLOOR_CODE => ['source_file' => basename($sourceFile)]],
            'stats' => ['floors' => 1, 'nodes' => 0, 'edges' => 0, 'checkpoints' => 0, 'shop_entrances' => 0, 'facility_anchors' => 0, 'connectors' => 0],
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MallMap;
use App\Models\MapDisplay;
use App\Services\PackageImporter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a map's floor files and annotation images, and the pictures of the
 * Smart Mall app's ads and signs, behind temporary signed URLs (handed out
 * by the API and the admin viewer). Any origin may load them, because the
 * signature is the permission.
 */
class FileController extends Controller
{
    private const TYPES = [
        'glb' => 'model/gltf-binary',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    public function __construct(private PackageImporter $importer) {}

    public function show(MallMap $mallMap, string $path): Response
    {
        abort_if(str_contains($path, '..') || ! preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)*$#', $path), 404);

        $allowed = str_starts_with($path, 'images/') || in_array($path, $this->importer->referencedFiles($mallMap->package()), true);
        $full = $mallMap->storage_dir.'/'.$path;
        abort_unless($allowed && Storage::disk('local')->exists($full), 404);

        return $this->send($full);
    }

    /**
     * The picture of a Smart Mall app ad or sign (ISM-198), stored once for every map.
     */
    public function displayPicture(MapDisplay $mapDisplay): Response
    {
        abort_if($mapDisplay->removed_at !== null || $mapDisplay->picture_path === null || ! Storage::disk('local')->exists($mapDisplay->picture_path), 404);

        return $this->send($mapDisplay->picture_path);
    }

    private function send(string $full): Response
    {
        $extension = strtolower(pathinfo($full, PATHINFO_EXTENSION));

        return Storage::disk('local')->response($full, basename($full), [
            'Content-Type' => self::TYPES[$extension] ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

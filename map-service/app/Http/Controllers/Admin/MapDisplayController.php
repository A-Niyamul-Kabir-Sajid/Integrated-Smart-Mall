<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Services\DisplayDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The 3D editor's list of the Smart Mall app's ads and signs (ISM-198,
 * D-033): those listed on a map, placed or not. The editor places one by
 * saving an annotation that names its display_id, and unplaces it by
 * deleting that annotation; only a signed-in administrator does either.
 */
class MapDisplayController extends Controller
{
    public function __construct(private DisplayDirectory $displays) {}

    /**
     * The displays listed on the map and whether each is placed.
     */
    public function index(MallMap $mallMap): JsonResponse
    {
        return response()->json(['data' => $this->displays->list($mallMap)]);
    }
}

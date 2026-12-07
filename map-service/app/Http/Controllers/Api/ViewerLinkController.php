<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\ViewerSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * POST /api/v1/viewer-links: issues a short-lived signed launch link that opens
 * ISM Map Viewer (/viewer/index.html?map=<id>) for a Smart Mall mall admin
 * whose API key has proper map-configuration access.
 */
class ViewerLinkController extends Controller
{
    public function __construct(private ViewerSessionService $viewer) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mall_ref' => ['required_without:map_id', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'map_id' => ['required_without:mall_ref', 'nullable', 'string', 'max:40'],
            'return_url' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        if ($key->mall_id === null) {
            return response()->json([
                'message' => 'This API key is not bound to a Smart Mall mall. Set its mall ID in the map service before opening the 3D viewer.',
                'reason' => 'no_mall',
            ], 403);
        }

        if (! $this->viewer->hasConfigureAbility($key)) {
            return response()->json([
                'message' => 'This API key is read-only and does not have permission to configure maps in the 3D viewer.',
                'reason' => 'missing_ability',
            ], 403);
        }

        $map = $this->resolveTargetMap($key, $data['map_id'] ?? null, $data['mall_ref'] ?? null);
        if ($map === null) {
            return response()->json([
                'message' => 'No map granted to this API key was found for this mall.',
                'reason' => 'no_map',
            ], 404);
        }

        if ($map->shop_editor_mall_id !== null && $map->shop_editor_mall_id !== $key->mall_id) {
            return response()->json([
                'message' => 'Another mall is designated as the editor for this map in the map service.',
                'reason' => 'not_editor',
            ], 403);
        }

        try {
            $link = $this->viewer->launchLink($key, $map, $data['return_url'] ?? null);
        } catch (InvalidArgumentException $error) {
            return response()->json(['message' => $error->getMessage(), 'reason' => 'forbidden'], 403);
        }

        return response()->json(['data' => $link], 201);
    }

    private function resolveTargetMap(ApiKey $key, ?string $mapId, ?string $mallRef): ?MallMap
    {
        if (is_string($mapId) && $mapId !== '') {
            $map = MallMap::query()->whereKey($mapId)->first();

            return $map !== null && $key->allows($map) ? $map : null;
        }

        if (is_string($mallRef) && $mallRef !== '') {
            $published = MallMap::publishedFor($mallRef, $key);
            if ($published !== null) {
                return $published;
            }

            $forMall = MallMap::query()
                ->where('mall_ref', $mallRef)
                ->when(! $key->reachesEveryMap(), fn ($query) => $query->whereKey($key->grantedMapIds()))
                ->latest('updated_at')
                ->first();
            if ($forMall !== null) {
                return $forMall;
            }
        }

        return $this->viewer->configurableMapsFor($key, $mallRef)->first();
    }
}

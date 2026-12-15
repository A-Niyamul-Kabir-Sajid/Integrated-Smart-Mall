<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RouteNotPossible;
use App\Http\Controllers\Controller;
use App\Http\Requests\DistanceRequest;
use App\Models\MallMap;
use App\Services\EmbedService;
use App\Services\Routing\RoutePlanner;
use Illuminate\Http\JsonResponse;

/**
 * Walking distances from one place to many on a published map (ISM-206),
 * by map id or by the mall's published map (ability maps:read). Each
 * distance is the length of the route the routes endpoint would give.
 */
class DistanceController extends Controller
{
    public function __construct(private RoutePlanner $planner, private EmbedService $embeds) {}

    public function forMap(DistanceRequest $request, MallMap $mallMap): JsonResponse
    {
        abort_unless($mallMap->isPublished(), 404, 'Map not found.');

        return $this->answer($request, $mallMap);
    }

    public function forMall(DistanceRequest $request, string $mallRef): JsonResponse
    {
        $map = MallMap::publishedFor($mallRef, $request->attributes->get('api_key'));
        abort_if($map === null, 404, 'This mall has no published map.');

        return $this->answer($request, $map);
    }

    private function answer(DistanceRequest $request, MallMap $map): JsonResponse
    {
        try {
            $distances = $this->planner->distances(
                $map,
                (string) $request->validated('from'),
                $request->destinations(),
                $request->stepFree(),
                $request->cost(),
                $this->embeds->normaliseHiddenFloors($request->hiddenFloors()),
            );
        } catch (RouteNotPossible $error) {
            return response()->json([
                'message' => $error->getMessage(),
                'reason' => $error->reason,
                'errors' => $error->field === null ? [] : [$error->field => [$error->getMessage()]],
            ], 422);
        }

        return response()->json(['data' => $distances]);
    }
}

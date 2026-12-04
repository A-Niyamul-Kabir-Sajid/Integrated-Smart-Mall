<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\PackagePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Published maps for API clients (ability maps:read).
 */
class MapController extends Controller
{
    public function __construct(private PackagePresenter $presenter) {}

    /**
     * The published maps the calling key may use.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');
        $maps = MallMap::query()->where('status', 'published')
            ->when(! $key->reachesEveryMap(), fn ($query) => $query->whereKey($key->grantedMapIds()))
            ->withCount('annotations')->latest('updated_at')->get();

        return response()->json(['data' => $maps->map(fn (MallMap $map): array => $this->presenter->summary($map))->values()]);
    }

    public function show(MallMap $mallMap): JsonResponse
    {
        abort_unless($mallMap->isPublished(), 404, 'Map not found.');

        return response()->json($this->presenter->package($mallMap));
    }
}

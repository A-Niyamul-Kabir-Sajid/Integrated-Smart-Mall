<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\PackagePresenter;
use App\Services\ViewerSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Published maps and mall-scoped configuration updates for API clients.
 */
class MapController extends Controller
{
    public function __construct(
        private PackagePresenter $presenter,
        private ViewerSessionService $viewer,
    ) {}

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

    /**
     * Rename a map on behalf of a Smart Mall mall admin whose API key is bound
     * to the owning mall and holds map configuration/sync abilities.
     */
    public function update(Request $request, MallMap $mallMap): JsonResponse
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        if ($key->mall_id === null) {
            return response()->json([
                'message' => 'This API key is not bound to a Smart Mall mall. Set its mall ID in the map service before renaming a map.',
                'reason' => 'no_mall',
            ], 403);
        }

        if (! $this->viewer->hasConfigureAbility($key)) {
            return response()->json([
                'message' => 'This API key is read-only and does not have permission to rename maps.',
                'reason' => 'missing_ability',
            ], 403);
        }

        if (! $key->allows($mallMap)) {
            return response()->json([
                'message' => 'Map not found.',
                'reason' => 'no_map',
            ], 404);
        }

        if ($mallMap->shop_editor_mall_id !== null && $mallMap->shop_editor_mall_id !== $key->mall_id) {
            return response()->json([
                'message' => 'Another mall is designated as the editor for this map in the map service.',
                'reason' => 'not_editor',
            ], 403);
        }

        $trimmed = trim((string) $request->input('name', ''));
        $validator = Validator::make(
            ['name' => $trimmed],
            ['name' => ['required', 'string', 'max:120', Rule::unique('mall_maps', 'name')->ignore($mallMap->id)]],
            [
                'name.required' => 'Enter a name for the map.',
                'name.max' => 'Map names may be at most 120 characters.',
                'name.unique' => 'Another map already has this name.',
            ],
        );
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first('name'),
                'reason' => 'invalid_name',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $updated = DB::transaction(function () use ($mallMap, $trimmed): MallMap {
            /** @var MallMap $map */
            $map = MallMap::query()->whereKey($mallMap->id)->lockForUpdate()->firstOrFail();
            if ($map->name !== $trimmed) {
                $map->forceFill(['name' => $trimmed])->save();
            }

            return $map->loadCount('annotations');
        });

        return response()->json(['data' => $this->presenter->summary($updated)]);
    }
}

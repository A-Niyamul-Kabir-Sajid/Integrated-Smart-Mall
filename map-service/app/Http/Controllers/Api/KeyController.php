<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\MapPublisher;
use App\Services\ViewerSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/key: capability and identity check for the calling API key.
 * Returns only the caller's own metadata (never the raw key or hash, and
 * never ungranted maps), plus optional readiness for one mall slug (?mall_ref=).
 * With a slug, the key remembers it as its mall's and the maps given to the
 * key without a mall are linked to that mall first (D-037); nothing else
 * changes.
 */
class KeyController extends Controller
{
    public function __construct(private ViewerSessionService $viewer, private MapPublisher $publisher) {}

    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mall_ref' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
        ]);

        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');
        $mallRef = $validated['mall_ref'] ?? null;
        $linkedMaps = is_string($mallRef) && $mallRef !== '' ? $this->publisher->learnMallOfKey($key, $mallRef) : [];
        $reachesEveryMap = $key->reachesEveryMap();
        $grantedIds = $reachesEveryMap ? [] : $key->grantedMapIds();

        $editableMapsCount = $key->mall_id === null ? 0 : MallMap::query()
            ->where('shop_editor_mall_id', $key->mall_id)
            ->when(! $reachesEveryMap, fn ($query) => $query->whereKey($grantedIds))
            ->count();

        $configurableMaps = $this->viewer
            ->configurableMapsFor($key, is_string($mallRef) && $mallRef !== '' ? $mallRef : null)
            ->map(fn (MallMap $map): array => [
                'id' => $map->id,
                'name' => $map->name,
                'status' => $map->status,
                'floor_codes' => array_values($map->floor_codes ?? []),
                'is_shop_editor' => $key->mall_id !== null && $map->shop_editor_mall_id === $key->mall_id,
            ])
            ->values()
            ->all();

        $accessibleMaps = MallMap::query()
            ->with('floors')
            ->when(! $reachesEveryMap, fn ($query) => $query->whereKey($grantedIds))
            ->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")
            ->latest('updated_at')
            ->get()
            ->map(fn (MallMap $map): array => [
                'id' => $map->id,
                'name' => $map->name,
                'status' => $map->status,
                'mall_ref' => $map->mall_ref,
                'floor_codes' => array_values($map->floor_codes ?? []),
                'floors' => $map->floors->isNotEmpty()
                    ? $map->floors->map(fn ($floor): array => [
                        'floor_code' => $floor->floor_code,
                        'name' => $floor->name ?: $floor->floor_code,
                    ])->values()->all()
                    : array_map(fn (string $code): array => [
                        'floor_code' => $code,
                        'name' => $code,
                    ], array_values($map->floor_codes ?? [])),
                'is_shop_editor' => $key->mall_id !== null && $map->shop_editor_mall_id === $key->mall_id,
                'can_configure' => $this->viewer->canConfigureMap($key, $map),
            ])
            ->values()
            ->all();

        $data = [
            'prefix' => $key->prefix,
            'name' => $key->name,
            'mall_id' => $key->mall_id,
            'mall_ref' => $key->mall_ref,
            'linked_maps' => $linkedMaps,
            'abilities' => array_values($key->abilities),
            'allowed_origins' => $key->origins(),
            'expires_at' => $key->expires_at?->toIso8601String(),
            'map_scope' => $reachesEveryMap ? 'all' : 'granted',
            'granted_maps_count' => $reachesEveryMap ? null : count($grantedIds),
            'editable_maps_count' => $editableMapsCount,
            'can_configure_viewer' => $this->viewer->hasConfigureAbility($key),
            'configurable_maps' => $configurableMaps,
            'accessible_maps' => $accessibleMaps,
        ];

        if (is_string($mallRef) && $mallRef !== '') {
            $data['mall_map'] = $this->mallMapReadiness($key, $mallRef, $reachesEveryMap, $grantedIds);
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Visitor-map readiness for one mall slug, strictly scoped to maps this key may access.
     *
     * @param  list<string>  $grantedIds
     * @return array{mall_ref: string, status: string, visitor_ready: bool, published_map: array{id: string, name: string, is_shop_editor: bool}|null}
     */
    private function mallMapReadiness(ApiKey $key, string $mallRef, bool $reachesEveryMap, array $grantedIds): array
    {
        if (! $key->can('maps:read')) {
            return [
                'mall_ref' => $mallRef,
                'status' => 'missing_maps_read',
                'visitor_ready' => false,
                'published_map' => null,
            ];
        }

        $published = MallMap::publishedFor($mallRef, $key);
        if ($published !== null) {
            $status = $key->origins() === [] ? 'no_origins' : 'ready';

            return [
                'mall_ref' => $mallRef,
                'status' => $status,
                'visitor_ready' => $status === 'ready',
                'published_map' => [
                    'id' => $published->id,
                    'name' => $published->name,
                    'floor_codes' => array_values($published->floor_codes ?? []),
                    'is_shop_editor' => $key->mall_id !== null && $published->shop_editor_mall_id === $key->mall_id,
                ],
            ];
        }

        $hasAccessibleDraft = MallMap::query()
            ->where('mall_ref', $mallRef)
            ->where('status', '!=', 'published')
            ->when(! $reachesEveryMap, fn ($query) => $query->whereKey($grantedIds))
            ->exists();

        return [
            'mall_ref' => $mallRef,
            'status' => $hasAccessibleDraft ? 'draft_only' : 'no_published_map',
            'visitor_ready' => false,
            'published_map' => null,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Exceptions\RouteNotPossible;
use App\Http\Requests\RouteRequest;
use App\Models\Annotation;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\Availability;
use App\Services\EmbedService;
use App\Services\EntranceShops;
use App\Services\FacilityDirectory;
use App\Services\PackagePresenter;
use App\Services\Routing\PlaceResolver;
use App\Services\Routing\RouteGraph;
use App\Services\Routing\RoutePlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * The embedded map page (opened from a signed link) and the JSON calls it
 * makes: the map data, routes and a link to the AR directions page; and the
 * AR directions page itself (ISM-65), which uses the same data and routes.
 */
class EmbedController extends Controller
{
    public function __construct(
        private EmbedService $embeds,
        private PackagePresenter $presenter,
        private RoutePlanner $planner,
        private PlaceResolver $places,
        private Availability $availability,
        private EntranceShops $entranceShops,
        private FacilityDirectory $facilities,
    ) {}

    public function show(Request $request, MallMap $mallMap): Response
    {
        $key = ApiKey::query()->find($request->query('key'));
        if ($key === null || ! $key->isActive() || ! $key->can('maps:read') || $key->origins() === []) {
            return response()->view('embed.unavailable', ['message' => 'This map link is no longer valid.'], 403);
        }
        if (! $mallMap->isPublished()) {
            return response()->view('embed.unavailable', ['message' => 'This map is not available right now.'], 404)
                ->header('Content-Security-Policy', $this->embeds->contentSecurityPolicy($key));
        }

        $hiddenFloors = $this->embeds->normaliseHiddenFloors((array) $request->query('hf', []));
        if ($hiddenFloors !== [] && $this->embeds->visibleFloorCodes($mallMap, $hiddenFloors) === []) {
            return response()->view('embed.unavailable', ['message' => 'No floors of this map are available to visitors right now.'], 404)
                ->header('Content-Security-Policy', $this->embeds->contentSecurityPolicy($key));
        }

        $lang = in_array($request->query('lang'), EmbedService::LANGUAGES, true) ? (string) $request->query('lang') : 'en';
        $config = [
            'mapId' => $mallMap->id,
            'token' => $this->embeds->token($key, $mallMap, $hiddenFloors),
            'dataUrl' => route('embed.data', $mallMap),
            'routeUrl' => route('embed.route', $mallMap),
            'arLinkUrl' => route('embed.ar-link', $mallMap),
            'from' => is_string($request->query('from')) ? $request->query('from') : null,
            'to' => array_values(array_filter((array) $request->query('to', []), 'is_string')),
            'stepFree' => $request->boolean('step_free'),
            'cost' => $request->query('cost') === 'distance' ? 'distance' : 'time',
            'lang' => $lang,
            'origins' => $key->origins(),
        ];

        $nonce = base64_encode(random_bytes(18));

        return response()
            ->view('embed.show', ['config' => $config, 'lang' => $lang, 'map' => $mallMap, 'nonce' => $nonce])
            ->header('Content-Security-Policy', $this->embeds->contentSecurityPolicy($key, $nonce))
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    public function data(Request $request, MallMap $mallMap): JsonResponse
    {
        /** @var array{key: ApiKey, map: MallMap, hidden_floors?: list<string>} $session */
        $session = $request->attributes->get('embed', []);
        $hiddenFloors = $this->embeds->normaliseHiddenFloors($session['hidden_floors'] ?? []);
        $isFloorVisible = fn (string $floorCode): bool => ! EmbedService::isFloorHidden($floorCode, $hiddenFloors);
        $hideUnlinked = (bool) $mallMap->hide_unlinked_items;

        $package = $this->presenter->package($mallMap);
        $nodeCodes = DB::table('map_nodes')->where('mall_map_id', $mallMap->id)->pluck('node_code', 'id');
        $nodeFloors = DB::table('map_nodes')->where('mall_map_id', $mallMap->id)->pluck('floor_code', 'id');

        $edges = [];
        foreach (DB::table('map_edges')->where('mall_map_id', $mallMap->id)->whereNull('map_connector_id')->orderBy('id')->get() as $edge) {
            $fromFloor = (string) ($nodeFloors[$edge->from_node_id] ?? '');
            $toFloor = (string) ($nodeFloors[$edge->to_node_id] ?? '');
            if (! $isFloorVisible($fromFloor) || ! $isFloorVisible($toFloor)) {
                continue;
            }
            $pair = [$nodeCodes[$edge->from_node_id], $nodeCodes[$edge->to_node_id]];
            sort($pair);
            $id = implode('|', $pair);
            if (! isset($edges[$id]) || $edge->status === 'closed') {
                $edges[$id] = [$pair[0], $pair[1], $fromFloor, $edge->status];
            }
        }

        // Visitors see only what is shown now: hidden floors, hidden signs and doors, and closed ones hidden when closed, are left out.
        // When hide_unlinked_items is enabled on the map, unlinked map-only shop signs are hidden too.
        $signs = $mallMap->annotations()->with('mallMap')->where('kind', 'shop_sign')->whereNotNull('unit_code')->get()
            ->filter(fn (Annotation $sign): bool => $isFloorVisible((string) $sign->floor_code)
                && (! $hideUnlinked || $sign->map_shop_id !== null || $sign->map_display_id !== null)
                && $this->availability->state($mallMap, $sign->hidden, $sign->when_closed, $sign->schedule)['visible'])
            ->mapWithKeys(fn (Annotation $sign): array => [$sign->unit_code => $sign->text]);
        $states = $this->availability->nodeStates($mallMap);
        $labels = [];
        $label = function (int $nodeId, string $text) use ($nodeCodes, $nodeFloors, $states, $isFloorVisible, &$labels): void {
            $floor = (string) ($nodeFloors[$nodeId] ?? '');
            if (! $isFloorVisible($floor)) {
                return;
            }
            $code = $nodeCodes[$nodeId];
            if ($states[$code]['visible'] ?? true) {
                $labels[$code] = $text;
            }
        };
        // A door of a synced shop shows the shop's name; when hide_unlinked_items is enabled, unlinked doors and map-only facilities are hidden.
        $shops = $this->entranceShops->byNodeId($mallMap);
        foreach (DB::table('map_shop_entrances')->where('mall_map_id', $mallMap->id)->get() as $entrance) {
            $shopName = ($shops[(int) $entrance->map_node_id] ?? null)?->name;
            $text = $hideUnlinked
                ? $shopName
                : ($shopName ?? ($entrance->unit_code === null ? null : ($signs[$entrance->unit_code] ?? $entrance->unit_code)));
            if ($text !== null) {
                $label((int) $entrance->map_node_id, $text);
            }
        }
        if (! $hideUnlinked) {
            foreach (DB::table('map_facility_anchors')->where('mall_map_id', $mallMap->id)->get() as $facility) {
                $label($facility->map_node_id, $facility->facility_name);
            }
        }
        // A Smart Mall app facility placed on its floor (ISM-94, D-033).
        foreach ($this->facilities->placed($mallMap) as $placed) {
            $label($placed['node_id'], $placed['facility']->name);
        }
        foreach (DB::table('map_end_points')->where('mall_map_id', $mallMap->id)->where('kind', 'node')->whereNotNull('map_node_id')->get() as $point) {
            $label($point->map_node_id, $point->name);
        }
        // Shown, but closed now (when closed: show as closed).
        $closed = array_keys(array_filter($states, fn (array $state): bool => $state['visible'] && ! $state['open_now']));

        $visibleFloors = array_values(array_filter(
            $package['floors'],
            fn (array $floor): bool => $isFloorVisible((string) $floor['floor_code']),
        ));

        // Visible placed shop signs and advertisements for the AR spatial overlay (respecting hidden floors, schedule & hide_unlinked_items).
        $annotations = $mallMap->annotations()
            ->with(['mallMap', 'display', 'shop'])
            ->get()
            ->filter(fn (Annotation $annotation): bool => $isFloorVisible((string) $annotation->floor_code)
                && (! $hideUnlinked || $annotation->kind !== 'shop_sign' || $annotation->map_shop_id !== null || $annotation->map_display_id !== null)
                && $this->availability->state($mallMap, $annotation->hidden, $annotation->when_closed, $annotation->schedule)['visible'])
            ->map(function (Annotation $annotation): array {
                $presented = $this->presenter->annotation($annotation);

                return [
                    'id' => $presented['id'],
                    'kind' => $presented['kind'],
                    'ad_scope' => $presented['ad_scope'],
                    'floor_code' => $presented['floor_code'],
                    'unit_code' => $presented['unit_code'],
                    'text' => $presented['text'],
                    'subtitle' => $presented['subtitle'],
                    'shop_name' => $presented['shop_name'],
                    'background' => $presented['background'],
                    'color' => $presented['color'],
                    'image' => $presented['image'],
                    'lift_m' => $presented['lift_m'],
                    'position' => $presented['position'],
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => [
            'map' => ['id' => $mallMap->id, 'name' => $mallMap->name, 'mall_ref' => $mallMap->mall_ref],
            'floors' => array_map(fn (array $floor): array => [
                'floor_code' => $floor['floor_code'],
                'name' => $floor['name'] ?? $floor['floor_code'],
                'elevation_m' => $floor['elevation_m'] ?? 0,
                'model_url' => $floor['model']['url'] ?? null,
                'plan' => isset($floor['plan']['url']) ? array_intersect_key($floor['plan'], array_flip(['url', 'width_px', 'height_px', 'metres_per_pixel', 'world_origin_x_m', 'world_origin_y_m'])) : null,
            ], $visibleFloors),
            'nodes' => DB::table('map_nodes')->where('mall_map_id', $mallMap->id)->orderBy('node_code')->get()
                ->filter(fn (object $node): bool => $isFloorVisible((string) $node->floor_code))
                ->map(fn (object $node): array => ['code' => $node->node_code, 'floor' => $node->floor_code, 'type' => $node->node_type, 'x' => (float) $node->x_m, 'y' => (float) $node->y_m, 'z' => (float) $node->z_m])->values(),
            'edges' => array_values($edges),
            'places' => $this->presenter->places($mallMap, $hiddenFloors, hideUnlinked: $hideUnlinked, includeUnplacedMallItems: true),
            'qr_codes' => $this->presenter->qrCodes($mallMap, $hiddenFloors),
            'annotations' => $annotations,
            'signs' => (object) $signs->all(),
            'labels' => (object) $labels,
            'closed' => array_values(array_intersect($closed, array_keys($labels))),
        ]]);
    }

    /**
     * A signed link to the AR directions page for the embedded map's own key
     * and map, so the page can open in its own tab (WebXR does not run in a
     * frame of another site).
     */
    public function arLink(Request $request, MallMap $mallMap): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:200'],
            'from' => ['nullable', 'string', 'max:200'],
            'step_free' => ['nullable', 'boolean'],
            'cost' => ['nullable', 'in:time,distance'],
            'lang' => ['nullable', 'in:'.implode(',', EmbedService::LANGUAGES)],
        ]);
        try {
            $this->embeds->assertPlaceSyntax($data['from'] ?? null, 'from');
            $this->embeds->assertPlaceSyntax($data['to'], 'to');
        } catch (RouteNotPossible $error) {
            return response()->json(['message' => $error->getMessage(), 'reason' => $error->reason, 'errors' => [$error->field => [$error->getMessage()]]], 422);
        }

        /** @var array{key: ApiKey|null, map: MallMap, hidden_floors?: list<string>} $session */
        $session = $request->attributes->get('embed');
        if (! ($session['key'] ?? null) instanceof ApiKey) {
            // The administrators' directions tester has no API key, and AR opens for visitors from the Smart Mall app.
            return response()->json(['message' => 'AR links open for visitors from the Smart Mall app, not from the directions tester.', 'reason' => 'admin_preview'], 403);
        }
        $hiddenFloors = $this->embeds->normaliseHiddenFloors($session['hidden_floors'] ?? []);

        if ($hiddenFloors !== []) {
            if ($this->embeds->visibleFloorCodes($mallMap, $hiddenFloors) === []) {
                return response()->json(['message' => 'AR view is unavailable because no floors are visible to visitors.', 'reason' => 'floor_hidden'], 422);
            }
            try {
                $this->assertArPlacesVisible($mallMap, $data['to'], $data['from'] ?? null, $hiddenFloors);
            } catch (RouteNotPossible $error) {
                return response()->json(['message' => 'AR view is unavailable because that floor is hidden from visitors.', 'reason' => $error->reason, 'errors' => [$error->field => [$error->getMessage()]]], 422);
            }
        }

        return response()->json(['data' => $this->embeds->arLink($session['key'], $mallMap, [
            'to' => $data['to'],
            'from' => $data['from'] ?? null,
            'step_free' => $request->boolean('step_free'),
            'cost' => $data['cost'] ?? 'time',
            'lang' => $data['lang'] ?? 'en',
            'hidden_floors' => $hiddenFloors,
        ])]);
    }

    /**
     * The AR directions page (ISM-65): WebXR in Chrome on Android, opened in
     * its own tab from a link an open embedded map asked for. It reads the
     * map and routes like the embedded map, with its own session token, and
     * may never be framed.
     */
    public function ar(Request $request, MallMap $mallMap): Response
    {
        $policy = $this->embeds->arContentSecurityPolicy();
        $key = ApiKey::query()->find($request->query('key'));
        if ($key === null || ! $key->isActive() || ! $key->can('maps:read')) {
            return response()->view('embed.unavailable', ['message' => 'This AR link is no longer valid.', 'hint' => 'Go back to the map and tap View in AR again.'], 403)
                ->header('Content-Security-Policy', $policy);
        }
        if (! $mallMap->isPublished()) {
            return response()->view('embed.unavailable', ['message' => 'This map is not available right now.', 'hint' => 'Go back to the map and try again later.'], 404)
                ->header('Content-Security-Policy', $policy);
        }

        $hiddenFloors = $this->embeds->normaliseHiddenFloors((array) $request->query('hf', []));
        $to = is_string($request->query('to')) ? $request->query('to') : null;
        $from = is_string($request->query('from')) ? $request->query('from') : null;

        if ($hiddenFloors !== []) {
            if ($this->embeds->visibleFloorCodes($mallMap, $hiddenFloors) === []) {
                return response()->view('embed.unavailable', ['message' => 'AR view is unavailable for this map.', 'hint' => 'No floors are currently visible to visitors.'], 403)
                    ->header('Content-Security-Policy', $policy);
            }
            if ($to !== null && $to !== '') {
                try {
                    $this->assertArPlacesVisible($mallMap, $to, $from, $hiddenFloors);
                } catch (RouteNotPossible $error) {
                    if ($error->reason === 'floor_hidden') {
                        return response()->view('embed.unavailable', ['message' => 'AR view is unavailable for this floor.', 'hint' => 'This floor is currently hidden from visitors.'], 403)
                            ->header('Content-Security-Policy', $policy);
                    }
                }
            }
        }

        $lang = in_array($request->query('lang'), EmbedService::LANGUAGES, true) ? (string) $request->query('lang') : 'en';
        $config = [
            'mapId' => $mallMap->id,
            'token' => $this->embeds->token($key, $mallMap, $hiddenFloors),
            'dataUrl' => route('embed.data', $mallMap),
            'routeUrl' => route('embed.route', $mallMap),
            'from' => $from,
            'to' => $to,
            'stepFree' => $request->boolean('step_free'),
            'cost' => $request->query('cost') === 'distance' ? 'distance' : 'time',
            'lang' => $lang,
        ];

        return response()
            ->view('embed.ar', ['config' => $config, 'lang' => $lang, 'map' => $mallMap])
            ->header('Content-Security-Policy', $policy)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    public function route(RouteRequest $request, MallMap $mallMap): JsonResponse
    {
        /** @var array{key?: ApiKey, map?: MallMap, hidden_floors?: list<string>} $session */
        $session = $request->attributes->get('embed', []);
        $hiddenFloors = $this->embeds->normaliseHiddenFloors($session['hidden_floors'] ?? []);
        $from = (string) $request->validated('from');
        $stops = $request->stops();

        try {
            $route = $this->planner->plan($mallMap, $from, $stops, $request->stepFree(), $request->cost(), $hiddenFloors);
        } catch (RouteNotPossible $error) {
            if ($error->reason === 'unknown_place' && ($session['key'] ?? null) instanceof ApiKey) {
                $missingPlace = $error->field === 'from' ? $from : ($stops[0] ?? null);
                if (is_string($missingPlace) && $this->placeExistsOnAnotherGrantedMap($session['key'], $mallMap, $missingPlace)) {
                    $message = 'Connect two map feature is not implemented yet.';

                    return response()->json([
                        'message' => $message,
                        'reason' => 'different_maps',
                        'errors' => $error->field === null ? [] : [$error->field => [$message]],
                    ], 422);
                }
            }

            return response()->json(['message' => $error->getMessage(), 'reason' => $error->reason, 'errors' => $error->field === null ? [] : [$error->field => [$error->getMessage()]]], 422);
        }

        return response()->json(['data' => $route]);
    }

    /**
     * Check whether a place that was not found on $currentMap belongs to
     * another published map granted to the same API key.
     */
    private function placeExistsOnAnotherGrantedMap(ApiKey $key, MallMap $currentMap, string $place): bool
    {
        $others = MallMap::query()
            ->where('status', 'published')
            ->whereKeyNot($currentMap->id)
            ->when(! $key->reachesEveryMap(), fn ($query) => $query->whereKey($key->grantedMapIds()))
            ->get();

        foreach ($others as $otherMap) {
            try {
                $this->places->resolve($otherMap, RouteGraph::load($otherMap), $place, 'to');

                return true;
            } catch (RouteNotPossible $otherError) {
                if ($otherError->reason === 'closed') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Ensure AR start and destination places do not target a hidden floor.
     *
     * @param  list<string>  $hiddenFloors
     *
     * @throws RouteNotPossible
     */
    private function assertArPlacesVisible(MallMap $mallMap, string $to, ?string $from, array $hiddenFloors): void
    {
        $graph = RouteGraph::load($mallMap, $hiddenFloors);
        $this->places->resolve($mallMap, $graph, $to, 'to', $hiddenFloors);
        if ($from !== null && $from !== '') {
            $this->places->resolve($mallMap, $graph, $from, 'from', $hiddenFloors);
        }
    }
}

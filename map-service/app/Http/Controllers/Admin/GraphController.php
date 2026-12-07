<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Models\MapConnector;
use App\Models\MapEndPoint;
use App\Models\MapGraphEdit;
use App\Models\MapNodeName;
use App\Models\MapNodeSetting;
use App\Models\MapShop;
use App\Services\Availability;
use App\Services\EntranceShops;
use App\Services\MapEditService;
use App\Services\NodeCatalog;
use App\Services\ShopDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Editing the navigation graph itself (ISM-114): the current graph for the 3D
 * editor, changes to it (move or remove a node, connect two nodes, change or
 * remove a walkway), editing a change and undoing it, naming nodes, and
 * hiding doors, facilities and points or giving them opening hours.
 */
class GraphController extends Controller
{
    public function __construct(private MapEditService $edits, private NodeCatalog $catalog, private Availability $availability, private ShopDirectory $shops, private EntranceShops $entranceShops) {}

    /**
     * The graph as it is now: every node (with its name and what it is), every
     * walkway once (with its direction), and the changes made so far.
     */
    public function index(MallMap $mallMap): JsonResponse
    {
        $nodes = DB::table('map_nodes')->where('mall_map_id', $mallMap->id)->orderBy('node_code')->get();
        $codes = $nodes->pluck('node_code', 'id');
        $holds = $this->holds($mallMap);
        $catalog = $this->catalog->describe($mallMap);
        $edited = $this->editedAt($mallMap);
        $settings = $this->availability->nodeSettings($mallMap);
        $settable = $this->settableNodeIds($mallMap);
        $linkedShops = $this->entranceShops->byNodeCode($mallMap);
        $entrances = collect($this->shops->entrances($mallMap))->keyBy('node_code');

        $pairs = [];
        foreach (DB::table('map_edges')->where('mall_map_id', $mallMap->id)->whereNull('parent_edge_id')->orderBy('id')->get() as $edge) {
            [$a, $b] = [$codes[$edge->from_node_id], $codes[$edge->to_node_id]];
            $key = strcmp($a, $b) <= 0 ? "{$a}|{$b}" : "{$b}|{$a}";
            [$first] = explode('|', $key);
            $pairs[$key] ??= ['from' => $first, 'to' => $first === $a ? $b : $a, 'forward' => false, 'backward' => false, 'step_free' => true, 'closed' => false, 'connector' => $edge->map_connector_id !== null, 'length_m' => round((float) $edge->length_m, 2)];
            $pairs[$key][$a === $first ? 'forward' : 'backward'] = true;
            $pairs[$key]['step_free'] = $pairs[$key]['step_free'] && (bool) $edge->is_accessible;
            $pairs[$key]['closed'] = $pairs[$key]['closed'] || $edge->status === 'closed';
        }

        return response()->json([
            'nodes' => $nodes->map(fn (object $node): array => [
                'code' => $node->node_code,
                'floor' => $node->floor_code,
                'type' => $node->node_type,
                'x' => (float) $node->x_m,
                'y' => (float) $node->y_m,
                'z' => (float) $node->z_m,
                'added' => $node->map_end_point_id !== null || $node->map_path_id !== null,
                'holds' => $holds[$node->id] ?? ($node->map_end_point_id !== null ? 'belongs to a point' : null),
                'name' => $catalog[$node->node_code]['name'] ?? null,
                'label' => $catalog[$node->node_code]['label'] ?? null,
                'what' => $catalog[$node->node_code]['what'] ?? 'Junction',
                'places' => $catalog[$node->node_code]['places'] ?? ["node:{$node->node_code}"],
                'point_key' => $catalog[$node->node_code]['point_key'] ?? null,
                'edited_at' => $edited[$node->node_code] ?? null,
                'visibility' => isset($settable[$node->id]) ? $this->visibility($mallMap, $settings[$node->node_code] ?? null, $linkedShops[$node->node_code] ?? null) : null,
                'entrance' => $entrances->has($node->node_code) ? array_intersect_key($entrances[$node->node_code], array_flip(['unit_code', 'main_door', 'shop_id', 'shop_name', 'assignment'])) : null,
            ])->values(),
            'timezone' => $this->availability->timezone($mallMap),
            'edges' => collect($pairs)->map(fn (array $pair): array => [
                'from' => $pair['from'],
                'to' => $pair['to'],
                'direction' => $pair['forward'] && $pair['backward'] ? 'both' : ($pair['forward'] ? 'forward' : 'backward'),
                'step_free' => $pair['step_free'],
                'closed' => $pair['closed'],
                'connector' => $pair['connector'],
                'length_m' => $pair['length_m'],
            ])->values(),
            'edits' => $mallMap->graphEdits()->get()->map(fn (MapGraphEdit $edit): array => $this->present($mallMap, $edit))->values(),
        ]);
    }

    public function store(Request $request, MallMap $mallMap): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(MapGraphEdit::ACTIONS)],
            'node_code' => ['nullable', 'required_if:action,move_node,remove_node', 'string', 'max:80'],
            'from_code' => ['nullable', 'required_if:action,connect,add_connector,edit_edge,remove_edge', 'string', 'max:80'],
            'to_code' => ['nullable', 'required_if:action,connect,add_connector,edit_edge,remove_edge', 'string', 'max:80'],
            'x' => ['nullable', 'required_if:action,move_node', 'numeric', 'between:-10000,10000'],
            'y' => ['nullable', 'required_if:action,move_node', 'numeric', 'between:-10000,10000'],
            'step_free' => ['nullable', 'boolean'],
            'one_way' => ['nullable', 'boolean'],
            'direction' => ['nullable', Rule::in(['both', 'forward', 'backward', 'up', 'down'])],
            'connector_type' => ['nullable', 'required_if:action,add_connector', Rule::in(MapConnector::TYPES)],
            'connector_name' => ['nullable', 'string', 'max:80'],
            'force' => ['nullable', 'boolean'],
        ]);
        foreach (['step_free', 'one_way', 'force'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $data[$flag] = $request->boolean($flag);
            } else {
                unset($data[$flag]);
            }
        }
        if (($data['direction'] ?? null) === null) {
            unset($data['direction']);
        }

        try {
            $edit = $this->edits->createGraphEdit($mallMap, $data);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['graph' => $error->getMessage()]);
        }

        return $request->wantsJson()
            ? response()->json(['data' => $this->present($mallMap, $edit)], 201)
            : back()->with('status', $edit->describe().' — done.');
    }

    /**
     * Edit a change: other nodes, another position or other walkway settings.
     * Fields left out stay as they are; what the change does stays too.
     */
    public function update(Request $request, MallMap $mallMap, MapGraphEdit $graphEdit): RedirectResponse|JsonResponse
    {
        abort_unless($graphEdit->mall_map_id === $mallMap->id, 404);
        $data = $request->validate([
            'node_code' => ['sometimes', 'required', 'string', 'max:80'],
            'from_code' => ['sometimes', 'required', 'string', 'max:80'],
            'to_code' => ['sometimes', 'required', 'string', 'max:80'],
            'x' => ['sometimes', 'required', 'numeric', 'between:-10000,10000'],
            'y' => ['sometimes', 'required', 'numeric', 'between:-10000,10000'],
            'step_free' => ['sometimes', 'nullable', 'boolean'],
            'one_way' => ['sometimes', 'nullable', 'boolean'],
            'direction' => ['sometimes', 'nullable', Rule::in(['both', 'forward', 'backward', 'up', 'down'])],
            'connector_type' => ['sometimes', 'required', Rule::in(MapConnector::TYPES)],
            'connector_name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        foreach (['step_free', 'one_way'] as $flag) {
            if (($data[$flag] ?? null) !== null) {
                $data[$flag] = $request->boolean($flag);
            }
        }

        try {
            $edit = $this->edits->updateGraphEdit($graphEdit, $data);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['graph' => $error->getMessage()]);
        }

        return $request->wantsJson()
            ? response()->json(['data' => $this->present($mallMap, $edit)])
            : back()->with('status', $edit->describe().' — saved.');
    }

    public function destroy(Request $request, MallMap $mallMap, MapGraphEdit $graphEdit): RedirectResponse|JsonResponse
    {
        abort_unless($graphEdit->mall_map_id === $mallMap->id, 404);
        $this->edits->deleteGraphEdit($graphEdit);

        return $request->wantsJson()
            ? response()->json(null, 204)
            : back()->with('status', 'Undone: '.$graphEdit->describe().'.');
    }

    /**
     * Name a node, or take its name away with an empty name. A point's own
     * node renames the point.
     */
    public function name(Request $request, MallMap $mallMap): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'node_code' => ['required', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:'.NodeCatalog::NAME_MAX],
        ]);

        try {
            $node = $this->catalog->rename($mallMap, $data['node_code'], $data['name'] ?? null);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['name' => $error->getMessage()]);
        }

        if ($request->wantsJson()) {
            return response()->json(['data' => $node]);
        }

        return back()->with('status', $node['label'] === null
            ? "Node {$node['code']} has no name now."
            : "Node {$node['code']} is now called “{$node['label']}”.");
    }

    /**
     * Hide a shop door, facility or point, or give it opening hours (see
     * Availability). Hidden off with always on and hide when closed takes
     * the setting away.
     */
    public function setting(Request $request, MallMap $mallMap): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'node_code' => ['required', 'string', 'max:80'],
            'hidden' => ['nullable', 'boolean'],
            'when_closed' => ['nullable', Rule::in(Availability::WHEN_CLOSED)],
            'schedule' => ['nullable', 'array'],
        ]);
        $nodeId = DB::table('map_nodes')->where('mall_map_id', $mallMap->id)->where('node_code', $data['node_code'])->value('id');
        if ($nodeId === null) {
            throw ValidationException::withMessages(['node_code' => "Node {$data['node_code']} is not on this map."]);
        }
        if (! isset($this->settableNodeIds($mallMap)[$nodeId])) {
            throw ValidationException::withMessages(['node_code' => 'Only a shop door, a facility or a point can be hidden or given opening hours.']);
        }
        try {
            $schedule = Availability::normaliseSchedule($data['schedule'] ?? null);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['schedule' => $error->getMessage()]);
        }
        $hidden = (bool) ($data['hidden'] ?? false);
        $whenClosed = $data['when_closed'] ?? 'hide';
        // A door of a synced shop keeps the shop's hours (ISM-197); its own stay stored for when it is cleared.
        $shop = $this->entranceShops->byNodeCode($mallMap)[$data['node_code']] ?? null;
        if ($shop !== null) {
            $schedule = MapNodeSetting::query()->where('mall_map_id', $mallMap->id)->where('node_code', $data['node_code'])->first()?->schedule;
        }

        $setting = null;
        if (! $hidden && $schedule === null && $whenClosed === 'hide') {
            MapNodeSetting::query()->where('mall_map_id', $mallMap->id)->where('node_code', $data['node_code'])->delete();
        } else {
            $setting = MapNodeSetting::query()->updateOrCreate(
                ['mall_map_id' => $mallMap->id, 'node_code' => $data['node_code']],
                ['hidden' => $hidden, 'when_closed' => $whenClosed, 'schedule' => $schedule],
            );
            $setting->touch();
        }
        $visibility = $this->visibility($mallMap, $setting, $shop);

        if ($request->wantsJson()) {
            return response()->json(['data' => ['node_code' => $data['node_code']] + $visibility]);
        }

        return back()->with('status', "Node {$data['node_code']}: {$visibility['state']}, {$visibility['hours']}.");
    }

    /**
     * A node's hide and hours, and what visitors see now. A door of a synced
     * shop shows the shop's hours (shop) in place of its own (ISM-197).
     *
     * @return array{hidden: bool, when_closed: string, schedule: array<string, mixed>|null, state: string, visible: bool, open_now: bool, hours: string, updated_at: string|null, shop: array{shop_id: string, name: string, schedule: array<string, mixed>|null, timezone: string}|null}
     */
    private function visibility(MallMap $map, ?MapNodeSetting $setting, ?MapShop $shop = null): array
    {
        $hidden = $setting?->hidden ?? false;
        $whenClosed = $setting?->when_closed ?? 'hide';
        $schedule = $setting?->schedule;
        $state = $shop === null ? $this->availability->state($map, $hidden, $whenClosed, $schedule) : $this->availability->shopState($shop, $hidden, $whenClosed);

        return ['hidden' => $hidden, 'when_closed' => $whenClosed, 'schedule' => $schedule]
            + $state
            + [
                'updated_at' => $setting?->updated_at?->toIso8601String(),
                'shop' => $shop === null ? null : ['shop_id' => $shop->shop_id, 'name' => $shop->name, 'schedule' => $shop->schedule, 'timezone' => $shop->timezone],
            ];
    }

    /**
     * Ids of the nodes that can be hidden or given hours: shop doors,
     * facilities and points.
     *
     * @return array<int, true>
     */
    private function settableNodeIds(MallMap $map): array
    {
        $ids = DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->pluck('map_node_id')
            ->merge(DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->pluck('map_node_id'))
            ->merge(DB::table('map_end_points')->where('mall_map_id', $map->id)->whereNotNull('map_node_id')->pluck('map_node_id'));

        return $ids->mapWithKeys(fn ($id): array => [(int) $id => true])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MallMap $map, MapGraphEdit $edit): array
    {
        return [
            'key' => $edit->key,
            'action' => $edit->action,
            'description' => $edit->describe(),
            'node_code' => $edit->node_code,
            'from_code' => $edit->from_code,
            'to_code' => $edit->to_code,
            'data' => (object) ($edit->data ?? []),
            'problem' => $edit->problem,
            'created_at' => $edit->created_at?->toIso8601String(),
            'edited_at' => $edit->edited_at?->toIso8601String(),
            'update_url' => route('admin.maps.graph.update', [$map, $edit]),
            'undo_url' => route('admin.maps.graph.destroy', [$map, $edit]),
        ];
    }

    /**
     * When an administrator last named a node or changed the graph at it
     * (moved it, connected it, changed a walkway of it), by node code; nodes
     * nobody touched are missing.
     *
     * @return array<string, string>
     */
    private function editedAt(MallMap $map): array
    {
        $times = collect();
        foreach (MapNodeName::query()->where('mall_map_id', $map->id)->get(['node_code', 'updated_at']) as $name) {
            $times->push(['code' => $name->node_code, 'time' => $name->updated_at]);
        }
        foreach (MapNodeSetting::query()->where('mall_map_id', $map->id)->get(['node_code', 'updated_at']) as $setting) {
            $times->push(['code' => $setting->node_code, 'time' => $setting->updated_at]);
        }
        foreach ($map->graphEdits()->get() as $edit) {
            foreach ([$edit->node_code, $edit->from_code, $edit->to_code] as $code) {
                $times->push(['code' => $code, 'time' => $edit->edited_at]);
            }
        }

        return $times
            ->filter(fn (array $entry): bool => $entry['code'] !== null && $entry['time'] !== null)
            ->groupBy('code')
            ->map(fn ($entries): string => $entries->max('time')->toIso8601String())
            ->all();
    }

    /**
     * Why each node cannot be removed, by node id.
     *
     * @return array<int, string>
     */
    private function holds(MallMap $map): array
    {
        $holds = [];
        foreach ([
            'map_shop_entrances' => 'is a shop entrance',
            'map_facility_anchors' => 'is a facility',
            'map_checkpoint_anchors' => 'is where visitors stand at a QR code',
            'map_connector_stops' => 'is a stop of a lift, escalator or stairs',
        ] as $table => $why) {
            foreach (DB::table($table)->where('mall_map_id', $map->id)->pluck('map_node_id') as $id) {
                $holds[(int) $id] ??= $why;
            }
        }
        foreach (MapEndPoint::query()->where('mall_map_id', $map->id)->whereNotNull('map_node_id')->pluck('map_node_id') as $id) {
            $holds[(int) $id] ??= 'belongs to a point';
        }

        return $holds;
    }
}

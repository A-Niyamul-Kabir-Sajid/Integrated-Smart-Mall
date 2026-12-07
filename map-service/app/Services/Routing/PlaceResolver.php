<?php

namespace App\Services\Routing;

use App\Exceptions\RouteNotPossible;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapFacility;
use App\Services\Availability;
use App\Services\EmbedService;
use App\Services\EntranceShops;
use App\Services\FacilityDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Turns a place written as "kind:value" into the graph nodes it stands for:
 *
 * - checkpoint:<public slug>   where the visitor stands at a scanned QR code
 * - node:<node code>           one graph node
 * - unit:<shop unit code>      every entrance of the shop (the nearest is used):
 *                              those with the code, and those assigned to a
 *                              synced shop that has the code (ISM-197)
 * - shop:<shop id>             every entrance assigned to the Smart Mall app
 *                              shop with that stable id (ISM-197)
 * - facility:<facility name>   one facility (an imported one, or a placed
 *                              Smart Mall app facility with that name)
 * - facility-type:<type>       every facility of that type (the nearest is
 *                              used); placed app facilities that are open too
 * - facility-id:<facility id>  the Smart Mall app facility with that stable
 *                              id, while it is placed on its floor (ISM-94)
 * - point:<key>                a point an administrator added (ISM-114): a node,
 *                              shop entrance, facility or QR code
 */
class PlaceResolver
{
    public function __construct(private Availability $availability, private EntranceShops $entranceShops, private FacilityDirectory $facilities) {}

    public const KINDS = ['checkpoint', 'node', 'unit', 'shop', 'facility', 'facility-type', 'facility-id', 'point'];

    /**
     * @param  list<string>  $hiddenFloors  floor codes hidden from visitors
     * @return array{place: string, kind: string, value: string, label: string, node_ids: list<int>}
     *
     * @throws RouteNotPossible
     */
    public function resolve(MallMap $map, RouteGraph $graph, string $place, string $field, array $hiddenFloors = []): array
    {
        [$kind, $value] = array_pad(explode(':', $place, 2), 2, '');
        if (! in_array($kind, self::KINDS, true) || $value === '') {
            throw new RouteNotPossible('unknown_place', "Write {$field} as kind:value, with kind one of ".implode(', ', self::KINDS).'.', $field);
        }

        [$label, $nodeIds] = match ($kind) {
            'checkpoint' => $this->checkpoint($map, $value),
            'node' => $this->node($map, $graph, $value, $hiddenFloors),
            'unit' => $this->unitPlace($map, $value),
            'shop' => $this->shop($map, $value),
            'facility' => [$value, $this->ids([...DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->where('facility_name', $value)->pluck('map_node_id'), ...$this->openFacilityNodes($map, fn ($facility): bool => $facility->name === $value)])],
            'facility-type' => ['the nearest '.str_replace('_', ' ', $value), $this->ids([...DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->where('facility_type', $value)->pluck('map_node_id'), ...$this->openFacilityNodes($map, fn ($facility): bool => $facility->facility_type === $value)])],
            'facility-id' => $this->facilityById($map, $value, $place, $field),
            'point' => $this->endPoint($map, $value),
        };

        if ($nodeIds === []) {
            throw new RouteNotPossible('unknown_place', "{$place} is not on this map.", $field);
        }

        if ($hiddenFloors !== []) {
            $visible = array_values(array_filter($nodeIds, fn (int $id): bool => isset($graph->nodes[$id])));
            if ($visible === []) {
                throw new RouteNotPossible('floor_hidden', 'That floor is not available to visitors right now.', $field);
            }
            $nodeIds = $visible;
        }

        if ($field !== 'from' && $kind !== 'checkpoint') {
            // A hidden door or facility, or one closed now and hidden when closed, is no destination.
            $open = array_values(array_diff($nodeIds, $this->availability->unavailableNodeIds($map)));
            if ($open === []) {
                throw new RouteNotPossible('closed', ($label !== '' ? $label : $place).' is closed or hidden now.', $field);
            }
            $nodeIds = $open;
        }

        return ['place' => $place, 'kind' => $kind, 'value' => $value, 'label' => $label, 'node_ids' => $nodeIds];
    }

    /**
     * A unit's doors, named after the Smart Mall shop on them when there is
     * one ("Gadget Hub (G-03)"), else "Shop G-03".
     *
     * @return array{0: string, 1: list<int>}
     */
    private function unitPlace(MallMap $map, string $unit): array
    {
        $nodeIds = $this->unit($map, $unit);
        $shops = $this->entranceShops->byNodeId($map);
        $shop = collect($nodeIds)->map(fn (int $id) => $shops[$id] ?? null)->filter()->first();

        return [$shop !== null ? "{$shop->name} ({$unit})" : "Shop {$unit}", $nodeIds];
    }

    /**
     * @return array{0: string, 1: list<int>}
     */
    private function checkpoint(MallMap $map, string $slug): array
    {
        $checkpoint = $map->mall_ref === null ? null : Checkpoint::query()
            ->where('public_slug', $slug)->where('mall_ref', $map->mall_ref)->where('status', 'active')->first();
        if ($checkpoint === null) {
            return ['', []];
        }
        $nodeId = DB::table('map_checkpoint_anchors')->where('mall_map_id', $map->id)->where('checkpoint_code', $checkpoint->checkpoint_code)->value('map_node_id');

        return [$checkpoint->label ?? "QR code {$checkpoint->checkpoint_code}", $nodeId === null ? [] : [(int) $nodeId]];
    }

    /**
     * The entrances with the unit code, then those assigned to a shop of the
     * map that has the code; main doors first.
     *
     * @return list<int>
     */
    private function unit(MallMap $map, string $unitCode): array
    {
        $ids = DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->where('unit_code', $unitCode)->orderByDesc('is_primary')->pluck('map_node_id')->all();
        $linked = array_filter($this->entranceShops->links($map), fn (array $link): bool => in_array($unitCode, $link['shop']->codes ?? [], true));

        return $this->ids([...$ids, ...$this->mainDoorsFirst($map, array_column($linked, 'node_id'))]);
    }

    /**
     * @return array{0: string, 1: list<int>}
     */
    private function shop(MallMap $map, string $shopId): array
    {
        $links = array_values(array_filter($this->entranceShops->links($map), fn (array $link): bool => $link['shop']->shop_id === $shopId));

        return $links === [] ? ['', []] : [$links[0]['shop']->name, $this->mainDoorsFirst($map, array_column($links, 'node_id'))];
    }

    /**
     * @param  list<int>  $nodeIds
     * @return list<int>
     */
    private function mainDoorsFirst(MallMap $map, array $nodeIds): array
    {
        if ($nodeIds === []) {
            return [];
        }

        return $this->ids(DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->whereIn('map_node_id', $nodeIds)->orderByDesc('is_primary')->orderBy('map_node_id')->pluck('map_node_id'));
    }

    /**
     * The nodes of the placed Smart Mall app facilities that are open and match.
     *
     * @param  callable(MapFacility): bool  $matches
     * @return list<int>
     */
    private function openFacilityNodes(MallMap $map, callable $matches): array
    {
        $nodes = [];
        foreach ($this->facilities->placed($map) as $placed) {
            if ($placed['facility']->status === 'open' && $matches($placed['facility'])) {
                $nodes[] = $placed['node_id'];
            }
        }

        return $nodes;
    }

    /**
     * A Smart Mall app facility by its stable id: only while it is placed on
     * its own floor and not archived; refused as closed while it is
     * temporarily closed.
     *
     * @return array{0: string, 1: list<int>}
     *
     * @throws RouteNotPossible closed
     */
    private function facilityById(MallMap $map, string $facilityId, string $place, string $field): array
    {
        $placed = collect($this->facilities->placed($map))->first(fn (array $placed): bool => $placed['facility']->facility_id === $facilityId);
        if ($placed === null) {
            return ['', []];
        }
        if ($field !== 'from' && $placed['facility']->status !== 'open') {
            throw new RouteNotPossible('closed', "{$placed['facility']->name} is closed now.", $field);
        }

        return [$placed['facility']->name, [$placed['node_id']]];
    }

    /**
     * @return array{0: string, 1: list<int>}
     */
    private function endPoint(MallMap $map, string $key): array
    {
        $row = DB::table('map_end_points')->where('mall_map_id', $map->id)->where('key', $key)->whereNotNull('map_node_id')->whereNull('problem')->first();

        return $row === null ? ['', []] : [$row->name, [(int) $row->map_node_id]];
    }

    /**
     * @param  list<string>  $hiddenFloors
     * @return array{0: string, 1: list<int>}
     */
    private function node(MallMap $map, RouteGraph $graph, string $code, array $hiddenFloors = []): array
    {
        $id = $graph->nodeIdOf($code);
        if ($id !== null) {
            return [$code, [$id]];
        }

        if ($hiddenFloors !== []) {
            $hiddenNode = DB::table('map_nodes')
                ->where('mall_map_id', $map->id)
                ->where('node_code', $code)
                ->first(['id', 'floor_code']);
            if ($hiddenNode !== null && EmbedService::isFloorHidden((string) $hiddenNode->floor_code, $hiddenFloors)) {
                return [$code, [(int) $hiddenNode->id]];
            }
        }

        return [$code, []];
    }

    /**
     * @param  iterable<int|string>  $ids
     * @return list<int>
     */
    private function ids(iterable $ids): array
    {
        $list = [];
        foreach ($ids as $id) {
            $list[] = (int) $id;
        }

        return array_values(array_unique($list));
    }
}

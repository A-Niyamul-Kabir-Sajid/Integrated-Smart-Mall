<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapShop;
use Illuminate\Support\Facades\DB;

/**
 * Which synced shop each shop entrance of a map is assigned to now
 * (ISM-197). Links are kept by node code (map_entrance_shops); only those of
 * nodes that are shop entrances on the map now, of shops still attached to
 * the map, count.
 */
class EntranceShops
{
    /**
     * @return list<array{node_id: int, node_code: string, shop: MapShop}>
     */
    public function links(MallMap $map): array
    {
        $rows = DB::table('map_entrance_shops as l')
            ->join('map_nodes as n', fn ($join) => $join->on('n.mall_map_id', '=', 'l.mall_map_id')->on('n.node_code', '=', 'l.node_code'))
            ->join('map_shop_attachments as a', fn ($join) => $join->on('a.mall_map_id', '=', 'l.mall_map_id')->on('a.map_shop_id', '=', 'l.map_shop_id'))
            ->where('l.mall_map_id', $map->id)
            ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('map_shop_entrances as e')->whereColumn('e.map_node_id', 'n.id'))
            ->orderBy('l.node_code')
            ->get(['n.id as node_id', 'l.node_code', 'l.map_shop_id']);
        if ($rows->isEmpty()) {
            return [];
        }
        $shops = MapShop::query()->whereKey($rows->pluck('map_shop_id')->unique()->all())->get()->keyBy('id');

        return $rows->map(fn (object $row): array => ['node_id' => (int) $row->node_id, 'node_code' => $row->node_code, 'shop' => $shops[$row->map_shop_id]])->all();
    }

    /**
     * @return array<string, MapShop> by node code
     */
    public function byNodeCode(MallMap $map): array
    {
        return array_column(array_map(fn (array $link): array => [$link['node_code'], $link['shop']], $this->links($map)), 1, 0);
    }

    /**
     * @return array<int, MapShop> by node id
     */
    public function byNodeId(MallMap $map): array
    {
        $shops = [];
        foreach ($this->links($map) as $link) {
            $shops[$link['node_id']] = $link['shop'];
        }

        return $shops;
    }
}

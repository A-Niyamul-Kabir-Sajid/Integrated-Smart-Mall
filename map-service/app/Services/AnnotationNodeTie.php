<?php

namespace App\Services;

use App\Models\MallMap;
use Illuminate\Support\Facades\DB;

/**
 * The node of the navigation graph that stands for a shop sign or an
 * advertisement on its floor: the node an administrator chose, when it is
 * still on that floor; otherwise the nearest door of the sign's unit on that
 * floor; otherwise the nearest node of that floor. Apps route to a sign
 * through this node, and the 3D editor draws the sign's height above it.
 * The graph is read on every call, so a removed or moved node is never used.
 */
class AnnotationNodeTie
{
    /**
     * @param  array{x: float|int|string, y: float|int|string}  $position
     */
    public function nodeFor(MallMap $map, ?string $floorCode, ?string $unitCode, array $position, ?string $wanted = null): ?string
    {
        if ($floorCode === null || $floorCode === '') {
            return null;
        }
        $nodes = DB::table('map_nodes')->where('mall_map_id', $map->id)->where('floor_code', $floorCode)
            ->orderBy('node_code')->get(['id', 'node_code', 'x_m', 'y_m']);
        if ($nodes->isEmpty()) {
            return null;
        }
        $wanted = trim((string) $wanted);
        if ($wanted !== '' && $nodes->contains('node_code', $wanted)) {
            return $wanted;
        }
        $candidates = $nodes;
        if ($unitCode !== null && $unitCode !== '') {
            $doorIds = DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->where('unit_code', $unitCode)->pluck('map_node_id')->map(fn ($id): int => (int) $id);
            $doors = $nodes->whereIn('id', $doorIds->all());
            $candidates = $doors->isEmpty() ? $nodes : $doors;
        }
        [$x, $y] = [(float) $position['x'], (float) $position['y']];

        return $candidates->sortBy(fn (object $node): float => hypot((float) $node->x_m - $x, (float) $node->y_m - $y))->first()->node_code;
    }
}

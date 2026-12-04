<?php

namespace App\Services;

use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapNodeName;
use App\Models\MapNodeSetting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What every node of a map's navigation graph is and what it is called
 * (ISM-114, decision D-025), for the 3D editor and the admin pages.
 *
 * A node's label is the name an administrator gave it; otherwise the name of
 * what stands on it (a point, a facility, a QR code, a lift or stairs, a shop
 * door). Plain junctions have no label until they are named. Names are kept
 * by node code in map_node_names; naming a point's own node renames the point.
 */
class NodeCatalog
{
    public const NAME_MAX = 120;

    private const CONNECTOR_KINDS = ['elevator' => 'lift', 'lift' => 'lift', 'escalator' => 'escalator', 'stairs' => 'stairs', 'ramp' => 'ramp'];

    public function __construct(private MapEditService $edits, private CheckpointRegistry $checkpoints, private EntranceShops $entranceShops) {}

    /**
     * Every node of the map by code.
     *
     * @return array<string, array{code: string, name: string|null, label: string|null, what: string, places: list<string>, point_key: string|null}>
     */
    public function describe(MallMap $map): array
    {
        $names = MapNodeName::query()->where('mall_map_id', $map->id)->pluck('name', 'node_code');
        $entrances = DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->orderByDesc('is_primary')->get()->groupBy('map_node_id');
        $facilities = DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->get()->keyBy('map_node_id');
        $checkpoints = DB::table('map_checkpoint_anchors')->where('mall_map_id', $map->id)->get()->keyBy('map_node_id');
        $stops = DB::table('map_connector_stops as s')->join('map_connectors as c', 'c.id', '=', 's.map_connector_id')
            ->where('s.mall_map_id', $map->id)->get(['s.map_node_id', 'c.name', 'c.connector_type'])->keyBy('map_node_id');
        $points = MapEndPoint::query()->where('mall_map_id', $map->id)->get()->keyBy('id');
        $pointNodes = $points->filter(fn (MapEndPoint $point): bool => $point->map_node_id !== null)->keyBy('map_node_id');
        $paths = DB::table('map_paths')->where('mall_map_id', $map->id)->get(['id', 'key', 'name'])->keyBy('id');
        $slugs = $map->mall_ref === null ? collect() : Checkpoint::query()->where('mall_ref', $map->mall_ref)->where('status', 'active')->pluck('public_slug', 'checkpoint_code');
        $shops = $this->entranceShops->byNodeId($map);

        $catalog = [];
        foreach (DB::table('map_nodes')->where('mall_map_id', $map->id)->orderBy('node_code')->get() as $node) {
            $id = (int) $node->id;
            $places = ["node:{$node->node_code}"];
            $label = null;
            $pointKey = null;

            $shop = $shops[$id] ?? null;
            if (($point = $pointNodes[$id] ?? null) !== null) {
                $label = $point->name;
                $pointKey = $point->key;
                $what = (MapEndPoint::KINDS[$point->kind] ?? 'Point')." “{$point->name}”, point {$point->key}";
                if ($point->kind === 'shop_entrance') {
                    $what .= ' · '.ShopDirectory::assignment($shop, $point->unit_code);
                }
                $places[] = $point->place();
                if ($shop !== null) {
                    $places[] = "shop:{$shop->shop_id}";
                }
                if ($point->kind === 'shop_entrance' && $point->unit_code !== null) {
                    $places[] = "unit:{$point->unit_code}";
                }
            } elseif (($doors = $entrances[$id] ?? null) !== null) {
                $door = $doors->first();
                $kindOfDoor = $door->is_primary ? 'main door' : 'door';
                if ($shop !== null) {
                    $label = "{$shop->name} {$kindOfDoor}";
                    $what = "Shop entrance of “{$shop->name}”".($door->unit_code !== null ? ", unit {$door->unit_code}" : '').($door->is_primary ? ' (main door)' : ' (side door)');
                    $places[] = "shop:{$shop->shop_id}";
                } else {
                    $label = "Unit {$door->unit_code} {$kindOfDoor}";
                    $what = "Shop entrance of unit {$door->unit_code} (not linked)".($door->is_primary ? ', main door' : ', side door');
                }
                if ($door->unit_code !== null) {
                    $places[] = "unit:{$door->unit_code}";
                }
            } elseif (($facility = $facilities[$id] ?? null) !== null) {
                $label = $facility->facility_name;
                $what = "Facility “{$facility->facility_name}” (".str_replace('_', ' ', $facility->facility_type).')';
                array_push($places, "facility:{$facility->facility_name}", "facility-type:{$facility->facility_type}");
            } elseif (($anchor = $checkpoints[$id] ?? null) !== null) {
                $label = $anchor->label ?: "QR code {$anchor->checkpoint_code}";
                $what = "Where visitors stand at QR code {$anchor->checkpoint_code}".($anchor->label ? " · {$anchor->label}" : '');
                if (isset($slugs[$anchor->checkpoint_code])) {
                    $places[] = "checkpoint:{$slugs[$anchor->checkpoint_code]}";
                }
            } elseif (($stop = $stops[$id] ?? null) !== null) {
                $kind = self::CONNECTOR_KINDS[$stop->connector_type] ?? str_replace('_', ' ', (string) $stop->connector_type);
                $label = $stop->name;
                $what = "Stop of the {$kind} “{$stop->name}” on floor {$node->floor_code}";
            } elseif ($node->map_path_id !== null && ($path = $paths[$node->map_path_id] ?? null) !== null) {
                $what = 'Corner of path '.($path->name ? "“{$path->name}” ({$path->key})" : $path->key);
            } elseif ($node->map_end_point_id !== null && ($owner = $points[$node->map_end_point_id] ?? null) !== null) {
                $what = "Where point “{$owner->name}” ({$owner->key}) joins the walkway";
            } else {
                $what = 'Junction';
            }

            $name = $pointKey === null ? ($names[$node->node_code] ?? null) : null;
            $catalog[$node->node_code] = [
                'code' => $node->node_code,
                'name' => $name,
                'label' => $name ?? $label,
                'what' => $what,
                'places' => $places,
                'point_key' => $pointKey,
            ];
        }

        return $catalog;
    }

    /**
     * Give a node a name, or take its name away with an empty one. A point's
     * own node renames the point, which always keeps a name. Renaming a QR
     * code's node in a mall's published map renames the code for scans at
     * once; other maps give their names when they are published (ISM-196).
     *
     * @return array{code: string, name: string|null, label: string|null, what: string, places: list<string>, point_key: string|null}
     *
     * @throws InvalidArgumentException when the node is not on the map or the name does not fit
     */
    public function rename(MallMap $map, string $nodeCode, ?string $name): array
    {
        $name = trim((string) $name);
        if (mb_strlen($name) > self::NAME_MAX) {
            throw new InvalidArgumentException('A node name has at most '.self::NAME_MAX.' characters.');
        }
        $node = DB::table('map_nodes')->where('mall_map_id', $map->id)->where('node_code', $nodeCode)->first();
        if ($node === null) {
            // A name kept for a node that is gone can still be taken away.
            if ($name === '' && MapNodeName::query()->where('mall_map_id', $map->id)->where('node_code', $nodeCode)->delete() > 0) {
                return ['code' => $nodeCode, 'name' => null, 'label' => null, 'what' => 'Not on the map now', 'places' => [], 'point_key' => null];
            }
            throw new InvalidArgumentException("Node {$nodeCode} is not on this map.");
        }

        $point = MapEndPoint::query()->where('mall_map_id', $map->id)->where('map_node_id', $node->id)->first();
        if ($point !== null) {
            if ($name === '') {
                throw new InvalidArgumentException("Node {$nodeCode} is the point “{$point->name}”, and a point always has a name.");
            }
            $this->edits->updatePoint($point, ['name' => $name]);
        } elseif ($name === '') {
            MapNodeName::query()->where('mall_map_id', $map->id)->where('node_code', $nodeCode)->delete();
        } else {
            MapNodeName::query()->updateOrCreate(['mall_map_id' => $map->id, 'node_code' => $nodeCode], ['name' => $name]);
        }
        // Renaming a point rebuilds the graph, so its node is found again by code.
        if ($map->isPublished() && $map->checkpointAnchors()->whereHas('node', fn ($query) => $query->where('node_code', $nodeCode))->exists()) {
            $this->checkpoints->syncFromMap($map);
        }

        return $this->describe($map)[$nodeCode];
    }

    /**
     * Copy the node names, and the hide and opening hours of doors,
     * facilities and points, of another map of the same mall into a new map
     * version, with the times they were given (the 3D editor's recent edits).
     */
    public function copyInto(MallMap $from, MallMap $to): int
    {
        $copied = 0;
        foreach (MapNodeName::query()->where('mall_map_id', $from->id)->get() as $name) {
            MapNodeName::query()->updateOrCreate(['mall_map_id' => $to->id, 'node_code' => $name->node_code], ['name' => $name->name])
                ->forceFill(['created_at' => $name->created_at, 'updated_at' => $name->updated_at])->save();
            $copied++;
        }
        foreach (MapNodeSetting::query()->where('mall_map_id', $from->id)->get() as $setting) {
            MapNodeSetting::query()->updateOrCreate(
                ['mall_map_id' => $to->id, 'node_code' => $setting->node_code],
                ['hidden' => $setting->hidden, 'when_closed' => $setting->when_closed, 'schedule' => $setting->schedule],
            )->forceFill(['created_at' => $setting->created_at, 'updated_at' => $setting->updated_at])->save();
            $copied++;
        }
        if ($to->timezone === null && $from->timezone !== null) {
            $to->forceFill(['timezone' => $from->timezone])->save();
        }

        return $copied;
    }
}

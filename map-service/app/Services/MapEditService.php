<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapConnector;
use App\Models\MapEndPoint;
use App\Models\MapEntranceShop;
use App\Models\MapGraphEdit;
use App\Models\MapPath;
use App\Models\MapShop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Administrators' edits on top of a map's own graph (ISM-114, decision D-022):
 *
 * - points: a plain node, a shop entrance, a facility or a QR code, joined to
 *   the nearest walkway of their floor (at most 6 m) through a junction,
 *   unless a drawn path or a graph change already reaches them;
 * - paths: walkways drawn corner by corner; a corner near an existing node or
 *   walkway joins it, the others become new nodes.
 *
 * Every edit has a unique key. Whatever an edit adds (nodes, edges, shop
 * entrance, facility and QR rows) carries its id, so the package's own graph
 * is never changed. Edits are applied again, in the order they were made,
 * after a graph rebuild, after any edit is added, changed or deleted (a new
 * point alone is added on top), and in a new map version of the same mall
 * (with the same keys). A point's node is placed in that order, but it is
 * joined to a walkway only after the paths and graph changes made after it,
 * so it uses the nearest walkway there is now and gets no extra link where a
 * path reaches it. Edges added next to a walkway name it as their parent and
 * close with it.
 */
class MapEditService
{
    /** A point's junction this close to a walkway's end uses that end node instead. */
    private const POINT_SNAP_M = 0.25;

    /** A path corner this close to a node or walkway joins it. */
    private const PATH_SNAP_M = 0.5;

    /**
     * The map's graph while points and paths are applied to it in memory
     * (startWork() to finishWork()); null otherwise.
     *
     * @var array<string, mixed>|null
     */
    private ?array $work = null;

    /**
     * Points whose node is placed but not yet joined to a walkway, in the
     * order they were made; joinWaitingPoints() joins them.
     *
     * @var list<array{point: MapEndPoint, node: int, x: float, y: float, elevation: float}>
     */
    private array $waitingJoins = [];

    private const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.\-]*$/';

    public function __construct(private CheckpointRegistry $checkpoints, private GraphBuilder $graph) {}

    // ------------------------------------------------------------------
    // Points
    // ------------------------------------------------------------------

    /**
     * Add a point: a node, a shop entrance, a facility or a QR code. For a QR
     * code, (x, y) is where it hangs and qr_yaw the direction its face points.
     * The height (of the point's marker, or of the QR code) is above the floor:
     * 1.5 m for a point and 1.4 m for a QR code unless another is given.
     *
     * @param  array<string, mixed>  $data  kind, name, floor_code, x, y and, by kind, height, shop_id (a shop attached to the map, or empty), unit_code (optional), is_primary, facility_type, checkpoint_code, qr_yaw (qr_height and qr_z also set a QR code's height)
     *
     * @throws InvalidArgumentException when the point cannot be added
     */
    public function createPoint(MallMap $map, array $data): MapEndPoint
    {
        $shop = $this->pointShop($map, $data);
        $fields = $this->pointFields($map, $data, null, $shop);

        return DB::transaction(function () use ($map, $fields, $shop): MapEndPoint {
            $point = MapEndPoint::query()->create($fields + [
                'mall_map_id' => $map->id,
                'key' => $this->newKey(),
                'sequence' => $this->nextSequence($map),
                'edited_at' => now(),
            ]);
            // Linked first: a shop's entrance keeps its main door when the graph is built.
            $this->linkShop($map, $point, $shop);
            // The newest edit: joining it now is what a full rebuild does too.
            $this->waitingJoins = [];
            $settings = $this->settings($map);
            $this->startWork($map);
            $this->applyPoint($point, $map, $settings);
            $this->joinWaitingPoints($map, $settings);
            $this->finishWork();
            $this->syncCheckpoints($map);

            return $point->refresh();
        });
    }

    /**
     * Change a point: any of the fields createPoint takes; the others stay.
     * The key stays the same.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws InvalidArgumentException when the change is not possible
     */
    public function updatePoint(MapEndPoint $point, array $changes): MapEndPoint
    {
        $map = $point->mallMap;
        $current = [
            'kind' => $point->kind,
            'name' => $point->name,
            'floor_code' => $point->floor_code,
            'x' => $point->x_m,
            'y' => $point->y_m,
            'height' => $point->height_m,
            'unit_code' => $point->unit_code,
            'is_primary' => $point->is_primary,
            'facility_type' => $point->facility_type,
            'checkpoint_code' => $point->checkpoint_code,
            'qr_yaw' => $point->qr['yaw_deg'] ?? null,
        ];
        // A point that becomes a QR code, or stops being one, starts from that kind's default height.
        if (isset($changes['kind']) && ($changes['kind'] === 'checkpoint') !== ($point->kind === 'checkpoint') && ! isset($changes['height'])) {
            $current['height'] = null;
        }
        $shop = $this->pointShop($map, array_merge($current, $changes), $point);
        $fields = $this->pointFields($map, array_merge($current, $changes), $point, $shop);

        return DB::transaction(function () use ($point, $map, $fields, $shop): MapEndPoint {
            $point->forceFill($fields + ['edited_at' => now()])->save();
            $this->linkShop($map, $point, $shop);
            $this->applyAll($map);
            $point->refresh();
            if ($point->problem !== null) {
                throw new InvalidArgumentException($point->problem);
            }

            return $point;
        });
    }

    public function deletePoint(MapEndPoint $point): void
    {
        $map = $point->mallMap;
        DB::transaction(function () use ($point, $map): void {
            MapEntranceShop::query()->where('mall_map_id', $map->id)->where('node_code', 'P-'.$point->key)->delete();
            $point->delete();
            $this->applyAll($map);
        });
    }

    /**
     * Check a point's data and turn it into column values.
     *
     * @param  array<string, mixed>  $data
     * @param  MapShop|null  $shop  the shop a shop entrance is assigned to (ISM-197)
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function pointFields(MallMap $map, array $data, ?MapEndPoint $existing = null, ?MapShop $shop = null): array
    {
        $kind = (string) ($data['kind'] ?? '');
        if (! array_key_exists($kind, MapEndPoint::KINDS)) {
            throw new InvalidArgumentException('Choose what the point is: '.implode(', ', array_keys(MapEndPoint::KINDS)).'.');
        }
        $floorCode = (string) ($data['floor_code'] ?? '');
        $elevation = $this->elevation($map, $floorCode);
        if ($elevation === null) {
            throw new InvalidArgumentException("This map has no floor {$floorCode}.");
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Give the point a name of up to 120 characters.');
        }
        if (! is_numeric($data['x'] ?? null) || ! is_numeric($data['y'] ?? null)) {
            throw new InvalidArgumentException('Give the position as x and y in metres.');
        }
        $x = round((float) $data['x'], 3);
        $y = round((float) $data['y'], 3);
        $except = $existing?->id;

        $height = match (true) {
            $kind === 'checkpoint' && isset($data['qr_z']) => (float) $data['qr_z'] - $elevation,
            $kind === 'checkpoint' && isset($data['qr_height']) => (float) $data['qr_height'],
            isset($data['height']) => (float) $data['height'],
            default => $kind === 'checkpoint' ? MapEndPoint::DEFAULT_QR_HEIGHT_M : MapEndPoint::DEFAULT_HEIGHT_M,
        };
        if ($kind === 'checkpoint' && ($height < 0.2 || $height > 3.0)) {
            throw new InvalidArgumentException('A QR code hangs between 0.2 and 3 m above the floor.');
        }
        if ($height < 0 || $height > 10) {
            throw new InvalidArgumentException('A point\'s height is between 0 and 10 m above the floor.');
        }

        $fields = [
            'kind' => $kind,
            'name' => $name,
            'floor_code' => $floorCode,
            'x_m' => $x,
            'y_m' => $y,
            'z_m' => $elevation,
            'height_m' => round($height, 2),
            'unit_code' => null,
            'is_primary' => false,
            'facility_type' => null,
            'checkpoint_code' => null,
            'qr' => null,
        ];

        if ($kind === 'shop_entrance') {
            // ISM-197: the shop comes from the Shop selector; a unit code is optional and kept for unit: links.
            $unit = trim((string) ($data['unit_code'] ?? ''));
            if (strlen($unit) > 40) {
                throw new InvalidArgumentException('A shop unit code has at most 40 characters.');
            }
            // A shop may have several main doors: a route goes to whichever door is nearest. A unit with no shop keeps one.
            if (! empty($data['is_primary']) && $shop === null && $unit !== '' && $this->unitHasPrimary($map, $unit, $except)) {
                throw new InvalidArgumentException("Unit {$unit} already has a main door on this map. Untick “Main door”, or change the other one first.");
            }
            $fields['unit_code'] = $unit === '' ? null : $unit;
            $fields['is_primary'] = ! empty($data['is_primary']);
        } elseif ($kind === 'facility') {
            $type = trim((string) ($data['facility_type'] ?? ''));
            if (! preg_match('/^[a-z][a-z_]{0,39}$/', $type)) {
                throw new InvalidArgumentException('Give the facility type, for example toilet or prayer_room.');
            }
            if ($this->facilityExists($map, $name, $except)) {
                throw new InvalidArgumentException("A facility called “{$name}” is already on this map. Give this one another name.");
            }
            $fields['facility_type'] = $type;
        } elseif ($kind === 'checkpoint') {
            $code = trim((string) ($data['checkpoint_code'] ?? ''));
            if (strlen($code) > 60 || ! preg_match(self::CODE_PATTERN, $code)) {
                throw new InvalidArgumentException('Give the QR code a code such as G-C10 (letters, digits, dashes).');
            }
            if ($this->checkpointExists($map, $code, $except)) {
                throw new InvalidArgumentException("QR code {$code} is already on this map.");
            }
            $fields['checkpoint_code'] = $code;
            $fields['qr'] = [
                'x_m' => $x,
                'y_m' => $y,
                'z_m' => round($elevation + $height, 3),
                'yaw_deg' => round(fmod(fmod((float) ($data['qr_yaw'] ?? 0), 360.0) + 360.0, 360.0), 1),
                'marker_height_m' => round($height, 2),
                // A moved code keeps the size it was printed at; the AR page measures distance by it.
                'physical_width_m' => (float) ($existing?->qr['physical_width_m'] ?? PackagePresenter::QR_PRINT_WIDTH_M),
            ];
        }

        return $fields;
    }

    // ------------------------------------------------------------------
    // Paths
    // ------------------------------------------------------------------

    /**
     * Draw a walkway through the corners, in order, on one floor.
     *
     * @param  list<array{0: float, 1: float}>  $corners
     *
     * @throws InvalidArgumentException when the path cannot be added
     */
    public function createPath(MallMap $map, string $floorCode, array $corners, bool $stepFree = true, bool $oneWay = false, ?string $name = null): MapPath
    {
        $fields = $this->pathFields($map, ['floor_code' => $floorCode, 'points' => $corners, 'step_free' => $stepFree, 'one_way' => $oneWay, 'name' => $name]);

        return DB::transaction(function () use ($map, $fields): MapPath {
            $path = MapPath::query()->create($fields + [
                'mall_map_id' => $map->id,
                'key' => $this->newKey(),
                'sequence' => $this->nextSequence($map),
                'edited_at' => now(),
            ]);
            // Rebuilt, not added on top: points made before the path now join it,
            // and a point the path reaches loses the link it had to another walkway.
            $this->applyAll($map);
            if ($path->refresh()->problem !== null) {
                throw new InvalidArgumentException($path->problem);
            }

            return $path;
        });
    }

    /**
     * Change a path: its corners, floor, name, step-free or one-way. The key
     * stays the same.
     *
     * @param  array<string, mixed>  $changes  floor_code, points, step_free, one_way, name
     *
     * @throws InvalidArgumentException when the change is not possible
     */
    public function updatePath(MapPath $path, array $changes): MapPath
    {
        $map = $path->mallMap;
        $current = ['floor_code' => $path->floor_code, 'points' => $path->points, 'step_free' => $path->is_accessible, 'one_way' => $path->one_way, 'name' => $path->name];
        $fields = $this->pathFields($map, array_merge($current, $changes));

        return DB::transaction(function () use ($path, $map, $fields): MapPath {
            $closed = $this->closedEdges($map);
            $codes = $this->redrawnCornerCodes($path, $fields['floor_code'], $fields['points']);
            $path->forceFill($fields + ['corner_codes' => $codes, 'edited_at' => now()])->save();
            $this->applyAll($map);
            $this->restoreClosures($map, $closed, requireAll: true);
            $path->refresh();
            if ($path->problem !== null) {
                throw new InvalidArgumentException($path->problem);
            }

            return $path;
        });
    }

    /**
     * @param  list<array{0: float, 1: float}>  $corners
     * @return list<string>
     */
    private function redrawnCornerCodes(MapPath $path, string $floor, array $corners): array
    {
        $old = $path->floor_code === $floor ? $path->points : [];
        $remaining = $old;
        $previous = $path->cornerCodes();
        $codes = [];
        foreach ($corners as $i => $corner) {
            $match = array_search($corner, $remaining);
            if ($match !== false) {
                $codes[$i] = $previous[$match];
                unset($remaining[$match]);
            }
        }
        foreach ($corners as $i => $corner) {
            // Moving a corner in place keeps its identity. Insertions get fresh codes.
            $codes[$i] ??= count($old) === count($corners) && isset($remaining[$i])
                ? $previous[$i]
                : "W-{$path->key}-".Str::lower(Str::random(12));
        }
        ksort($codes);

        return $codes;
    }

    /**
     * Join two paths that meet at an end (ends at most 0.5 m apart) into the
     * first one, which keeps its key; the second is removed. The result is
     * step-free only if both were; one-way paths must run the same way.
     *
     * @throws InvalidArgumentException when they cannot be merged
     */
    public function mergePaths(MapPath $first, MapPath $second): MapPath
    {
        if ($first->mall_map_id !== $second->mall_map_id || $first->is($second)) {
            throw new InvalidArgumentException('Choose two different paths of the same map.');
        }
        if ($first->floor_code !== $second->floor_code) {
            throw new InvalidArgumentException('Paths on different floors cannot be merged.');
        }
        if ($first->one_way !== $second->one_way) {
            throw new InvalidArgumentException('Merge two one-way paths or two two-way paths, not one of each.');
        }

        $withCodes = fn (MapPath $path): array => array_map(fn (array $xy, string $code): array => [...$xy, $code], $path->points, $path->cornerCodes());
        $a = $withCodes($first);
        $b = $withCodes($second);
        $meet = fn (array $p, array $q): bool => hypot($p[0] - $q[0], $p[1] - $q[1]) <= self::PATH_SNAP_M;
        $earlierCodes = array_flip($first->sequence < $second->sequence ? $first->cornerCodes() : $second->cornerCodes());
        $join = function (array $left, array $right) use ($earlierCodes): array {
            // Both end corners snapped to the node created by the earlier path.
            if (isset($earlierCodes[$right[0][2]])) {
                $left[array_key_last($left)] = $right[0];
            }

            return array_merge($left, array_slice($right, 1));
        };
        $reversed = false;
        if ($meet(end($a), $b[0])) {
            $corners = $join($a, $b);
        } elseif ($meet($a[0], end($b))) {
            $corners = $join($b, $a);
        } elseif ($meet(end($a), end($b))) {
            $corners = $join($a, array_reverse($b));
            $reversed = true;
        } elseif ($meet($a[0], $b[0])) {
            $corners = $join(array_reverse($b), $a);
            $reversed = true;
        } else {
            throw new InvalidArgumentException('These paths do not meet at an end: their ends are more than 0.5 m apart.');
        }
        if ($reversed && $first->one_way) {
            throw new InvalidArgumentException('These one-way paths run against each other where they meet.');
        }
        if (count($corners) > 100) {
            throw new InvalidArgumentException('The merged path would have more than 100 corners.');
        }

        return DB::transaction(function () use ($first, $second, $corners): MapPath {
            $map = $first->mallMap;
            $closed = $this->closedEdges($map);
            $first->forceFill([
                'points' => array_map(fn (array $corner): array => array_slice($corner, 0, 2), $corners),
                'corner_codes' => array_column($corners, 2),
                'is_accessible' => $first->is_accessible && $second->is_accessible,
                'name' => $first->name ?? $second->name,
                'edited_at' => now(),
            ])->save();
            $second->delete();
            $this->applyAll($map);
            $this->restoreClosures($map, $closed, requireAll: true);
            $first->refresh();
            if ($first->problem !== null) {
                throw new InvalidArgumentException($first->problem);
            }

            return $first;
        });
    }

    public function deletePath(MapPath $path): void
    {
        $map = $path->mallMap;
        DB::transaction(function () use ($path, $map): void {
            $path->delete();
            $this->applyAll($map);
        });
    }

    /**
     * Check a path's data and turn it into column values.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function pathFields(MallMap $map, array $data): array
    {
        $floorCode = (string) ($data['floor_code'] ?? '');
        if ($this->elevation($map, $floorCode) === null) {
            throw new InvalidArgumentException("This map has no floor {$floorCode}.");
        }
        $corners = [];
        foreach (array_values((array) ($data['points'] ?? [])) as $corner) {
            if (! is_array($corner) || ! is_numeric($corner[0] ?? null) || ! is_numeric($corner[1] ?? null)) {
                throw new InvalidArgumentException('Each corner is x and y in metres.');
            }
            $corners[] = [round((float) $corner[0], 3), round((float) $corner[1], 3)];
        }
        if (count($corners) < 2 || count($corners) > 100) {
            throw new InvalidArgumentException('A path needs 2 to 100 corners.');
        }
        for ($i = 1; $i < count($corners); $i++) {
            $segment = hypot($corners[$i][0] - $corners[$i - 1][0], $corners[$i][1] - $corners[$i - 1][1]);
            if ($segment < 0.05) {
                throw new InvalidArgumentException('Two corners of the path are in the same place.');
            }
            if ($segment > 200) {
                throw new InvalidArgumentException('A stretch of the path is longer than 200 m; add corners in between.');
            }
        }
        $name = isset($data['name']) ? trim((string) $data['name']) : '';

        return [
            'floor_code' => $floorCode,
            'points' => $corners,
            'is_accessible' => (bool) ($data['step_free'] ?? true),
            'one_way' => (bool) ($data['one_way'] ?? false),
            'name' => $name === '' ? null : mb_substr($name, 0, 120),
        ];
    }

    // ------------------------------------------------------------------
    // Changes to the navigation graph itself
    // ------------------------------------------------------------------

    /**
     * Change the navigation graph: move or remove a node, connect two nodes,
     * change or remove a walkway. Nodes are named by code.
     *
     * @param  array<string, mixed>  $data  action and node_code (x, y) or from_code, to_code (step_free, one_way, direction)
     *
     * @throws InvalidArgumentException when the change is not possible
     */
    public function createGraphEdit(MallMap $map, array $data): MapGraphEdit
    {
        $fields = $this->graphEditFields($data);

        return DB::transaction(function () use ($map, $fields): MapGraphEdit {
            $edit = MapGraphEdit::query()->create($fields + [
                'mall_map_id' => $map->id,
                'key' => $this->newKey(),
                'sequence' => $this->nextSequence($map),
                'edited_at' => now(),
            ]);
            $this->applyGraphEdit($edit, $map, $this->settings($map));
            $this->syncCheckpoints($map);
            if ($edit->refresh()->problem !== null) {
                throw new InvalidArgumentException($edit->problem);
            }

            return $edit;
        });
    }

    /**
     * Edit a change to the graph: other nodes, another position, other
     * walkway settings. What it does (move, remove, connect …), its key and
     * its place in the order of edits stay; the graph is replayed.
     *
     * @param  array<string, mixed>  $changes  node_code, x, y, from_code, to_code, step_free, one_way, direction; for a walkway change, a null step_free or direction leaves that alone
     *
     * @throws InvalidArgumentException when the change is not possible
     */
    public function updateGraphEdit(MapGraphEdit $edit, array $changes): MapGraphEdit
    {
        $map = $edit->mallMap;
        $current = ['node_code' => $edit->node_code, 'from_code' => $edit->from_code, 'to_code' => $edit->to_code] + ($edit->data ?? []);
        $fields = $this->graphEditFields(['action' => $edit->action] + array_merge($current, $changes));

        try {
            return DB::transaction(function () use ($edit, $map, $fields): MapGraphEdit {
                $edit->forceFill($fields + ['edited_at' => now()])->save();
                $this->applyAll($map);
                $edit->refresh();
                if ($edit->problem !== null) {
                    throw new InvalidArgumentException($edit->problem);
                }

                return $edit;
            });
        } catch (InvalidArgumentException $error) {
            // The transaction was rolled back; the model must not keep the refused values.
            $edit->refresh();
            throw $error;
        }
    }

    /**
     * Undo a change to the graph.
     */
    public function deleteGraphEdit(MapGraphEdit $edit): void
    {
        $map = $edit->mallMap;
        DB::transaction(function () use ($edit, $map): void {
            $edit->delete();
            $this->applyAll($map);
        });
    }

    /**
     * Check the form of a change to the graph and turn it into column values.
     * Whether it fits the graph is checked when it is applied.
     *
     * @param  array<string, mixed>  $data
     * @return array{action: string, node_code: string|null, from_code: string|null, to_code: string|null, data: array<string, mixed>|null}
     *
     * @throws InvalidArgumentException
     */
    private function graphEditFields(array $data): array
    {
        $action = (string) ($data['action'] ?? '');
        if (! in_array($action, MapGraphEdit::ACTIONS, true)) {
            throw new InvalidArgumentException('Choose a change: '.implode(', ', MapGraphEdit::ACTIONS).'.');
        }
        $code = fn (string $name): string => trim((string) ($data[$name] ?? ''));
        $fields = ['action' => $action, 'node_code' => null, 'from_code' => null, 'to_code' => null, 'data' => null];

        if (in_array($action, ['move_node', 'remove_node'], true)) {
            if ($code('node_code') === '') {
                throw new InvalidArgumentException('Give the code of the node.');
            }
            $fields['node_code'] = $code('node_code');
            if ($action === 'remove_node' && ! empty($data['force'])) {
                $fields['data'] = ['force' => true];
            }
            if ($action === 'move_node') {
                if (! is_numeric($data['x'] ?? null) || ! is_numeric($data['y'] ?? null)) {
                    throw new InvalidArgumentException('Give the new position as x and y in metres.');
                }
                $fields['data'] = ['x' => round((float) $data['x'], 3), 'y' => round((float) $data['y'], 3)];
            }

            return $fields;
        }

        if ($code('from_code') === '' || $code('to_code') === '') {
            throw new InvalidArgumentException('Give the codes of both nodes.');
        }
        if ($code('from_code') === $code('to_code')) {
            throw new InvalidArgumentException('Choose two different nodes.');
        }
        $fields['from_code'] = $code('from_code');
        $fields['to_code'] = $code('to_code');
        if ($action === 'connect') {
            $fields['data'] = ['step_free' => (bool) ($data['step_free'] ?? true), 'one_way' => (bool) ($data['one_way'] ?? false)];
        } elseif ($action === 'add_connector') {
            $type = (string) ($data['connector_type'] ?? 'stairs');
            if (! in_array($type, MapConnector::TYPES, true)) {
                throw new InvalidArgumentException('Choose a connector type: stairs, elevator, or escalator.');
            }
            $direction = (string) ($data['direction'] ?? ($type === 'escalator' ? 'up' : 'both'));
            if (! in_array($direction, ['both', 'up', 'down'], true)) {
                throw new InvalidArgumentException('Choose a connector direction: both, up, or down.');
            }
            if ($type === 'escalator' && $direction === 'both') {
                throw new InvalidArgumentException('An escalator runs one way only (up or down).');
            }
            $name = trim((string) ($data['connector_name'] ?? ''));
            if (mb_strlen($name) > 80) {
                throw new InvalidArgumentException('A connector name has at most 80 characters.');
            }
            $fields['data'] = [
                'connector_type' => $type,
                'direction' => $direction,
                'connector_name' => $name !== '' ? $name : null,
            ];
        } elseif ($action === 'edit_edge') {
            $changes = array_filter([
                'step_free' => isset($data['step_free']) ? (bool) $data['step_free'] : null,
                'direction' => in_array($data['direction'] ?? null, ['both', 'forward', 'backward'], true) ? $data['direction'] : null,
            ], fn (mixed $value): bool => $value !== null);
            if ($changes === []) {
                throw new InvalidArgumentException('Say what changes: step-free, or the direction (both, forward, backward).');
            }
            $fields['data'] = $changes;
        }

        return $fields;
    }

    /**
     * Apply one change to the graph as it is now. When it does not fit, the
     * graph stays as it was and the change keeps the reason as its problem.
     *
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function applyGraphEdit(MapGraphEdit $edit, MallMap $map, array $settings): void
    {
        $nodes = DB::table('map_nodes')->where('mall_map_id', $map->id)->get()->keyBy('node_code');
        $problem = null;

        if (in_array($edit->action, ['move_node', 'remove_node'], true)) {
            $node = $nodes[$edit->node_code] ?? null;
            if ($node === null) {
                $problem = "Node {$edit->node_code} is not on this map.";
            } elseif ($node->map_end_point_id !== null) {
                $problem = "Node {$edit->node_code} belongs to a point; edit or delete the point instead.";
            } elseif ($edit->action === 'move_node') {
                $this->moveNode($map, $node, (float) $edit->data['x'], (float) $edit->data['y'], $settings);
            } elseif (($why = $this->nodeHolds($map, (int) $node->id)) !== null && ($why === 'belongs to a point' || empty($edit->data['force']))) {
                $problem = $why === 'belongs to a point'
                    ? "Node {$edit->node_code} {$why}; edit or delete the point first."
                    : "Node {$edit->node_code} {$why}; remove that first, or remove the node anyway.";
            } else {
                $this->removeNodeWithWhatStandsOnIt($map, (int) $node->id);
            }
        } else {
            $from = $nodes[$edit->from_code] ?? null;
            $to = $nodes[$edit->to_code] ?? null;
            if ($from === null || $to === null) {
                $problem = 'Node '.($from === null ? $edit->from_code : $edit->to_code).' is not on this map.';
            } else {
                $problem = match ($edit->action) {
                    'connect' => $this->connectNodes($map, $from, $to, $edit->data ?? [], $settings),
                    'add_connector' => $this->addConnector($map, $from, $to, $edit->data ?? []),
                    'edit_edge' => $this->changeWalkway($map, $from, $to, $edit->data ?? []),
                    'remove_edge' => $this->removeWalkway($map, $from, $to),
                    default => "Unknown change {$edit->action}.",
                };
            }
        }

        $edit->forceFill(['problem' => $problem])->save();
    }

    /**
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function moveNode(MallMap $map, object $node, float $x, float $y, array $settings): void
    {
        DB::table('map_nodes')->where('id', $node->id)->update(['x_m' => $x, 'y_m' => $y]);
        $positions = DB::table('map_nodes')->where('mall_map_id', $map->id)->get(['id', 'x_m', 'y_m'])->keyBy('id');
        $edges = DB::table('map_edges')->where('mall_map_id', $map->id)->whereNull('map_connector_id')
            ->where(fn ($q) => $q->where('from_node_id', $node->id)->orWhere('to_node_id', $node->id))->get();
        foreach ($edges as $edge) {
            $a = $positions[$edge->from_node_id];
            $b = $positions[$edge->to_node_id];
            $length = max(0.01, hypot($b->x_m - $a->x_m, $b->y_m - $a->y_m));
            $pace = $edge->length_m > 0 ? $edge->expected_seconds / $edge->length_m : 1 / $settings['walk'];
            DB::table('map_edges')->where('id', $edge->id)->update([
                'length_m' => round($length, 3),
                'expected_seconds' => round(max(0.01, $length * $pace), 2),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function connectNodes(MallMap $map, object $from, object $to, array $data, array $settings): ?string
    {
        if ($from->floor_code !== $to->floor_code) {
            return "A walkway joins two nodes of the same floor ({$from->node_code} is on floor {$from->floor_code}, {$to->node_code} on floor {$to->floor_code}); floors are joined by lifts, escalators and stairs in the map package.";
        }
        $length = round(max(0.01, hypot($to->x_m - $from->x_m, $to->y_m - $from->y_m)), 3);
        $added = 0;
        foreach (! empty($data['one_way']) ? [[$from->id, $to->id]] : [[$from->id, $to->id], [$to->id, $from->id]] as [$a, $b]) {
            if (DB::table('map_edges')->where('mall_map_id', $map->id)->where('from_node_id', $a)->where('to_node_id', $b)->exists()) {
                continue;
            }
            DB::table('map_edges')->insert([
                'mall_map_id' => $map->id,
                'from_node_id' => $a,
                'to_node_id' => $b,
                'length_m' => $length,
                'expected_seconds' => round(max(0.01, $length / $settings['walk']), 2),
                'is_accessible' => (bool) ($data['step_free'] ?? true),
                'status' => 'open',
            ]);
            $added++;
        }

        return $added === 0 ? "{$from->node_code} and {$to->node_code} are already joined by a walkway." : null;
    }

    /**
     * Join two landing nodes on different floors with an explicit stair, lift or escalator connector.
     *
     * @param  array<string, mixed>  $data
     */
    private function addConnector(MallMap $map, object $from, object $to, array $data): ?string
    {
        if ($from->floor_code === $to->floor_code) {
            return "A stair, lift or escalator connector must join landing nodes on two different floors ({$from->node_code} and {$to->node_code} are both on floor {$from->floor_code}).";
        }
        $type = (string) ($data['connector_type'] ?? 'stairs');
        $direction = (string) ($data['direction'] ?? ($type === 'escalator' ? 'up' : 'both'));
        if (! in_array($type, MapConnector::TYPES, true)) {
            return "Unknown connector type {$type}.";
        }
        if (! in_array($direction, ['both', 'up', 'down'], true) || ($type === 'escalator' && $direction === 'both')) {
            return 'An escalator runs one way only (up or down).';
        }
        if ($this->edgesBetween($map, (int) $from->id, (int) $to->id) !== []) {
            return "{$from->node_code} and {$to->node_code} are already joined.";
        }

        $prefix = match ($type) {
            'elevator' => 'Lift',
            'escalator' => 'Escalator',
            default => 'Stairs',
        };
        $name = trim((string) ($data['connector_name'] ?? ''));
        if ($name === '') {
            $name = mb_substr("{$prefix} {$from->node_code} – {$to->node_code}", 0, 80);
        }
        if (DB::table('map_connectors')->where('mall_map_id', $map->id)->where('name', $name)->exists()) {
            return "A connector called “{$name}” is already on this map.";
        }

        $accessible = $type === 'elevator';
        $connectorId = DB::table('map_connectors')->insertGetId([
            'mall_map_id' => $map->id,
            'name' => $name,
            'connector_type' => $type,
            'direction' => $direction,
            'is_accessible' => $accessible,
        ]);
        foreach ([$from, $to] as $stop) {
            DB::table('map_connector_stops')->insert([
                'mall_map_id' => $map->id,
                'map_connector_id' => $connectorId,
                'map_node_id' => $stop->id,
                'floor_code' => $stop->floor_code,
            ]);
        }

        $lower = (float) $from->z_m <= (float) $to->z_m ? $from : $to;
        $higher = $lower->id === $from->id ? $to : $from;
        $dx = (float) $to->x_m - (float) $from->x_m;
        $dy = (float) $to->y_m - (float) $from->y_m;
        $dz = (float) $to->z_m - (float) $from->z_m;
        $length = round(max(3.0, sqrt($dx * $dx + $dy * $dy + $dz * $dz)), 3);
        $seconds = match ($type) {
            'elevator' => round(15.0 + abs($dz) * 2.0, 2),
            'escalator' => round(max(6.0, $length / 0.6), 2),
            default => round(max(8.0, $length / 0.5), 2),
        };

        $pairs = match ($direction) {
            'up' => [[$lower->id, $higher->id]],
            'down' => [[$higher->id, $lower->id]],
            default => [[$lower->id, $higher->id], [$higher->id, $lower->id]],
        };
        foreach ($pairs as [$a, $b]) {
            DB::table('map_edges')->insert([
                'mall_map_id' => $map->id,
                'from_node_id' => $a,
                'to_node_id' => $b,
                'length_m' => $length,
                'expected_seconds' => $seconds,
                'is_accessible' => $accessible,
                'status' => 'open',
                'map_connector_id' => $connectorId,
            ]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data  step_free and/or direction
     */
    private function changeWalkway(MallMap $map, object $from, object $to, array $data): ?string
    {
        $edges = $this->edgesBetween($map, (int) $from->id, (int) $to->id);
        if ($edges === []) {
            return "No walkway joins {$from->node_code} and {$to->node_code}.";
        }
        if (isset($data['step_free'])) {
            $ids = $this->withHalves($map, array_map(fn (object $edge): int => (int) $edge->id, $edges));
            DB::table('map_edges')->whereIn('id', $ids)->update(['is_accessible' => (bool) $data['step_free']]);
        }
        $direction = $data['direction'] ?? null;
        if ($direction !== null) {
            $forward = $this->edgeFromTo($map, (int) $from->id, (int) $to->id);
            $backward = $this->edgeFromTo($map, (int) $to->id, (int) $from->id);
            $copy = fn (object $source, int $a, int $b) => DB::table('map_edges')->insert([
                'mall_map_id' => $map->id,
                'from_node_id' => $a,
                'to_node_id' => $b,
                'length_m' => $source->length_m,
                'expected_seconds' => $source->expected_seconds,
                'is_accessible' => $source->is_accessible,
                'status' => 'open',
                'map_connector_id' => $source->map_connector_id,
            ]);
            if ($direction !== 'backward' && $forward === null) {
                $copy($backward, (int) $from->id, (int) $to->id);
            }
            if ($direction !== 'forward' && $backward === null) {
                $copy($forward, (int) $to->id, (int) $from->id);
            }
            if ($direction === 'forward' && $backward !== null) {
                $this->deleteEdges($map, [(int) $backward->id]);
            }
            if ($direction === 'backward' && $forward !== null) {
                $this->deleteEdges($map, [(int) $forward->id]);
            }
        }

        return null;
    }

    private function removeWalkway(MallMap $map, object $from, object $to): ?string
    {
        $edges = $this->edgesBetween($map, (int) $from->id, (int) $to->id);
        if ($edges === []) {
            return "No walkway joins {$from->node_code} and {$to->node_code}.";
        }
        $this->deleteEdges($map, array_map(fn (object $edge): int => (int) $edge->id, $edges));

        return null;
    }

    /**
     * Remove a node with its walkways and whatever stands on it: a shop
     * entrance, a facility, the place visitors stand at a QR code, or a stop
     * of a lift, escalator or stairs (a connector left with fewer than two
     * stops goes too, with its walkways).
     */
    private function removeNodeWithWhatStandsOnIt(MallMap $map, int $nodeId): void
    {
        foreach (['map_shop_entrances', 'map_facility_anchors', 'map_checkpoint_anchors'] as $table) {
            DB::table($table)->where('mall_map_id', $map->id)->where('map_node_id', $nodeId)->delete();
        }
        $connectors = DB::table('map_connector_stops')->where('mall_map_id', $map->id)->where('map_node_id', $nodeId)->pluck('map_connector_id')->all();
        DB::table('map_connector_stops')->where('mall_map_id', $map->id)->where('map_node_id', $nodeId)->delete();
        DB::table('map_nodes')->where('id', $nodeId)->delete();
        foreach ($connectors as $connectorId) {
            if (DB::table('map_connector_stops')->where('map_connector_id', $connectorId)->count() < 2) {
                $this->deleteEdges($map, DB::table('map_edges')->where('mall_map_id', $map->id)->where('map_connector_id', $connectorId)->pluck('id')->map(fn ($id): int => (int) $id)->all());
                DB::table('map_connector_stops')->where('map_connector_id', $connectorId)->delete();
                DB::table('map_connectors')->where('id', $connectorId)->delete();
            }
        }
        $this->removeOrphanHalves($map);
    }

    /**
     * Why a node cannot be removed (a door, facility, QR code, lift stop or
     * point stands on it), or null.
     */
    private function nodeHolds(MallMap $map, int $nodeId): ?string
    {
        return match (true) {
            DB::table('map_shop_entrances')->where('map_node_id', $nodeId)->exists() => 'is a shop entrance',
            DB::table('map_facility_anchors')->where('map_node_id', $nodeId)->exists() => 'is a facility',
            DB::table('map_checkpoint_anchors')->where('map_node_id', $nodeId)->exists() => 'is where visitors stand at a QR code',
            DB::table('map_connector_stops')->where('map_node_id', $nodeId)->exists() => 'is a stop of a lift, escalator or stairs',
            MapEndPoint::query()->where('mall_map_id', $map->id)->where('map_node_id', $nodeId)->exists() => 'belongs to a point',
            default => null,
        };
    }

    /**
     * @return list<object> the edges joining two nodes, either way
     */
    private function edgesBetween(MallMap $map, int $a, int $b): array
    {
        return DB::table('map_edges')->where('mall_map_id', $map->id)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('from_node_id', $a)->where('to_node_id', $b))->orWhere(fn ($w) => $w->where('from_node_id', $b)->where('to_node_id', $a)))
            ->get()->all();
    }

    private function edgeFromTo(MallMap $map, int $a, int $b): ?object
    {
        return DB::table('map_edges')->where('mall_map_id', $map->id)->where('from_node_id', $a)->where('to_node_id', $b)->first();
    }

    /**
     * The edges and every half added on them, at any depth.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function withHalves(MallMap $map, array $ids): array
    {
        $all = $ids;
        $frontier = $ids;
        while ($frontier !== []) {
            $frontier = DB::table('map_edges')->where('mall_map_id', $map->id)->whereIn('parent_edge_id', $frontier)->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $all = array_merge($all, $frontier);
        }

        return array_values(array_unique($all));
    }

    /**
     * Delete edges and the halves added on them, so a removed walkway cannot
     * still be used through a junction.
     *
     * @param  list<int>  $ids
     */
    private function deleteEdges(MallMap $map, array $ids): void
    {
        DB::table('map_edges')->whereIn('id', $this->withHalves($map, $ids))->delete();
    }

    /**
     * Delete halves whose parent walkway is gone (after a node was removed).
     */
    private function removeOrphanHalves(MallMap $map): void
    {
        do {
            $orphans = DB::table('map_edges as h')->where('h.mall_map_id', $map->id)->whereNotNull('h.parent_edge_id')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('map_edges as p')->whereColumn('p.id', 'h.parent_edge_id'))
                ->pluck('h.id')->all();
            if ($orphans !== []) {
                DB::table('map_edges')->whereIn('id', $orphans)->delete();
            }
        } while ($orphans !== []);
    }

    // ------------------------------------------------------------------
    // Applying edits
    // ------------------------------------------------------------------

    /**
     * Write the map's graph from its package again and replay every edit
     * (points, paths and changes to the graph) in the order it was made,
     * keeping the closures of edges that still exist.
     *
     * @param  array<string, mixed>|null  $package  the package to build from; the stored one when null
     */
    public function applyAll(MallMap $map, ?array $package = null): void
    {
        DB::transaction(function () use ($map, $package): void {
            $closed = $this->closedEdges($map);
            $this->graph->build($map, $package ?? $map->package());
            MapEndPoint::query()->where('mall_map_id', $map->id)->update(['map_node_id' => null, 'link_m' => null]);
            $settings = $this->settings($map);

            $edits = collect()
                ->concat(MapEndPoint::query()->where('mall_map_id', $map->id)->get())
                ->concat(MapPath::query()->where('mall_map_id', $map->id)->get())
                ->concat(MapGraphEdit::query()->where('mall_map_id', $map->id)->get())
                ->sortBy(fn (MapEndPoint|MapPath|MapGraphEdit $edit): string => sprintf('%012d-%d-%012d', $edit->sequence, match (true) {
                    $edit instanceof MapEndPoint => 0,
                    $edit instanceof MapPath => 1,
                    default => 2,
                }, $edit->id));
            // Points and paths are applied in memory and written together; a change
            // to the graph reads and writes the tables, so what is pending goes first.
            // Points wait to be joined to a walkway until the end, unless a change to
            // the graph names one of them (its node or its junction) before that.
            $this->work = null;
            $this->waitingJoins = [];
            foreach ($edits as $edit) {
                if ($edit instanceof MapGraphEdit) {
                    if ($this->namesWaitingPoint($edit)) {
                        $this->joinWaitingPoints($map, $settings);
                    }
                    $this->finishWork();
                    $this->applyGraphEdit($edit, $map, $settings);

                    continue;
                }
                if ($this->work === null) {
                    $this->startWork($map);
                }
                $edit instanceof MapEndPoint ? $this->applyPoint($edit, $map, $settings) : $this->applyPath($edit, $map, $settings);
            }
            $this->joinWaitingPoints($map, $settings);
            $this->finishWork();

            $this->restoreClosures($map, $closed);
            $this->syncCheckpoints($map);
        });
    }

    /**
     * Rebuild a stored map's graph (map:rebuild-graph): the package's graph
     * plus every edit.
     */
    public function rebuild(MallMap $map): void
    {
        $this->applyAll($map);
    }

    /**
     * Copy every edit of another map of the same mall into a new map version,
     * with the same keys, creation and edit times (the 3D editor groups recent
     * edits by them), and apply them there.
     */
    public function copyInto(MallMap $from, MallMap $to): int
    {
        $copied = 0;
        foreach (MapEndPoint::query()->where('mall_map_id', $from->id)->get() as $point) {
            MapEndPoint::query()->make([
                'mall_map_id' => $to->id,
                'key' => $point->key,
                'kind' => $point->kind,
                'sequence' => $point->sequence,
                'name' => $point->name,
                'floor_code' => $point->floor_code,
                'x_m' => $point->x_m,
                'y_m' => $point->y_m,
                'z_m' => $this->elevation($to, $point->floor_code) ?? $point->z_m,
                'unit_code' => $point->unit_code,
                'is_primary' => $point->is_primary,
                'facility_type' => $point->facility_type,
                'checkpoint_code' => $point->checkpoint_code,
                'qr' => $point->qr,
                'height_m' => $point->height_m ?? ($point->qr === null ? null : $point->qr['z_m'] - $point->z_m),
            ])->forceFill(['created_at' => $point->created_at, 'edited_at' => $point->edited_at])->save();
            $copied++;
        }
        foreach (MapGraphEdit::query()->where('mall_map_id', $from->id)->get() as $graphEdit) {
            MapGraphEdit::query()->make([
                'mall_map_id' => $to->id,
                'key' => $graphEdit->key,
                'sequence' => $graphEdit->sequence,
                'action' => $graphEdit->action,
                'node_code' => $graphEdit->node_code,
                'from_code' => $graphEdit->from_code,
                'to_code' => $graphEdit->to_code,
                'data' => $graphEdit->data,
            ])->forceFill(['created_at' => $graphEdit->created_at, 'edited_at' => $graphEdit->edited_at])->save();
            $copied++;
        }
        foreach (MapPath::query()->where('mall_map_id', $from->id)->get() as $path) {
            MapPath::query()->make([
                'mall_map_id' => $to->id,
                'key' => $path->key,
                'sequence' => $path->sequence,
                'name' => $path->name,
                'floor_code' => $path->floor_code,
                'points' => $path->points,
                'corner_codes' => $path->corner_codes,
                'is_accessible' => $path->is_accessible,
                'one_way' => $path->one_way,
            ])->forceFill(['created_at' => $path->created_at, 'edited_at' => $path->edited_at])->save();
            $copied++;
        }
        if ($copied > 0) {
            $this->applyAll($to);
        }

        return $copied;
    }

    /**
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function applyPoint(MapEndPoint $point, MallMap $map, array $settings): void
    {
        $elevation = $this->elevation($map, $point->floor_code);
        $problem = match (true) {
            $elevation === null => "This map has no floor {$point->floor_code}.",
            $point->kind === 'facility' && $this->facilityExists($map, $point->name, $point->id) => "A facility called “{$point->name}” is already on this map.",
            $point->kind === 'checkpoint' && $this->checkpointExists($map, (string) $point->checkpoint_code, $point->id) => "QR code {$point->checkpoint_code} is already on this map.",
            default => null,
        };
        if ($problem !== null) {
            $this->saveLater($point->forceFill(['problem' => $problem, 'map_node_id' => null, 'link_m' => null]));

            return;
        }

        [$x, $y] = $point->nodePosition($settings['standoff']);
        $owner = ['mall_map_id' => $map->id, 'map_end_point_id' => $point->id];
        $nodeId = $this->addNode($owner + [
            'floor_code' => $point->floor_code,
            'node_code' => 'P-'.$point->key,
            'node_type' => MapEndPoint::NODE_TYPES[$point->kind],
            'x_m' => $x,
            'y_m' => $y,
            'z_m' => (float) $elevation,
            'is_accessible' => true,
        ]);

        $this->waitingJoins[] = ['point' => $point, 'node' => $nodeId, 'x' => (float) $x, 'y' => (float) $y, 'elevation' => (float) $elevation];

        if ($point->kind === 'shop_entrance') {
            $this->addAnchor('map_shop_entrances', $owner + [
                'unit_code' => $point->unit_code,
                'map_node_id' => $nodeId,
                'is_primary' => $point->is_primary && ($this->isLinkedToShop($map, $point) || ! $this->unitHasPrimary($map, (string) $point->unit_code, $point->id)),
            ]);
        } elseif ($point->kind === 'facility') {
            $this->addAnchor('map_facility_anchors', $owner + [
                'facility_name' => $point->name,
                'facility_type' => $point->facility_type,
                'map_node_id' => $nodeId,
            ]);
        } elseif ($point->kind === 'checkpoint') {
            $qr = $point->qr;
            $height = $point->height_m ?? $qr['marker_height_m'] ?? ($qr['z_m'] - $point->z_m);
            $qr['z_m'] = round($elevation + $height, 3);
            $qr['marker_height_m'] = $height;
            $point->forceFill(['qr' => $qr, 'z_m' => $elevation, 'height_m' => $height]);
            $this->addAnchor('map_checkpoint_anchors', $owner + [
                'checkpoint_code' => $point->checkpoint_code,
                'label' => mb_substr($point->name, 0, 160),
                'map_node_id' => $nodeId,
                'qr' => json_encode($point->qr, JSON_THROW_ON_ERROR),
            ]);
            $this->work['placed'][(string) $point->checkpoint_code][] = $point->id;
        }

        $this->saveLater($point->forceFill(['map_node_id' => $nodeId, 'link_m' => null, 'problem' => null]));
    }

    /**
     * Join the waiting points to the nearest walkway of their floor, in the
     * order they were made. A point that drawn paths or changes to the graph
     * already join to its floor's main walkway network (the largest group of
     * the floor's nodes joined by walkways) gets no link of its own; one that
     * stands alone, or on paths that do not reach that network (a path
     * between two doors only, say), is linked as usual.
     *
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function joinWaitingPoints(MallMap $map, array $settings): void
    {
        if ($this->waitingJoins === []) {
            return;
        }
        if ($this->work === null) {
            $this->startWork($map);
        }
        $network = new WalkwayNetwork($this->work['nodes'], $this->work['edges']);
        foreach ($this->waitingJoins as $waiting) {
            $point = $waiting['point'];
            if ($network->isOnMainNetwork($waiting['node'], $point->floor_code)) {
                continue;
            }
            $added = count($this->work['new']['map_edges']);
            $owner = ['mall_map_id' => $map->id, 'map_end_point_id' => $point->id];
            $link = $this->joinToWalkway($map, $point->floor_code, $waiting['x'], $waiting['y'], $waiting['elevation'], $waiting['node'], $owner, 'P-'.$point->key.'-J', $settings);
            if ($link !== null) {
                $this->saveLater($point->forceFill(['link_m' => $link]));
                foreach (array_slice($this->work['new']['map_edges'], $added) as $edge) {
                    $network->join((int) $edge['from_node_id'], (int) $edge['to_node_id'], $this->work['nodes']);
                }
            }
        }
        $this->waitingJoins = [];
    }

    /**
     * Whether a change to the graph names the node or the junction of a
     * point that is still waiting to be joined.
     */
    private function namesWaitingPoint(MapGraphEdit $edit): bool
    {
        $codes = array_filter([$edit->node_code, $edit->from_code, $edit->to_code]);
        foreach ($this->waitingJoins as $waiting) {
            $node = 'P-'.$waiting['point']->key;
            if (array_intersect($codes, [$node, $node.'-J']) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function applyPath(MapPath $path, MallMap $map, array $settings): void
    {
        $elevation = $this->elevation($map, $path->floor_code);
        if ($elevation === null) {
            $this->saveLater($path->forceFill(['problem' => "This map has no floor {$path->floor_code}."]));

            return;
        }

        $owner = ['mall_map_id' => $map->id, 'map_path_id' => $path->id];
        $nodeIds = [];
        $codes = $path->cornerCodes();
        foreach (array_values($path->points) as $index => [$x, $y]) {
            $nodeIds[] = $this->cornerNode($map, $path, (float) $x, (float) $y, (float) $elevation, $owner, $codes[$index]);
        }

        $positions = $this->work['nodes'];
        $added = 0;
        for ($i = 1; $i < count($nodeIds); $i++) {
            [$from, $to] = [$nodeIds[$i - 1], $nodeIds[$i]];
            if ($from === $to) {
                continue;
            }
            $length = round(max(0.01, hypot($positions[$to]->x_m - $positions[$from]->x_m, $positions[$to]->y_m - $positions[$from]->y_m)), 3);
            foreach ($path->one_way ? [[$from, $to]] : [[$from, $to], [$to, $from]] as [$a, $b]) {
                if (isset($this->work['joined'][$a.'-'.$b])) {
                    continue;
                }
                $this->addEdge($owner + [
                    'from_node_id' => $a,
                    'to_node_id' => $b,
                    'length_m' => $length,
                    'expected_seconds' => round(max(0.01, $length / $settings['walk']), 2),
                    'is_accessible' => $path->is_accessible,
                ]);
                $added++;
            }
        }

        $this->saveLater($path->forceFill(['problem' => $added === 0 ? 'The path adds no walkway: its corners fall on places that are already joined.' : null]));
    }

    /**
     * The node for a path corner: an existing node within 0.5 m, or a new
     * junction on a walkway within 0.5 m, or a new node.
     *
     * @param  array<string, mixed>  $owner
     */
    private function cornerNode(MallMap $map, MapPath $path, float $x, float $y, float $elevation, array $owner, string $code): int
    {
        $nearest = null;
        foreach ($this->work['nodes'] as $node) {
            if ($node->floor_code !== $path->floor_code) {
                continue;
            }
            $distance = hypot($node->x_m - $x, $node->y_m - $y);
            if ($distance <= self::PATH_SNAP_M && ($nearest === null || $distance < $nearest[1])) {
                $nearest = [(int) $node->id, $distance];
            }
        }
        if ($nearest !== null) {
            return $nearest[0];
        }

        $walkway = $this->nearestWalkway($path->floor_code, $x, $y, excludePath: $path->id);
        if ($walkway !== null && $walkway['distance'] <= self::PATH_SNAP_M) {
            return $this->splitWalkway($walkway, $elevation, $owner, $code);
        }

        return $this->addNode($owner + [
            'floor_code' => $path->floor_code,
            'node_code' => $code,
            'node_type' => 'junction',
            'x_m' => $x,
            'y_m' => $y,
            'z_m' => $elevation,
            'is_accessible' => true,
        ]);
    }

    /**
     * Join a new node to the nearest walkway of its floor within the link
     * limit. Returns the distance, or null when no walkway is near enough
     * (the node then waits for a path).
     *
     * @param  array<string, mixed>  $owner
     * @param  array{walk: float, standoff: float, link_max: float}  $settings
     */
    private function joinToWalkway(MallMap $map, string $floorCode, float $x, float $y, float $elevation, int $nodeId, array $owner, string $junctionCode, array $settings): ?float
    {
        $walkway = $this->nearestWalkway($floorCode, $x, $y, excludeNode: $nodeId);
        if ($walkway === null || $walkway['distance'] > $settings['link_max']) {
            return null;
        }

        if ($walkway['along_a'] <= self::POINT_SNAP_M) {
            $junctionId = (int) $walkway['a']->id;
        } elseif ($walkway['along_b'] <= self::POINT_SNAP_M) {
            $junctionId = (int) $walkway['b']->id;
        } else {
            $junctionId = $this->splitWalkway($walkway, $elevation, $owner, $junctionCode);
        }

        $length = round(max(0.01, $walkway['distance']), 3);
        foreach ([[$junctionId, $nodeId], [$nodeId, $junctionId]] as [$from, $to]) {
            $this->addEdge($owner + [
                'from_node_id' => $from,
                'to_node_id' => $to,
                'length_m' => $length,
                'expected_seconds' => round(max(0.01, $length / $settings['walk']), 2),
                'is_accessible' => true,
            ]);
        }

        return round($walkway['distance'], 2);
    }

    /**
     * The walkway (both directions of a node pair, connectors left out) of a
     * floor closest to (x, y), with the closest point on it. A point's link
     * to its walkway is no walkway, but the halves a point split a walkway
     * into are, and the walkway they replace is not: a second point on the
     * same walkway then joins the half beside the first point's junction, so
     * the two reach each other along it instead of through its ends. Edges of
     * paths count.
     *
     * @return array{distance: float, a: object, b: object, qx: float, qy: float, along_a: float, along_b: float, edges: list<object>, nodes: array<int, object>}|null
     */
    private function nearestWalkway(string $floorCode, float $x, float $y, ?int $excludeNode = null, ?int $excludePath = null): ?array
    {
        $nodes = array_filter($this->work['nodes'], fn (object $node): bool => $node->floor_code === $floorCode);
        $pairs = [];
        $split = [];
        foreach ($this->work['edges'] as $edge) {
            if ($edge->map_end_point_id !== null && $edge->parent_edge_id !== null) {
                $split[$edge->parent_edge_id] = true;
            }
        }
        foreach ($this->work['edges'] as $edge) {
            if ($edge->map_connector_id !== null
                || ($edge->map_end_point_id !== null && $edge->parent_edge_id === null)
                || ($excludePath !== null && $edge->map_path_id === $excludePath)) {
                continue;
            }
            if (isset($split[$edge->id]) || ! isset($nodes[$edge->from_node_id], $nodes[$edge->to_node_id]) || in_array($excludeNode, [$edge->from_node_id, $edge->to_node_id], true)) {
                continue;
            }
            $pairs[min($edge->from_node_id, $edge->to_node_id).'-'.max($edge->from_node_id, $edge->to_node_id)][] = $edge;
        }

        $best = null;
        foreach ($pairs as $pair) {
            $a = $nodes[min($pair[0]->from_node_id, $pair[0]->to_node_id)];
            $b = $nodes[max($pair[0]->from_node_id, $pair[0]->to_node_id)];
            $dx = $b->x_m - $a->x_m;
            $dy = $b->y_m - $a->y_m;
            $lengthSquared = $dx * $dx + $dy * $dy;
            $t = $lengthSquared < 1e-12 ? 0.0 : max(0.0, min(1.0, (($x - $a->x_m) * $dx + ($y - $a->y_m) * $dy) / $lengthSquared));
            $qx = $a->x_m + $t * $dx;
            $qy = $a->y_m + $t * $dy;
            $distance = hypot($x - $qx, $y - $qy);
            if ($best === null || $distance < $best['distance'] - 1e-9) {
                $best = [
                    'distance' => $distance,
                    'a' => $a,
                    'b' => $b,
                    'qx' => $qx,
                    'qy' => $qy,
                    'along_a' => hypot($qx - $a->x_m, $qy - $a->y_m),
                    'along_b' => hypot($qx - $b->x_m, $qy - $b->y_m),
                    'edges' => $pair,
                    'nodes' => $nodes,
                ];
            }
        }

        return $best;
    }

    /**
     * Put a junction on a walkway: a new node and, for each direction of the
     * walkway, two half edges whose parent is that direction.
     *
     * @param  array<string, mixed>  $walkway  from nearestWalkway()
     * @param  array<string, mixed>  $owner
     */
    private function splitWalkway(array $walkway, float $elevation, array $owner, string $code): int
    {
        $floorCode = $walkway['a']->floor_code;
        $junctionId = $this->addNode($owner + [
            'floor_code' => $floorCode,
            'node_code' => $code,
            'node_type' => 'junction',
            'x_m' => round($walkway['qx'], 3),
            'y_m' => round($walkway['qy'], 3),
            'z_m' => $elevation,
            'is_accessible' => true,
        ]);
        foreach ($walkway['edges'] as $parent) {
            $from = $walkway['nodes'][$parent->from_node_id];
            $to = $walkway['nodes'][$parent->to_node_id];
            $first = hypot($walkway['qx'] - $from->x_m, $walkway['qy'] - $from->y_m);
            $second = hypot($walkway['qx'] - $to->x_m, $walkway['qy'] - $to->y_m);
            foreach ([[$parent->from_node_id, $junctionId, $first], [$junctionId, $parent->to_node_id, $second]] as [$fromId, $toId, $straight]) {
                $share = $straight / max($first + $second, 1e-6);
                $this->addEdge($owner + [
                    'from_node_id' => $fromId,
                    'to_node_id' => $toId,
                    'length_m' => round(max(0.01, $parent->length_m * $share), 3),
                    'expected_seconds' => round(max(0.01, $parent->expected_seconds * $share), 2),
                    'is_accessible' => (bool) $parent->is_accessible,
                    'parent_edge_id' => $parent->id,
                ]);
            }
        }

        return $junctionId;
    }

    // ------------------------------------------------------------------
    // The graph in memory while points and paths are applied
    // ------------------------------------------------------------------

    /**
     * Read the map's graph into memory. Points and paths are then applied to
     * it, and their nodes, edges and anchors are written together by
     * finishWork(): one query per table instead of several per point, so an
     * edit saves quickly on a database far away (each query to Neon takes a
     * fifth of a second).
     */
    private function startWork(MallMap $map): void
    {
        $nodes = [];
        foreach (DB::table('map_nodes')->where('mall_map_id', $map->id)->get(['id', 'floor_code', 'node_code', 'x_m', 'y_m']) as $node) {
            $nodes[(int) $node->id] = (object) ['id' => (int) $node->id, 'floor_code' => $node->floor_code, 'node_code' => $node->node_code, 'x_m' => (float) $node->x_m, 'y_m' => (float) $node->y_m];
        }
        $this->work = [
            'map' => $map->id,
            'nodes' => $nodes,
            'edges' => [],
            'joined' => [],
            'elevations' => DB::table('map_floors')->where('mall_map_id', $map->id)->pluck('elevation_m', 'floor_code')->map(fn (mixed $elevation): float => (float) $elevation)->all(),
            'primaries' => $this->holders(DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->where('is_primary', true)->get(['unit_code as name', 'map_end_point_id'])),
            'facilities' => $this->holders(DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->get(['facility_name as name', 'map_end_point_id'])),
            'checkpoints' => $this->holders(DB::table('map_checkpoint_anchors')->where('mall_map_id', $map->id)->get(['checkpoint_code as name', 'map_end_point_id'])),
            'placed' => $this->holders(MapEndPoint::query()->toBase()->where('mall_map_id', $map->id)->whereNotNull('checkpoint_code')->whereNotNull('map_node_id')->get(['checkpoint_code as name', 'id as map_end_point_id'])),
            'shop_linked' => MapEntranceShop::query()->where('mall_map_id', $map->id)->pluck('node_code')->flip()->map(fn (): bool => true)->all(),
            'new' => ['map_nodes' => [], 'map_edges' => [], 'map_shop_entrances' => [], 'map_facility_anchors' => [], 'map_checkpoint_anchors' => []],
            'saves' => [],
            'free_ids' => ['map_nodes' => [], 'map_edges' => []],
            'last_id' => ['map_nodes' => 0, 'map_edges' => 0],
        ];
        foreach (DB::table('map_edges')->where('mall_map_id', $map->id)
            ->get(['id', 'from_node_id', 'to_node_id', 'length_m', 'expected_seconds', 'is_accessible', 'map_connector_id', 'map_end_point_id', 'map_path_id', 'parent_edge_id']) as $edge) {
            $this->keepEdge($edge);
        }
    }

    /**
     * Write what the applied points and paths added, and leave memory.
     */
    private function finishWork(): void
    {
        if ($this->work === null) {
            return;
        }
        foreach ($this->work['new'] as $table => $rows) {
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
        $together = [];
        foreach ($this->work['saves'] as $model) {
            $changed = array_keys($model->getDirty());
            if ($changed === []) {
                continue;
            }
            if (array_diff($changed, array_keys(self::SAVED_TOGETHER)) === []) {
                $together[$model::class][] = $model;
            } else {
                $model->save();
            }
        }
        foreach ($together as $models) {
            foreach (array_chunk($models, 200) as $chunk) {
                $this->saveTogether($chunk);
            }
        }
        $this->work = null;
    }

    /**
     * The columns finishWork() writes for many points or paths in one update,
     * with the type each value is cast to.
     */
    private const SAVED_TOGETHER = ['map_node_id' => 'bigint', 'link_m' => 'double precision', 'problem' => 'varchar(250)'];

    /**
     * One update for the changed columns of points (or paths) of one table.
     *
     * @param  list<MapEndPoint|MapPath>  $models
     */
    private function saveTogether(array $models): void
    {
        $grammar = DB::getQueryGrammar();
        $first = $models[0];
        $key = $grammar->wrap($first->getKeyName());
        $sets = [];
        $bindings = [];
        foreach (self::SAVED_TOGETHER as $column => $type) {
            $cases = [];
            foreach ($models as $model) {
                $dirty = $model->getDirty();
                if (array_key_exists($column, $dirty)) {
                    $cases[] = "when ? then cast(? as {$type})";
                    array_push($bindings, $model->getKey(), $dirty[$column]);
                }
            }
            if ($cases !== []) {
                $sets[] = $grammar->wrap($column)." = case {$key} ".implode(' ', $cases).' else '.$grammar->wrap($column).' end';
            }
        }
        $now = $first->freshTimestamp();
        if ($first->usesTimestamps()) {
            $sets[] = $grammar->wrap($first->getUpdatedAtColumn()).' = ?';
            $bindings[] = $first->fromDateTime($now);
        }
        $ids = array_map(fn (MapEndPoint|MapPath $model): mixed => $model->getKey(), $models);
        DB::update('update '.$grammar->wrapTable($first->getTable()).' set '.implode(', ', $sets)." where {$key} in (".implode(', ', array_fill(0, count($ids), '?')).')', [...$bindings, ...$ids]);
        foreach ($models as $model) {
            if ($model->usesTimestamps()) {
                $model->setUpdatedAt($now);
            }
            $model->syncOriginal();
        }
    }

    /**
     * Save a point or path when the work is written.
     */
    private function saveLater(MapEndPoint|MapPath $model): void
    {
        $this->work['saves'][spl_object_id($model)] = $model;
    }

    /**
     * Add a node to the graph in memory; it is written by finishWork().
     *
     * @param  array<string, mixed>  $row
     */
    private function addNode(array $row): int
    {
        $id = $this->newId('map_nodes');
        $this->work['new']['map_nodes'][] = ['id' => $id] + $row + ['map_end_point_id' => null, 'map_path_id' => null];
        $this->work['nodes'][$id] = (object) ['id' => $id, 'floor_code' => $row['floor_code'], 'node_code' => $row['node_code'], 'x_m' => (float) $row['x_m'], 'y_m' => (float) $row['y_m']];

        return $id;
    }

    /**
     * Add an open edge to the graph in memory; it is written by finishWork().
     *
     * @param  array<string, mixed>  $row
     */
    private function addEdge(array $row): int
    {
        $row = ['id' => $this->newId('map_edges')] + $row + ['status' => 'open', 'parent_edge_id' => null, 'map_end_point_id' => null, 'map_path_id' => null];
        $this->work['new']['map_edges'][] = $row;
        $this->keepEdge((object) ($row + ['map_connector_id' => null]));

        return $row['id'];
    }

    /**
     * Keep an edge in memory, with its ids as integers.
     */
    private function keepEdge(object $edge): void
    {
        foreach (['id', 'from_node_id', 'to_node_id', 'map_connector_id', 'map_end_point_id', 'map_path_id', 'parent_edge_id'] as $column) {
            $edge->{$column} = $edge->{$column} === null ? null : (int) $edge->{$column};
        }
        $this->work['edges'][$edge->id] = $edge;
        $this->work['joined'][$edge->from_node_id.'-'.$edge->to_node_id] = true;
    }

    /**
     * Add a shop entrance, facility or QR code anchor; it is written by finishWork().
     *
     * @param  array<string, mixed>  $row  mall_map_id and map_end_point_id first
     */
    private function addAnchor(string $table, array $row): void
    {
        $this->work['new'][$table][] = $row;
        if ($table === 'map_shop_entrances' && $row['is_primary']) {
            $this->work['primaries'][(string) $row['unit_code']][] = $row['map_end_point_id'];
        } elseif ($table === 'map_facility_anchors') {
            $this->work['facilities'][(string) $row['facility_name']][] = $row['map_end_point_id'];
        } elseif ($table === 'map_checkpoint_anchors') {
            $this->work['checkpoints'][(string) $row['checkpoint_code']][] = $row['map_end_point_id'];
        }
    }

    /**
     * The id the next new row of map_nodes or map_edges is written with,
     * taken from the table's sequence on PostgreSQL (in blocks, so it costs
     * few queries) and after the highest id elsewhere (SQLite lets one
     * connection write at a time).
     */
    private function newId(string $table): int
    {
        if ($this->work['free_ids'][$table] === []) {
            $count = max(64, count($this->work['new'][$table]));
            if (DB::getDriverName() === 'pgsql') {
                $this->work['free_ids'][$table] = array_map(fn (object $row): int => (int) $row->id,
                    DB::select("select nextval(pg_get_serial_sequence(?, 'id')) as id from generate_series(1, ?)", [DB::getTablePrefix().$table, $count]));
            } else {
                $start = max((int) DB::table($table)->max('id'), $this->work['last_id'][$table]) + 1;
                $this->work['free_ids'][$table] = range($start, $start + $count - 1);
            }
        }
        $id = array_shift($this->work['free_ids'][$table]);
        $this->work['last_id'][$table] = max($this->work['last_id'][$table], $id);

        return $id;
    }

    /**
     * The point ids (null for the package's own) holding each name.
     *
     * @param  Collection<int, object>  $rows  with name and map_end_point_id
     * @return array<string, list<int|null>>
     */
    private function holders(Collection $rows): array
    {
        $holders = [];
        foreach ($rows as $row) {
            $holders[(string) $row->name][] = $row->map_end_point_id === null ? null : (int) $row->map_end_point_id;
        }

        return $holders;
    }

    /**
     * Whether any holder is not the given point.
     *
     * @param  list<int|null>  $holders
     */
    private function heldByOther(array $holders, ?int $exceptPoint): bool
    {
        foreach ($holders as $holder) {
            if ($exceptPoint === null || $holder !== $exceptPoint) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{reason: string|null, changed_at: string|null, from: array, to: array}>
     */
    private function closedEdges(MallMap $map): array
    {
        return DB::table('map_edges as e')
            ->join('map_nodes as a', 'a.id', '=', 'e.from_node_id')
            ->join('map_nodes as b', 'b.id', '=', 'e.to_node_id')
            ->where('e.mall_map_id', $map->id)->where('e.status', 'closed')
            ->get(['a.node_code as from_code', 'b.node_code as to_code', 'a.floor_code as from_floor', 'a.x_m as from_x', 'a.y_m as from_y',
                'b.floor_code as to_floor', 'b.x_m as to_x', 'b.y_m as to_y', 'e.closed_reason', 'e.status_changed_at'])
            ->mapWithKeys(fn (object $edge): array => [$edge->from_code.'|'.$edge->to_code => [
                'reason' => $edge->closed_reason, 'changed_at' => $edge->status_changed_at,
                'from' => [$edge->from_floor, $edge->from_x, $edge->from_y],
                'to' => [$edge->to_floor, $edge->to_x, $edge->to_y],
            ]])
            ->all();
    }

    /**
     * @param  array<string, array{reason: string|null, changed_at: string|null, from: array, to: array}>  $closed
     */
    private function restoreClosures(MallMap $map, array $closed, bool $requireAll = false): void
    {
        if ($closed === []) {
            return;
        }
        $nodes = DB::table('map_nodes')->where('mall_map_id', $map->id)
            ->get(['id', 'node_code', 'floor_code', 'x_m', 'y_m'])->keyBy('node_code');
        foreach ($closed as $pair => $status) {
            [$from, $to] = explode('|', $pair, 2);
            $restored = 0;
            $a = $nodes->get($from);
            $b = $nodes->get($to);
            if ($a && $b) {
                if ($requireAll && ([$a->floor_code, $a->x_m, $a->y_m] !== $status['from'] || [$b->floor_code, $b->x_m, $b->y_m] !== $status['to'])) {
                    throw new InvalidArgumentException("This edit would move the closed walkway from {$from} to {$to}. Reopen it before moving that segment.");
                }
                $restored = DB::table('map_edges')->where('mall_map_id', $map->id)->where('from_node_id', $a->id)->where('to_node_id', $b->id)
                    ->update(['status' => 'closed', 'closed_reason' => $status['reason'], 'status_changed_at' => $status['changed_at']]);
            }
            if ($requireAll && $restored === 0) {
                throw new InvalidArgumentException("This edit would remove the closed walkway from {$from} to {$to}. Reopen it before changing that segment.");
            }
        }
    }

    private function syncCheckpoints(MallMap $map): void
    {
        $fresh = MallMap::query()->find($map->id);
        if ($fresh !== null && $fresh->mall_ref !== null && $fresh->isPublished()) {
            $this->checkpoints->syncFromMap($fresh);
        }
    }

    /**
     * @return array{walk: float, standoff: float, link_max: float}
     */
    private function settings(MallMap $map): array
    {
        $settings = $map->package()['settings'] ?? [];

        return [
            'walk' => max(0.1, (float) ($settings['ism_walk_mps'] ?? 1.2)),
            'standoff' => (float) ($settings['ism_checkpoint_standoff_m'] ?? 0.8),
            'link_max' => (float) config('mapservice.end_point_link_max_m', 6.0),
        ];
    }

    private function elevation(MallMap $map, string $floorCode): ?float
    {
        if ($this->work !== null) {
            return $this->work['elevations'][$floorCode] ?? null;
        }
        $elevation = DB::table('map_floors')->where('mall_map_id', $map->id)->where('floor_code', $floorCode)->value('elevation_m');

        return $elevation === null ? null : (float) $elevation;
    }

    /**
     * The shop a shop entrance point is assigned to: the one named by
     * shop_id (a shop attached to the map; empty for Unassigned), else the
     * point's current one.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException when the shop is not attached to the map
     */
    private function pointShop(MallMap $map, array $data, ?MapEndPoint $existing = null): ?MapShop
    {
        if (($data['kind'] ?? null) !== 'shop_entrance') {
            return null;
        }
        if (! array_key_exists('shop_id', $data)) {
            return $existing === null ? null : MapEntranceShop::query()->where('mall_map_id', $map->id)->where('node_code', 'P-'.$existing->key)->first()?->shop;
        }
        $shopId = trim((string) $data['shop_id']);
        if ($shopId === '') {
            return null;
        }

        return $map->shops()->where('map_shops.shop_id', $shopId)->first()
            ?? throw new InvalidArgumentException('Choose a shop attached to this map, or Unassigned. A shop of another map or mall cannot be chosen here.');
    }

    /**
     * Keep a shop entrance point's shop by its node code; any other point
     * has none.
     */
    private function linkShop(MallMap $map, MapEndPoint $point, ?MapShop $shop): void
    {
        $link = ['mall_map_id' => $map->id, 'node_code' => 'P-'.$point->key];
        if ($shop === null || $point->kind !== 'shop_entrance') {
            MapEntranceShop::query()->where($link)->delete();

            return;
        }
        MapEntranceShop::query()->updateOrCreate($link, ['map_shop_id' => $shop->id]);
    }

    /**
     * Whether the point's entrance is linked to a shop of the map.
     */
    private function isLinkedToShop(MallMap $map, MapEndPoint $point): bool
    {
        if ($this->work !== null) {
            return isset($this->work['shop_linked']['P-'.$point->key]);
        }

        return MapEntranceShop::query()->where('mall_map_id', $map->id)->where('node_code', 'P-'.$point->key)->exists();
    }

    private function unitHasPrimary(MallMap $map, string $unitCode, ?int $exceptPoint = null): bool
    {
        if ($this->work !== null) {
            return $this->heldByOther($this->work['primaries'][$unitCode] ?? [], $exceptPoint);
        }

        return DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->where('unit_code', $unitCode)->where('is_primary', true)
            ->when($exceptPoint !== null, fn ($query) => $query->where(fn ($q) => $q->whereNull('map_end_point_id')->orWhere('map_end_point_id', '!=', $exceptPoint)))
            ->exists();
    }

    private function facilityExists(MallMap $map, string $name, ?int $exceptPoint = null): bool
    {
        if ($this->work !== null) {
            return $this->heldByOther($this->work['facilities'][$name] ?? [], $exceptPoint);
        }

        return DB::table('map_facility_anchors')->where('mall_map_id', $map->id)->where('facility_name', $name)
            ->when($exceptPoint !== null, fn ($query) => $query->where(fn ($q) => $q->whereNull('map_end_point_id')->orWhere('map_end_point_id', '!=', $exceptPoint)))
            ->exists();
    }

    private function checkpointExists(MallMap $map, string $code, ?int $exceptPoint = null): bool
    {
        if ($this->work !== null) {
            return $this->heldByOther($this->work['checkpoints'][$code] ?? [], $exceptPoint)
                || $this->heldByOther($this->work['placed'][$code] ?? [], $exceptPoint);
        }

        return DB::table('map_checkpoint_anchors')->where('mall_map_id', $map->id)->where('checkpoint_code', $code)
            ->when($exceptPoint !== null, fn ($query) => $query->where(fn ($q) => $q->whereNull('map_end_point_id')->orWhere('map_end_point_id', '!=', $exceptPoint)))
            ->exists()
            || MapEndPoint::query()->where('mall_map_id', $map->id)->where('checkpoint_code', $code)
                ->when($exceptPoint !== null, fn ($query) => $query->whereKeyNot($exceptPoint))
                ->whereNotNull('map_node_id')->exists();
    }

    private function nextSequence(MallMap $map): int
    {
        return 1 + max(
            (int) MapEndPoint::query()->where('mall_map_id', $map->id)->max('sequence'),
            (int) MapPath::query()->where('mall_map_id', $map->id)->max('sequence'),
            (int) MapGraphEdit::query()->where('mall_map_id', $map->id)->max('sequence'),
        );
    }

    /**
     * A key no point or path of any map has: 10 lower-case letters and digits.
     */
    private function newKey(): string
    {
        do {
            $key = Str::lower(Str::random(10));
        } while (MapEndPoint::query()->where('key', $key)->exists() || MapPath::query()->where('key', $key)->exists() || MapGraphEdit::query()->where('key', $key)->exists());

        return $key;
    }
}

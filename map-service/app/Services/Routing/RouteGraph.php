<?php

namespace App\Services\Routing;

use App\Models\MallMap;
use App\Services\EmbedService;
use Illuminate\Support\Facades\DB;

/**
 * One map's navigation graph in memory, read fresh for each request so edge
 * closures take effect at once.
 */
class RouteGraph
{
    /** @var array<int, int>|null node id => position in node-code order */
    private ?array $ranks = null;

    /**
     * @param  array<int, array{id: int, code: string, floor: string, type: string, x: float, y: float, z: float, accessible: bool}>  $nodes
     * @param  array<int, list<array{to: int, length: float, seconds: float, accessible: bool, open: bool, connector: int|null}>>  $adjacency
     * @param  array<int, array{name: string, type: string}>  $connectors
     * @param  array<string, string>  $floorNames
     */
    public function __construct(
        public readonly array $nodes,
        public readonly array $adjacency,
        public readonly array $connectors,
        public readonly array $floorNames,
    ) {}

    /**
     * @param  list<string>  $hiddenFloors  floor codes excluded from the visitor routing graph
     */
    public static function load(MallMap $map, array $hiddenFloors = []): self
    {
        $nodes = [];
        foreach (DB::table('map_nodes')->where('mall_map_id', $map->id)->orderBy('node_code')->get() as $row) {
            if (EmbedService::isFloorHidden($row->floor_code, $hiddenFloors)) {
                continue;
            }
            $nodes[(int) $row->id] = [
                'id' => (int) $row->id,
                'code' => $row->node_code,
                'floor' => $row->floor_code,
                'type' => $row->node_type,
                'x' => (float) $row->x_m,
                'y' => (float) $row->y_m,
                'z' => (float) $row->z_m,
                'accessible' => (bool) $row->is_accessible,
            ];
        }

        $adjacency = [];
        $rows = DB::table('map_edges')->where('mall_map_id', $map->id)->orderBy('id')->get();
        $byId = $rows->keyBy('id');
        $open = [];
        // An edge an edit added next to a walkway is closed whenever that walkway (or its own parent) is.
        $isOpen = function (object $edge) use (&$isOpen, &$open, $byId): bool {
            if (! isset($open[$edge->id])) {
                $parent = $edge->parent_edge_id === null ? null : ($byId[$edge->parent_edge_id] ?? null);
                $open[$edge->id] = $edge->status === 'open' && ($parent === null || $isOpen($parent));
            }

            return $open[$edge->id];
        };
        foreach ($rows as $row) {
            $fromId = (int) $row->from_node_id;
            $toId = (int) $row->to_node_id;
            if (! isset($nodes[$fromId]) || ! isset($nodes[$toId])) {
                continue;
            }
            $parentOpen = $isOpen($row);
            $adjacency[$fromId][] = [
                'to' => $toId,
                'length' => (float) $row->length_m,
                'seconds' => (float) $row->expected_seconds,
                'accessible' => (bool) $row->is_accessible,
                'open' => $row->status === 'open' && $parentOpen,
                'connector' => $row->map_connector_id === null ? null : (int) $row->map_connector_id,
            ];
        }

        $connectors = DB::table('map_connectors')->where('mall_map_id', $map->id)->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => ['name' => $row->name, 'type' => $row->connector_type]])->all();

        $floorNames = DB::table('map_floors')->where('mall_map_id', $map->id)->pluck('name', 'floor_code')->all();

        return new self($nodes, $adjacency, $connectors, $floorNames);
    }

    public function nodeIdOf(string $code): ?int
    {
        foreach ($this->nodes as $id => $node) {
            if ($node['code'] === $code) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Cheapest path from any of $sources to any of $targets, or null.
     * Dijkstra with a binary heap; equal costs are settled in node-code
     * order, so the same request always gives the same path.
     *
     * @param  list<int>  $sources
     * @param  list<int>  $targets
     * @param  'time'|'distance'  $cost
     * @return array{nodes: list<int>, edges: list<array{to: int, length: float, seconds: float, accessible: bool, open: bool, connector: int|null}>}|null
     */
    public function cheapestPath(array $sources, array $targets, string $cost, bool $stepFree): ?array
    {
        $targetSet = array_fill_keys($targets, true);
        $best = [];
        $previous = [];
        $heap = new \SplPriorityQueue;
        $heap->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $sequence = PHP_INT_MAX;
        $push = function (int $node, float $distance) use ($heap, &$sequence): void {
            // SplPriorityQueue is a max-heap: negate the cost and break ties by node code.
            $heap->insert([$node, $distance], [-round($distance, 6), $this->tieBreak($node), $sequence--]);
        };

        foreach ($sources as $source) {
            if (isset($this->nodes[$source])) {
                $best[$source] = 0.0;
                $push($source, 0.0);
            }
        }

        $settled = [];
        while (! $heap->isEmpty()) {
            [$node, $distance] = $heap->extract();
            if (isset($settled[$node]) || $distance > $best[$node] + 1e-9) {
                continue;
            }
            $settled[$node] = true;

            if (isset($targetSet[$node])) {
                return $this->assemble($node, $previous);
            }

            foreach ($this->adjacency[$node] ?? [] as $edge) {
                $next = $edge['to'];
                if (! $edge['open'] || isset($settled[$next])) {
                    continue;
                }
                if ($stepFree && (! $edge['accessible'] || (! $this->nodes[$next]['accessible'] && ! isset($targetSet[$next])))) {
                    continue;
                }
                $candidate = $distance + ($cost === 'distance' ? $edge['length'] : $edge['seconds']);
                if (! isset($best[$next]) || $candidate < $best[$next] - 1e-9) {
                    $best[$next] = $candidate;
                    $previous[$next] = [$node, $edge];
                    $push($next, $candidate);
                }
            }
        }

        return null;
    }

    /**
     * The route cheapestPath() would give from $sources to each set of
     * $targetSets, from one search (ISM-206): its end node, length and time,
     * or null when there is none. It follows cheapestPath()'s rules exactly:
     * the same heap order and tie-break, closed walkways skipped, and on a
     * step-free search a node that is not step-free entered only as a target
     * and never walked through. For each set the first of its nodes settled
     * is the end, as cheapestPath() returns at the first target it settles,
     * so lengths and times equal that route's.
     *
     * @param  list<int>  $sources
     * @param  array<array-key, list<int>>  $targetSets
     * @param  'time'|'distance'  $cost
     * @return array<array-key, array{node: int, length: float, seconds: float}|null>
     */
    public function distancesFrom(array $sources, array $targetSets, string $cost, bool $stepFree): array
    {
        $targetSet = [];
        foreach ($targetSets as $nodeIds) {
            foreach ($nodeIds as $nodeId) {
                $targetSet[$nodeId] = true;
            }
        }
        $best = [];
        $walked = [];
        $heap = new \SplPriorityQueue;
        $heap->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $sequence = PHP_INT_MAX;
        $push = function (int $node, float $distance) use ($heap, &$sequence): void {
            $heap->insert([$node, $distance], [-round($distance, 6), $this->tieBreak($node), $sequence--]);
        };

        foreach ($sources as $source) {
            if (isset($this->nodes[$source])) {
                $best[$source] = 0.0;
                $walked[$source] = [0.0, 0.0];
                $push($source, 0.0);
            }
        }

        $settled = [];
        $order = [];
        while (! $heap->isEmpty()) {
            [$node, $distance] = $heap->extract();
            if (isset($settled[$node]) || $distance > $best[$node] + 1e-9) {
                continue;
            }
            $settled[$node] = true;
            $order[$node] = count($order);

            // A step-free search reaches a node that is not step-free only as a destination.
            if ($stepFree && ! $this->nodes[$node]['accessible'] && ! in_array($node, $sources, true)) {
                continue;
            }

            foreach ($this->adjacency[$node] ?? [] as $edge) {
                $next = $edge['to'];
                if (! $edge['open'] || isset($settled[$next])) {
                    continue;
                }
                if ($stepFree && (! $edge['accessible'] || (! $this->nodes[$next]['accessible'] && ! isset($targetSet[$next])))) {
                    continue;
                }
                $candidate = $distance + ($cost === 'distance' ? $edge['length'] : $edge['seconds']);
                if (! isset($best[$next]) || $candidate < $best[$next] - 1e-9) {
                    $best[$next] = $candidate;
                    $walked[$next] = [$walked[$node][0] + $edge['length'], $walked[$node][1] + $edge['seconds']];
                    $push($next, $candidate);
                }
            }
        }

        $results = [];
        foreach ($targetSets as $key => $nodeIds) {
            $end = null;
            foreach ($nodeIds as $nodeId) {
                if (isset($order[$nodeId]) && ($end === null || $order[$nodeId] < $order[$end])) {
                    $end = $nodeId;
                }
            }
            $results[$key] = $end === null ? null : ['node' => $end, 'length' => $walked[$end][0], 'seconds' => $walked[$end][1]];
        }

        return $results;
    }

    /**
     * @param  array<int, array{0: int, 1: array{to: int, length: float, seconds: float, accessible: bool, open: bool, connector: int|null}}>  $previous
     * @return array{nodes: list<int>, edges: list<array{to: int, length: float, seconds: float, accessible: bool, open: bool, connector: int|null}>}
     */
    private function assemble(int $end, array $previous): array
    {
        $nodes = [$end];
        $edges = [];
        while (isset($previous[$nodes[0]])) {
            [$from, $edge] = $previous[$nodes[0]];
            array_unshift($nodes, $from);
            array_unshift($edges, $edge);
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * A larger number for codes that sort earlier, so the max-heap pops them first.
     */
    private function tieBreak(int $node): int
    {
        if ($this->ranks === null) {
            $codes = array_map(fn (array $n): string => $n['code'], $this->nodes);
            asort($codes, SORT_STRING);
            $this->ranks = array_flip(array_keys($codes));
        }

        return count($this->nodes) - $this->ranks[$node];
    }
}

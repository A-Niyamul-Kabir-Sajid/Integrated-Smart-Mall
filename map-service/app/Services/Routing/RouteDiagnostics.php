<?php

namespace App\Services\Routing;

use App\Exceptions\RouteNotPossible;
use App\Models\MallMap;
use Illuminate\Support\Facades\DB;

/**
 * What lies behind a route, for administrators testing directions (ISM-204).
 * The route itself always comes from RoutePlanner, the engine visitors use;
 * this only describes the graph, each segment the route walks, the lifts,
 * escalators and stairs it takes, and, when there is no route, why not.
 */
class RouteDiagnostics
{
    public function __construct(private RoutePlanner $planner, private PlaceResolver $places) {}

    /**
     * @param  list<string>  $stops
     * @param  'time'|'distance'  $cost
     * @return array{graph: array<string, mixed>, route: array<string, mixed>|null, segments: list<array<string, mixed>>, connectors_used: list<array<string, mixed>>, error: array<string, mixed>|null}
     */
    public function explain(MallMap $map, string $from, array $stops, bool $stepFree = false, string $cost = 'time'): array
    {
        $graph = RouteGraph::load($map);
        $result = ['graph' => $this->summary($map, $graph), 'route' => null, 'segments' => [], 'connectors_used' => [], 'error' => null];

        try {
            $planned = $this->planner->planWithPath($map, $from, $stops, $stepFree, $cost);
        } catch (RouteNotPossible $error) {
            $result['error'] = [
                'reason' => $error->reason,
                'message' => $error->getMessage(),
                'field' => $error->field,
                'explanation' => $error->reason === 'unreachable' ? $this->whyUnreachable($map, $graph, $from, $stops, $stepFree) : [],
            ];

            return $result;
        }

        $result['route'] = $planned['route'];
        $used = [];
        foreach ($planned['edges'] as $index => $edge) {
            $start = $planned['graph']->nodes[$planned['nodes'][$index]];
            $end = $planned['graph']->nodes[$planned['nodes'][$index + 1]];
            $connector = $edge['connector'] === null ? null : ($planned['graph']->connectors[$edge['connector']] ?? null);
            $result['segments'][] = [
                'from' => $start['code'],
                'to' => $end['code'],
                'floor_code' => $start['floor'],
                'to_floor_code' => $end['floor'],
                'length_m' => round($edge['length'], 2),
                'seconds' => round($edge['seconds'], 1),
                'step_free' => $edge['accessible'],
                'connector' => $connector === null ? null : ['name' => $connector['name'], 'type' => $connector['type']],
            ];
            if ($connector !== null) {
                $used[] = ['name' => $connector['name'], 'type' => $connector['type'], 'from_floor' => $start['floor'], 'to_floor' => $end['floor']];
            }
        }
        $result['connectors_used'] = $used;

        return $result;
    }

    /**
     * Counts of the graph as routes see it now: nodes per floor, one-way
     * walkway records open and closed, lifts, escalators and stairs, and the
     * map's active QR codes.
     *
     * @return array<string, mixed>
     */
    private function summary(MallMap $map, RouteGraph $graph): array
    {
        $nodesOnFloor = [];
        foreach ($graph->nodes as $node) {
            $nodesOnFloor[$node['floor']] = ($nodesOnFloor[$node['floor']] ?? 0) + 1;
        }
        $floors = DB::table('map_floors')->where('mall_map_id', $map->id)->orderBy('elevation_m')->orderBy('floor_code')->get(['floor_code', 'name'])
            ->map(fn (object $floor): array => ['floor_code' => (string) $floor->floor_code, 'name' => $floor->name, 'nodes' => $nodesOnFloor[$floor->floor_code] ?? 0])
            ->all();
        $open = 0;
        $closed = 0;
        $withEdges = [];
        foreach ($graph->adjacency as $fromId => $edges) {
            foreach ($edges as $edge) {
                $edge['open'] ? $open++ : $closed++;
                $withEdges[$fromId] = true;
                $withEdges[$edge['to']] = true;
            }
        }

        return [
            'status' => $map->status,
            'nodes' => count($graph->nodes),
            'nodes_without_walkways' => count($graph->nodes) - count($withEdges),
            'floors' => $floors,
            'edges_open' => $open,
            'edges_closed' => $closed,
            'connectors' => array_values(array_map(fn (array $connector): array => ['name' => $connector['name'], 'type' => $connector['type']], $graph->connectors)),
            'qr_codes' => DB::table('map_checkpoint_anchors')->where('mall_map_id', $map->id)->count(),
        ];
    }

    /**
     * Why no route was found: the walkways reached from the start are
     * compared with the same search when closures, the step-free rule or the
     * one-way direction of escalators are set aside.
     *
     * @param  list<string>  $stops
     * @return list<string>
     */
    private function whyUnreachable(MallMap $map, RouteGraph $graph, string $from, array $stops, bool $stepFree): array
    {
        try {
            $start = $this->places->resolve($map, $graph, $from, 'from');
            $sources = $start['node_ids'];
            $lines = [];
            foreach (array_values($stops) as $index => $stop) {
                $target = $this->places->resolve($map, $graph, $stop, 'to');
                $targetIds = $target['node_ids'];
                $reached = $this->reach($graph, $sources, $targetIds, stepFree: $stepFree);
                if (array_intersect($targetIds, $reached) !== []) {
                    // This stop is reachable; the next leg starts from it.
                    $sources = $targetIds;

                    continue;
                }
                $floors = array_values(array_unique(array_map(fn (int $id): string => $graph->nodes[$id]['floor'], $reached)));
                sort($floors);
                $lines[] = "From {$start['label']} the routes reach ".count($reached).' of '.count($graph->nodes).' nodes, on floor'.(count($floors) === 1 ? ' ' : 's ').implode(', ', $floors)."; {$target['label']} is not among them.";
                if (array_intersect($targetIds, $this->reach($graph, $sources, $targetIds, stepFree: $stepFree, ignoreClosed: true)) !== []) {
                    $lines[] = 'Closed walkways block every way there. Closed on the edge of what is reached: '.$this->describe($graph, $this->frontier($graph, $reached, fn (array $edge): bool => ! $edge['open'])).'.';
                } elseif ($stepFree && array_intersect($targetIds, $this->reach($graph, $sources, $targetIds, stepFree: false)) !== []) {
                    $lines[] = 'Only stairs, escalators or other walkways that are not step-free lead there; no open step-free way (a lift or ramp) does. Not step-free on the edge of what is reached: '.$this->describe($graph, $this->frontier($graph, $reached, fn (array $edge): bool => $edge['open'] && ! $edge['accessible'])).'.';
                } elseif (array_intersect($targetIds, $this->reach($graph, $sources, $targetIds, stepFree: $stepFree, ignoreClosed: true, bothWays: true)) !== []) {
                    $lines[] = 'Only one-way walkways (for example an escalator running the other way) join the two; there is no way in this direction.';
                } else {
                    $lines[] = 'No walkway joins the start\'s part of the graph to the destination: they are separate parts. Join them with a path or connector in the 3D editor.';
                }

                return $lines;
            }

            return $lines;
        } catch (RouteNotPossible) {
            return [];
        }
    }

    /**
     * Node ids reached from $sources by the rules of RouteGraph::cheapestPath
     * (open walkways; step-free: accessible walkways, and accessible nodes
     * except the destination), with some of the rules set aside.
     *
     * @param  list<int>  $sources
     * @param  list<int>  $targets
     * @return list<int>
     */
    private function reach(RouteGraph $graph, array $sources, array $targets, bool $stepFree, bool $ignoreClosed = false, bool $bothWays = false): array
    {
        $targetSet = array_fill_keys($targets, true);
        $adjacency = $graph->adjacency;
        if ($bothWays) {
            foreach ($graph->adjacency as $fromId => $edges) {
                foreach ($edges as $edge) {
                    $adjacency[$edge['to']][] = ['to' => $fromId] + $edge;
                }
            }
        }
        $seen = [];
        $queue = [];
        foreach ($sources as $source) {
            if (isset($graph->nodes[$source])) {
                $seen[$source] = true;
                $queue[] = $source;
            }
        }
        while ($queue !== []) {
            $node = array_shift($queue);
            foreach ($adjacency[$node] ?? [] as $edge) {
                $next = $edge['to'];
                if (isset($seen[$next]) || (! $ignoreClosed && ! $edge['open'])) {
                    continue;
                }
                if ($stepFree && (! $edge['accessible'] || (! $graph->nodes[$next]['accessible'] && ! isset($targetSet[$next])))) {
                    continue;
                }
                $seen[$next] = true;
                $queue[] = $next;
            }
        }

        return array_keys($seen);
    }

    /**
     * Walkways leaving the reached nodes for unreached ones that match $test.
     *
     * @param  list<int>  $reached
     * @param  callable(array<string, mixed>): bool  $test
     * @return list<array{0: int, 1: array<string, mixed>}>
     */
    private function frontier(RouteGraph $graph, array $reached, callable $test): array
    {
        $inside = array_fill_keys($reached, true);
        $found = [];
        foreach ($reached as $nodeId) {
            foreach ($graph->adjacency[$nodeId] ?? [] as $edge) {
                if (! isset($inside[$edge['to']]) && $test($edge)) {
                    $found[] = [$nodeId, $edge];
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<array{0: int, 1: array<string, mixed>}>  $edges
     */
    private function describe(RouteGraph $graph, array $edges): string
    {
        if ($edges === []) {
            return 'none next to the reached area (the block is further on)';
        }
        $names = array_map(function (array $pair) use ($graph): string {
            [$fromId, $edge] = $pair;
            $name = $graph->nodes[$fromId]['code'].' → '.$graph->nodes[$edge['to']]['code'];
            $connector = $edge['connector'] === null ? null : ($graph->connectors[$edge['connector']]['name'] ?? null);

            return $connector === null ? $name : "{$name} ({$connector})";
        }, array_slice($edges, 0, 8));

        return implode(', ', $names).(count($edges) > 8 ? ' and '.(count($edges) - 8).' more' : '');
    }
}

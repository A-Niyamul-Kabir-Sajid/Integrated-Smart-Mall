<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapEdge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Closes and reopens walkways of a map (an operational exception: cleaning,
 * repairs, a broken lift). Routes asked for afterwards avoid closed edges.
 */
class EdgeStatusService
{
    /**
     * @param  'open'|'closed'  $status
     * @return Collection<int, MapEdge> the edges that were changed
     *
     * @throws InvalidArgumentException when the nodes are not joined by an edge
     */
    public function set(MallMap $map, string $fromCode, string $toCode, string $status, ?string $reason = null, bool $bothWays = true): Collection
    {
        $ids = $map->nodes()->whereIn('node_code', [$fromCode, $toCode])->pluck('id', 'node_code');
        if (! isset($ids[$fromCode], $ids[$toCode])) {
            throw new InvalidArgumentException("{$fromCode} or {$toCode} is not a node of this map.");
        }

        $edges = $map->edges()->where(function ($query) use ($ids, $fromCode, $toCode, $bothWays): void {
            $query->where(fn ($q) => $q->where('from_node_id', $ids[$fromCode])->where('to_node_id', $ids[$toCode]));
            if ($bothWays) {
                $query->orWhere(fn ($q) => $q->where('from_node_id', $ids[$toCode])->where('to_node_id', $ids[$fromCode]));
            }
        })->get();
        if ($edges->isEmpty()) {
            throw new InvalidArgumentException("No walkway joins {$fromCode} and {$toCode}.");
        }

        foreach ($edges as $edge) {
            $edge->forceFill([
                'status' => $status,
                'closed_reason' => $status === 'closed' ? $reason : null,
                'status_changed_at' => now(),
            ])->save();
        }

        return $edges;
    }

    /**
     * Every walkway, lift and escalator of a map that can be closed: one per
     * pair of nodes, its start and end, whether it is closed in either
     * direction, ordered by start. The halves a point or path made by
     * splitting a walkway are left out; closing the walkway closes them.
     *
     * @return Collection<int, array{from: string, to: string, from_floor: string, to_floor: string, length_m: float, connector: string|null, directions: int, closed: bool, reason: string|null, changed_at: Carbon|null}>
     */
    public function walkways(MallMap $map): Collection
    {
        return $map->edges()->whereNull('parent_edge_id')->with(['fromNode', 'toNode', 'connector'])->get()
            ->groupBy(fn (MapEdge $edge): string => min($edge->from_node_id, $edge->to_node_id).'-'.max($edge->from_node_id, $edge->to_node_id))
            ->map(function (Collection $pair): array {
                /** @var MapEdge $first */
                $first = $pair->sortBy(fn (MapEdge $edge): string => $edge->fromNode->node_code)->first();
                $closed = $pair->first(fn (MapEdge $edge): bool => ! $edge->isOpen());

                return [
                    'from' => $first->fromNode->node_code,
                    'to' => $first->toNode->node_code,
                    'from_floor' => $first->fromNode->floor_code,
                    'to_floor' => $first->toNode->floor_code,
                    'length_m' => $first->length_m,
                    'connector' => $first->connector?->name,
                    'directions' => $pair->count(),
                    'closed' => $closed !== null,
                    'reason' => $closed?->closed_reason,
                    'changed_at' => $closed?->status_changed_at,
                ];
            })
            ->sortBy(fn (array $walkway): string => $walkway['from'].' '.$walkway['to'])
            ->values();
    }

    /**
     * Closed edges of a map with their node codes, newest first.
     *
     * @return Collection<int, MapEdge>
     */
    public function closed(MallMap $map): Collection
    {
        return $map->edges()->where('status', 'closed')->with(['fromNode', 'toNode', 'connector'])->latest('status_changed_at')->get();
    }
}

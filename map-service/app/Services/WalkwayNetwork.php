<?php

namespace App\Services;

/**
 * The groups of a map's nodes that walkways (and lifts, escalators and
 * stairs) join, while points are joined to the graph: which group a node is
 * in, and which group is each floor's main walkway network, the one with the
 * most of that floor's nodes. Groups merge as links are added.
 */
class WalkwayNetwork
{
    /** @var array<int, int> each node's parent; a group's root is its own parent */
    private array $parent = [];

    /** @var array<int, array<string, int>> per root, how many of its nodes are on each floor */
    private array $floorCounts = [];

    /**
     * @param  array<int, object{floor_code: string}>  $nodes  by id
     * @param  array<int, object{from_node_id: int, to_node_id: int}>  $edges
     */
    public function __construct(array $nodes, array $edges)
    {
        foreach ($nodes as $id => $node) {
            $this->parent[(int) $id] = (int) $id;
            $this->floorCounts[(int) $id] = [(string) $node->floor_code => 1];
        }
        foreach ($edges as $edge) {
            $this->join((int) $edge->from_node_id, (int) $edge->to_node_id, $nodes);
        }
    }

    /**
     * Put two nodes in one group. A node not seen before (added since) is
     * taken from $nodes.
     *
     * @param  array<int, object{floor_code: string}>  $nodes  by id
     */
    public function join(int $a, int $b, array $nodes): void
    {
        foreach ([$a, $b] as $id) {
            if (! isset($this->parent[$id]) && isset($nodes[$id])) {
                $this->parent[$id] = $id;
                $this->floorCounts[$id] = [(string) $nodes[$id]->floor_code => 1];
            }
        }
        if (! isset($this->parent[$a], $this->parent[$b])) {
            return;
        }
        $rootA = $this->root($a);
        $rootB = $this->root($b);
        if ($rootA === $rootB) {
            return;
        }
        $this->parent[$rootB] = $rootA;
        foreach ($this->floorCounts[$rootB] as $floor => $count) {
            $this->floorCounts[$rootA][$floor] = ($this->floorCounts[$rootA][$floor] ?? 0) + $count;
        }
        unset($this->floorCounts[$rootB]);
    }

    /**
     * Whether the node is in the floor's main walkway network: the group with
     * the most nodes on that floor (on a tie, the first one found), and only
     * when that group has more than this one node.
     */
    public function isOnMainNetwork(int $node, string $floorCode): bool
    {
        if (! isset($this->parent[$node])) {
            return false;
        }
        $main = null;
        $most = 0;
        foreach ($this->floorCounts as $root => $floors) {
            if (($floors[$floorCode] ?? 0) > $most) {
                $main = $root;
                $most = $floors[$floorCode];
            }
        }

        return $most > 1 && $this->root($node) === $main;
    }

    private function root(int $node): int
    {
        while ($this->parent[$node] !== $node) {
            $this->parent[$node] = $this->parent[$this->parent[$node]];
            $node = $this->parent[$node];
        }

        return $node;
    }
}

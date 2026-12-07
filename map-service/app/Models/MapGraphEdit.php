<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change an administrator made to a map's navigation graph (ISM-114).
 *
 * - move_node:     node_code, data {x, y}
 * - remove_node:   node_code
 * - connect:       from_code, to_code, data {step_free, one_way}
 * - add_connector: from_code, to_code, data {connector_type, direction, connector_name}
 * - edit_edge:     from_code, to_code, data {step_free?, direction?: both|forward|backward}
 * - remove_edge:   from_code, to_code
 *
 * @property int $id
 * @property string $mall_map_id
 * @property string $key
 * @property int $sequence
 * @property string $action
 * @property string|null $node_code
 * @property string|null $from_code
 * @property string|null $to_code
 * @property array<string, mixed>|null $data
 * @property string|null $problem
 * @property Carbon|null $edited_at When an administrator last added or changed it (not touched by rebuilds)
 */
class MapGraphEdit extends Model
{
    public const ACTIONS = ['move_node', 'remove_node', 'connect', 'add_connector', 'edit_edge', 'remove_edge'];

    protected $fillable = ['mall_map_id', 'key', 'sequence', 'action', 'node_code', 'from_code', 'to_code', 'data', 'problem', 'edited_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'sequence' => 'integer', 'edited_at' => 'datetime'];
    }

    /**
     * What the change does, in words.
     */
    public function describe(): string
    {
        $data = $this->data ?? [];

        return match ($this->action) {
            'move_node' => sprintf('Move node %s to x %.2f, y %.2f', $this->node_code, $data['x'] ?? 0, $data['y'] ?? 0),
            'remove_node' => "Remove node {$this->node_code}".(! empty($data['force']) ? ' with what stands on it' : ''),
            'connect' => "Connect {$this->from_code} and {$this->to_code}".(! empty($data['one_way']) ? ' (one way)' : '').(($data['step_free'] ?? true) ? '' : ' (not step-free)'),
            'add_connector' => $this->describeConnector($data),
            'edit_edge' => "Change the walkway {$this->from_code} – {$this->to_code}: ".implode(', ', array_filter([
                isset($data['step_free']) ? ($data['step_free'] ? 'step-free' : 'not step-free') : null,
                match ($data['direction'] ?? null) {
                    'both' => 'both ways',
                    'forward' => "one way {$this->from_code} → {$this->to_code}",
                    'backward' => "one way {$this->to_code} → {$this->from_code}",
                    default => null,
                },
            ])),
            'remove_edge' => "Remove the walkway {$this->from_code} – {$this->to_code}",
            default => $this->action,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function describeConnector(array $data): string
    {
        $type = match ($data['connector_type'] ?? 'stairs') {
            'elevator' => 'Lift',
            'escalator' => 'Escalator',
            default => 'Stairs',
        };
        $name = trim((string) ($data['connector_name'] ?? ''));
        $label = $name !== '' ? "{$type} “{$name}”" : $type;
        $direction = match ($data['direction'] ?? 'both') {
            'up' => 'up only',
            'down' => 'down only',
            default => 'both ways',
        };

        return "Add {$label} between {$this->from_code} and {$this->to_code} ({$direction})";
    }

    /**
     * @return BelongsTo<MallMap, $this>
     */
    public function mallMap(): BelongsTo
    {
        return $this->belongsTo(MallMap::class);
    }
}

<?php

namespace App\Models;

use Database\Factories\MapNodeSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Whether visitors see a shop door or facility node, and when (see
 * App\Services\Availability). Kept by node code, like node names.
 *
 * @property int $id
 * @property string $mall_map_id
 * @property string $node_code
 * @property bool $hidden
 * @property string $when_closed hide or show_closed
 * @property array<string, mixed>|null $schedule null: always on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MapNodeSetting extends Model
{
    /** @use HasFactory<MapNodeSettingFactory> */
    use HasFactory;

    protected $fillable = ['mall_map_id', 'node_code', 'hidden', 'when_closed', 'schedule'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'schedule' => 'array'];
    }

    /**
     * @return BelongsTo<MallMap, $this>
     */
    public function mallMap(): BelongsTo
    {
        return $this->belongsTo(MallMap::class);
    }
}

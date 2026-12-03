<?php

namespace App\Models;

use Database\Factories\MapNodeNameFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A name an administrator gave a node of a map's navigation graph (ISM-114,
 * decision D-025), such as "Atrium centre" for junction G-N0004. Nodes are
 * named by code, so the name stays when the graph is rebuilt.
 *
 * @property int $id
 * @property string $mall_map_id
 * @property string $node_code
 * @property string $name
 */
class MapNodeName extends Model
{
    /** @use HasFactory<MapNodeNameFactory> */
    use HasFactory;

    protected $fillable = ['mall_map_id', 'node_code', 'name'];

    /**
     * @return BelongsTo<MallMap, $this>
     */
    public function mallMap(): BelongsTo
    {
        return $this->belongsTo(MallMap::class);
    }
}

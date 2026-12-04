<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The shop a shop entrance is assigned to (ISM-197). Kept by the entrance's
 * node code, like node names and settings, so it stays when the graph is
 * rebuilt and is copied into a new map version of the same mall.
 *
 * @property int $id
 * @property string $mall_map_id
 * @property string $node_code
 * @property int $map_shop_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MapEntranceShop extends Model
{
    protected $fillable = ['mall_map_id', 'node_code', 'map_shop_id'];

    /**
     * @return BelongsTo<MapShop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(MapShop::class, 'map_shop_id');
    }

    /**
     * @return BelongsTo<MallMap, $this>
     */
    public function mallMap(): BelongsTo
    {
        return $this->belongsTo(MallMap::class);
    }
}

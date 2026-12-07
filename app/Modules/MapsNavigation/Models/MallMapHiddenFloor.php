<?php

namespace App\Modules\MapsNavigation\Models;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One floor of a mall's indoor map explicitly hidden from visitors
 * (excluded from 2D, 3D, routing, QR, and AR views).
 *
 * @property string $hidden_floor_id
 * @property string $mall_id
 * @property string $map_id
 * @property string $floor_code
 * @property string|null $updated_by_user_id
 */
#[Table(name: 'mall_map_hidden_floors', key: 'hidden_floor_id')]
#[Fillable(['mall_id', 'map_id', 'floor_code', 'updated_by_user_id'])]
class MallMapHiddenFloor extends Model
{
    use HasUuids;

    /**
     * @return BelongsTo<Mall, $this>
     */
    public function mall(): BelongsTo
    {
        return $this->belongsTo(Mall::class, 'mall_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}

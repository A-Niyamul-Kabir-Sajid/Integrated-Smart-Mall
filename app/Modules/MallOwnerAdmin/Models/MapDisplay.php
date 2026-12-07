<?php

namespace App\Modules\MallOwnerAdmin\Models;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallOwnerAdmin\Enums\MapDisplayKind;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use Database\Factories\MapDisplayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An ad or sign of one mall for its indoor maps (ISM-198, decision D-033). Mall
 * administrators keep its content; the map service places it in its 3D editor and shows it
 * with this content. It never moves to another mall and is never deleted: removing it takes
 * it off every map and keeps the row, which can then no longer be edited.
 *
 * @property string $display_id
 * @property string $mall_id
 * @property string|null $shop_id
 * @property MapDisplayKind $kind
 * @property string $text
 * @property string $subtitle
 * @property string|null $picture_path on the public disk
 * @property array<string, mixed>|null $schedule when it is shown, in the shared schedule format (null: always)
 * @property bool $hidden
 * @property int $content_version
 * @property Carbon|null $removed_at
 * @property string $created_by_user_id
 */
#[Table(name: 'map_displays', key: 'display_id')]
#[Fillable(['mall_id', 'shop_id', 'kind', 'text', 'subtitle', 'picture_path', 'schedule', 'hidden', 'created_by_user_id'])]
#[UseFactory(MapDisplayFactory::class)]
class MapDisplay extends Model
{
    /** @use HasFactory<MapDisplayFactory> */
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::updating(function (MapDisplay $display): void {
            foreach (['mall_id', 'created_by_user_id'] as $attribute) {
                if ($display->isDirty($attribute)) {
                    throw new LogicException("Map display {$attribute} cannot change.");
                }
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Map displays are never deleted; remove them instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MapDisplayKind::class,
            'schedule' => 'array',
            'hidden' => 'boolean',
            'content_version' => 'integer',
            'removed_at' => 'datetime',
        ];
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * @return BelongsTo<Mall, $this>
     */
    public function mall(): BelongsTo
    {
        return $this->belongsTo(Mall::class, 'mall_id');
    }

    /**
     * @return BelongsTo<Shop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}

<?php

namespace App\Models;

use Database\Factories\MapShopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The map service's copy of one Smart Mall app shop (ISM-197, D-032). The
 * app owns it: its stable ids, name, codes and opening schedule arrive with
 * the shops:sync ability and are never typed in here. The map service owns
 * where its entrances are and which entrances are assigned to it.
 *
 * @property int $id
 * @property string $mall_id the Smart Mall app's stable mall id
 * @property string $shop_id the Smart Mall app's stable shop id, unique in its mall
 * @property string $name
 * @property list<string>|null $codes the shop's unit codes, if the app has any (shown, never used as identity)
 * @property array<string, mixed>|null $schedule opening schedule in the shared format (Availability); null: no hours, closed
 * @property string $timezone the time zone its hours are in
 * @property int $synced_version the version of the last update taken; older ones are ignored
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MapShop extends Model
{
    /** @use HasFactory<MapShopFactory> */
    use HasFactory;

    protected $fillable = ['mall_id', 'shop_id', 'name', 'codes', 'schedule', 'timezone', 'synced_version', 'synced_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'codes' => 'array',
            'schedule' => 'array',
            'synced_version' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * The maps the shop is attached to.
     *
     * @return BelongsToMany<MallMap, $this>
     */
    public function maps(): BelongsToMany
    {
        return $this->belongsToMany(MallMap::class, 'map_shop_attachments')->withTimestamps();
    }

    /**
     * @return HasMany<MapEntranceShop, $this>
     */
    public function entranceLinks(): HasMany
    {
        return $this->hasMany(MapEntranceShop::class);
    }

    /**
     * The name with its codes, as the editor's Shop selector shows it.
     */
    public function label(): string
    {
        $codes = array_values($this->codes ?? []);

        return $codes === [] ? $this->name : $this->name.' ('.implode(', ', $codes).')';
    }
}

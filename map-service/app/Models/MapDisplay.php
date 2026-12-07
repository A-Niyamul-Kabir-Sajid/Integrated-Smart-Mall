<?php

namespace App\Models;

use Database\Factories\MapDisplayFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The map service's copy of one Smart Mall app ad or sign (ISM-198, D-033).
 * The app owns its content: kind, text, second line, picture, schedule and
 * hidden, sent with the displays:sync ability and never typed in here. The
 * map service owns where it stands on each map: one annotation per map,
 * placed only in the 3D editor.
 *
 * @property int $id
 * @property string $mall_id the Smart Mall app's stable mall id
 * @property string $display_id the Smart Mall app's stable display id, unique in its mall
 * @property string $kind advertisement or shop_sign
 * @property string $text
 * @property string $subtitle
 * @property string|null $picture_path the picture on the local disk, stored once for every map
 * @property string|null $picture_sha256 the SHA-256 of the picture's bytes; the same picture sent again is kept
 * @property array<string, mixed>|null $schedule when it is shown (null: always), see Availability
 * @property bool $hidden taken away from visitors; its placements are kept
 * @property int $synced_version the version of the last update taken; older ones are ignored
 * @property Carbon|null $synced_at
 * @property Carbon|null $removed_at removed in the Smart Mall app: off every map, and never registered again
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MapDisplay extends Model
{
    /** @use HasFactory<MapDisplayFactory> */
    use HasFactory;

    protected $fillable = ['mall_id', 'display_id', 'kind', 'shop_id', 'text', 'subtitle', 'picture_path', 'picture_sha256', 'schedule', 'hidden', 'synced_version', 'synced_at', 'removed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedule' => 'array',
            'hidden' => 'boolean',
            'synced_version' => 'integer',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * The maps the display is listed on.
     *
     * @return BelongsToMany<MallMap, $this>
     */
    public function maps(): BelongsToMany
    {
        return $this->belongsToMany(MallMap::class, 'map_display_attachments')->withTimestamps();
    }

    /**
     * Its placements, at most one per map.
     *
     * @return HasMany<Annotation, $this>
     */
    public function placements(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    /**
     * The kind in words: "advertisement" or "shop sign".
     */
    public function kindLabel(): string
    {
        return str_replace('_', ' ', $this->kind);
    }
}

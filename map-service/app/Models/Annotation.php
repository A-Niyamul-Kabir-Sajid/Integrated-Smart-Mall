<?php

namespace App\Models;

use Database\Factories\AnnotationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shop sign or advertisement placed in 3D on a map. Position and facing are
 * in the map's mall frame (metres, z up, yaw counterclockwise from +x).
 *
 * @property string $id
 * @property string $mall_map_id
 * @property int|null $map_display_id The Smart Mall app ad or sign it places (ISM-198): its content comes from there
 * @property int|null $map_shop_id The Smart Mall app shop linked to a shop sign, when chosen from the mall directory
 * @property string $code
 * @property string $kind
 * @property string|null $floor_code
 * @property string|null $unit_code
 * @property bool $hidden Taken away from visitors
 * @property string $when_closed hide or show_closed, outside its schedule
 * @property array<string, mixed>|null $schedule Its hours (null: always on), see Availability
 * @property string|null $node_code The node of its floor it is tied to (see AnnotationNodeTie)
 * @property string $text
 * @property string $subtitle
 * @property string $background
 * @property string $color
 * @property string|null $image_path
 * @property float $width_m
 * @property float $lift_m
 * @property string $mount
 * @property float $x_m
 * @property float $y_m
 * @property float $z_m
 * @property float $yaw_deg
 */
class Annotation extends Model
{
    /** @use HasFactory<AnnotationFactory> */
    use HasFactory, HasUuids;

    public const KINDS = ['shop_sign', 'advertisement'];

    public const MOUNTS = ['wall', 'floor'];

    protected $fillable = [
        'code', 'kind', 'floor_code', 'unit_code', 'node_code', 'text', 'subtitle', 'background', 'color', 'image_path',
        'width_m', 'lift_m', 'mount', 'x_m', 'y_m', 'z_m', 'yaw_deg', 'hidden', 'when_closed', 'schedule',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hidden' => 'boolean',
            'schedule' => 'array',
            'width_m' => 'float',
            'lift_m' => 'float',
            'x_m' => 'float',
            'y_m' => 'float',
            'z_m' => 'float',
            'yaw_deg' => 'float',
        ];
    }

    /**
     * @return BelongsTo<MallMap, $this>
     */
    public function mallMap(): BelongsTo
    {
        return $this->belongsTo(MallMap::class);
    }

    /**
     * The Smart Mall app ad or sign this annotation places, if any (ISM-198, D-033).
     *
     * @return BelongsTo<MapDisplay, $this>
     */
    public function display(): BelongsTo
    {
        return $this->belongsTo(MapDisplay::class, 'map_display_id');
    }

    /**
     * The Smart Mall app shop linked to this shop sign, if chosen from the mall directory.
     *
     * @return BelongsTo<MapShop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(MapShop::class, 'map_shop_id');
    }
}

<?php

namespace App\Models;

use Database\Factories\MapFacilityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * The map service's copy of one Smart Mall app facility (ISM-94, D-033).
 * The app owns it: its stable ids, name, type, floor code, accessibility,
 * status and location note arrive with the facilities:sync ability and are
 * never typed in here. The map service owns the node it stands on in each
 * map, set only in the 3D editor.
 *
 * @property int $id
 * @property string $mall_id the Smart Mall app's stable mall id
 * @property string $facility_id the Smart Mall app's stable facility id, unique in its mall
 * @property string $name
 * @property string $facility_type toilet, prayer_room, information, exit, atm, lift or other
 * @property string $floor_code the floor it is on, as the Smart Mall app has it; matched to the map's floor codes
 * @property bool $is_accessible
 * @property string $status open, temporarily_closed or archived
 * @property string|null $location_note
 * @property int $synced_version the version of the last update taken; older ones are ignored
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MapFacility extends Model
{
    /** @use HasFactory<MapFacilityFactory> */
    use HasFactory;

    public const STATUSES = ['open', 'temporarily_closed', 'archived'];

    public const TYPES = ['toilet', 'prayer_room', 'information', 'exit', 'atm', 'lift', 'other'];

    protected $fillable = ['mall_id', 'facility_id', 'name', 'facility_type', 'floor_code', 'is_accessible', 'status', 'location_note', 'synced_version', 'synced_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_accessible' => 'boolean',
            'synced_version' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * The maps the facility is listed on.
     *
     * @return BelongsToMany<MallMap, $this>
     */
    public function maps(): BelongsToMany
    {
        return $this->belongsToMany(MallMap::class, 'map_facility_attachments')->withTimestamps();
    }

    /**
     * The type in words, such as "prayer room".
     */
    public function typeLabel(): string
    {
        return str_replace('_', ' ', $this->facility_type);
    }
}

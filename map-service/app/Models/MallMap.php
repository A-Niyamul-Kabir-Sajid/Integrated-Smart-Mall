<?php

namespace App\Models;

use Database\Factories\MallMapFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An imported map package: map_package.json plus its floor files, stored under
 * storage/app/private/{storage_dir}.
 *
 * @property string $id
 * @property string $name
 * @property string|null $mall_ref the Smart Mall app's mall slug this map belongs to
 * @property string $status
 * @property int $annotation_revision
 * @property int $format_version
 * @property Carbon|null $package_generated_at
 * @property string $storage_dir
 * @property array<string, int> $stats
 * @property list<string> $floor_codes
 * @property string|null $timezone The mall's time zone for opening hours (null: config('mapservice.timezone'))
 * @property string|null $shop_editor_mall_id the Smart Mall app mall that edits the map's shop list (ISM-197, D-032); other keys only view it. Null: the first mall to attach a shop takes it
 */
class MallMap extends Model
{
    /** @use HasFactory<MallMapFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'mall_ref', 'status', 'format_version', 'package_generated_at', 'storage_dir', 'stats', 'floor_codes', 'timezone', 'shop_editor_mall_id', 'hide_unlinked_items'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format_version' => 'integer',
            'annotation_revision' => 'integer',
            'package_generated_at' => 'datetime',
            'stats' => 'array',
            'floor_codes' => 'array',
            'hide_unlinked_items' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Annotation, $this>
     */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class)->orderBy('code');
    }

    /**
     * @return HasMany<MapFloor, $this>
     */
    public function floors(): HasMany
    {
        return $this->hasMany(MapFloor::class)->orderBy('elevation_m');
    }

    /**
     * @return HasMany<MapNode, $this>
     */
    public function nodes(): HasMany
    {
        return $this->hasMany(MapNode::class);
    }

    /**
     * @return HasMany<MapEdge, $this>
     */
    public function edges(): HasMany
    {
        return $this->hasMany(MapEdge::class);
    }

    /**
     * @return HasMany<MapConnector, $this>
     */
    public function connectors(): HasMany
    {
        return $this->hasMany(MapConnector::class);
    }

    /**
     * @return HasMany<MapShopEntrance, $this>
     */
    public function shopEntrances(): HasMany
    {
        return $this->hasMany(MapShopEntrance::class);
    }

    /**
     * @return HasMany<MapFacilityAnchor, $this>
     */
    public function facilityAnchors(): HasMany
    {
        return $this->hasMany(MapFacilityAnchor::class);
    }

    /**
     * @return HasMany<MapCheckpointAnchor, $this>
     */
    public function checkpointAnchors(): HasMany
    {
        return $this->hasMany(MapCheckpointAnchor::class);
    }

    /**
     * @return HasMany<MapEndPoint, $this>
     */
    public function endPoints(): HasMany
    {
        return $this->hasMany(MapEndPoint::class)->orderBy('name');
    }

    /**
     * @return HasMany<MapPath, $this>
     */
    public function paths(): HasMany
    {
        return $this->hasMany(MapPath::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<MapGraphEdit, $this>
     */
    public function graphEdits(): HasMany
    {
        return $this->hasMany(MapGraphEdit::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<MapNodeName, $this>
     */
    public function nodeNames(): HasMany
    {
        return $this->hasMany(MapNodeName::class)->orderBy('node_code');
    }

    /**
     * Hide and opening hours of doors and facilities (Availability).
     *
     * @return HasMany<MapNodeSetting, $this>
     */
    public function nodeSettings(): HasMany
    {
        return $this->hasMany(MapNodeSetting::class)->orderBy('node_code');
    }

    /**
     * The Smart Mall app shops attached to this map (ISM-197), the ones its
     * entrances can be assigned to, by name.
     *
     * @return BelongsToMany<MapShop, $this>
     */
    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(MapShop::class, 'map_shop_attachments')->withTimestamps()->orderBy('map_shops.name');
    }

    /**
     * The Smart Mall app's facilities listed on this map (ISM-94, D-033), by name.
     *
     * @return BelongsToMany<MapFacility, $this>
     */
    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(MapFacility::class, 'map_facility_attachments')->withTimestamps()->orderBy('map_facilities.name');
    }

    /**
     * The Smart Mall app's ads and signs listed on this map (ISM-198, D-033), by text.
     *
     * @return BelongsToMany<MapDisplay, $this>
     */
    public function displays(): BelongsToMany
    {
        return $this->belongsToMany(MapDisplay::class, 'map_display_attachments')->withTimestamps()->orderBy('map_displays.text');
    }

    /**
     * Which shop each assigned shop entrance belongs to, by node code.
     *
     * @return HasMany<MapEntranceShop, $this>
     */
    public function entranceShops(): HasMany
    {
        return $this->hasMany(MapEntranceShop::class)->orderBy('node_code');
    }

    /**
     * The API keys granted this map (ISM-194, D-030), in the order they were
     * granted. Keys from before grants reach every map and are not listed.
     *
     * @return BelongsToMany<ApiKey, $this>
     */
    public function apiKeys(): BelongsToMany
    {
        return $this->belongsToMany(ApiKey::class, 'api_key_map')->withTimestamps()->orderByPivot('created_at')->orderBy('api_keys.id');
    }

    /**
     * The published map of a Smart Mall app mall, if any; with $key, only
     * when that key may use it.
     */
    public static function publishedFor(string $mallRef, ?ApiKey $key = null): ?self
    {
        $map = self::query()->where('mall_ref', $mallRef)->where('status', 'published')->first();

        return $map === null || ($key !== null && ! $key->allows($map)) ? null : $map;
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * The decoded map_package.json.
     *
     * @return array<string, mixed>
     */
    public function package(): array
    {
        return json_decode(Storage::disk('local')->get($this->storage_dir.'/map_package.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}

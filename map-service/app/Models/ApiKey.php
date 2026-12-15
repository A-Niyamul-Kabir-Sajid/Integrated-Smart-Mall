<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A key another app uses to call /api/v1. Only the SHA-256 hash of the key is
 * stored; the prefix is kept so people can tell keys apart.
 *
 * The name is the mall (or app) the key was given to. A key reaches only the
 * maps granted to it (ISM-194, D-030); every key granted a map uses the same
 * map. A key with no grants is from before grants and reaches every map.
 *
 * @property int $id
 * @property string $name the mall or app the key was given to (the "mall name")
 * @property string|null $mall_id the stable id of the Smart Mall app mall the key serves (ISM-197); shops:sync needs it
 * @property string|null $mall_ref the slug of that mall, learned when the Smart Mall app checks the key; maps given to the key without a mall are linked to it (D-041)
 * @property string $prefix
 * @property string $key_hash
 * @property string|null $key_encrypted
 * @property list<string> $abilities
 * @property list<string>|null $allowed_origins web origins that may frame the embedded map
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property int|null $reissued_from_id the revoked key this one replaces
 */
class ApiKey extends Model
{
    public const ABILITIES = [
        'maps:read' => 'Read published maps, their package and their signs and advertisements',
        'annotations:write' => 'Create, change and delete signs and advertisements',
        'graph:write' => 'Close and reopen walkways of published maps',
        'shops:sync' => 'Attach the shops of its mall to its maps, assign them to shop entrances and keep their names and opening hours in step (nothing else: no moving entrances, no walkways, no signs)',
        'facilities:sync' => 'List the facilities of its mall on the maps it edits and keep their names, types, floors and status in step (nothing else: placing them on a node is done in the 3D editor)',
        'displays:sync' => 'List the ads and signs of its mall on the maps it edits and keep their text, picture, schedule and hidden state in step, or remove them (nothing else: placing them is done in the 3D editor)',
    ];

    /** Abilities that act for one Smart Mall app mall, so the key must name it (D-032, D-033). */
    public const MALL_ABILITIES = ['shops:sync', 'facilities:sync', 'displays:sync'];

    /** The pattern of a Smart Mall app mall or shop id. */
    public const ID_PATTERN = '[A-Za-z0-9][A-Za-z0-9_.:\-]{0,63}';

    protected $fillable = ['name', 'mall_id', 'prefix', 'key_hash', 'key_encrypted', 'abilities', 'allowed_origins', 'last_used_at', 'expires_at', 'revoked_at', 'reissued_from_id'];

    protected $hidden = ['key_hash', 'key_encrypted'];

    /** @var list<string>|null the granted map ids, loaded once per request */
    private ?array $grantedMapIds = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'key_encrypted' => 'encrypted',
            'abilities' => 'array',
            'allowed_origins' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Full 44-character secret key for signed-in map-service admins to copy,
     * or null for legacy hash-only keys issued before encrypted storage.
     */
    public function plainKey(): ?string
    {
        try {
            $plain = $this->key_encrypted;
        } catch (DecryptException) {
            return null;
        }

        return is_string($plain) && $plain !== '' ? $plain : null;
    }

    /**
     * The maps this key may use, in the order they were granted.
     *
     * @return BelongsToMany<MallMap, $this>
     */
    public function maps(): BelongsToMany
    {
        return $this->belongsToMany(MallMap::class, 'api_key_map')->withTimestamps()->orderByPivot('created_at')->orderBy('mall_maps.name');
    }

    /**
     * @return BelongsTo<ApiKey, $this>
     */
    public function reissuedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reissued_from_id');
    }

    public static function hashOf(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    /**
     * @return list<string>
     */
    public function origins(): array
    {
        return array_values($this->allowed_origins ?? []);
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    /**
     * Ids of the maps granted to this key; empty for a key that reaches every map.
     *
     * @return list<string>
     */
    public function grantedMapIds(): array
    {
        return $this->grantedMapIds ??= $this->maps()->pluck('mall_maps.id')->all();
    }

    /**
     * Whether this key reaches every map (a key from before grants).
     */
    public function reachesEveryMap(): bool
    {
        return $this->grantedMapIds() === [];
    }

    /**
     * Whether this key may use $map.
     */
    public function allows(MallMap $map): bool
    {
        return $this->allowsId($map->id);
    }

    /**
     * Whether this key may use the map with id $mapId.
     */
    public function allowsId(string $mapId): bool
    {
        return $this->reachesEveryMap() || in_array($mapId, $this->grantedMapIds(), true);
    }

    /**
     * Forget the granted maps loaded for this request (after they change).
     */
    public function forgetGrants(): void
    {
        $this->grantedMapIds = null;
        $this->unsetRelation('maps');
    }
}

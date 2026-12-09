<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\MallMap;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates, changes and revokes API keys. A key looks like ism_<40 random
 * characters>; only its SHA-256 hash is stored, so the key itself is shown
 * once and can never be shown again. Changing a key's mall name, mall id,
 * maps, abilities, expiry or origins keeps the same key (ISM-194, D-030).
 * A key with shops:sync must name the Smart Mall app mall it serves by its
 * stable id (ISM-197). A key whose mall slug is known links the maps it is
 * given without a mall to that mall (D-037).
 */
class ApiKeyIssuer
{
    public const NAME_MAX = 80;

    public function __construct(private MapPublisher $publisher) {}

    /**
     * @param  list<string>  $abilities
     * @param  list<string>  $allowedOrigins  web origins that may frame the embedded map
     * @param  list<string>  $mapIds  the maps the key may use; empty: every map (only from the command line)
     * @param  string|null  $mallId  the Smart Mall app's stable mall id (needed for shops:sync)
     * @return array{0: ApiKey, 1: string} the stored key and the plain key to show once
     *
     * @throws InvalidArgumentException
     */
    public function issue(string $name, array $abilities, ?Carbon $expiresAt = null, array $allowedOrigins = [], array $mapIds = [], ?string $mallId = null): array
    {
        $origins = $this->normaliseOrigins($allowedOrigins);
        $abilities = $this->checkAbilities($abilities);
        $mapIds = $this->checkMaps($mapIds, required: false);
        $mallId = $this->checkMallId($mallId, $abilities);

        return DB::transaction(function () use ($name, $abilities, $expiresAt, $origins, $mapIds, $mallId): array {
            $plain = 'ism_'.Str::random(40);
            $key = ApiKey::create([
                'name' => $this->checkName($name),
                'mall_id' => $mallId,
                'prefix' => substr($plain, 0, 12),
                'key_hash' => ApiKey::hashOf($plain),
                'key_encrypted' => $plain,
                'abilities' => $abilities,
                'allowed_origins' => $origins,
                'expires_at' => $expiresAt,
            ]);
            $key->maps()->attach($mapIds);
            $this->publisher->linkMapsOfKey($key);

            return [$key, $plain];
        });
    }

    /**
     * Re-issue a revoked or expired key in place so the previous API key works
     * again with the same mall name, mall id, maps, abilities and origins. No
     * new key row or secret is created. If the key had expired, its expiry runs
     * as long from now as it originally did.
     *
     * @throws InvalidArgumentException when the key is still active
     */
    public function reissue(ApiKey $key): ApiKey
    {
        if ($key->isActive()) {
            throw new InvalidArgumentException("“{$key->name}” is still active: revoke it first, or extend it.");
        }

        $expiresAt = $key->expires_at;
        if ($key->isExpired()) {
            $lifetime = max(1, (int) round($key->created_at->diffInDays($key->expires_at)));
            $expiresAt = now()->addDays($lifetime);
        }

        $key->forceFill([
            'revoked_at' => null,
            'expires_at' => $expiresAt,
        ])->save();

        return $key;
    }

    /**
     * Replace the secret of an existing key in place (useful for legacy
     * hash-only keys so admins can copy a fresh 44-character secret while
     * keeping the key's name, mall id, maps, abilities, expiry and origins).
     */
    public function regenerateSecret(ApiKey $key): string
    {
        $plain = 'ism_'.Str::random(40);
        $key->forceFill([
            'prefix' => substr($plain, 0, 12),
            'key_hash' => ApiKey::hashOf($plain),
            'key_encrypted' => $plain,
        ])->save();

        return $plain;
    }

    /**
     * Atomically validate and update an existing key's settings in one
     * transaction without rotating, revoking, or reactivating the key.
     *
     * When $mapIds is null, existing map grants are preserved (keeping a
     * legacy "all maps" key unrestricted until maps are explicitly chosen).
     *
     * @param  list<string>  $abilities
     * @param  list<string>  $allowedOrigins
     * @param  list<string>|null  $mapIds
     * @param  'keep'|'never'|int  $expiryChange
     *
     * @throws InvalidArgumentException
     */
    public function update(
        ApiKey $key,
        string $name,
        ?string $mallId,
        array $abilities,
        array $allowedOrigins,
        ?array $mapIds,
        string|int $expiryChange = 'keep',
    ): ApiKey {
        $cleanName = $this->checkName($name);

        if ($key->isRevoked()) {
            $key->forceFill(['name' => $cleanName])->save();

            return $key;
        }

        $cleanAbilities = $this->checkAbilities($abilities);
        $cleanMallId = $this->checkMallId($mallId, $cleanAbilities);
        $cleanOrigins = $this->normaliseOrigins($allowedOrigins);
        $cleanMapIds = $mapIds === null ? null : $this->checkMaps($mapIds, required: true);

        if ($expiryChange === 'keep') {
            $expiresAt = $key->expires_at;
        } elseif ($expiryChange === 'never') {
            $expiresAt = null;
        } else {
            $from = $key->expires_at !== null && $key->expires_at->isFuture() ? $key->expires_at : now();
            $expiresAt = $from->copy()->addDays((int) $expiryChange);
        }

        return DB::transaction(function () use ($key, $cleanName, $cleanMallId, $cleanAbilities, $cleanOrigins, $cleanMapIds, $expiresAt): ApiKey {
            $key->forceFill([
                'name' => $cleanName,
                'mall_id' => $cleanMallId,
                'abilities' => $cleanAbilities,
                'allowed_origins' => $cleanOrigins,
                'expires_at' => $expiresAt,
            ])->save();

            if ($cleanMapIds !== null) {
                $key->maps()->sync($cleanMapIds);
                $key->forgetGrants();
                $this->publisher->linkMapsOfKey($key);
            }

            return $key;
        });
    }

    /**
     * Give the key another mall name. Which maps it reaches does not change.
     */
    public function rename(ApiKey $key, string $name): void
    {
        $key->forceFill(['name' => $this->checkName($name)])->save();
    }

    /**
     * Replace the maps the key may use (at least one).
     *
     * @param  list<string>  $mapIds
     */
    public function setMaps(ApiKey $key, array $mapIds): void
    {
        $key->maps()->sync($this->checkMaps($mapIds, required: true));
        $key->forgetGrants();
        $this->publisher->linkMapsOfKey($key);
    }

    /**
     * @param  list<string>  $abilities
     *
     * @throws InvalidArgumentException
     */
    public function setAbilities(ApiKey $key, array $abilities): void
    {
        $abilities = $this->checkAbilities($abilities);
        $this->checkMallId($key->mall_id, $abilities);
        $key->forceFill(['abilities' => $abilities])->save();
    }

    /**
     * Give the key the stable id of the Smart Mall app mall it serves, or
     * take it away with null (not while it has shops:sync). Its maps, mall
     * name and secret stay the same.
     *
     * @throws InvalidArgumentException
     */
    public function setMallId(ApiKey $key, ?string $mallId): void
    {
        $key->forceFill(['mall_id' => $this->checkMallId($mallId, $key->abilities)])->save();
    }

    /**
     * Move the expiry $days later, from today when the key has already
     * expired, or take it away with null. The key itself stays the same; a
     * revoked key cannot be extended.
     *
     * @throws InvalidArgumentException for a revoked key
     */
    public function extend(ApiKey $key, ?int $days): void
    {
        if ($key->isRevoked()) {
            throw new InvalidArgumentException("“{$key->name}” is revoked: re-issue it instead.");
        }
        $from = $key->expires_at !== null && $key->expires_at->isFuture() ? $key->expires_at : now();
        $key->forceFill(['expires_at' => $days === null ? null : $from->copy()->addDays($days)])->save();
    }

    /**
     * Replace the origins that may frame this key's embedded map.
     *
     * @param  list<string>  $origins
     */
    public function setOrigins(ApiKey $key, array $origins): void
    {
        $key->forceFill(['allowed_origins' => $this->normaliseOrigins($origins)])->save();
    }

    /**
     * Each origin as scheme://host[:port], lower case, without a path.
     *
     * @param  list<string>  $origins
     * @return list<string>
     *
     * @throws InvalidArgumentException for anything that is not an http(s) origin
     */
    public function normaliseOrigins(array $origins): array
    {
        $clean = [];
        foreach ($origins as $origin) {
            $origin = trim((string) $origin);
            if ($origin === '') {
                continue;
            }
            $parts = parse_url($origin);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! preg_match('/^[a-z0-9.\-]+$/', $host)
                || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment']) || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
                throw new InvalidArgumentException("“{$origin}” is not an origin; write it like https://mall.example.com or http://127.0.0.1:8000.");
            }
            $clean[] = $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        }

        return array_values(array_unique($clean));
    }

    public function revoke(ApiKey $key): void
    {
        if ($key->revoked_at === null) {
            $key->forceFill(['revoked_at' => now()])->save();
        }
    }

    /**
     * Delete a revoked or expired key for good, with its map grants; a key
     * re-issued from it forgets which key it replaced. Its maps, their malls
     * and everything on them stay. An active key is refused: revoke it first,
     * so no app loses its map by one click.
     *
     * @throws InvalidArgumentException when the key is still active
     */
    public function delete(ApiKey $key): void
    {
        if ($key->isActive()) {
            throw new InvalidArgumentException("“{$key->name}” is still active: revoke it first, then delete it.");
        }

        DB::transaction(function () use ($key): void {
            $key->maps()->detach();
            ApiKey::query()->where('reissued_from_id', $key->id)->update(['reissued_from_id' => null]);
            $key->delete();
        });
    }

    /**
     * The active key matching $plain, or null.
     */
    public function find(string $plain): ?ApiKey
    {
        if (! str_starts_with($plain, 'ism_') || strlen($plain) !== 44) {
            return null;
        }
        $key = ApiKey::query()->where('key_hash', ApiKey::hashOf($plain))->first();

        return $key !== null && $key->isActive() ? $key : null;
    }

    /**
     * @param  list<string>  $abilities
     *
     * @throws InvalidArgumentException when it is not an id, or shops:sync has none
     */
    private function checkMallId(?string $mallId, array $abilities): ?string
    {
        $mallId = trim((string) $mallId);
        if ($mallId !== '' && ! preg_match('/^'.ApiKey::ID_PATTERN.'$/', $mallId)) {
            throw new InvalidArgumentException('A mall id is 1 to 64 letters, digits, dots, colons, dashes or underscores, as the Smart Mall app gives it.');
        }
        $needsMall = array_values(array_intersect(ApiKey::MALL_ABILITIES, $abilities));
        if ($mallId === '' && $needsMall !== []) {
            throw new InvalidArgumentException('A key with '.implode(' or ', $needsMall).' needs the Smart Mall app mall id it serves.');
        }

        return $mallId === '' ? null : $mallId;
    }

    private function checkName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw new InvalidArgumentException('Give the mall name in 1 to '.self::NAME_MAX.' characters.');
        }

        return $name;
    }

    /**
     * @param  list<string>  $abilities
     * @return list<string>
     */
    private function checkAbilities(array $abilities): array
    {
        $abilities = array_values(array_unique($abilities));
        if ($abilities === [] || array_diff($abilities, array_keys(ApiKey::ABILITIES)) !== []) {
            throw new InvalidArgumentException('Choose abilities from: '.implode(', ', array_keys(ApiKey::ABILITIES)).'.');
        }

        return $abilities;
    }

    /**
     * @param  list<string>  $mapIds
     * @return list<string>
     */
    private function checkMaps(array $mapIds, bool $required): array
    {
        $mapIds = array_values(array_unique(array_map('strval', $mapIds)));
        if ($required && $mapIds === []) {
            throw new InvalidArgumentException('Choose at least one map.');
        }
        $known = MallMap::query()->whereKey($mapIds)->pluck('id')->all();
        if (count($known) !== count($mapIds)) {
            throw new InvalidArgumentException('Choose maps from the list.');
        }

        return $mapIds;
    }
}

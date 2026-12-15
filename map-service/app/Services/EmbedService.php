<?php

namespace App\Services;

use App\Exceptions\RouteNotPossible;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * The embedded map (ISM-64). An app's server asks for a short-lived signed
 * link with its API key and puts it in an iframe; the key never reaches the
 * browser. The page then talks to this service with an encrypted session
 * token that names the map and the key, so revoking the key or unpublishing
 * the map ends every open embed. An open embed can ask for a link to the AR
 * directions page (ISM-65) of the same key and map.
 */
class EmbedService
{
    public const LANGUAGES = ['en', 'bn'];

    /**
     * @param  array{from?: string|null, to?: list<string>, step_free?: bool, cost?: string, lang?: string, minutes?: int, hidden_floors?: list<string>}  $options
     * @return array{url: string, expires_at: string}
     *
     * @throws InvalidArgumentException when the key may not be framed anywhere
     */
    public function link(ApiKey $key, MallMap $map, array $options): array
    {
        if ($key->origins() === []) {
            throw new InvalidArgumentException('This API key has no sites allowed to show the embedded map. Add the app\'s origin (for example http://127.0.0.1:8000) on the API keys page.');
        }

        $hiddenFloors = $this->normaliseHiddenFloors($options['hidden_floors'] ?? []);
        $expiresAt = now()->addMinutes(max(1, min(60, (int) ($options['minutes'] ?? config('mapservice.embed_link_minutes', 15)))));
        $parameters = array_filter([
            'mallMap' => $map->id,
            'key' => $key->id,
            'from' => $options['from'] ?? null,
            'to' => $options['to'] ?? [],
            'step_free' => ! empty($options['step_free']) ? 1 : null,
            'cost' => ($options['cost'] ?? 'time') === 'distance' ? 'distance' : null,
            'lang' => in_array($options['lang'] ?? 'en', self::LANGUAGES, true) ? ($options['lang'] ?? 'en') : 'en',
            'hf' => $hiddenFloors,
        ], fn ($value): bool => $value !== null && $value !== []);

        return [
            'url' => URL::temporarySignedRoute('embed.show', $expiresAt, $parameters),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * A short-lived signed link to the AR directions page (ISM-65) for the
     * key and map of an open embedded map. The page opens in its own tab.
     *
     * @param  array{to: string, from?: string|null, step_free?: bool, cost?: string, lang?: string, hidden_floors?: list<string>}  $options
     * @return array{url: string, expires_at: string}
     */
    public function arLink(ApiKey $key, MallMap $map, array $options): array
    {
        $hiddenFloors = $this->normaliseHiddenFloors($options['hidden_floors'] ?? []);
        $expiresAt = now()->addMinutes(max(1, min(60, (int) config('mapservice.embed_link_minutes', 15))));
        $parameters = array_filter([
            'mallMap' => $map->id,
            'key' => $key->id,
            'to' => $options['to'],
            'from' => $options['from'] ?? null,
            'step_free' => ! empty($options['step_free']) ? 1 : null,
            'cost' => ($options['cost'] ?? 'time') === 'distance' ? 'distance' : null,
            'lang' => in_array($options['lang'] ?? 'en', self::LANGUAGES, true) ? ($options['lang'] ?? 'en') : 'en',
            'hf' => $hiddenFloors,
        ], fn ($value): bool => $value !== null && $value !== '' && $value !== []);

        return [
            'url' => URL::temporarySignedRoute('embed.ar', $expiresAt, $parameters),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * A session token for the page opened from a signed link.
     *
     * @param  list<string>  $hiddenFloors
     */
    public function token(ApiKey $key, MallMap $map, array $hiddenFloors = []): string
    {
        return Crypt::encryptString((string) json_encode([
            'm' => $map->id,
            'k' => $key->id,
            'e' => now()->addMinutes((int) config('mapservice.embed_session_minutes', 240))->getTimestamp(),
            'hf' => $this->normaliseHiddenFloors($hiddenFloors),
        ]));
    }

    /**
     * A session token for the administrators' directions tester (ISM-204): it
     * names a signed-in map-service administrator instead of an API key, so it
     * also reads draft maps. It is only ever written into a page behind the
     * admin sign-in, and lasts at most two hours.
     */
    public function adminToken(User $user, MallMap $map): string
    {
        return Crypt::encryptString((string) json_encode([
            'm' => $map->id,
            'a' => $user->id,
            'e' => now()->addMinutes(min(120, (int) config('mapservice.embed_session_minutes', 240)))->getTimestamp(),
            'hf' => [],
        ]));
    }

    /**
     * The key and map of a session token, if it is genuine, unexpired, the key
     * is still active, still granted the map, and the map is still published.
     * An administrator's token (adminToken) needs the administrator to still
     * exist, and reads the map whether or not it is published.
     *
     * @return array{key: ApiKey|null, map: MallMap, hidden_floors: list<string>, admin?: User}|null
     */
    public function session(?string $token, ?string $mapId = null): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        try {
            $payload = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }
        if (! is_array($payload) || ! isset($payload['m'], $payload['e']) || Carbon::createFromTimestamp((int) $payload['e'])->isPast()) {
            return null;
        }
        if ($mapId !== null && $mapId !== $payload['m']) {
            return null;
        }
        if (isset($payload['a']) && ! isset($payload['k'])) {
            $admin = User::query()->find($payload['a']);
            $map = MallMap::query()->find($payload['m']);

            return $admin === null || $map === null ? null : ['key' => null, 'map' => $map, 'hidden_floors' => [], 'admin' => $admin];
        }
        if (! isset($payload['k'])) {
            return null;
        }

        $key = ApiKey::query()->find($payload['k']);
        $map = MallMap::query()->find($payload['m']);
        if ($key === null || ! $key->isActive() || ! $key->can('maps:read') || $map === null || ! $map->isPublished() || ! $key->allows($map)) {
            return null;
        }

        return [
            'key' => $key,
            'map' => $map,
            'hidden_floors' => $this->normaliseHiddenFloors(is_array($payload['hf'] ?? null) ? $payload['hf'] : []),
        ];
    }

    /**
     * Normalise floor codes hidden from visitors: trimmed, unique, sorted.
     *
     * @param  array<mixed>  $codes
     * @return list<string>
     */
    public function normaliseHiddenFloors(array $codes): array
    {
        $clean = [];
        foreach ($codes as $code) {
            if (! is_string($code) && ! is_numeric($code)) {
                continue;
            }
            $value = trim((string) $code);
            if ($value !== '' && strlen($value) <= 20) {
                $clean[strtolower($value)] = $value;
            }
        }
        ksort($clean, SORT_STRING);

        return array_values($clean);
    }

    /**
     * Whether a floor code is hidden from visitors (case-insensitive match).
     *
     * @param  list<string>  $hiddenFloors
     */
    public static function isFloorHidden(string $floorCode, array $hiddenFloors): bool
    {
        if ($hiddenFloors === []) {
            return false;
        }

        $needle = strtolower(trim($floorCode));
        foreach ($hiddenFloors as $hidden) {
            if (strtolower(trim($hidden)) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Floor codes of $map that remain visible after excluding $hiddenFloors.
     *
     * @param  list<string>  $hiddenFloors
     * @return list<string>
     */
    public function visibleFloorCodes(MallMap $map, array $hiddenFloors): array
    {
        return array_values(array_filter(
            $map->floor_codes ?? [],
            fn (string $code): bool => ! self::isFloorHidden($code, $hiddenFloors),
        ));
    }

    /**
     * The Content-Security-Policy of the embed page: only the key's origins may frame it.
     */
    public function contentSecurityPolicy(ApiKey $key, ?string $nonce = null): string
    {
        $modules = $nonce === null ? '' : " 'nonce-{$nonce}' https://cdn.jsdelivr.net/npm/three@0.170.0/";

        return "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'{$modules}; connect-src 'self' blob: data:; frame-ancestors ".implode(' ', $key->origins());
    }

    /**
     * The Content-Security-Policy of the AR page: three.js from the pinned CDN,
     * and never inside a frame (WebXR runs in the page's own tab).
     */
    public function arContentSecurityPolicy(): string
    {
        return "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' https://cdn.jsdelivr.net; connect-src 'self'; frame-ancestors 'none'";
    }

    /**
     * Check a start or destination before it is put in a link.
     *
     * @throws RouteNotPossible
     */
    public function assertPlaceSyntax(?string $place, string $field): void
    {
        if ($place !== null && ! preg_match('/^(checkpoint|node|unit|shop|facility|facility-type|facility-id|point):.{1,190}$/u', $place)) {
            throw new RouteNotPossible('unknown_place', "Write {$field} as kind:value.", $field);
        }
    }
}

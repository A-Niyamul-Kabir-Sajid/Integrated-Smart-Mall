<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\MallMap;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Scoped ISM Map Viewer launch links and session grants for Smart Mall mall
 * administrators whose API key has proper map-configuration access.
 *
 * A signed launch link authenticates one browser session strictly to the
 * granted map (never to /admin/api-keys, /admin/maps, or other malls' maps).
 * Every viewer request re-checks the underlying API key against the database
 * so revoking, expiring, or ungranting the key ends viewer access at once.
 */
class ViewerSessionService
{
    /** Abilities that grant a mall-bound API key access to configure its map in the 3D viewer. */
    public const CONFIGURE_ABILITIES = [
        'annotations:write',
        'graph:write',
        'shops:sync',
        'facilities:sync',
        'displays:sync',
    ];

    public const SESSION_KEY = 'viewer_api_grants';

    public const LINK_MINUTES = 10;

    public const SESSION_MINUTES = 240;

    /**
     * Whether the API key is bound to a Smart Mall mall and has at least one
     * map-configuration/write ability (read-only keys never qualify).
     */
    public function hasConfigureAbility(ApiKey $key): bool
    {
        return $key->mall_id !== null
            && array_intersect($key->abilities, self::CONFIGURE_ABILITIES) !== [];
    }

    /**
     * Whether $key is currently allowed to configure $map in ISM Map Viewer.
     */
    public function canConfigureMap(ApiKey $key, MallMap $map): bool
    {
        if (! $key->isActive() || ! $this->hasConfigureAbility($key) || ! $key->allows($map)) {
            return false;
        }

        return $map->shop_editor_mall_id === null || $map->shop_editor_mall_id === $key->mall_id;
    }

    /**
     * Maps $key is currently permitted to configure, strictly scoped to the
     * key's grants (and optionally prioritized for one mall slug).
     *
     * @return Collection<int, MallMap>
     */
    public function configurableMapsFor(ApiKey $key, ?string $mallRef = null): Collection
    {
        if (! $key->isActive() || ! $this->hasConfigureAbility($key)) {
            return collect();
        }

        $query = MallMap::query()
            ->when(! $key->reachesEveryMap(), fn ($q) => $q->whereKey($key->grantedMapIds()))
            ->where(function ($q) use ($key): void {
                $q->whereNull('shop_editor_mall_id')
                    ->orWhere('shop_editor_mall_id', $key->mall_id);
            });

        if ($mallRef !== null && $mallRef !== '') {
            $query->where(function ($q) use ($mallRef, $key): void {
                $q->where('mall_ref', $mallRef)
                    ->orWhere('shop_editor_mall_id', $key->mall_id);
            });
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")
            ->latest('updated_at')
            ->get()
            ->filter(fn (MallMap $map): bool => $this->canConfigureMap($key, $map))
            ->values();
    }

    /**
     * Generate a short-lived signed URL that establishes a scoped viewer
     * session for $map and redirects to /viewer/index.html?map=<id>.
     *
     * @return array{url: string, expires_at: string, map_id: string, map_name: string, status: string}
     *
     * @throws InvalidArgumentException
     */
    public function launchLink(ApiKey $key, MallMap $map, ?string $returnUrl = null): array
    {
        if (! $this->canConfigureMap($key, $map)) {
            throw new InvalidArgumentException('This API key does not have permission to configure this map in the 3D viewer.');
        }

        $safeReturnUrl = $this->sanitiseReturnUrl($key, $returnUrl);
        $expiresAt = now()->addMinutes(self::LINK_MINUTES);
        $parameters = array_filter([
            'mallMap' => $map->id,
            'key' => $key->id,
            'return_url' => $safeReturnUrl,
        ], fn ($value): bool => $value !== null && $value !== '');

        return [
            'url' => URL::temporarySignedRoute('viewer.launch', $expiresAt, $parameters),
            'expires_at' => $expiresAt->toIso8601String(),
            'map_id' => $map->id,
            'map_name' => $map->name,
            'status' => $map->status,
        ];
    }

    /**
     * Persist a scoped viewer grant for one map inside the browser session.
     */
    public function grantSession(Request $request, ApiKey $key, MallMap $map, ?string $returnUrl = null): void
    {
        $grants = $request->session()->get(self::SESSION_KEY, []);
        if (! is_array($grants)) {
            $grants = [];
        }

        $grants[$map->id] = [
            'key_id' => $key->id,
            'mall_id' => $key->mall_id,
            'return_url' => $this->sanitiseReturnUrl($key, $returnUrl),
            'expires_at' => now()->addMinutes(self::SESSION_MINUTES)->getTimestamp(),
        ];

        $request->session()->put(self::SESSION_KEY, $grants);
    }

    /**
     * Re-verify a browser session's viewer grant for $mapId against live DB state.
     *
     * @return array{key: ApiKey, map: MallMap, return_url: string|null}|null
     */
    public function activeGrant(Request $request, string $mapId): ?array
    {
        $grants = $request->session()->get(self::SESSION_KEY, []);
        $grant = is_array($grants) ? ($grants[$mapId] ?? null) : null;
        if (! is_array($grant) || ! isset($grant['key_id'], $grant['expires_at'])) {
            return null;
        }

        if (Carbon::createFromTimestamp((int) $grant['expires_at'])->isPast()) {
            $this->forgetGrant($request, $mapId);

            return null;
        }

        $key = ApiKey::query()->find($grant['key_id']);
        $map = MallMap::query()->find($mapId);
        if ($key === null || $map === null || ! $this->canConfigureMap($key, $map)) {
            $this->forgetGrant($request, $mapId);

            return null;
        }

        return [
            'key' => $key,
            'map' => $map,
            'return_url' => is_string($grant['return_url'] ?? null) ? $grant['return_url'] : null,
        ];
    }

    /**
     * Keep $returnUrl only if it is an http(s) URL whose origin is listed in
     * the API key's allowed origins (prevents open redirects).
     */
    public function sanitiseReturnUrl(ApiKey $key, ?string $returnUrl): ?string
    {
        $returnUrl = trim((string) $returnUrl);
        if ($returnUrl === '' || strlen($returnUrl) > 500) {
            return null;
        }

        $parts = parse_url($returnUrl);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
        $origin = $scheme.'://'.$host.($port !== null && ! $isDefaultPort ? ':'.$port : '');

        if (! in_array($origin, $key->origins(), true)) {
            return null;
        }

        return $returnUrl;
    }

    /**
     * Granular 3D Viewer edit capabilities granted by an API key's abilities.
     *
     * @return array{annotations: bool, displays: bool, shops: bool, facilities: bool, graph: bool}
     */
    public function permissionsFor(ApiKey $key): array
    {
        return [
            'annotations' => $key->can('annotations:write'),
            'displays' => $key->can('displays:sync'),
            'shops' => $key->can('shops:sync'),
            'facilities' => $key->can('facilities:sync'),
            'graph' => $key->can('graph:write'),
        ];
    }

    /**
     * Enforce granular edit permissions on per-map viewer write endpoints when
     * the session is authenticated via a scoped API-key grant.
     */
    public function canPerformViewerRequest(ApiKey $key, Request $request): bool
    {
        if (in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        return match ($routeName) {
            'admin.maps.visitor-visibility' => $this->hasConfigureAbility($key),
            'admin.maps.annotations.save' => $key->can('annotations:write') || $key->can('displays:sync'),
            'admin.maps.entrances.shop' => $key->can('shops:sync'),
            'admin.maps.facilities.link', 'admin.maps.facilities.unlink' => $key->can('facilities:sync'),
            'admin.maps.floors.update',
            'admin.maps.closures.update',
            'admin.maps.end-points.store',
            'admin.maps.end-points.update',
            'admin.maps.end-points.destroy',
            'admin.maps.paths.store',
            'admin.maps.paths.update',
            'admin.maps.paths.destroy',
            'admin.maps.paths.merge',
            'admin.maps.graph.store',
            'admin.maps.graph.update',
            'admin.maps.graph.destroy',
            'admin.maps.node-names',
            'admin.maps.node-settings',
            'admin.maps.qr-codes.check-all',
            'admin.maps.qr-background',
            'admin.maps.qr-codes.check',
            'admin.maps.qr-codes.rename',
            'admin.maps.qr-codes.background',
            'admin.maps.qr-codes.destroy' => $key->can('graph:write'),
            default => false,
        };
    }

    public function forgetGrant(Request $request, string $mapId): void
    {
        $grants = $request->session()->get(self::SESSION_KEY, []);
        if (is_array($grants) && array_key_exists($mapId, $grants)) {
            unset($grants[$mapId]);
            $request->session()->put(self::SESSION_KEY, $grants);
        }
    }
}

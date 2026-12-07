<?php

namespace App\Http\Middleware;

use App\Models\MallMap;
use App\Services\ApiKeyIssuer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates /api/v1 requests by API key, sent as
 * "Authorization: Bearer ism_..." or "X-Api-Key: ism_...", and checks the
 * ability named in the route (api.key:maps:read), and that the key was
 * granted the map named in the address.
 */
class AuthenticateApiKey
{
    public function __construct(private ApiKeyIssuer $issuer) {}

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $plain = $request->bearerToken() ?? $request->header('X-Api-Key');
        if (! is_string($plain) || $plain === '') {
            return response()->json(['message' => 'Send an API key: Authorization: Bearer <key> or X-Api-Key: <key>.'], 401);
        }

        $key = $this->issuer->find($plain);
        if ($key === null) {
            return response()->json(['message' => 'The API key is unknown, revoked or expired.'], 401);
        }
        if ($ability !== null && $ability !== '' && ! $key->can($ability)) {
            // The reason lets a client tell a key made only to view (ISM-197) from other refusals.
            return response()->json(['message' => "This API key may not do this (needs {$ability}).", 'reason' => 'missing_ability', 'ability' => $ability], 403);
        }

        // A key reaches only the maps granted to it (ISM-194, D-030); another map does not exist for it.
        // This runs before route binding, so the map is still its id here.
        $map = $request->route('mallMap');
        $mapId = $map instanceof MallMap ? $map->id : (is_string($map) ? $map : null);
        if ($mapId !== null && ! $key->allowsId($mapId)) {
            return response()->json(['message' => 'Map not found.'], 404);
        }

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}

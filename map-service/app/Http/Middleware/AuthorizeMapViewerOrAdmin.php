<?php

namespace App\Http\Middleware;

use App\Models\MallMap;
use App\Services\ViewerSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authorises per-map ISM Map Viewer endpoints (/admin/maps/{mallMap}/...) for
 * either a signed-in map-service administrator OR a browser session launched
 * from Smart Mall with a valid scoped API-key viewer grant for that exact map.
 *
 * Runs before SubstituteBindings so an unauthorised caller cannot probe which
 * map IDs exist.
 */
class AuthorizeMapViewerOrAdmin
{
    public function __construct(private ViewerSessionService $viewer) {}

    public function handle(Request $request, Closure $next): Response
    {
        $map = $request->route('mallMap');
        $mapId = $map instanceof MallMap ? $map->id : (is_string($map) ? $map : '');
        if ($mapId !== '') {
            $grant = $this->viewer->activeGrant($request, $mapId);
            if ($grant !== null) {
                if (! $this->viewer->canPerformViewerRequest($grant['key'], $request)) {
                    return response()->json([
                        'message' => 'Your API key does not have permission for this edit action.',
                        'reason' => 'missing_ability',
                    ], 403);
                }

                $request->attributes->set('viewer_grant', $grant);

                return $next($request);
            }
        }

        if (Auth::check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Your map viewer session has expired or your API key no longer has access. Reopen the viewer from Smart Mall or sign in on /login.',
            ], 401);
        }

        return redirect()->guest(route('login'));
    }
}

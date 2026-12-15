<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RouteRequest;
use App\Models\MallMap;
use App\Models\User;
use App\Services\EmbedService;
use App\Services\Routing\RouteDiagnostics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Test directions (ISM-204): a signed-in map-service administrator tries
 * routes on a published or draft map in the same viewer visitors get, with
 * optional diagnostics beside it. Routes come from the visitors' route
 * engine (RoutePlanner); nothing here plans routes of its own. Draft maps
 * stay private: only an administrator's session token reads them.
 */
class DirectionsTestController extends Controller
{
    public function __construct(private EmbedService $embeds, private RouteDiagnostics $diagnostics) {}

    /**
     * The tester page: the visitors' map in a frame and the diagnostics panel.
     */
    public function show(Request $request, MallMap $mallMap): View
    {
        return view('admin.maps.directions', [
            'map' => $mallMap,
            'viewerUrl' => route('admin.maps.directions.viewer', array_filter([
                'mallMap' => $mallMap,
                'from' => is_string($request->query('from')) ? $request->query('from') : null,
                'to' => is_string($request->query('to')) ? $request->query('to') : null,
            ])),
        ]);
    }

    /**
     * The visitors' embedded map, for this administrator: the same page and
     * script, with an administrator's session token instead of an API key's.
     * Only this service's own pages may frame it; AR links are not offered.
     */
    public function viewer(Request $request, MallMap $mallMap): Response
    {
        /** @var User $user */
        $user = $request->user();
        $lang = in_array($request->query('lang'), EmbedService::LANGUAGES, true) ? (string) $request->query('lang') : 'en';
        $config = [
            'mapId' => $mallMap->id,
            'token' => $this->embeds->adminToken($user, $mallMap),
            'dataUrl' => route('embed.data', $mallMap),
            'routeUrl' => route('embed.route', $mallMap),
            'arLinkUrl' => null,
            'from' => is_string($request->query('from')) ? $request->query('from') : null,
            'to' => array_values(array_filter((array) $request->query('to', []), 'is_string')),
            'stepFree' => $request->boolean('step_free'),
            'cost' => $request->query('cost') === 'distance' ? 'distance' : 'time',
            'lang' => $lang,
            'origins' => [$request->getSchemeAndHttpHost()],
        ];
        $nonce = base64_encode(random_bytes(18));

        return response()
            ->view('embed.show', ['config' => $config, 'lang' => $lang, 'map' => $mallMap, 'nonce' => $nonce])
            ->header('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net/npm/three@0.170.0/; connect-src 'self' blob: data:; frame-ancestors 'self'")
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * The route the viewer shows, from the same engine, with the graph's
     * counts, each segment's length and time, the lifts, escalators and
     * stairs taken, and why there is no route when there is none.
     */
    public function diagnostics(RouteRequest $request, MallMap $mallMap): JsonResponse
    {
        return response()->json(['data' => $this->diagnostics->explain(
            $mallMap,
            (string) $request->validated('from'),
            $request->stops(),
            $request->stepFree(),
            $request->cost(),
        )]);
    }
}

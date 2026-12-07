<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\ViewerSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Signed entry point for Smart Mall mall administrators opening ISM Map Viewer
 * (/viewer/index.html?map=<id>) via their mall's API key.
 */
class ViewerLaunchController extends Controller
{
    public function __construct(private ViewerSessionService $viewer) {}

    public function __invoke(Request $request, MallMap $mallMap): RedirectResponse|Response
    {
        $key = ApiKey::query()->find($request->query('key'));
        if ($key === null || ! $this->viewer->canConfigureMap($key, $mallMap)) {
            return response()->view('embed.unavailable', [
                'message' => 'This map viewer link is no longer valid.',
                'hint' => 'Return to Smart Mall and open the 3D Map Viewer again with an API key that has configuration access.',
            ], 403);
        }

        $returnUrl = is_string($request->query('return_url')) ? $request->query('return_url') : null;
        $this->viewer->grantSession($request, $key, $mallMap, $returnUrl);

        return redirect('/viewer/index.html?map='.$mallMap->id);
    }
}

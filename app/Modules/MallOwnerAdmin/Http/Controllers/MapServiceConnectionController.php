<?php

namespace App\Modules\MallOwnerAdmin\Http\Controllers;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\DTOs\MapKeyInspectionData;
use App\Modules\MapsNavigation\Services\MapServiceConnectionService;
use App\Modules\SharedPlatform\Enums\Ability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Per-mall map-service API key administration under /admin/malls/{mall}/map-service.
 * Also handles submissions from the Map service panel embedded on /admin/malls/{mall}/map-displays.
 *
 * Raw API keys are never flashed to the session or rendered back into HTML.
 */
class MapServiceConnectionController extends Controller
{
    public function __construct(private MapServiceConnectionService $connections) {}

    public function show(Request $request, Mall $mall): View
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        return view('mall-admin.map-service.show', [
            'mall' => $mall,
            'summary' => $this->connections->summary($request->user(), $mall, $this->origin($request)),
        ]);
    }

    public function connect(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validateWithBag('mapServiceConnect', [
            'api_key' => ['required', 'string', 'max:255'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ], [
            'api_key.required' => __('Paste an API key from the map service before testing and connecting.'),
        ]);

        try {
            $result = $this->connections->connect(
                $request->user(),
                $mall,
                $data['api_key'],
                isset($data['expected_version']) ? (int) $data['expected_version'] : null,
                $this->origin($request),
            );
        } catch (BusinessRuleViolation $error) {
            return $this->redirectTarget($request, $mall)
                ->withErrors(['api_key' => $error->getMessage()], 'mapServiceConnect');
        }

        return $this->redirectTarget($request, $mall)
            ->with('status', $result['message'])
            ->with('map_service_check', $this->safeCheckPayload($result['inspection'], $mall, $result['replaced'] ? 'replaced' : 'connected'));
    }

    public function replace(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validateWithBag('mapServiceReplace', [
            'api_key' => ['required', 'string', 'max:255'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ], [
            'api_key.required' => __('Enter a new API key to replace the current one. Leaving this field blank keeps the current key.'),
        ]);

        try {
            $result = $this->connections->connect(
                $request->user(),
                $mall,
                $data['api_key'],
                isset($data['expected_version']) ? (int) $data['expected_version'] : null,
                $this->origin($request),
            );
        } catch (BusinessRuleViolation $error) {
            return $this->redirectTarget($request, $mall)
                ->withErrors(['api_key' => $error->getMessage()], 'mapServiceReplace');
        }

        return $this->redirectTarget($request, $mall)
            ->with('status', $result['message'])
            ->with('map_service_check', $this->safeCheckPayload($result['inspection'], $mall, 'replaced'));
    }

    public function test(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        try {
            $result = $this->connections->testActiveConnection($request->user(), $mall, $this->origin($request));
        } catch (BusinessRuleViolation $error) {
            return $this->redirectTarget($request, $mall)
                ->withErrors(['map_service' => $error->getMessage()], 'mapServiceTest');
        }

        return $this->redirectTarget($request, $mall)
            ->with('status', $result['message'])
            ->with('map_service_check', $this->safeCheckPayload($result['inspection'], $mall, 'tested'));
    }

    public function disconnect(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validate([
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $this->connections->disconnect(
                $request->user(),
                $mall,
                isset($data['expected_version']) ? (int) $data['expected_version'] : null,
            );
        } catch (BusinessRuleViolation $error) {
            return $this->redirectTarget($request, $mall)
                ->withErrors(['map_service' => $error->getMessage()], 'mapServiceDisconnect');
        }

        return $this->redirectTarget($request, $mall)->with(
            'status',
            __('Map service disconnected for :mall. Visitor maps and sync are now disabled for this mall. The key remains active in the map service until you revoke it there.', ['mall' => $mall->name]),
        );
    }

    private function redirectTarget(Request $request, Mall $mall): RedirectResponse
    {
        if ($request->input('return_to') === 'map-displays') {
            return redirect()->route('mall-admin.map-displays.index', $mall);
        }

        return redirect()->route('mall-admin.map-service.show', $mall);
    }

    private function origin(Request $request): ?string
    {
        $origin = $request->getSchemeAndHttpHost();

        return $origin !== '' ? $origin : config('app.url');
    }

    /**
     * Safe, non-secret verification summary for the next rendered view only.
     *
     * @return array<string, mixed>
     */
    private function safeCheckPayload(MapKeyInspectionData $inspection, Mall $mall, string $action): array
    {
        return [
            'action' => $action,
            'key_label' => $inspection->name,
            'mall_bound' => $inspection->remoteMallId === $mall->getKey(),
            'abilities' => $inspection->abilities,
            'visitor_status' => $inspection->visitorStatus,
            'visitor_ready' => $inspection->visitorReady,
            'published_map_name' => $inspection->publishedMapName,
            'editable_maps_count' => $inspection->editableMapsCount,
            'expected_origin' => $inspection->expectedOrigin,
            'allowed_origins' => $inspection->allowedOrigins,
        ];
    }
}

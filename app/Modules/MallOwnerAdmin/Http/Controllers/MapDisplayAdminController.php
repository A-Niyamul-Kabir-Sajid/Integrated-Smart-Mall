<?php

namespace App\Modules\MallOwnerAdmin\Http\Controllers;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Modules\MallOwnerAdmin\Enums\MapDisplayKind;
use App\Modules\MallOwnerAdmin\Events\MapDisplayChanged;
use App\Modules\MallOwnerAdmin\Listeners\SyncMapDisplayToMapService;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Services\MapContentSyncService;
use App\Modules\MapsNavigation\Services\MapFloorVisibilityService;
use App\Modules\MapsNavigation\Services\MapServiceConnectionService;
use App\Modules\SharedPlatform\Enums\Ability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The ads and signs of one mall's indoor maps (ISM-198, decision D-033). Routes require
 * administer-mall for the mall in the URL; a display of another mall is not found through it.
 * The content is kept here; the map service's 3D editor places it.
 */
class MapDisplayAdminController extends Controller
{
    /** How a display is shown: all the time, every day between two times, or once between two moments. */
    public const SHOWN = ['always', 'daily', 'once'];

    public function __construct(
        private MapDisplayService $displays,
        private MapServiceConnectionService $mapConnections,
        private MapFloorVisibilityService $floorVisibility,
        private MapContentSyncService $contentSync,
        private DirectoryLookup $directory,
        private MapServiceGateway $maps,
        private SyncMapDisplayToMapService $displaySync,
    ) {}

    public function index(Request $request, Mall $mall): View
    {
        $summary = $this->mapConnections->summary($request->user(), $mall, $request->getSchemeAndHttpHost() ?: config('app.url'));

        return view('mall-admin.map-displays.index', [
            'mall' => $mall,
            'displays' => $this->displays->listForMall($request->user(), $mall),
            'service' => $this->displays,
            'mapServiceSummary' => $summary,
            'floorVisibility' => $this->floorVisibility->floorsForAdmin($request->user(), $mall, includeRemote: false),
            'floorsByMap' => $this->floorVisibility->floorsByMapForAdmin($request->user(), $mall, $summary->accessibleMaps),
            'configurableMaps' => $summary->accessibleMaps,
        ]);
    }

    public function updateFloorVisibility(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validate([
            'map_id' => ['nullable', 'string', 'max:64'],
            'floor_codes' => ['required', 'array', 'min:1', 'max:50'],
            'floor_codes.*' => ['required', 'string', 'max:20', 'regex:'.MapFloorVisibilityService::CODE_PATTERN],
            'visible_floors' => ['nullable', 'array', 'max:50'],
            'visible_floors.*' => ['string', 'max:20', 'regex:'.MapFloorVisibilityService::CODE_PATTERN],
        ]);

        $result = $this->floorVisibility->updateVisibility(
            $request->user(),
            $mall,
            $data['floor_codes'],
            $data['visible_floors'] ?? [],
            $data['map_id'] ?? null,
        );

        $hidden = $result['hidden_floors'];
        $message = $hidden === []
            ? __('Visitor map floor visibility saved. All floors are visible to visitors in 2D, 3D, and AR.')
            : __('Visitor map floor visibility saved. Hidden from visitors (2D, 3D, and AR unavailable): :floors.', ['floors' => implode(', ', $hidden)]);

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', $message);
    }

    public function openViewer(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validate([
            'map_id' => ['nullable', 'string', 'max:40'],
            'return_to' => ['nullable', 'string', 'in:map-displays,map-service'],
        ]);

        $returnTo = $data['return_to'] ?? 'map-displays';
        $returnUrl = $returnTo === 'map-service'
            ? route('mall-admin.map-service.show', $mall)
            : route('mall-admin.map-displays.index', $mall);

        try {
            $launch = $this->mapConnections->createViewerLaunchUrl(
                $request->user(),
                $mall,
                $data['map_id'] ?? null,
                $returnUrl,
            );
        } catch (BusinessRuleViolation $error) {
            return redirect($returnUrl)
                ->withErrors(['viewer' => $error->getMessage()], 'mapViewerLaunch');
        }

        return redirect()->away($launch['url']);
    }

    public function renameMap(Request $request, Mall $mall, string $mapId): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $data = $request->validateWithBag('mapRename', [
            'name' => ['required', 'string', 'max:120'],
        ], [
            'name.required' => __('Enter a name for the map.'),
            'name.max' => __('Map names may be at most 120 characters.'),
        ]);

        try {
            $result = $this->mapConnections->renameMap($request->user(), $mall, $mapId, $data['name']);
        } catch (BusinessRuleViolation $error) {
            return redirect()
                ->route('mall-admin.map-displays.index', $mall)
                ->withErrors(['name' => $error->getMessage()], 'mapRename')
                ->withInput(['name' => $data['name'], '_renaming_map' => $mapId]);
        }

        return redirect()
            ->route('mall-admin.map-displays.index', $mall)
            ->with('status', __('Map renamed to “:name”.', ['name' => $result['name']]));
    }

    public function syncContent(Request $request, Mall $mall): RedirectResponse
    {
        Gate::forUser($request->user())->authorize(Ability::AdministerMall->value, $mall);

        $returnTo = (string) $request->input('return_to', 'map-displays');
        $redirect = $returnTo === 'map-service'
            ? route('mall-admin.map-service.show', $mall)
            : route('mall-admin.map-displays.index', $mall);

        try {
            $result = $this->contentSync->syncMallContent($request->user(), $mall);
        } catch (BusinessRuleViolation $error) {
            return redirect($redirect)->withErrors(['sync' => $error->getMessage()], 'mapContentSync');
        }

        return redirect($redirect)->with('status', $result['message']);
    }

    public function create(Mall $mall): View
    {
        return view('mall-admin.map-displays.form', [
            'mall' => $mall,
            'display' => new MapDisplay(['kind' => MapDisplayKind::Advertisement]),
            'kinds' => MapDisplayKind::cases(),
            'shops' => $this->directory->listedShops($mall->getKey()),
            'picture' => null,
        ]);
    }

    public function store(Request $request, Mall $mall): RedirectResponse
    {
        $display = $this->displays->create($request->user(), $mall, $this->validated($request), $request->file('picture'));
        $syncState = $this->syncDisplayNow($mall, $display);

        $message = $syncState === 'queued'
            ? __('“:text” was added. Map sync is queued and will retry when the map service is reachable.', ['text' => $display->text])
            : __('“:text” was added. Place it on the map in the map service\'s 3D editor.', ['text' => $display->text]);

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', $message);
    }

    public function edit(Mall $mall, MapDisplay $adminMapDisplay): View
    {
        abort_if($adminMapDisplay->isRemoved(), 404);

        return view('mall-admin.map-displays.form', [
            'mall' => $mall,
            'display' => $adminMapDisplay,
            'kinds' => MapDisplayKind::cases(),
            'shops' => $this->directory->listedShops($mall->getKey()),
            'picture' => $this->displays->pictureUrl($adminMapDisplay),
        ]);
    }

    public function update(Request $request, Mall $mall, MapDisplay $adminMapDisplay): RedirectResponse
    {
        $beforeVersion = $adminMapDisplay->content_version;
        $this->displays->update($request->user(), $mall, $adminMapDisplay, $this->validated($request), $request->file('picture'), $request->boolean('remove_picture'));

        if ($adminMapDisplay->content_version === $beforeVersion) {
            return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', __('No changes to save for “:text”.', ['text' => $adminMapDisplay->text]));
        }

        $syncState = $this->syncDisplayNow($mall, $adminMapDisplay);
        $message = match ($syncState) {
            'synced' => __('“:text” was saved and synced to the map.', ['text' => $adminMapDisplay->text]),
            'queued' => __('“:text” was saved. Map sync is queued and will retry automatically.', ['text' => $adminMapDisplay->text]),
            default => __('“:text” was saved.', ['text' => $adminMapDisplay->text]),
        };

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', $message);
    }

    public function toggleVisibility(Request $request, Mall $mall, MapDisplay $adminMapDisplay): RedirectResponse
    {
        $hide = ! (bool) $adminMapDisplay->hidden;
        $this->displays->setHidden($request->user(), $mall, $adminMapDisplay, $hide);
        $syncState = $this->syncDisplayNow($mall, $adminMapDisplay);

        $base = $hide
            ? __('“:text” is now hidden from visitors.', ['text' => $adminMapDisplay->text])
            : __('“:text” is now visible on the map.', ['text' => $adminMapDisplay->text]);
        $message = $syncState === 'queued'
            ? $base.' '.__('Map sync is queued and will retry automatically.')
            : $base;

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', $message);
    }

    public function remove(Request $request, Mall $mall, MapDisplay $adminMapDisplay): RedirectResponse
    {
        $this->displays->remove($request->user(), $mall, $adminMapDisplay);
        $this->syncDisplayNow($mall, $adminMapDisplay);

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', __('“:text” was removed from the maps.', ['text' => $adminMapDisplay->text]));
    }

    /**
     * Pushes a saved display change to the map service right away when the app
     * uses an async queue driver (e.g. database without a worker running).
     * Map-service display registration and removal are idempotent by version,
     * so the queued job safely becomes a no-op if a worker later processes it.
     *
     * @return 'synced'|'queued'|'no_key'
     */
    private function syncDisplayNow(Mall $mall, MapDisplay $display): string
    {
        if (! $this->maps->hasMallKey($mall->getKey())) {
            return 'no_key';
        }

        // With the sync queue driver, SyncMapDisplayToMapService already ran on commit.
        if (config('queue.default') === 'sync') {
            return 'synced';
        }

        try {
            $this->displaySync->handle(new MapDisplayChanged(
                $display->getKey(),
                $mall->getKey(),
                (int) $display->content_version,
            ));

            return 'synced';
        } catch (MapServiceUnavailable) {
            return 'queued';
        }
    }

    /**
     * The content, with the schedule in the shared format (null: shown all the time).
     *
     * @return array{kind: string, text: string, subtitle: string|null, schedule: array<string, mixed>|null, hidden: bool}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(MapDisplayKind::class)],
            'shop_id' => ['nullable', 'uuid'],
            'text' => ['required', 'string', 'max:60'],
            'subtitle' => ['nullable', 'string', 'max:80'],
            'picture' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.MapDisplayService::MAX_PICTURE_KB, 'dimensions:max_width=4096,max_height=4096'],
            'shown' => ['required', Rule::in(self::SHOWN)],
            'opens' => ['exclude_unless:shown,daily', 'required', 'date_format:H:i'],
            'closes' => ['exclude_unless:shown,daily', 'required', 'date_format:H:i', 'different:opens'],
            'starts_at' => ['exclude_unless:shown,once', 'required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['exclude_unless:shown,once', 'required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'hidden' => ['nullable', 'boolean'],
        ], [
            'closes.different' => __('The closing time must differ from the opening time.'),
            'ends_at.after' => __('The end must come after the start.'),
            // Also reached when the file is not a readable picture at all.
            'picture.dimensions' => __('The picture must be a PNG, JPEG or WebP image of at most 4096 × 4096 pixels.'),
        ]);

        return [
            'kind' => $data['kind'],
            'shop_id' => $data['shop_id'] ?? null,
            'text' => $data['text'],
            'subtitle' => $data['subtitle'] ?? null,
            'schedule' => match ($data['shown']) {
                'daily' => ['type' => 'daily', 'opens' => $data['opens'], 'closes' => $data['closes']],
                'once' => ['type' => 'once', 'start' => $data['starts_at'], 'end' => $data['ends_at']],
                default => null,
            },
            'hidden' => $request->boolean('hidden'),
        ];
    }
}

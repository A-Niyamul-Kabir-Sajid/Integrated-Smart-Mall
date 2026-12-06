<?php

namespace App\Modules\MallOwnerAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallOwnerAdmin\Enums\MapDisplayKind;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function __construct(private MapDisplayService $displays) {}

    public function index(Request $request, Mall $mall): View
    {
        return view('mall-admin.map-displays.index', [
            'mall' => $mall,
            'displays' => $this->displays->listForMall($request->user(), $mall),
            'service' => $this->displays,
        ]);
    }

    public function create(Mall $mall): View
    {
        return view('mall-admin.map-displays.form', ['mall' => $mall, 'display' => new MapDisplay(['kind' => MapDisplayKind::Advertisement]), 'kinds' => MapDisplayKind::cases(), 'picture' => null]);
    }

    public function store(Request $request, Mall $mall): RedirectResponse
    {
        $display = $this->displays->create($request->user(), $mall, $this->validated($request), $request->file('picture'));

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', __('“:text” was added. Place it on the map in the map service\'s 3D editor.', ['text' => $display->text]));
    }

    public function edit(Mall $mall, MapDisplay $adminMapDisplay): View
    {
        abort_if($adminMapDisplay->isRemoved(), 404);

        return view('mall-admin.map-displays.form', ['mall' => $mall, 'display' => $adminMapDisplay, 'kinds' => MapDisplayKind::cases(), 'picture' => $this->displays->pictureUrl($adminMapDisplay)]);
    }

    public function update(Request $request, Mall $mall, MapDisplay $adminMapDisplay): RedirectResponse
    {
        $this->displays->update($request->user(), $mall, $adminMapDisplay, $this->validated($request), $request->file('picture'), $request->boolean('remove_picture'));

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', __('“:text” was saved.', ['text' => $adminMapDisplay->text]));
    }

    public function remove(Request $request, Mall $mall, MapDisplay $adminMapDisplay): RedirectResponse
    {
        $this->displays->remove($request->user(), $mall, $adminMapDisplay);

        return redirect()->route('mall-admin.map-displays.index', $mall)->with('status', __('“:text” was removed from the maps.', ['text' => $adminMapDisplay->text]));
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

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapCheckpointAnchor;
use App\Models\MapEndPoint;
use App\Rules\ReadableQrBackground;
use App\Services\Availability;
use App\Services\CheckpointRegistry;
use App\Services\MapEditService;
use App\Services\NodeCatalog;
use App\Services\PackagePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The QR codes of one map (ISM-193, ISM-196): the printable codes, whether
 * each printed code was checked where the map places it, their names and
 * background colours, one page per code to print or download it, and
 * retiring, reactivating or replacing a code. The signs print at the width
 * the map gives each code, because the AR page measures its distance to a
 * code by the code's size (ISM-65). Names and colours never change a code's
 * address, so printed codes keep working.
 */
class CheckpointController extends Controller
{
    public function __construct(
        private CheckpointRegistry $registry,
        private NodeCatalog $catalog,
        private Availability $availability,
        private MapEditService $edits,
    ) {}

    /**
     * The QR codes placed in one map. A code gets its printed address when
     * the map belongs to a mall: addresses are kept per mall (D-021). The 3D
     * editor reads the same list as JSON (ISM-195).
     */
    public function index(Request $request, MallMap $mallMap): View|JsonResponse
    {
        $rows = $this->rows($mallMap);

        if ($request->wantsJson()) {
            return response()->json([
                'codes' => $rows->map(fn (array $row): array => [
                    'checkpoint_code' => $row['anchor']->checkpoint_code,
                    'label' => $row['label'],
                    'floor_code' => $row['floor_code'],
                    'node_code' => $row['anchor']->node->node_code,
                    'status' => $row['checkpoint'] === null ? 'no_address' : ($row['checkpoint']->isActive() ? 'active' : 'retired'),
                    'placement' => $row['placement']['state'] ?? null,
                    'checked_at' => $row['placement']['checked_at'] ?? null,
                    'url' => $row['url'],
                    'background' => $row['background'],
                    'width_m' => $row['width_m'],
                    'position' => [
                        'x' => (float) ($row['anchor']->qr['x_m'] ?? $row['anchor']->node->x_m),
                        'y' => (float) ($row['anchor']->qr['y_m'] ?? $row['anchor']->node->y_m),
                        'z' => (float) ($row['anchor']->qr['z_m'] ?? $row['anchor']->node->z_m),
                    ],
                    'page_url' => route('admin.maps.qr-codes.show', [$mallMap, $row['anchor']->checkpoint_code]),
                ])->values(),
                'mall_ref' => $mallMap->mall_ref,
                'page_url' => route('admin.maps.qr-codes', $mallMap),
            ]);
        }

        return view('admin.maps.qr-codes', [
            'map' => $mallMap,
            'rows' => $rows,
            'mallBackground' => $this->registry->mallBackground($mallMap->mall_ref),
            'due' => $rows->filter(fn (array $row): bool => $this->needsCheck($row))->count(),
            'timezone' => $this->availability->timezone($mallMap),
        ]);
    }

    /**
     * One code on a page of its own: the code as large as the page, to print
     * at real size or download, with its name, colour and state.
     */
    public function show(MallMap $mallMap, string $code): View
    {
        return view('admin.maps.qr-code', [
            'map' => $mallMap,
            'row' => $this->row($mallMap, $code),
            'mallBackground' => $this->registry->mallBackground($mallMap->mall_ref),
            'timezone' => $this->availability->timezone($mallMap),
        ]);
    }

    /**
     * An administrator saw the printed code hang where this map places it.
     */
    public function check(MallMap $mallMap, string $code): RedirectResponse
    {
        $row = $this->row($mallMap, $code);
        $checkpoint = $this->addressed($row, 'code');
        if (! $checkpoint->isActive()) {
            throw ValidationException::withMessages(['code' => "QR code {$code} is retired: reactivate it before you check it."]);
        }
        $this->registry->markChecked($checkpoint, $row['anchor']);

        return back()->with('status', "QR code {$code} is checked: it hangs where this map places it.");
    }

    /**
     * Mark every working code of this map that is new or moved as checked.
     */
    public function checkAll(MallMap $mallMap): RedirectResponse
    {
        $due = $this->rows($mallMap)->filter(fn (array $row): bool => $this->needsCheck($row));
        foreach ($due as $row) {
            $this->registry->markChecked($row['checkpoint'], $row['anchor']);
        }

        return back()->with('status', match ($due->count()) {
            0 => 'Every working QR code of this map was checked already.',
            1 => '1 QR code marked checked: '.$due->first()['anchor']->checkpoint_code.'.',
            default => $due->count().' QR codes marked checked: '.$due->map(fn (array $row): string => $row['anchor']->checkpoint_code)->implode(', ').'.',
        });
    }

    /**
     * Name the code. The name is its node's name, so the 3D editor shows it
     * too; an empty name gives back the name its package or point gave it.
     * The code's address stays the same.
     */
    public function rename(Request $request, MallMap $mallMap, string $code): RedirectResponse
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:'.NodeCatalog::NAME_MAX]]);
        $row = $this->row($mallMap, $code);

        try {
            $node = $this->catalog->rename($mallMap, $row['anchor']->node->node_code, $data['name'] ?? null);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['name' => $error->getMessage()]);
        }

        return back()->with('status', "QR code {$code} is now called “{$node['label']}”.".($mallMap->isPublished() || $mallMap->mall_ref === null ? '' : ' Scans show the name once this map is published.'));
    }

    /**
     * Give one code its own background colour, or the mall's again with an
     * empty one.
     */
    public function background(Request $request, MallMap $mallMap, string $code): RedirectResponse
    {
        $data = $request->validate(['qr_background' => ['nullable', 'string', new ReadableQrBackground]]);
        $checkpoint = $this->addressed($this->row($mallMap, $code), 'qr_background');
        $this->registry->setBackground($checkpoint, $data['qr_background'] ?? null);

        return back()->with('status', $checkpoint->qr_background === null
            ? "QR code {$code} prints on the mall's colour again."
            : "QR code {$code} prints on {$checkpoint->qr_background}. Its address is the same: codes already printed keep working.");
    }

    /**
     * Give every code of this map's mall a background colour, or white again
     * with an empty one. The other maps of the mall share it.
     */
    public function mallBackground(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(['qr_background' => ['nullable', 'string', new ReadableQrBackground]]);
        if ($mallMap->mall_ref === null) {
            throw ValidationException::withMessages(['qr_background' => 'This map has no mall yet: give it one with Set mall on the Maps page.']);
        }
        $colour = $data['qr_background'] ?? null;
        $this->registry->setMallBackground($mallMap->mall_ref, $colour);

        return back()->with('status', $colour === null
            ? "QR codes of mall {$mallMap->mall_ref} print on white again (codes with their own colour keep it)."
            : 'QR codes of mall '.$mallMap->mall_ref.' print on '.strtolower($colour).' (codes with their own colour keep it). Addresses are the same: codes already printed keep working.');
    }

    public function retire(Checkpoint $checkpoint): RedirectResponse
    {
        $this->registry->retire($checkpoint);

        return back()->with('status', "QR code {$checkpoint->checkpoint_code} is retired; scanning it now says so.");
    }

    public function reactivate(Checkpoint $checkpoint): RedirectResponse
    {
        $this->registry->reactivate($checkpoint);

        return back()->with('status', "QR code {$checkpoint->checkpoint_code} works again.");
    }

    public function replace(Checkpoint $checkpoint): RedirectResponse
    {
        $this->registry->replaceSlug($checkpoint);

        return back()->with('status', "QR code {$checkpoint->checkpoint_code} has a new address. Print it again (the old code no longer works) and mark it checked once it hangs.");
    }

    /**
     * Permanently remove a QR code from this map (deleting its editor point or
     * recording a forced node removal in the map's graph edits, and deleting
     * its mall checkpoint address when no other map of that mall still uses it).
     */
    public function destroy(MallMap $mallMap, string $code): RedirectResponse
    {
        $row = $this->row($mallMap, $code);
        $anchor = $row['anchor'];
        $node = $anchor->node;
        $checkpoint = $row['checkpoint'];

        $point = $node->map_end_point_id !== null
            ? MapEndPoint::query()->where('mall_map_id', $mallMap->id)->whereKey($node->map_end_point_id)->first()
            : MapEndPoint::query()->where('mall_map_id', $mallMap->id)->where('kind', 'checkpoint')->where('checkpoint_code', $code)->first();

        if ($point !== null) {
            $this->edits->deletePoint($point);
        } else {
            $this->edits->createGraphEdit($mallMap, [
                'action' => 'remove_node',
                'node_code' => $node->node_code,
                'force' => true,
            ]);
        }

        if ($checkpoint !== null && $mallMap->mall_ref !== null) {
            $usedElsewhere = DB::table('map_checkpoint_anchors as a')
                ->join('mall_maps as m', 'm.id', '=', 'a.mall_map_id')
                ->where('m.mall_ref', $mallMap->mall_ref)
                ->where('a.checkpoint_code', $code)
                ->exists();

            if (! $usedElsewhere) {
                $checkpoint->delete();
            }
        }

        return redirect()
            ->route('admin.maps.qr-codes', $mallMap)
            ->with('status', "Deleted QR code {$code} from “{$mallMap->name}”.");
    }

    /**
     * Each QR code placed in the map with its address, name, size, colour
     * and whether it was checked, by code.
     *
     * @return Collection<int, array{anchor: MapCheckpointAnchor, checkpoint: Checkpoint|null, label: string|null, floor_code: string, url: string|null, width_m: float, height_m: float|null, yaw_deg: float, placement: array{state: 'new'|'moved'|'checked', moved_m: float|null, turned_deg: float|null, checked_floor: string|null, checked_at: Carbon|null}|null, background: string, own_background: string|null}>
     */
    private function rows(MallMap $mallMap): Collection
    {
        $this->registry->ensureFor($mallMap);
        $checkpoints = $mallMap->mall_ref === null ? collect() : Checkpoint::query()->where('mall_ref', $mallMap->mall_ref)->get()->keyBy('checkpoint_code');
        $labels = $this->catalog->describe($mallMap);
        $mallBackground = $this->registry->mallBackground($mallMap->mall_ref);

        return $mallMap->checkpointAnchors()->with('node')->orderBy('checkpoint_code')->get()
            ->map(function (MapCheckpointAnchor $anchor) use ($checkpoints, $labels, $mallBackground): array {
                $checkpoint = $checkpoints->get($anchor->checkpoint_code);

                return [
                    'anchor' => $anchor,
                    'checkpoint' => $checkpoint,
                    'label' => $labels[$anchor->node->node_code]['label'] ?? $anchor->label,
                    'floor_code' => $anchor->node->floor_code,
                    'url' => $checkpoint === null ? null : $this->registry->qrUrl($checkpoint),
                    'width_m' => (float) ($anchor->qr['physical_width_m'] ?? PackagePresenter::QR_PRINT_WIDTH_M),
                    'height_m' => isset($anchor->qr['marker_height_m']) ? (float) $anchor->qr['marker_height_m'] : null,
                    'yaw_deg' => (float) ($anchor->qr['yaw_deg'] ?? 0),
                    'placement' => $this->registry->placement($checkpoint, $anchor),
                    'background' => $this->registry->background($checkpoint, $mallBackground),
                    'own_background' => $checkpoint?->qr_background,
                ];
            });
    }

    /**
     * One QR code of the map; 404 when the map does not place it.
     *
     * @return array{anchor: MapCheckpointAnchor, checkpoint: Checkpoint|null, label: string|null, floor_code: string, url: string|null, width_m: float, height_m: float|null, yaw_deg: float, placement: array{state: 'new'|'moved'|'checked', moved_m: float|null, turned_deg: float|null, checked_floor: string|null, checked_at: Carbon|null}|null, background: string, own_background: string|null}
     */
    private function row(MallMap $mallMap, string $code): array
    {
        return $this->rows($mallMap)->first(fn (array $row): bool => $row['anchor']->checkpoint_code === $code) ?? abort(404);
    }

    /**
     * The code's address in its mall, or a refusal under $field when the map has no mall.
     *
     * @param  array{checkpoint: Checkpoint|null}  $row
     */
    private function addressed(array $row, string $field): Checkpoint
    {
        return $row['checkpoint'] ?? throw ValidationException::withMessages([$field => 'This code has no address yet: give the map a mall with Set mall on the Maps page.']);
    }

    /**
     * A working code that is new or moved.
     *
     * @param  array{checkpoint: Checkpoint|null, placement: array{state: string}|null}  $row
     */
    private function needsCheck(array $row): bool
    {
        return $row['checkpoint'] !== null && $row['checkpoint']->isActive() && $row['placement']['state'] !== 'checked';
    }
}

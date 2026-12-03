<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapCheckpointAnchor;
use App\Services\CheckpointRegistry;
use App\Services\NodeCatalog;
use App\Services\PackagePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The QR codes of one map (ISM-193): the printable codes, and retiring,
 * reactivating or replacing a code. The signs print at the width the map
 * gives each code, because the AR page measures its distance to a code by
 * the code's size (ISM-65).
 */
class CheckpointController extends Controller
{
    public function __construct(private CheckpointRegistry $registry, private NodeCatalog $catalog) {}

    /**
     * The QR codes placed in one map. A code gets its printed address when
     * the map belongs to a mall: addresses are kept per mall (D-021).
     */
    public function index(MallMap $mallMap): View
    {
        $this->registry->ensureFor($mallMap);
        $checkpoints = $mallMap->mall_ref === null ? collect() : Checkpoint::query()->where('mall_ref', $mallMap->mall_ref)->get()->keyBy('checkpoint_code');
        $labels = $this->catalog->describe($mallMap);

        $rows = $mallMap->checkpointAnchors()->with('node')->orderBy('checkpoint_code')->get()
            ->map(function (MapCheckpointAnchor $anchor) use ($checkpoints, $labels): array {
                $checkpoint = $checkpoints->get($anchor->checkpoint_code);

                return [
                    'anchor' => $anchor,
                    'checkpoint' => $checkpoint,
                    'label' => $labels[$anchor->node->node_code]['label'] ?? $anchor->label,
                    'floor_code' => $anchor->node->floor_code,
                    'url' => $checkpoint === null ? null : $this->registry->qrUrl($checkpoint),
                    'width_m' => (float) ($anchor->qr['physical_width_m'] ?? PackagePresenter::QR_PRINT_WIDTH_M),
                    'height_m' => isset($anchor->qr['marker_height_m']) ? (float) $anchor->qr['marker_height_m'] : null,
                ];
            });

        return view('admin.maps.qr-codes', ['map' => $mallMap, 'rows' => $rows]);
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

        return back()->with('status', "QR code {$checkpoint->checkpoint_code} has a new address. Print it again: the old code no longer works.");
    }
}

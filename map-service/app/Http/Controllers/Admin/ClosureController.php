<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Services\EdgeStatusService;
use App\Services\NodeCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Administrators close a walkway, lift or escalator of a map for a while and
 * reopen it; routes avoid closed ones at once. The page lists every walkway
 * of the map by its start and end (ISM-193), narrowed by ?q=. The 3D
 * editor reads and changes the same list as JSON (ISM-195).
 */
class ClosureController extends Controller
{
    public function __construct(private EdgeStatusService $edges, private NodeCatalog $catalog) {}

    public function index(Request $request, MallMap $mallMap): View|JsonResponse
    {
        $nodes = $this->catalog->describe($mallMap);
        $search = trim((string) $request->query('q', ''));
        $walkways = $this->edges->walkways($mallMap)->map(fn (array $walkway): array => $walkway + [
            'from_label' => $nodes[$walkway['from']]['label'] ?? null,
            'to_label' => $nodes[$walkway['to']]['label'] ?? null,
        ]);
        $shown = $search === '' ? $walkways : $walkways->filter(fn (array $walkway): bool => Str::contains(
            implode(' ', [$walkway['from'], $walkway['to'], $walkway['from_label'], $walkway['to_label'], $walkway['connector']]),
            $search,
            ignoreCase: true,
        ))->values();

        if ($request->wantsJson()) {
            return response()->json([
                'walkways' => $shown->map(fn (array $walkway): array => [
                    'from' => $walkway['from'],
                    'to' => $walkway['to'],
                    'from_label' => $walkway['from_label'],
                    'to_label' => $walkway['to_label'],
                    'from_floor' => $walkway['from_floor'],
                    'to_floor' => $walkway['to_floor'],
                    'length_m' => round((float) $walkway['length_m'], 2),
                    'connector' => $walkway['connector'],
                    'directions' => $walkway['directions'],
                    'closed' => $walkway['closed'],
                    'reason' => $walkway['reason'],
                    'changed_at' => $walkway['changed_at'] === null ? null : Carbon::parse($walkway['changed_at'])->toIso8601String(),
                ])->values(),
                'total' => $walkways->count(),
                'page_url' => route('admin.maps.closures', $mallMap),
            ]);
        }

        return view('admin.maps.closures', [
            'map' => $mallMap,
            'closed' => $this->edges->closed($mallMap),
            'nodes' => $nodes,
            'walkways' => $shown,
            'total' => $walkways->count(),
            'search' => $search,
        ]);
    }

    /**
     * Close or reopen the walkway between two nodes. A pair that is not a
     * walkway of the map is refused with its reason, for the form and for
     * the 3D editor alike.
     */
    public function update(Request $request, MallMap $mallMap): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'string', 'max:80'],
            'to' => ['required', 'string', 'max:80'],
            'status' => ['required', 'in:open,closed'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $changed = $this->edges->set($mallMap, $data['from'], $data['to'], $data['status'], $data['reason'] ?? null, $request->boolean('both_ways', true));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['to' => $error->getMessage()]);
        }

        $what = $changed->count() === 1 ? 'One direction' : 'Both directions';
        $message = "{$what} between {$data['from']} and {$data['to']} ".($data['status'] === 'closed' ? 'closed; routes now go around.' : 'open again.');

        if ($request->wantsJson()) {
            return response()->json([
                'data' => ['from' => $data['from'], 'to' => $data['to'], 'status' => $data['status'], 'directions' => $changed->count()],
                'message' => $message,
            ]);
        }

        return back()->with('status', $message);
    }
}

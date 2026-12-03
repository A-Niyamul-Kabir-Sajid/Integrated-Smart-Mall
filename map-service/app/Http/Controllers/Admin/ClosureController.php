<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Services\EdgeStatusService;
use App\Services\NodeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Administrators close a walkway, lift or escalator of a map for a while and
 * reopen it; routes avoid closed ones at once. The page lists every walkway
 * of the map by its start and end (ISM-193), narrowed by ?q=.
 */
class ClosureController extends Controller
{
    public function __construct(private EdgeStatusService $edges, private NodeCatalog $catalog) {}

    public function index(Request $request, MallMap $mallMap): View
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

        return view('admin.maps.closures', [
            'map' => $mallMap,
            'closed' => $this->edges->closed($mallMap),
            'nodes' => $nodes,
            'walkways' => $shown,
            'total' => $walkways->count(),
            'search' => $search,
        ]);
    }

    public function update(Request $request, MallMap $mallMap): RedirectResponse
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
            return back()->withErrors(['to' => $error->getMessage()])->withInput();
        }

        $what = $changed->count() === 1 ? 'One direction' : 'Both directions';

        return back()->with('status', "{$what} between {$data['from']} and {$data['to']} ".($data['status'] === 'closed' ? 'closed; routes now go around.' : 'open again.'));
    }
}

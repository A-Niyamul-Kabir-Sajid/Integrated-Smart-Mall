<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\MallMap;
use App\Services\AnnotationStore;
use App\Services\MapPublisher;
use App\Services\PackageImporter;
use App\Services\PackagePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administrators import map packages, publish them to the API and edit their
 * signs and advertisements in the 3D viewer.
 */
class MapController extends Controller
{
    public function __construct(
        private PackageImporter $importer,
        private PackagePresenter $presenter,
        private AnnotationStore $store,
        private MapPublisher $publisher,
    ) {}

    public function index(): View
    {
        $maps = MallMap::query()->withCount(['annotations', 'nodes', 'checkpointAnchors', 'endPoints', 'paths', 'graphEdits', 'nodeNames'])->latest()->get();
        $published = $maps->filter(fn (MallMap $map): bool => $map->isPublished() && $map->mall_ref !== null)->keyBy('mall_ref');
        $packages = $this->importer->availablePackages();

        return view('admin.maps.index', [
            'maps' => $maps,
            'walkways' => $this->walkwayCounts(),
            'replaces' => $maps->mapWithKeys(fn (MallMap $map): array => [
                $map->id => $map->mall_ref !== null && ! $map->isPublished() ? $published->get($map->mall_ref)?->name : null,
            ]),
            'mallRefs' => $maps->pluck('mall_ref')->filter()->unique()->sort()->values(),
            'packages' => $packages,
            'scans' => $this->scanNames(),
            'suggestedName' => $packages === [] ? '' : Str::headline(explode('/', $packages[0])[0]),
            'importRoot' => config('mapservice.import_root'),
        ]);
    }

    /** @return list<string> */
    private function scanNames(): array
    {
        return collect(Storage::disk('local')->files('scans'))
            ->filter(fn (string $path): bool => Str::endsWith(strtolower($path), '.glb'))
            ->map(fn (string $path): string => basename($path))
            ->values()->all();
    }

    public function scan(string $scan): View
    {
        abort_unless(in_array($scan, $this->scanNames(), true), 404);

        return view('admin.maps.scan', ['scan' => $scan]);
    }

    public function scanModel(string $scan): StreamedResponse
    {
        abort_unless(in_array($scan, $this->scanNames(), true), 404);

        return Storage::disk('local')->response('scans/'.$scan, $scan, [
            'Content-Type' => 'model/gltf-binary',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'folder' => ['required', 'string', 'max:300'],
            'name' => ['required', 'string', 'max:120'],
            'mall_ref' => ['nullable', 'string', 'max:100', 'regex:'.MapPublisher::MALL_REF_PATTERN],
            'publish' => ['nullable', 'boolean'],
        ], ['mall_ref.regex' => MapPublisher::MALL_REF_MESSAGE]);

        try {
            $map = $this->importer->import($this->importer->resolveFromImportRoot($data['folder']), $data['name'], (bool) ($data['publish'] ?? false), $data['mall_ref'] ?? null);
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['folder' => $error->getMessage()])->withInput();
        }

        return redirect()->route('admin.maps.index')->with('status', "Imported “{$map->name}”.");
    }

    public function show(MallMap $mallMap): RedirectResponse
    {
        return redirect('/viewer/index.html?map='.$mallMap->id);
    }

    public function package(MallMap $mallMap): JsonResponse
    {
        return response()->json($this->presenter->package($mallMap));
    }

    public function annotations(MallMap $mallMap): JsonResponse
    {
        return response()->json($this->document($mallMap));
    }

    public function saveAnnotations(Request $request, MallMap $mallMap): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'annotations' => ['present', 'array', 'max:500'],
        ]);

        return DB::transaction(function () use ($mallMap, $data): JsonResponse {
            $this->store->replaceAll($mallMap, $data['annotations'], (int) $data['revision']);

            return response()->json($this->document($mallMap->refresh()));
        }, attempts: 3);
    }

    public function status(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'published'])]]);
        if ($data['status'] === 'draft') {
            $this->publisher->unpublish($mallMap);

            return back()->with('status', "“{$mallMap->name}” is hidden from the API.");
        }

        $replaced = $mallMap->mall_ref === null ? collect() : MallMap::query()
            ->where('mall_ref', $mallMap->mall_ref)->where('status', 'published')->whereKeyNot($mallMap->id)->pluck('name');
        $this->publisher->publish($mallMap);

        return back()->with('status', $mallMap->mall_ref === null
            ? "“{$mallMap->name}” is now visible through the API. It belongs to no mall, so the Smart Mall app cannot find it: use Set mall."
            : "“{$mallMap->name}” is now the published map of mall {$mallMap->mall_ref}."
                .($replaced->isEmpty() ? '' : ' '.$replaced->map(fn (string $name): string => "“{$name}”")->implode(', ').' went back to draft.'));
    }

    /**
     * Link the map to a Smart Mall app mall by its slug, or unlink it.
     */
    public function mall(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(
            ['mall_ref' => ['nullable', 'string', 'max:100', 'regex:'.MapPublisher::MALL_REF_PATTERN]],
            ['mall_ref.regex' => MapPublisher::MALL_REF_MESSAGE],
        );
        $this->publisher->assignMall($mallMap, $data['mall_ref'] ?? null);

        return back()->with('status', $mallMap->mall_ref === null ? "“{$mallMap->name}” belongs to no mall." : "“{$mallMap->name}” belongs to mall {$mallMap->mall_ref}.");
    }

    /**
     * The time zone opening hours are read in. It is the mall's: every map of
     * the same mall gets it (a map without a mall only itself). Empty: the
     * service's default (config mapservice.timezone).
     */
    public function timezone(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(['timezone' => ['nullable', 'string', 'timezone:all']]);
        $timezone = $data['timezone'] ?? null;
        MallMap::query()
            ->when($mallMap->mall_ref !== null, fn ($query) => $query->where('mall_ref', $mallMap->mall_ref), fn ($query) => $query->whereKey($mallMap->id))
            ->update(['timezone' => $timezone]);
        $shown = $timezone ?? config('mapservice.timezone').' (default)';

        return back()->with('status', $mallMap->mall_ref === null
            ? "Opening hours of “{$mallMap->name}” are read in {$shown}."
            : "Opening hours of mall {$mallMap->mall_ref} are read in {$shown}.");
    }

    public function destroy(MallMap $mallMap): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory($mallMap->storage_dir);
        $mallMap->delete();

        return redirect()->route('admin.maps.index')->with('status', "Deleted “{$mallMap->name}”.");
    }

    /**
     * Walkways per map, counted as the 3D editor draws them: one per pair of
     * nodes, the halves a point or path added on a walkway left out.
     *
     * @return array<string, int>
     */
    private function walkwayCounts(): array
    {
        return DB::table('map_edges')->whereNull('parent_edge_id')->whereNull('map_connector_id')->get(['mall_map_id', 'from_node_id', 'to_node_id'])
            ->groupBy('mall_map_id')
            ->map(fn ($edges): int => $edges->map(fn (object $edge): string => min($edge->from_node_id, $edge->to_node_id).'-'.max($edge->from_node_id, $edge->to_node_id))->unique()->count())
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function document(MallMap $mallMap): array
    {
        return [
            'format' => 'ism-map-annotations',
            'format_version' => 1,
            'coordinate_frame' => 'ism-mall-local-v1 (same as map_package.json)',
            'map_id' => $mallMap->id,
            'revision' => $mallMap->annotation_revision,
            'timezone' => $mallMap->timezone ?: config('mapservice.timezone'),
            'annotations' => $mallMap->annotations()->with('mallMap')->get()
                ->map(fn (Annotation $annotation): array => $this->presenter->annotation($annotation))->values(),
        ];
    }
}

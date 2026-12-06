<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\MallMap;
use App\Services\AnnotationStore;
use App\Services\GlbImporter;
use App\Services\MapPublisher;
use App\Services\PackagePresenter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administrators import maps from .glb scans, rename, publish and delete them,
 * and edit their signs and advertisements in the 3D viewer.
 */
class MapController extends Controller
{
    /** The largest .glb the Maps page accepts, in kilobytes (PHP's upload limits must allow it too). */
    public const MAX_UPLOAD_KB = 65536;

    public function __construct(
        private GlbImporter $glb,
        private PackagePresenter $presenter,
        private AnnotationStore $store,
        private MapPublisher $publisher,
    ) {}

    /**
     * The imported maps, newest first, narrowed by ?q= to those whose name,
     * id or mall slug contains it.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $all = MallMap::query()->withCount(['annotations', 'nodes', 'checkpointAnchors', 'endPoints', 'paths', 'graphEdits', 'nodeNames'])->latest()->get();
        $maps = $search === '' ? $all : $all->filter(fn (MallMap $map): bool => Str::contains($map->name.' '.$map->id.' '.$map->mall_ref, $search, ignoreCase: true))->values();
        $published = $all->filter(fn (MallMap $map): bool => $map->isPublished() && $map->mall_ref !== null)->keyBy('mall_ref');

        return view('admin.maps.index', [
            'maps' => $maps,
            'total' => $all->count(),
            'search' => $search,
            'walkways' => $this->walkwayCounts(),
            'replaces' => $maps->mapWithKeys(fn (MallMap $map): array => [
                $map->id => $map->mall_ref !== null && ! $map->isPublished() ? $published->get($map->mall_ref)?->name : null,
            ]),
            'mallRefs' => $all->pluck('mall_ref')->filter()->unique()->sort()->values(),
            'recipients' => $this->recipients(),
            'mallNames' => $this->mallNames(),
            'maxUploadMb' => intdiv(self::MAX_UPLOAD_KB, 1024),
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

    /**
     * Import a raw .glb scan chosen in the file picker as a draft map
     * (ISM-193, D-030). Blender packages are imported with map:import.
     */
    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'model' => ['required', 'file', 'max:'.self::MAX_UPLOAD_KB, function (string $attribute, mixed $file, Closure $fail): void {
                if ($file instanceof UploadedFile && strtolower($file->getClientOriginalExtension()) !== 'glb') {
                    $fail('Choose a .glb file.');
                }
            }],
            'name' => ['required', 'string', 'max:120', Rule::unique('mall_maps', 'name')],
        ], [
            'model.required' => 'Choose a .glb file.',
            'model.max' => 'The file is larger than '.intdiv(self::MAX_UPLOAD_KB, 1024).' MB.',
            'model.uploaded' => 'The file did not arrive: it may be larger than the server accepts ('.ini_get('upload_max_filesize').').',
            'name.unique' => 'Another map already has this name.',
        ]);

        try {
            $map = $this->glb->import($data['model'], trim($data['name']));
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['model' => $error->getMessage()])->withInput();
        }

        return redirect()->route('admin.maps.index')->with('status', "Imported “{$map->name}” as a draft. Open it in the 3D editor to draw its walkways.");
    }

    /**
     * Rename a map. Names are unique, so administrators can tell maps apart.
     */
    public function rename(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(
            ['name' => ['required', 'string', 'max:120', Rule::unique('mall_maps', 'name')->ignore($mallMap->id)]],
            ['name.unique' => 'Another map already has this name.'],
        );
        $old = $mallMap->name;
        $mallMap->forceFill(['name' => trim($data['name'])])->save();

        return back()->with('status', "“{$old}” is now called “{$mallMap->name}”.");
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
     * The mall names of the active keys given each map, in the order they
     * were given it (ISM-194, D-030).
     *
     * @return array<string, list<string>>
     */
    private function recipients(): array
    {
        return DB::table('api_key_map')
            ->join('api_keys', 'api_keys.id', '=', 'api_key_map.api_key_id')
            ->whereNull('api_keys.revoked_at')
            ->where(fn ($query) => $query->whereNull('api_keys.expires_at')->orWhere('api_keys.expires_at', '>', now()))
            ->orderBy('api_key_map.created_at')->orderBy('api_keys.id')
            ->get(['api_key_map.mall_map_id', 'api_keys.name'])
            ->groupBy('mall_map_id')
            ->map(fn ($rows): array => $rows->pluck('name')->all())
            ->all();
    }

    /**
     * The names of the keys serving each Smart Mall app mall, by its id, so
     * the Maps page can say which mall edits a map's shops (ISM-197).
     *
     * @return array<string, list<string>>
     */
    private function mallNames(): array
    {
        return DB::table('api_keys')->whereNotNull('mall_id')->whereNull('revoked_at')->orderBy('name')
            ->get(['mall_id', 'name'])->groupBy('mall_id')
            ->map(fn ($rows): array => $rows->pluck('name')->unique()->values()->all())
            ->all();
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
            'annotations' => $mallMap->annotations()->with(['mallMap', 'display'])->get()
                ->map(fn (Annotation $annotation): array => $this->presenter->annotation($annotation))->values(),
        ];
    }
}

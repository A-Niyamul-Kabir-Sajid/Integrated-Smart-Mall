<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ShopSyncRefused;
use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\AnnotationStore;
use App\Services\Availability;
use App\Services\DisplayDirectory;
use App\Services\ShopDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The ads and signs of a mall on its maps, for the Smart Mall app (ability
 * displays:sync, ISM-198, D-033). Every call checks the key's mall id and
 * its grants. The app registers a display's content; the map service lists
 * it on the maps its mall edits. Placing it is done only in the 3D editor:
 * no call here moves or creates a placement.
 */
class DisplayController extends Controller
{
    public function __construct(private DisplayDirectory $displays, private ShopDirectory $directory) {}

    /**
     * The displays listed on the map and whether each is placed.
     */
    public function index(Request $request, MallMap $mallMap): JsonResponse
    {
        $this->mallOf($request);

        return response()->json(['data' => $this->displays->list($mallMap), 'editor_mall_id' => $mallMap->shop_editor_mall_id]);
    }

    /**
     * Register a display: its content, and a listing on every map of this
     * key that its mall edits, except maps it was detached from on purpose.
     */
    public function register(Request $request, string $displayId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$content, $version] = $this->content($request);
        $key = $this->key($request);
        try {
            $result = $this->displays->register($mallId, $displayId, $content, $version, $key->reachesEveryMap() ? null : $key->grantedMapIds());
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->json([
            'data' => $this->displays->present($result['display']),
            'details' => $result['details'],
            'maps' => $result['maps'],
            'attached' => $result['attached'],
            'skipped' => $result['skipped'],
        ]);
    }

    /**
     * The display was removed in the app: it leaves every map, placed or
     * not, and is never registered again. Safe to repeat.
     */
    public function remove(Request $request, string $displayId): Response
    {
        $this->displays->remove($this->mallOf($request), $displayId);

        return response()->noContent();
    }

    /**
     * List a display on this map explicitly (safe to repeat): 201 the first time.
     */
    public function attach(Request $request, MallMap $mallMap, string $displayId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$content, $version] = $this->content($request);
        try {
            $result = $this->displays->attach($mallMap, $mallId, $displayId, $content, $version);
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->json([
            'data' => $this->displays->present($result['display'], $this->displays->placement($mallMap, $result['display'])),
            'attached' => $result['attached'],
            'details' => $result['details'],
        ], $result['attached'] ? 201 : 200);
    }

    /**
     * Take a display off the map (409 while it is placed there). It stays
     * off: registering it again skips this map.
     */
    public function detach(Request $request, MallMap $mallMap, string $displayId): JsonResponse|Response
    {
        $mallId = $this->mallOf($request);
        try {
            DB::transaction(function () use ($mallMap, $mallId, $displayId): void {
                $this->directory->takeEditor($mallMap, $mallId);
                $display = $this->displays->attachedDisplay($mallMap, $displayId);
                if ($display !== null) {
                    $this->displays->detach($mallMap, $display);
                } else {
                    $this->displays->keepOff($mallMap, $mallId, $displayId);
                }
            });
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->noContent();
    }

    /**
     * The checked content and version of a display; the picture decoded.
     *
     * @return array{0: array{kind: string, text: string, subtitle: string, picture: array{bytes: string, extension: string}|null, schedule: array<string, mixed>|null, hidden: bool}, 1: int}
     */
    private function content(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Annotation::KINDS)],
            'shop_id' => ['nullable', 'string', 'regex:/^'.ApiKey::ID_PATTERN.'$/'],
            'text' => ['required', 'string', 'max:60'],
            'subtitle' => ['present', 'nullable', 'string', 'max:80'],
            'picture' => ['present', 'nullable', 'string', 'max:1400000'],
            'schedule' => ['present', 'nullable', 'array'],
            'hidden' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ], [
            'version.required' => 'Send a version that grows with every change, so an older update arriving late is ignored.',
        ]);
        try {
            $schedule = Availability::normaliseSchedule($data['schedule']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['schedule' => $error->getMessage()]);
        }
        $picture = $data['picture'] ?? null;
        $shopId = trim((string) ($data['shop_id'] ?? ''));

        return [[
            'kind' => $data['kind'],
            'shop_id' => $shopId === '' ? null : $shopId,
            'text' => trim($data['text']),
            'subtitle' => trim((string) ($data['subtitle'] ?? '')),
            'picture' => $picture === null || $picture === '' ? null : AnnotationStore::decodePicture($picture, 'picture'),
            'schedule' => $schedule,
            'hidden' => (bool) $data['hidden'],
        ], (int) $data['version']];
    }

    /**
     * The key's Smart Mall app mall; a key without one may not sync.
     */
    private function mallOf(Request $request): string
    {
        $mallId = $this->key($request)->mall_id;
        abort_if($mallId === null, response()->json(['message' => 'This API key serves no Smart Mall app mall: an administrator sets its mall id on /admin/api-keys.', 'reason' => 'no_mall'], 403));

        return $mallId;
    }

    private function key(Request $request): ApiKey
    {
        return $request->attributes->get('api_key');
    }

    private function refused(ShopSyncRefused $refused): JsonResponse
    {
        return response()->json(['message' => $refused->getMessage(), 'reason' => $refused->reason], $refused->status());
    }
}

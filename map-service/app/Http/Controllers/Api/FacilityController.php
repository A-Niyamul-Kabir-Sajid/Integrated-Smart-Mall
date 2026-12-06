<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ShopSyncRefused;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Models\MapFacility;
use App\Services\FacilityDirectory;
use App\Services\ShopDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The facilities of a mall on its maps, for the Smart Mall app (ability
 * facilities:sync, ISM-94, D-033). Every call checks the key's mall id and
 * its grants. The app registers a facility; the map service lists it on the
 * maps its mall edits. Placing it on a node is done only in the 3D editor:
 * no call here moves a node, a walkway or a placement.
 */
class FacilityController extends Controller
{
    public function __construct(private FacilityDirectory $facilities, private ShopDirectory $directory) {}

    /**
     * The facilities listed on the map and where each stands.
     */
    public function index(Request $request, MallMap $mallMap): JsonResponse
    {
        $this->mallOf($request);

        return response()->json(['data' => $this->facilities->list($mallMap), 'editor_mall_id' => $mallMap->shop_editor_mall_id]);
    }

    /**
     * Register a facility: its details, and a listing on every map of this
     * key that its mall edits, except maps it was detached from on purpose.
     */
    public function register(Request $request, string $facilityId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$details, $version] = $this->details($request);
        $key = $this->key($request);
        $result = $this->facilities->register($mallId, $facilityId, $details, $version, $key->reachesEveryMap() ? null : $key->grantedMapIds());

        return response()->json([
            'data' => $this->facilities->present($result['facility']),
            'details' => $result['details'],
            'maps' => $result['maps'],
            'attached' => $result['attached'],
            'skipped' => $result['skipped'],
        ]);
    }

    /**
     * List a facility on this map explicitly (safe to repeat): 201 the first time.
     */
    public function attach(Request $request, MallMap $mallMap, string $facilityId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$details, $version] = $this->details($request);
        try {
            $result = $this->facilities->attach($mallMap, $mallId, $facilityId, $details, $version);
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }
        $data = collect($this->facilities->list($mallMap))->firstWhere('facility_id', $facilityId) ?? $this->facilities->present($result['facility']);

        return response()->json(['data' => $data, 'attached' => $result['attached'], 'details' => $result['details']], $result['attached'] ? 201 : 200);
    }

    /**
     * Take a facility off the map (409 while it is linked to a node). It
     * stays off: registering it again skips this map.
     */
    public function detach(Request $request, MallMap $mallMap, string $facilityId): JsonResponse|Response
    {
        $mallId = $this->mallOf($request);
        try {
            DB::transaction(function () use ($mallMap, $mallId, $facilityId): void {
                $this->directory->takeEditor($mallMap, $mallId);
                $facility = $this->facilities->attachedFacility($mallMap, $facilityId);
                if ($facility !== null) {
                    $this->facilities->detach($mallMap, $facility);
                } else {
                    $this->facilities->keepOff($mallMap, $mallId, $facilityId);
                }
            });
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->noContent();
    }

    /**
     * The checked details and version of a facility.
     *
     * @return array{0: array{name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null}, 1: int}
     */
    private function details(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'facility_type' => ['required', Rule::in(MapFacility::TYPES)],
            'floor_code' => ['required', 'string', 'max:40'],
            'is_accessible' => ['required', 'boolean'],
            'status' => ['required', Rule::in(MapFacility::STATUSES)],
            'location_note' => ['present', 'nullable', 'string', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
        ], [
            'version.required' => 'Send a version that grows with every change, so an older update arriving late is ignored.',
        ]);
        $note = trim((string) ($data['location_note'] ?? ''));

        return [[
            'name' => trim($data['name']),
            'facility_type' => $data['facility_type'],
            'floor_code' => trim($data['floor_code']),
            'is_accessible' => (bool) $data['is_accessible'],
            'status' => $data['status'],
            'location_note' => $note === '' ? null : $note,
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

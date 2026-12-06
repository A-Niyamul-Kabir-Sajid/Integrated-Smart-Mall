<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShopSyncRefused;
use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Services\FacilityDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The 3D editor's facility list (ISM-94, D-033): the Smart Mall app's
 * facilities listed on a map, placed, not placed or moved, and linking one
 * to a node of its floor or unlinking it. Only a signed-in administrator
 * places facilities; no API key can.
 */
class MapFacilityController extends Controller
{
    public function __construct(private FacilityDirectory $facilities) {}

    /**
     * The facilities listed on the map and where each stands.
     */
    public function index(MallMap $mallMap): JsonResponse
    {
        return response()->json(['data' => $this->facilities->list($mallMap)]);
    }

    /**
     * Place a listed facility on a node of its floor. The node and its walkways stay as they are.
     */
    public function link(Request $request, MallMap $mallMap, string $facilityId): JsonResponse
    {
        $data = $request->validate(['node_code' => ['required', 'string', 'max:80']]);
        $facility = $this->facilities->attachedFacility($mallMap, $facilityId);
        if ($facility === null) {
            throw ValidationException::withMessages(['facility' => 'This facility is not listed on this map. The Smart Mall app lists its facilities on the maps its mall edits.']);
        }
        try {
            $this->facilities->link($mallMap, $facility, $data['node_code']);
        } catch (ShopSyncRefused $refused) {
            throw ValidationException::withMessages(['node_code' => $refused->getMessage()]);
        }

        return response()->json(['data' => collect($this->facilities->list($mallMap))->firstWhere('facility_id', $facilityId)]);
    }

    /**
     * Unlink a facility from its node: only the link goes.
     */
    public function unlink(MallMap $mallMap, string $facilityId): JsonResponse
    {
        $facility = $this->facilities->attachedFacility($mallMap, $facilityId);
        abort_if($facility === null, 404);
        $this->facilities->unlink($mallMap, $facility);

        return response()->json(['data' => collect($this->facilities->list($mallMap))->firstWhere('facility_id', $facilityId)]);
    }
}

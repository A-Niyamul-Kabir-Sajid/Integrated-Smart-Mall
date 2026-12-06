<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ShopSyncRefused;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\Availability;
use App\Services\ShopDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The shops of a mall on its maps, for the Smart Mall app (ability
 * shops:sync, ISM-197, D-032). Every call checks the key's mall id and its
 * grants. A map's shop list is changed only by its editor mall (the first to
 * change it, or the one an administrator chose); other malls' keys may read
 * it. A key sends only its own mall's shop details. Attaching, updating,
 * assigning and detaching are separate calls; none of them moves an entrance
 * or changes a walkway or a sign.
 */
class ShopController extends Controller
{
    public function __construct(private ShopDirectory $shops) {}

    /**
     * The shops attached to the map, each with its entrances there.
     */
    public function index(Request $request, MallMap $mallMap): JsonResponse
    {
        $this->mallOf($request);

        return response()->json(['data' => $this->shops->list($mallMap), 'editor_mall_id' => $mallMap->shop_editor_mall_id]);
    }

    /**
     * Every shop entrance of the map and the shop it is assigned to, so the
     * app can choose which to assign.
     */
    public function entrances(Request $request, MallMap $mallMap): JsonResponse
    {
        $this->mallOf($request);

        return response()->json(['data' => $this->shops->entrances($mallMap), 'editor_mall_id' => $mallMap->shop_editor_mall_id]);
    }

    /**
     * Attach a shop to the map (safe to repeat), with its current details.
     */
    public function attach(Request $request, MallMap $mallMap, string $shopId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$details, $version] = $this->details($request);
        try {
            $result = $this->shops->attach($mallMap, $mallId, $shopId, $details, $version);
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->json([
            'data' => $this->shops->present($result['shop'], $mallMap),
            'attached' => $result['attached'],
            'details' => $result['details'],
        ], $result['attached'] ? 201 : 200);
    }

    /**
     * Register a shop (D-033): its details, and an attach to every map of
     * this key that its mall edits, except maps it was detached from on
     * purpose. Safe to repeat; maps is empty while the mall edits no map.
     */
    public function register(Request $request, string $shopId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$details, $version] = $this->details($request);
        $key = $this->key($request);
        $result = $this->shops->register($mallId, $shopId, $details, $version, $key->reachesEveryMap() ? null : $key->grantedMapIds());

        return response()->json([
            'data' => $this->shops->present($result['shop']),
            'details' => $result['details'],
            'maps' => $result['maps'],
            'attached' => $result['attached'],
            'skipped' => $result['skipped'],
        ]);
    }

    /**
     * New name, codes and hours of a shop for every map of this key it is
     * attached to. It is attached to no new map.
     */
    public function update(Request $request, string $shopId): JsonResponse
    {
        $mallId = $this->mallOf($request);
        [$details, $version] = $this->details($request);
        $key = $this->key($request);
        $result = $this->shops->update($mallId, $shopId, $details, $version, $key->reachesEveryMap() ? null : $key->grantedMapIds());
        if ($result === null) {
            return response()->json(['message' => 'The shop is not attached to any map of this key. Attach it to a map first.', 'reason' => 'not_attached'], 404);
        }

        return response()->json([
            'data' => $this->shops->present($result['shop']),
            'details' => $result['details'],
            'maps' => $result['map_ids'],
        ]);
    }

    /**
     * Detach a shop of the list from the map. Refused (409) while entrances
     * are assigned to it; the answer names them. It stays off the map:
     * registering it again skips this map until it is attached here.
     */
    public function detach(Request $request, MallMap $mallMap, string $shopId): JsonResponse|Response
    {
        $mallId = $this->mallOf($request);
        try {
            // A refusal undoes everything, also taking the map's shop list.
            DB::transaction(function () use ($mallMap, $mallId, $shopId): void {
                $this->shops->takeEditor($mallMap, $mallId);
                $shop = $this->shops->attachedShop($mallMap, $shopId);
                if ($shop !== null) {
                    $this->shops->detach($mallMap, $shop);
                } else {
                    $this->shops->keepOff($mallMap, $mallId, $shopId);
                }
            });
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }

        return response()->noContent();
    }

    /**
     * Assign a shop entrance to a shop attached to the map.
     */
    public function assign(Request $request, MallMap $mallMap, string $nodeCode): JsonResponse
    {
        $mallId = $this->mallOf($request);
        $data = $request->validate(['shop_id' => ['required', 'string', 'max:64']]);

        return $this->assignment($mallMap, $mallId, $nodeCode, $data['shop_id']);
    }

    /**
     * Clear the shop of an entrance. The entrance and its walkways stay.
     */
    public function clear(Request $request, MallMap $mallMap, string $nodeCode): JsonResponse
    {
        return $this->assignment($mallMap, $this->mallOf($request), $nodeCode, null);
    }

    private function assignment(MallMap $map, string $mallId, string $nodeCode, ?string $shopId): JsonResponse
    {
        try {
            DB::transaction(function () use ($map, $mallId, $nodeCode, $shopId): void {
                $this->shops->takeEditor($map, $mallId);
                $shop = $shopId === null ? null : $this->shops->attachedShop($map, $shopId);
                if ($shopId !== null && $shop === null) {
                    throw new ShopSyncRefused('not_attached', 'This shop is not attached to this map. Attach it first.');
                }
                $this->shops->assign($map, $nodeCode, $shop);
            });
        } catch (ShopSyncRefused $refused) {
            return $this->refused($refused);
        }
        $entrance = collect($this->shops->entrances($map))->firstWhere('node_code', $nodeCode);

        return response()->json(['data' => $entrance ?? ['node_code' => $nodeCode, 'shop_id' => null]]);
    }

    /**
     * The checked details and version of a shop update.
     *
     * @return array{0: array{name: string, codes: list<string>|null, schedule: array<string, mixed>|null, timezone: string}, 1: int}
     */
    private function details(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'codes' => ['nullable', 'array', 'max:20'],
            'codes.*' => ['string', 'max:40', 'distinct'],
            'schedule' => ['present', 'nullable', 'array'],
            'timezone' => ['required', 'timezone:all'],
            'version' => ['required', 'integer', 'min:1'],
        ], [
            'schedule.present' => 'Send the full opening schedule, or null for a shop with no opening hours.',
            'version.required' => 'Send a version that grows with every change, so an older update arriving late is ignored.',
        ]);
        try {
            $schedule = Availability::normaliseShopSchedule($data['schedule']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['schedule' => $error->getMessage()]);
        }
        $codes = isset($data['codes']) ? array_values(array_filter(array_map('trim', $data['codes']), fn (string $code): bool => $code !== '')) : null;

        return [[
            'name' => trim($data['name']),
            'codes' => $codes === [] ? null : $codes,
            'schedule' => $schedule,
            'timezone' => $data['timezone'],
        ], (int) $data['version']];
    }

    /**
     * The key's Smart Mall app mall; a key without one may not sync shops.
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
        return response()->json(array_filter([
            'message' => $refused->getMessage(),
            'reason' => $refused->reason,
            'entrances' => $refused->entrances === [] ? null : $refused->entrances,
        ]), $refused->status());
    }
}

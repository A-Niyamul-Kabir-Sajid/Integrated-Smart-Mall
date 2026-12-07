<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShopSyncRefused;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\ShopDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The 3D editor's Shop selector (ISM-197): the shops attached to a map, and
 * assigning a shop entrance to one of them or clearing it. Shops are
 * attached and kept in step by the Smart Mall app (shops:sync); here they
 * are only chosen. The Maps page hands a map's shop list to another mall.
 */
class MapShopController extends Controller
{
    public function __construct(private ShopDirectory $shops) {}

    /**
     * The attached shops (name, codes, hours, entrances) and every shop
     * entrance of the map with its assignment, plus the designated mall's
     * eligible synced shop directory for shop-sign linking.
     */
    public function index(MallMap $mallMap): JsonResponse
    {
        return response()->json([
            'data' => $this->shops->list($mallMap),
            'entrances' => $this->shops->entrances($mallMap),
            'directory' => $this->shops->directory($mallMap),
            'editor_mall_id' => $mallMap->shop_editor_mall_id,
        ]);
    }

    /**
     * Assign a shop entrance to an attached shop, or clear it (no shop_id).
     * The entrance, its position and its walkways stay.
     */
    public function assign(Request $request, MallMap $mallMap, string $nodeCode): JsonResponse
    {
        $data = $request->validate(['shop_id' => ['nullable', 'string', 'max:64']]);
        $shopId = trim((string) ($data['shop_id'] ?? ''));
        $shop = $shopId === '' ? null : $this->shops->attachedShop($mallMap, $shopId);
        if ($shopId !== '' && $shop === null) {
            throw ValidationException::withMessages(['shop_id' => 'Choose a shop attached to this map, or Unassigned. A shop of another map or mall cannot be chosen here.']);
        }
        try {
            $this->shops->assign($mallMap, $nodeCode, $shop);
        } catch (ShopSyncRefused $refused) {
            throw ValidationException::withMessages(['shop_id' => $refused->getMessage()]);
        }

        return response()->json(['data' => collect($this->shops->entrances($mallMap))->firstWhere('node_code', $nodeCode)]);
    }

    /**
     * Hand the map's shop list to a Smart Mall app mall, by its stable id, or
     * to nobody (the next mall to change it takes it). Its shops and their
     * entrances stay; every other key granted the map only views them.
     */
    public function editor(Request $request, MallMap $mallMap): RedirectResponse
    {
        $data = $request->validate(
            ['shop_editor_mall_id' => ['nullable', 'string', 'regex:/^'.ApiKey::ID_PATTERN.'$/']],
            ['shop_editor_mall_id.regex' => 'A mall id is 1 to 64 letters, digits, dots, colons, dashes or underscores, as the Smart Mall app gives it.'],
        );
        $mallId = $data['shop_editor_mall_id'] ?? null;
        $this->shops->setEditor($mallMap, $mallId);

        return back()->with('status', $mallId === null
            ? "No mall edits the shops of “{$mallMap->name}” now: the next mall to change them takes the list."
            : "Mall {$mallId} now edits the shops of “{$mallMap->name}”; its shops and their entrances stayed. Other keys only view them.");
    }
}

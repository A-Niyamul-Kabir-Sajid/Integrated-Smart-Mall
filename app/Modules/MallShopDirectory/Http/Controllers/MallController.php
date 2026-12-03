<?php

namespace App\Modules\MallShopDirectory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Services\DirectoryService;
use App\Modules\MallShopDirectory\Services\OpeningStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;

class MallController extends Controller
{
    /**
     * Mall picker; a single active mall opens directly.
     */
    public function index(): View|RedirectResponse
    {
        $malls = Mall::query()->active()->orderBy('name')->get();

        if ($malls->count() === 1) {
            return redirect()->route('malls.show', ['publicMall' => $malls->first()->slug]);
        }

        return view('customer.malls.index', ['malls' => $malls]);
    }

    /**
     * The mall home: search, a preview of one floor, categories, shops open now and the floors.
     * The floor preview places the floor's listed shops in unit order; it is a schematic, not
     * the surveyed plan, which the map page shows.
     */
    public function show(Mall $publicMall, DirectoryService $directory, OpeningStatusService $openingStatus): View
    {
        $listed = fn ($shops) => $shops->whereBelongsTo($publicMall)->listed();
        $now = Date::now();

        $openShopIds = $directory->openShopIds($publicMall);
        $openShops = Shop::query()
            ->whereIn('shop_id', $openShopIds)
            ->with(['category', 'units.floor', 'openingHours'])
            ->orderBy('name')
            ->limit(4)
            ->get();

        $openShops->each(fn (Shop $shop): Shop => $shop->setAttribute('is_open_now', true)
            ->setAttribute('closes_at', $openingStatus->closesAt($shop->openingHours, $now, $publicMall->timezone)));

        $listedShopIds = Shop::query()->whereBelongsTo($publicMall)->listed()->pluck('shop_id')->all();
        $floors = $publicMall->floors()->active()
            ->with(['shopUnits' => fn ($units) => $units->where('status', '!=', 'archived')->whereIn('shop_id', $listedShopIds)->with('shop')->orderBy('unit_code')])
            ->get();
        $floors->each(fn ($floor) => $floor->setAttribute('listed_shops_count', $floor->shopUnits->pluck('shop_id')->unique()->count()));
        $previewFloor = $floors->filter(fn ($floor): bool => $floor->shopUnits->isNotEmpty())->sortBy(fn ($floor): int => abs((int) $floor->sort_order))->first();

        return view('customer.malls.show', [
            'mall' => $publicMall,
            'floors' => $floors,
            'previewFloor' => $previewFloor,
            'categories' => ShopCategory::query()->whereHas('shops', $listed)->withCount(['shops' => $listed])->orderBy('name')->get(),
            'shopCount' => count($listedShopIds),
            'openShopCount' => count($openShopIds),
            'openShopIds' => $openShopIds,
            'openShops' => $openShops,
        ]);
    }
}

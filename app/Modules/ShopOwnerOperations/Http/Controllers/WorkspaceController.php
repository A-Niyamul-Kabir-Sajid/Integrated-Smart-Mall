<?php

namespace App\Modules\ShopOwnerOperations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AnalyticsReports\Services\Reporting\ShopDashboardService;
use App\Modules\AnalyticsReports\Services\ReportPeriod;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Services\ShopService;
use App\Modules\ShopOwnerOperations\Enums\ReturnStatus;
use App\Modules\ShopOwnerOperations\Enums\ShopArea;
use App\Modules\ShopOwnerOperations\Models\ShopApplication;
use App\Modules\ShopOwnerOperations\Services\ReturnService;
use App\Modules\ShopOwnerOperations\Services\ShopAccessService;
use App\Modules\ShopOwnerOperations\Services\StockService;
use App\Modules\ShopOwnerOperations\Services\WorkspaceNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The shop workspace home, the shop profile and its weekly opening hours. Routes
 * require work-in-shop (home) or manage-shop (profile, hours) for the shop in the
 * URL; changes go through MallShopDirectory's ShopService.
 */
class WorkspaceController extends Controller
{
    /**
     * The workspace overview. Every figure is read only for members whose area opens it:
     * stock for stock, orders and returns for orders, messages for support, sales and
     * ratings (the 30-day shop dashboard) for those who manage the shop.
     */
    public function dashboard(
        Request $request,
        Shop $shop,
        ShopAccessService $access,
        StockService $stock,
        ShopDashboardService $dashboard,
        WorkspaceNavigation $navigation,
        ReturnService $returns,
    ): View {
        $user = $request->user();
        $areas = $access->areasFor($user, $shop);
        $opens = fn (ShopArea $area): bool => in_array($area, $areas, true);
        $shop = $shop->load('mall', 'category', 'units.floor');
        $analytics = $user->can('manage-shop', $shop)
            ? $dashboard->dashboard($user, $shop, ReportPeriod::fromInput($shop->mall, null, null))
            : null;
        $lowStock = $opens(ShopArea::Stock) ? $stock->lowStockCount($shop) : 0;

        return view('shop-owner.dashboard', [
            'shop' => $shop,
            'areas' => $areas,
            'lowStock' => $lowStock,
            'function' => $access->functionOf($user, $shop),
            'roleLabel' => $navigation->roleLabel($user, $shop),
            'application' => ShopApplication::query()->where('shop_id', $shop->getKey())->first(),
            'analytics' => $analytics,
            'salesToday' => $analytics === null ? null : (float) ($analytics['daily_sales'][CarbonImmutable::now($shop->mall->timezone)->format('Y-m-d')] ?? 0),
            'ordersToConfirm' => $opens(ShopArea::Orders) ? $navigation->ordersToConfirm($shop) : null,
            'returnsRequested' => $opens(ShopArea::Orders) ? $returns->listForShop($user, $shop, ReturnStatus::Requested, 1)->total() : null,
            'unansweredMessages' => $opens(ShopArea::Support) ? $navigation->unansweredMessages($user, $shop) : null,
            'stockWatch' => $opens(ShopArea::Stock) ? $stock->listForShop($user, $shop, $lowStock > 0, 5)->getCollection() : null,
        ]);
    }

    public function editProfile(Shop $shop): View
    {
        return view('shop-owner.profile', ['shop' => $shop, 'hours' => $shop->openingHours->groupBy('weekday')]);
    }

    public function updateProfile(Request $request, Shop $shop, ShopService $shops): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $shops->updateProfile($shop, $data);

        return back()->with('status', __('The shop profile was saved.'));
    }

    public function updateHours(Request $request, Shop $shop, ShopService $shops): RedirectResponse
    {
        $request->validate([
            'hours' => ['array'],
            'hours.*.opens_at' => ['nullable', 'date_format:H:i'],
            'hours.*.closes_at' => ['nullable', 'date_format:H:i'],
            'hours.*.closes_next_day' => ['nullable', 'boolean'],
        ]);

        $intervals = [];

        foreach ((array) $request->input('hours', []) as $weekday => $row) {
            $opens = $row['opens_at'] ?? null;
            $closes = $row['closes_at'] ?? null;

            if (blank($opens) && blank($closes)) {
                continue;
            }

            if (blank($opens) || blank($closes) || ! in_array((int) $weekday, range(1, 7), true)) {
                return back()->withInput()->withErrors(['business' => __('Enter both an opening and a closing time, or leave the day empty for closed.')]);
            }

            $intervals[] = [
                'weekday' => (int) $weekday,
                'opens_at' => $opens,
                'closes_at' => $closes,
                'closes_next_day' => (bool) ($row['closes_next_day'] ?? false),
            ];
        }

        $shops->setOpeningHours($shop, $intervals);

        return back()->with('status', __('The opening hours were saved.'));
    }
}

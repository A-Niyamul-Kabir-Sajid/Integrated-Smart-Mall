<?php

namespace App\Modules\ShopOwnerOperations\Http\Controllers;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Modules\AnalyticsReports\Services\Reporting\ShopDashboardService;
use App\Modules\AnalyticsReports\Services\ReportPeriod;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Services\OpeningStatusService;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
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
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The shop workspace home, the shop profile and its opening hours. Routes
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

    public function editProfile(Shop $shop, OpeningStatusService $openingStatus): View
    {
        return view('shop-owner.profile', [
            'shop' => $shop,
            'hoursForm' => $this->hoursForm($shop->opening_schedule),
            'currentHours' => $openingStatus->describe($shop->opening_schedule),
        ]);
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

    /**
     * Saves the opening schedule from the hours form: closed (no hours), always open, one time,
     * every day, weekly on chosen days, or each day its own hours, with up to four intervals a
     * day (ISM-197, D-032). The rules are ShopSchedule's, the same as the map service's.
     */
    public function updateHours(Request $request, Shop $shop, ShopService $shops): RedirectResponse
    {
        $request->validate([
            'schedule_type' => ['required', Rule::in(['closed', ...ShopSchedule::TYPES])],
            'once_start' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'once_end' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'weekly_days' => ['nullable', 'array'],
            'weekly_days.*' => ['integer', 'between:0,6'],
            'daily' => ['nullable', 'array', 'max:'.ShopSchedule::MAX_INTERVALS],
            'weekly' => ['nullable', 'array', 'max:'.ShopSchedule::MAX_INTERVALS],
            'per_day' => ['nullable', 'array'],
            'per_day.*' => ['array', 'max:'.ShopSchedule::MAX_INTERVALS],
            'daily.*.opens' => ['nullable', 'date_format:H:i'],
            'daily.*.closes' => ['nullable', 'date_format:H:i'],
            'weekly.*.opens' => ['nullable', 'date_format:H:i'],
            'weekly.*.closes' => ['nullable', 'date_format:H:i'],
            'per_day.*.*.opens' => ['nullable', 'date_format:H:i'],
            'per_day.*.*.closes' => ['nullable', 'date_format:H:i'],
        ]);

        $schedule = match ($request->input('schedule_type')) {
            'closed' => null,
            'always' => ['type' => 'always'],
            'once' => ['type' => 'once', 'start' => $request->input('once_start'), 'end' => $request->input('once_end')],
            'daily' => ['type' => 'daily', 'intervals' => $this->intervals($request->input('daily'))],
            'weekly' => ['type' => 'weekly', 'days' => array_values((array) $request->input('weekly_days', [])), 'intervals' => $this->intervals($request->input('weekly'))],
            'per_day' => ['type' => 'per_day', 'hours' => collect(range(0, 6))
                ->mapWithKeys(fn (int $day): array => [(string) $day => $this->intervals($request->input("per_day.{$day}"))])
                ->filter(fn (array $intervals): bool => $intervals !== [])
                ->map(fn (array $intervals): array => ['intervals' => $intervals])
                ->all()],
        };

        $shops->setOpeningSchedule($shop, $schedule);

        return back()->with('status', __('The opening hours were saved.'));
    }

    /**
     * The filled interval rows of the hours form; empty rows are skipped.
     *
     * @return list<array{opens: string, closes: string}>
     *
     * @throws BusinessRuleViolation when a row has only one of its times
     */
    private function intervals(mixed $rows): array
    {
        $intervals = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $opens = is_array($row) ? ($row['opens'] ?? null) : null;
            $closes = is_array($row) ? ($row['closes'] ?? null) : null;

            if (blank($opens) && blank($closes)) {
                continue;
            }

            if (blank($opens) || blank($closes)) {
                throw new BusinessRuleViolation('opening_schedule.incomplete', __('Enter both an opening and a closing time, or leave the row empty.'));
            }

            $intervals[] = ['opens' => $opens, 'closes' => $closes];
        }

        return $intervals;
    }

    /**
     * The hours form filled from the saved schedule: its type, the one-time
     * start and end, and four interval rows for every day, weekly and each
     * day of the week (0 Sunday … 6 Saturday).
     *
     * @param  array<string, mixed>|null  $schedule
     * @return array{type: string, once_start: string, once_end: string, weekly_days: list<int>, daily: list<array{opens: string, closes: string}>, weekly: list<array{opens: string, closes: string}>, per_day: array<int, list<array{opens: string, closes: string}>>}
     */
    private function hoursForm(?array $schedule): array
    {
        $rows = fn (?array $dayHours): array => array_pad(ShopSchedule::intervalsOf($dayHours), ShopSchedule::MAX_INTERVALS, ['opens' => '', 'closes' => '']);
        $type = $schedule['type'] ?? 'closed';

        return [
            'type' => $type,
            'once_start' => $type === 'once' ? $schedule['start'] : '',
            'once_end' => $type === 'once' ? $schedule['end'] : '',
            'weekly_days' => $type === 'weekly' ? $schedule['days'] : [],
            'daily' => $rows($type === 'daily' ? $schedule : null),
            'weekly' => $rows($type === 'weekly' ? $schedule : null),
            'per_day' => collect(range(0, 6))->mapWithKeys(fn (int $day): array => [$day => $rows($type === 'per_day' ? ($schedule['hours'][(string) $day] ?? null) : null)])->all(),
        ];
    }
}

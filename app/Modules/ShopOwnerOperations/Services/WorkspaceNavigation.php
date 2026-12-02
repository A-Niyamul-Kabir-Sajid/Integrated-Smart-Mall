<?php

namespace App\Modules\ShopOwnerOperations\Services;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\ShopOwnerOperations\Enums\OrderStatus;
use App\Modules\ShopOwnerOperations\Enums\ShopArea;
use App\Modules\ShopOwnerOperations\Enums\SupportStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The side menu of the shop workspace. It offers exactly what the workspace home always
 * offered: the catalogue and review inbox to every member, the areas their work function
 * opens (ShopAccessService), and the management pages to those who manage the shop.
 */
class WorkspaceNavigation
{
    public function __construct(
        private ShopAccessService $access,
        private OrderService $orders,
        private SupportService $support,
    ) {}

    /**
     * Each item's pattern lists the route names (separated by "|") that mark it as the current page.
     *
     * @return list<array{label: string|null, items: list<array{label: string, icon: string, url: string, pattern: string, badge: int}>}>
     */
    public function sections(User $user, Shop $shop): array
    {
        $areas = $this->access->areasFor($user, $shop);
        $opens = fn (ShopArea $area): bool => in_array($area, $areas, true);
        $manages = Gate::forUser($user)->allows(Ability::ManageShop->value, $shop);

        $sections = [
            ['label' => null, 'items' => [
                $this->item(__('Overview'), 'grid', 'workspace.dashboard', 'workspace.dashboard', $shop),
            ]],
            ['label' => __('Sell'), 'items' => [
                $opens(ShopArea::Orders) ? $this->item(__('Orders'), 'bag', 'workspace.orders.index', 'workspace.orders.*', $shop, fn (): int => $this->ordersToConfirm($shop)) : null,
                $opens(ShopArea::Orders) ? $this->item(__('Sales'), 'receipt', 'workspace.sales.index', 'workspace.sales.*', $shop) : null,
                $opens(ShopArea::Orders) ? $this->item(__('Returns & exchanges'), 'undo', 'workspace.returns.index', 'workspace.returns.*', $shop) : null,
                $opens(ShopArea::Promotions) ? $this->item(__('Promotions & coupons'), 'percent', 'workspace.promotions.index', 'workspace.promotions.*', $shop) : null,
            ]],
            ['label' => __('Products'), 'items' => [
                $this->item(__('Catalogue'), 'box', 'workspace.catalogue.index', 'workspace.catalogue.*', $shop),
                $opens(ShopArea::Stock) ? $this->item(__('Stock'), 'layers', 'workspace.stock.index', 'workspace.stock.*', $shop) : null,
            ]],
            ['label' => __('Customers'), 'items' => [
                $this->item(__('Reviews'), 'star', 'workspace.reviews.index', 'workspace.reviews.*', $shop),
                $opens(ShopArea::Support) ? $this->item(__('Customer messages'), 'message', 'workspace.support.index', 'workspace.support.*', $shop, fn (): int => $this->unansweredMessages($user, $shop)) : null,
            ]],
            ['label' => __('Insights'), 'items' => [
                $manages ? $this->item(__('Performance'), 'chart', 'workspace.insights.index', 'workspace.insights.index|workspace.insights.forecast|workspace.insights.metrics', $shop) : null,
                $manages ? $this->item(__('Page views'), 'eye', 'workspace.analytics.index', 'workspace.analytics.*', $shop) : null,
                $manages ? $this->item(__('Reports'), 'file', 'workspace.insights.reports.index', 'workspace.insights.reports.*', $shop) : null,
            ]],
            ['label' => __('Shop'), 'items' => [
                $manages ? $this->item(__('Shop profile'), 'building', 'workspace.profile.edit', 'workspace.profile.*', $shop) : null,
                $manages ? $this->item(__('Staff'), 'users', 'workspace.staff.index', 'workspace.staff.*', $shop) : null,
                $opens(ShopArea::Maintenance) ? $this->item(__('Maintenance requests'), 'wrench', 'workspace.maintenance.index', 'workspace.maintenance.*', $shop) : null,
            ]],
        ];

        return array_values(array_filter(array_map(
            fn (array $section): array => [...$section, 'items' => array_values(array_filter($section['items']))],
            $sections,
        ), fn (array $section): bool => $section['items'] !== []));
    }

    /**
     * How the member is named on the workspace pages: owner, their work function, or staff.
     */
    public function roleLabel(User $user, Shop $shop): string
    {
        if ($user->hasShopRole($shop->getKey(), RoleCode::ShopOwner)) {
            return __('Owner');
        }

        if ($function = $this->access->functionOf($user, $shop)) {
            return $function->label();
        }

        return $user->hasPlatformRole(RoleCode::PlatformAdmin) ? __('Platform administrator') : __('Staff');
    }

    /**
     * The other shops the member works in, for the shop switcher.
     *
     * @return Collection<int, Shop>
     */
    public function otherShops(User $user, Shop $shop): Collection
    {
        return $user->shopMemberships()->active()->with('shop.mall')->get()
            ->pluck('shop')->filter()
            ->reject(fn (Shop $other): bool => $other->is($shop))
            ->unique(fn (Shop $other): string => $other->getKey())
            ->sortBy('name')->values();
    }

    /**
     * Orders that wait for the shop to accept or reject them.
     */
    public function ordersToConfirm(Shop $shop): int
    {
        return (int) ($this->orders->countsByStatus($shop)[OrderStatus::Requested->value] ?? 0);
    }

    /**
     * Customer messages that wait for the shop's answer. Only for members with the support area.
     */
    public function unansweredMessages(User $user, Shop $shop): int
    {
        return $this->support->listForShop($user, $shop, SupportStatus::Open, 1)->total();
    }

    /**
     * @param  (callable(): int)|null  $badge
     * @return array{label: string, icon: string, url: string, pattern: string, badge: int}|null
     */
    private function item(string $label, string $icon, string $route, string $pattern, Shop $shop, ?callable $badge = null): ?array
    {
        if (! Route::has($route)) {
            return null;
        }

        return ['label' => $label, 'icon' => $icon, 'url' => route($route, $shop), 'pattern' => $pattern, 'badge' => $badge === null ? 0 : $badge()];
    }
}

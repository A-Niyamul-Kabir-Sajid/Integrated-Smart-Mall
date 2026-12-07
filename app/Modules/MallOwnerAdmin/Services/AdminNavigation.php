<?php

namespace App\Modules\MallOwnerAdmin\Services;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\SharedPlatform\Enums\Ability;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The side menu of mall administration: every screen the mall home links to, grouped as
 * in the UI refresh, with the waiting counts of MallOverviewService. The shop category
 * tree is shared by all malls, so its link is shown to platform administrators only.
 */
class AdminNavigation
{
    public function __construct(private MallOverviewService $overview) {}

    /**
     * Each item's pattern lists the route names (separated by "|") that mark it as the current page.
     * Without a mall (the platform-wide category page) only the platform links are offered.
     *
     * @return list<array{label: string|null, items: list<array{label: string, icon: string, url: string, pattern: string, badge: int}>}>
     */
    public function sections(User $user, ?Mall $mall): array
    {
        $platform = Gate::forUser($user)->allows(Ability::AdministerPlatform->value);
        $categories = $platform ? $this->item(__('Categories'), 'tag', 'mall-admin.categories.index', 'mall-admin.categories.*', null) : null;

        if ($mall === null) {
            return $categories === null ? [] : [['label' => __('Tenants'), 'items' => [$categories]]];
        }

        $waiting = $this->overview->summary($user, $mall)['waiting'];

        $sections = [
            ['label' => null, 'items' => [
                $this->item(__('Overview'), 'grid', 'mall-admin.dashboard', 'mall-admin.dashboard', $mall),
            ]],
            ['label' => __('Tenants'), 'items' => [
                $this->item(__('Shops'), 'shops', 'mall-admin.shops.index', 'mall-admin.shops.*', $mall),
                $this->item(__('Shop applications'), 'inbox', 'shop-applications.admin.index', 'shop-applications.admin.*', $mall, $waiting['applications']),
                $categories,
                $this->item(__('Floors'), 'layers', 'mall-admin.floors.index', 'mall-admin.floors.*', $mall),
            ]],
            ['label' => __('Operations'), 'items' => [
                $this->item(__('Facilities & parking'), 'facility', 'facilities.admin.index', 'facilities.admin.*|parking-zones.admin.*', $mall),
                $this->item(__('Maintenance requests'), 'wrench', 'mall-admin.maintenance.index', 'mall-admin.maintenance.*', $mall, $waiting['maintenance']),
                $this->item(__('Work orders'), 'clipboard', 'mall-admin.work-orders.index', 'mall-admin.work-orders.*', $mall),
                $this->item(__('News & events'), 'megaphone', 'mall-admin.announcements.index', 'mall-admin.announcements.*', $mall),
                $this->item(__('Map ads & signs'), 'map', 'mall-admin.map-displays.index', 'mall-admin.map-displays.*', $mall),
            ]],
            ['label' => __('Customer care'), 'items' => [
                $this->item(__('Complaints'), 'warning', 'mall-admin.complaints.index', 'mall-admin.complaints.*', $mall, $waiting['complaints'] ?? 0),
                $this->item(__('Review moderation'), 'shield', 'moderation.index', 'moderation.*', $mall),
            ]],
            ['label' => __('Insights'), 'items' => [
                $this->item(__('Performance'), 'chart', 'mall-admin.analytics.index', 'mall-admin.analytics.index|mall-admin.analytics.forecast|mall-admin.analytics.metrics', $mall),
                $this->item(__('Reports'), 'file', 'mall-admin.analytics.reports.index', 'mall-admin.analytics.reports.*', $mall),
                $this->item(__('Search insights'), 'search', 'mall-admin.analytics.search', 'mall-admin.analytics.search', $mall),
                $this->item(__('Page views'), 'eye', 'mall-admin.analytics.views', 'mall-admin.analytics.views', $mall),
            ]],
            ['label' => __('Assistant'), 'items' => [
                $this->item(__('Ask the assistant'), 'message', 'assistant.admin.show', 'assistant.admin.show', $mall),
                $this->item(__('Knowledge base'), 'book', 'assistant.admin.knowledge.index', 'assistant.admin.knowledge.*', $mall),
                $this->item(__('Conversations'), 'list', 'assistant.admin.activity', 'assistant.admin.activity', $mall),
            ]],
            ['label' => __('Settings'), 'items' => [
                $this->item(__('Mall profile'), 'building', 'mall-admin.profile.edit', 'mall-admin.profile.*', $mall),
                $this->item(__('Map service'), 'map', 'mall-admin.map-service.show', 'mall-admin.map-service.*', $mall),
                $this->item(__('Audit log'), 'clock', 'mall-admin.activity.index', 'mall-admin.activity.*', $mall),
            ]],
        ];

        return array_values(array_filter(array_map(
            fn (array $section): array => [...$section, 'items' => array_values(array_filter($section['items']))],
            $sections,
        ), fn (array $section): bool => $section['items'] !== []));
    }

    /**
     * The other malls the administrator may switch to.
     *
     * @return Collection<int, Mall>
     */
    public function otherMalls(User $user, ?Mall $mall): Collection
    {
        $malls = $user->hasPlatformRole(RoleCode::PlatformAdmin)
            ? Mall::query()->active()->orderBy('name')->limit(20)->get()
            : $user->mallMemberships()->active()->with('mall')->get()->pluck('mall')->filter();

        return $malls->reject(fn (Mall $other): bool => $mall !== null && $other->is($mall))
            ->unique(fn (Mall $other): string => $other->getKey())
            ->sortBy('name')->values();
    }

    /**
     * @return array{label: string, icon: string, url: string, pattern: string, badge: int}|null
     */
    private function item(string $label, string $icon, string $route, string $pattern, ?Mall $mall, int $badge = 0): ?array
    {
        if (! Route::has($route)) {
            return null;
        }

        return ['label' => $label, 'icon' => $icon, 'url' => $mall === null ? route($route) : route($route, $mall), 'pattern' => $pattern, 'badge' => $badge];
    }
}

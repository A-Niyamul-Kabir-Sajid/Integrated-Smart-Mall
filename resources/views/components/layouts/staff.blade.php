@props(['area', 'shop' => null, 'mall' => null])

@php
    $isAdmin = $area === 'admin';
    $context = $isAdmin ? $mall : $shop;
    $areaName = $isAdmin ? __('Mall admin') : __('Shop workspace');
    $contextName = $context?->name ?? $areaName;
    $contextSubline = $isAdmin ? $mall?->city : (($shop?->mall?->name ?? '').' · '.($shop?->units?->first()?->unit_code ?? ''));
    $parameter = $isAdmin ? $mall : $shop;
    $sections = $isAdmin ? [
        ['label' => __('Tenants'), 'items' => [
            ['label' => __('Shops'), 'icon' => 'shops', 'route' => 'mall-admin.shops.index', 'pattern' => 'mall-admin.shops.*'],
            ['label' => __('Shop applications'), 'icon' => 'inbox', 'route' => 'shop-applications.admin.index', 'pattern' => 'shop-applications.admin.*', 'badge' => true],
            ['label' => __('Categories'), 'icon' => 'tag', 'route' => 'mall-admin.categories.index', 'pattern' => 'mall-admin.categories.*', 'parameter' => null],
            ['label' => __('Floors'), 'icon' => 'layers', 'route' => 'mall-admin.floors.index', 'pattern' => 'mall-admin.floors.*'],
        ]],
        ['label' => __('Operations'), 'items' => [
            ['label' => __('Facilities & parking'), 'icon' => 'facility', 'route' => 'facilities.admin.index', 'pattern' => 'facilities.admin.*'],
            ['label' => __('Maintenance requests'), 'icon' => 'wrench', 'route' => 'mall-admin.maintenance.index', 'pattern' => 'mall-admin.maintenance.*', 'badge' => true],
            ['label' => __('Work orders'), 'icon' => 'clipboard', 'route' => 'mall-admin.work-orders.index', 'pattern' => 'mall-admin.work-orders.*'],
            ['label' => __('News & events'), 'icon' => 'calendar', 'route' => 'mall-admin.announcements.index', 'pattern' => 'mall-admin.announcements.*'],
        ]],
        ['label' => __('Customer care'), 'items' => [
            ['label' => __('Complaints'), 'icon' => 'warning', 'route' => 'mall-admin.complaints.index', 'pattern' => 'mall-admin.complaints.*', 'badge' => true],
            ['label' => __('Review moderation'), 'icon' => 'shield', 'route' => 'moderation.index', 'pattern' => 'moderation.*'],
        ]],
        ['label' => __('Insights'), 'items' => [
            ['label' => __('Performance'), 'icon' => 'chart', 'route' => 'mall-admin.analytics.index', 'pattern' => 'mall-admin.analytics.index'],
            ['label' => __('Reports'), 'icon' => 'file', 'route' => 'mall-admin.analytics.reports.index', 'pattern' => 'mall-admin.analytics.reports.*'],
            ['label' => __('Search insights'), 'icon' => 'search', 'route' => 'mall-admin.analytics.search', 'pattern' => 'mall-admin.analytics.search'],
            ['label' => __('Page views'), 'icon' => 'eye', 'route' => 'mall-admin.analytics.views', 'pattern' => 'mall-admin.analytics.views'],
        ]],
        ['label' => __('Assistant'), 'items' => [
            ['label' => __('Ask the assistant'), 'icon' => 'message', 'route' => 'assistant.admin.show', 'pattern' => 'assistant.admin.show'],
            ['label' => __('Knowledge base'), 'icon' => 'book', 'route' => 'assistant.admin.knowledge.index', 'pattern' => 'assistant.admin.knowledge.*'],
            ['label' => __('Conversations'), 'icon' => 'list', 'route' => 'assistant.admin.activity', 'pattern' => 'assistant.admin.activity'],
        ]],
        ['label' => __('Settings'), 'items' => [
            ['label' => __('Mall profile'), 'icon' => 'building', 'route' => 'mall-admin.profile.edit', 'pattern' => 'mall-admin.profile.*'],
            ['label' => __('Audit log'), 'icon' => 'clock', 'route' => 'mall-admin.activity.index', 'pattern' => 'mall-admin.activity.*'],
        ]],
    ] : [
        ['label' => __('Sell'), 'items' => [
            ['label' => __('Orders'), 'icon' => 'bag', 'route' => 'workspace.orders.index', 'pattern' => 'workspace.orders.*', 'badge' => true],
            ['label' => __('Sales'), 'icon' => 'receipt', 'route' => 'workspace.sales.index', 'pattern' => 'workspace.sales.*'],
            ['label' => __('Returns & exchanges'), 'icon' => 'undo', 'route' => 'workspace.returns.index', 'pattern' => 'workspace.returns.*'],
            ['label' => __('Promotions & coupons'), 'icon' => 'tag', 'route' => 'workspace.promotions.index', 'pattern' => 'workspace.promotions.*'],
        ]],
        ['label' => __('Products'), 'items' => [
            ['label' => __('Catalogue'), 'icon' => 'box', 'route' => 'workspace.catalogue.index', 'pattern' => 'workspace.catalogue.*'],
            ['label' => __('Stock'), 'icon' => 'layers', 'route' => 'workspace.stock.index', 'pattern' => 'workspace.stock.*'],
        ]],
        ['label' => __('Customers'), 'items' => [
            ['label' => __('Reviews'), 'icon' => 'star', 'route' => 'workspace.reviews.index', 'pattern' => 'workspace.reviews.*'],
            ['label' => __('Customer messages'), 'icon' => 'message', 'route' => 'workspace.support.index', 'pattern' => 'workspace.support.*', 'badge' => true],
        ]],
        ['label' => __('Insights'), 'items' => [
            ['label' => __('Performance'), 'icon' => 'chart', 'route' => 'workspace.insights.index', 'pattern' => 'workspace.insights.*'],
            ['label' => __('Page views'), 'icon' => 'eye', 'route' => 'workspace.analytics.index', 'pattern' => 'workspace.analytics.*'],
            ['label' => __('Reports'), 'icon' => 'file', 'route' => 'workspace.insights.reports.index', 'pattern' => 'workspace.insights.reports.*'],
        ]],
        ['label' => __('Shop'), 'items' => [
            ['label' => __('Shop profile'), 'icon' => 'building', 'route' => 'workspace.profile.edit', 'pattern' => 'workspace.profile.*'],
            ['label' => __('Staff'), 'icon' => 'users', 'route' => 'workspace.staff.index', 'pattern' => 'workspace.staff.*'],
            ['label' => __('Maintenance requests'), 'icon' => 'wrench', 'route' => 'workspace.maintenance.index', 'pattern' => 'workspace.maintenance.*'],
        ]],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Overview') }} · {{ $contextName }} · Smart Mall</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-slate-50 font-sans text-slate-900 antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:shadow-lg">{{ __('Skip to content') }}</a>
    <div class="min-h-dvh lg:flex">
        <aside class="{{ $isAdmin ? 'bg-brand-900 text-white' : 'bg-white text-slate-800' }} hidden w-72 shrink-0 border-r {{ $isAdmin ? 'border-brand-800' : 'border-slate-200' }} lg:flex lg:flex-col">
            <div class="flex items-center gap-3 px-7 py-7">
                <x-brand-mark size="lg" :inverse="$isAdmin" />
                <span class="text-lg font-semibold">{{ $areaName }}</span>
            </div>
            <div class="mx-4 rounded-2xl border {{ $isAdmin ? 'border-white/15 bg-white/10' : 'border-slate-200 bg-slate-50' }} p-4">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $isAdmin ? 'bg-saffron-400 text-slate-950' : 'bg-saffron-100 text-saffron-800' }} font-bold">{{ $isAdmin ? str($contextName)->substr(0, 2)->upper() : '☕' }}</span>
                    <span class="min-w-0">
                        <strong class="block truncate">{{ $contextName }}</strong>
                        <small class="block truncate {{ $isAdmin ? 'text-white/65' : 'text-slate-500' }}">{{ $contextSubline }}</small>
                    </span>
                    <span class="ml-auto text-sm opacity-60">⌄</span>
                </div>
            </div>
            <nav class="mt-5 flex-1 space-y-5 overflow-y-auto px-4 pb-6" aria-label="{{ $areaName }}">
                <a href="{{ $isAdmin ? route('mall-admin.dashboard', $mall) : route('workspace.dashboard', $shop) }}" @class([
                    'flex items-center gap-3 rounded-xl px-4 py-3 font-semibold transition',
                    'bg-white/15 text-white' => $isAdmin && request()->routeIs('mall-admin.dashboard'),
                    'bg-brand-50 text-brand-700' => ! $isAdmin && request()->routeIs('workspace.dashboard'),
                    'hover:bg-white/10' => $isAdmin,
                    'hover:bg-slate-100' => ! $isAdmin,
                ])><x-icon name="grid" class="size-5" />{{ __('Overview') }}</a>
                @foreach ($sections as $section)
                    @php($visibleItems = collect($section['items'])->filter(fn (array $item): bool => Route::has($item['route']))->values())
                    @if ($visibleItems->isNotEmpty())
                        <div>
                            <p class="mb-2 px-4 text-xs font-semibold uppercase tracking-wider {{ $isAdmin ? 'text-white/55' : 'text-slate-500' }}">{{ $section['label'] }}</p>
                            <div class="space-y-1">
                                @foreach ($visibleItems as $item)
                                    @php($itemParameter = array_key_exists('parameter', $item) ? $item['parameter'] : $parameter)
                                    <a href="{{ route($item['route'], $itemParameter) }}" @class([
                                        'flex items-center gap-3 rounded-xl px-4 py-2.5 text-sm font-medium transition',
                                        'bg-white/15 text-white' => $isAdmin && request()->routeIs($item['pattern']),
                                        'bg-brand-50 text-brand-700' => ! $isAdmin && request()->routeIs($item['pattern']),
                                        'text-white/80 hover:bg-white/10 hover:text-white' => $isAdmin && ! request()->routeIs($item['pattern']),
                                        'text-slate-600 hover:bg-slate-100 hover:text-slate-950' => ! $isAdmin && ! request()->routeIs($item['pattern']),
                                    ])>
                                        <x-icon :name="$item['icon']" class="size-5 shrink-0" />
                                        <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                                        @if ($item['badge'] ?? false)
                                            <x-badge tone="warning" class="px-2 py-0.5">—</x-badge>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </nav>
            <div class="border-t {{ $isAdmin ? 'border-white/15' : 'border-slate-200' }} p-4">
                <a href="{{ $isAdmin ? route('malls.show', ['publicMall' => $mall->slug]) : route('shops.show', ['publicMall' => $shop->mall->slug, 'publicShop' => $shop->slug]) }}" class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm {{ $isAdmin ? 'text-white/80 hover:bg-white/10' : 'text-slate-600 hover:bg-slate-100' }}">
                    <x-icon name="arrow-left" class="size-5" />
                    {{ $isAdmin ? __('View public page') : __('View the shop’s public page') }}
                </a>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="border-b border-slate-200 bg-white">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4 sm:px-8">
                    <div class="flex min-w-0 items-center gap-2 text-sm">
                        <span class="text-slate-500">{{ $areaName }}</span><span class="text-slate-300">/</span><strong class="truncate">{{ __('Overview') }}</strong>
                    </div>
                    <div class="ml-auto flex w-full items-center gap-2 sm:w-auto">
                        <label class="relative min-w-0 flex-1 sm:w-80">
                            <span class="sr-only">{{ __('Search') }}</span>
                            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" />
                            <input type="search" placeholder="{{ $isAdmin ? __('Search shops, complaints, work orders') : __('Search orders, products, receipts') }}" class="w-full rounded-xl border-0 bg-slate-50 py-3 pl-10 pr-3 text-sm ring-1 ring-slate-200 placeholder:text-slate-400 focus:ring-2 focus:ring-brand-500" />
                        </label>
                        <button type="button" class="grid size-12 shrink-0 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600" aria-label="{{ __('Notifications') }}"><x-icon name="bell" /></button>
                        <form method="POST" action="{{ route('locale.update') }}" class="hidden rounded-xl border border-slate-200 p-1 sm:flex" aria-label="{{ __('Language') }}">
                            @csrf
                            <button type="submit" name="locale" value="en" class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white">EN</button>
                            <button type="submit" name="locale" value="bn" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">বাং</button>
                        </form>
                        @auth
                            <a href="{{ route('account.show') }}" class="hidden items-center gap-2 rounded-full border border-slate-200 py-1.5 pl-1.5 pr-3 sm:flex"><span class="grid size-9 place-items-center rounded-full bg-brand-900 text-sm font-semibold text-white">{{ str(auth()->user()->display_name)->substr(0, 2)->upper() }}</span><span class="max-w-32 truncate text-sm font-medium">{{ auth()->user()->display_name }}</span></a>
                        @endauth
                    </div>
                </div>
            </header>
            <main id="main">
                @if (session('status'))
                    <div class="mx-auto max-w-7xl px-5 pt-5 sm:px-8"><p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p></div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>

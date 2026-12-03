@props(['title' => null, 'area' => null, 'shop' => null, 'mall' => null])

@php
    // The shell of the shop workspace (workspace.* routes) and mall administration (admin/malls/{mall} routes).
    // The shop or mall comes from the route when the page does not pass it.
    $route = request()->route();
    $routeName = $route?->getName() ?? '';
    $shopParameter = $route?->parameter('shop');
    $mallParameter = $route?->parameter('mall');
    $shop ??= $shopParameter instanceof \App\Modules\MallShopDirectory\Models\Shop ? $shopParameter
        : (is_string($shopParameter) && str_starts_with($routeName, 'workspace.') ? \App\Modules\MallShopDirectory\Models\Shop::query()->find($shopParameter) : null);
    $mall ??= $mallParameter instanceof \App\Modules\MallShopDirectory\Models\Mall ? $mallParameter
        : (is_string($mallParameter) ? \App\Modules\MallShopDirectory\Models\Mall::query()->find($mallParameter) : null);
    $area ??= $shop !== null && str_starts_with($routeName, 'workspace.') ? 'workspace' : 'admin';
    $isAdmin = $area === 'admin';
    $user = auth()->user();

    if ($isAdmin) {
        $navigation = app(\App\Modules\MallOwnerAdmin\Services\AdminNavigation::class);
        $sections = $user ? $navigation->sections($user, $mall) : [];
        $switchTo = $user ? $navigation->otherMalls($user, $mall)->map(fn ($other) => ['name' => $other->name, 'hint' => $other->city, 'url' => route('mall-admin.dashboard', $other)]) : collect();
        $areaName = __('Mall admin');
        $contextName = $mall?->name ?? __('Platform');
        $contextHint = $mall?->city;
        $homeUrl = $mall ? route('mall-admin.dashboard', $mall) : route('account.show');
        $searchUrl = $mall && Route::has('mall-admin.shops.index') ? route('mall-admin.shops.index', $mall) : null;
        $searchLabel = __('Search shops');
        $publicUrl = $mall ? route('malls.show', ['publicMall' => $mall->slug]) : null;
    } else {
        $shop->loadMissing('mall', 'category');
        $navigation = app(\App\Modules\ShopOwnerOperations\Services\WorkspaceNavigation::class);
        $sections = $user ? $navigation->sections($user, $shop) : [];
        $switchTo = $user ? $navigation->otherShops($user, $shop)->map(fn ($other) => ['name' => $other->name, 'hint' => $other->mall?->name, 'url' => route('workspace.dashboard', $other)]) : collect();
        $areaName = __('Shop workspace');
        $contextName = $shop->name;
        $contextHint = collect([$shop->mall?->name, $shop->units()->where('status', '!=', 'archived')->orderBy('unit_code')->value('unit_code')])->filter()->implode(' · ');
        $homeUrl = route('workspace.dashboard', $shop);
        $searchUrl = Route::has('workspace.catalogue.index') ? route('workspace.catalogue.index', $shop) : null;
        $searchLabel = __('Search products by name or SKU');
        $publicUrl = $shop->status->value === 'active' && $shop->mall ? route('shops.show', ['publicMall' => $shop->mall->slug, 'publicShop' => $shop->slug]) : null;
    }

    $waiting = collect($sections)->flatMap(fn ($section) => $section['items'])->sum('badge');
    $pageTitle = $title ?? $areaName;
    $initials = $user ? str($user->display_name)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') : '';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }} · {{ $contextName }} · {{ __('Smart Mall') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-surface font-sans text-ink antialiased" data-area="{{ $area }}">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:shadow-lg">{{ __('Skip to content') }}</a>

    <div class="lg:flex lg:min-h-dvh">
        {{-- Side menu, desktop --}}
        <aside @class([
            'hidden w-[264px] shrink-0 flex-col border-r px-3 pb-6 pt-4 lg:flex',
            'border-brand-800 bg-brand-900 text-white' => $isAdmin,
            'border-slate-200 bg-white text-ink' => ! $isAdmin,
        ])>
            <a href="{{ $homeUrl }}" class="flex items-center gap-2.5 px-2 pb-4 pt-1">
                <x-brand-mark size="md" :inverse="$isAdmin" />
                <span class="text-[15px] font-semibold">{{ $areaName }}</span>
            </a>
            <x-staff-switcher :inverse="$isAdmin" :name="$contextName" :hint="$contextHint" :others="$switchTo" :shop="$shop" />
            <x-staff-nav :sections="$sections" :inverse="$isAdmin" :label="$areaName" class="mt-4 flex-1" />
            @if (! $isAdmin && $publicUrl)
                <a href="{{ $publicUrl }}" class="mt-5 flex items-center gap-2 border-t border-slate-100 px-3 pt-4 text-[13px] font-medium text-slate-600 hover:text-brand-700">
                    <x-icon name="arrow-left" class="size-4" />{{ __('View the shop’s public page') }}
                </a>
            @endif
        </aside>

        <div class="min-w-0 flex-1">
            {{-- Menu, phones and tablets --}}
            <details @class(['group border-b lg:hidden', 'border-brand-800 bg-brand-900 text-white' => $isAdmin, 'border-slate-200 bg-white' => ! $isAdmin])>
                <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3">
                    <x-brand-mark size="sm" :inverse="$isAdmin" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ $contextName }}</span>
                        <span @class(['block truncate text-xs', 'text-[#a7d8d1]' => $isAdmin, 'text-slate-500' => ! $isAdmin])>{{ $areaName }}</span>
                    </span>
                    <span @class(['inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-semibold', 'border-white/20' => $isAdmin, 'border-slate-200' => ! $isAdmin])>
                        <x-icon name="menu" class="size-5 group-open:hidden" /><x-icon name="close" class="hidden size-5 group-open:block" />{{ __('Menu') }}
                    </span>
                </summary>
                <div class="space-y-4 px-3 pb-5">
                    <x-staff-switcher :inverse="$isAdmin" :name="$contextName" :hint="$contextHint" :others="$switchTo" :shop="$shop" />
                    <x-staff-nav :sections="$sections" :inverse="$isAdmin" :label="$areaName" />
                    @if ($publicUrl)
                        <a href="{{ $publicUrl }}" @class(['flex items-center gap-2 px-3 text-[13px] font-medium', 'text-[#cdeae5]' => $isAdmin, 'text-slate-600' => ! $isAdmin])>
                            <x-icon name="arrow-left" class="size-4" />{{ $isAdmin ? __('View public page') : __('View the shop’s public page') }}
                        </a>
                    @endif
                </div>
            </details>

            <header class="border-b border-slate-200 bg-white">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 px-4 py-3 sm:px-8">
                    <nav aria-label="{{ __('Breadcrumb') }}" class="flex min-w-0 items-center gap-1.5 text-sm text-slate-500">
                        <a href="{{ $homeUrl }}" class="hover:text-brand-700">{{ $areaName }}</a>
                        <span aria-hidden="true">/</span>
                        <span class="truncate font-medium text-ink" aria-current="page">{{ $pageTitle }}</span>
                    </nav>
                    <div class="ml-auto flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        @if ($searchUrl)
                            <form method="GET" action="{{ $searchUrl }}" role="search" class="relative min-w-0 flex-1 sm:w-72 sm:flex-none xl:w-80">
                                <label for="staff-search" class="sr-only">{{ $searchLabel }}</label>
                                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-[18px] -translate-y-1/2 text-slate-500" />
                                <input id="staff-search" name="q" type="search" maxlength="100" value="{{ request('q') }}" placeholder="{{ $searchLabel }}" class="h-10 w-full rounded-[10px] border border-slate-200 bg-surface pl-9 pr-3 text-sm placeholder:text-slate-500 focus:border-brand-600 focus:outline-none focus:ring-4 focus:ring-brand-600/15">
                            </form>
                        @endif
                        @if ($isAdmin && $publicUrl)
                            <a href="{{ $publicUrl }}" class="hidden h-10 items-center gap-1.5 rounded-[10px] border border-slate-200 px-3 text-sm font-medium text-slate-700 hover:border-brand-500 hover:text-brand-700 sm:inline-flex">{{ __('View public page') }}<x-icon name="external" class="size-3.5" /></a>
                        @endif
                        @if ($mall || $shop)
                            <a href="{{ $homeUrl }}#attention" class="relative grid size-10 place-items-center rounded-[10px] border border-slate-200 text-slate-700 hover:border-brand-500 hover:text-brand-700" aria-label="{{ $waiting > 0 ? trans_choice(':count thing needs attention|:count things need attention', $waiting, ['count' => $waiting]) : __('Needs attention') }}">
                                <x-icon name="bell" class="size-[18px]" />
                                @if ($waiting > 0)<span class="absolute right-2 top-2 size-2 rounded-full bg-saffron-400 ring-2 ring-white"></span>@endif
                            </a>
                        @endif
                        <form method="POST" action="{{ route('locale.update') }}" class="flex rounded-[10px] border border-slate-200 p-[3px]" aria-label="{{ __('Language') }}">
                            @csrf
                            @foreach (['en' => 'EN', 'bn' => 'বাং'] as $code => $label)
                                <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" @class([
                                    'rounded-[7px] px-2.5 py-1 text-xs font-semibold',
                                    'bg-brand-600 text-white' => app()->getLocale() === $code,
                                    'text-slate-600 hover:bg-slate-100' => app()->getLocale() !== $code,
                                ]) @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</button>
                            @endforeach
                        </form>
                        @auth
                            <details class="relative">
                                <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full border border-slate-200 py-1 pl-1 pr-3 hover:border-brand-500">
                                    <span @class(['grid size-8 place-items-center rounded-full text-[13px] font-semibold text-white', 'bg-brand-600' => $isAdmin, 'bg-brand-900' => ! $isAdmin])>{{ $initials }}</span>
                                    <span class="hidden max-w-36 truncate text-sm font-medium sm:block">{{ $user->display_name }}</span>
                                </summary>
                                <div class="absolute right-0 z-40 mt-2 w-52 rounded-xl border border-slate-200 bg-white p-1.5 text-sm shadow-lift">
                                    <a href="{{ route('account.show') }}" class="block rounded-lg px-3 py-2 hover:bg-slate-50">{{ __('My account') }}</a>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-slate-700 hover:bg-slate-50">{{ __('Sign out') }}</button>
                                    </form>
                                </div>
                            </details>
                        @endauth
                    </div>
                </div>
            </header>

            <main id="main">
                @if (session('status'))
                    <div class="px-4 pt-6 sm:px-8"><p class="flex items-center gap-2.5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status"><x-icon name="check" class="size-[18px] shrink-0" />{{ session('status') }}</p></div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>

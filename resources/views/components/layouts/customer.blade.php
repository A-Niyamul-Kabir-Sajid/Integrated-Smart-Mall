@props(['title' => null, 'mall' => null])

@php
    $user = auth()->user();
    $initials = $user ? str($user->display_name)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') : '';
    $savedUrl = $user ? route('account.saved') : route('login');
    $tabs = $mall ? [
        ['label' => __('Home'), 'icon' => 'home', 'url' => route('malls.show', ['publicMall' => $mall->slug]), 'active' => request()->routeIs('malls.show')],
        ['label' => __('Shops'), 'icon' => 'shops', 'url' => route('shops.index', ['publicMall' => $mall->slug]), 'active' => request()->routeIs('shops.*')],
        ['label' => __('Map'), 'icon' => 'map', 'url' => Route::has('maps.show') ? route('maps.show', ['publicMall' => $mall->slug]) : route('malls.show', ['publicMall' => $mall->slug]), 'active' => request()->routeIs('maps.*')],
        ['label' => __('Saved'), 'icon' => 'heart', 'url' => $savedUrl, 'active' => request()->routeIs('account.saved')],
        ['label' => __('Account'), 'icon' => 'user', 'url' => $user ? route('account.show') : route('login'), 'active' => request()->routeIs('account.*') && ! request()->routeIs('account.saved')],
    ] : [];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ $mall?->name ?? __('Smart Mall') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=1" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=1" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=1">
    <meta name="theme-color" content="#0b7f74">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class(['min-h-dvh bg-surface font-sans text-ink antialiased', 'pb-[76px] lg:pb-0' => $mall])>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:shadow-lg">
        {{ __('Skip to content') }}
    </a>

    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-[1280px] items-center gap-x-7 gap-y-3 px-4 py-2.5 sm:px-10 sm:py-3.5">
            <a href="{{ $mall ? route('malls.show', ['publicMall' => $mall->slug]) : route('home') }}" class="flex min-w-0 items-center gap-2.5">
                <x-brand-mark size="lg" />
                <span class="flex min-w-0 flex-col leading-tight">
                    <span class="truncate text-base font-semibold">{{ $mall?->name ?? __('Smart Mall') }}</span>
                    @if ($mall?->city)
                        <span class="hidden text-xs text-muted sm:block">{{ $mall->city }}</span>
                    @endif
                </span>
            </a>

            @if ($mall)
                <nav class="hidden flex-wrap gap-0.5 text-[15px] lg:flex" aria-label="{{ __('Main') }}">
                    <x-nav-link :href="route('shops.index', ['publicMall' => $mall->slug])" :active="request()->routeIs('shops.*')">{{ __('Shops') }}</x-nav-link>
                    @if (Route::has('products.index'))
                        <x-nav-link :href="route('products.index', ['publicMall' => $mall->slug])" :active="request()->routeIs('products.*')">{{ __('Products') }}</x-nav-link>
                    @endif
                    @if (Route::has('maps.show'))
                        <x-nav-link :href="route('maps.show', ['publicMall' => $mall->slug])" :active="request()->routeIs('maps.*')">{{ __('Map') }}</x-nav-link>
                    @endif
                    @if (Route::has('facilities.index'))
                        <x-nav-link :href="route('facilities.index', ['publicMall' => $mall->slug])" :active="request()->routeIs('facilities.index')">{{ __('Facilities') }}</x-nav-link>
                    @endif
                    @if (Route::has('announcements.index'))
                        <x-nav-link :href="route('announcements.index', $mall->slug)" :active="request()->routeIs('announcements.*')">{{ __('News & events') }}</x-nav-link>
                    @endif
                    @if (Route::has('assistant.show'))
                        <x-nav-link :href="route('assistant.show', ['publicMall' => $mall->slug])" :active="request()->routeIs('assistant.show')">{{ __('Assistant') }}</x-nav-link>
                    @endif
                </nav>
            @endif

            <div class="ml-auto flex items-center gap-2">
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
                @if ($mall)
                    <a href="{{ $savedUrl }}" class="hidden size-11 place-items-center rounded-xl text-slate-700 hover:bg-brand-50 hover:text-brand-700 lg:grid" aria-label="{{ __('Saved') }}"><x-icon name="heart" class="size-5" /></a>
                @endif
                @auth
                    <details class="relative hidden lg:block">
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full border border-slate-200 py-1 pl-1 pr-3 hover:border-brand-500">
                            <span class="grid size-8 place-items-center rounded-full bg-brand-900 text-[13px] font-semibold text-white" aria-hidden="true">{{ $initials }}</span>
                            <span class="max-w-36 truncate text-sm font-medium">{{ $user->display_name }}</span>
                        </summary>
                        <div class="absolute right-0 z-40 mt-2 w-52 rounded-xl border border-slate-200 bg-white p-1.5 text-sm shadow-lift">
                            <a href="{{ route('account.show') }}" class="block rounded-lg px-3 py-2 hover:bg-slate-50">{{ __('My account') }}</a>
                            <a href="{{ route('account.saved') }}" class="block rounded-lg px-3 py-2 hover:bg-slate-50">{{ __('Saved') }}</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">{{ __('Sign out') }}</button>
                            </form>
                        </div>
                    </details>
                    @unless ($mall)
                        <a href="{{ route('account.show') }}" class="rounded-xl px-3 py-2 text-[15px] font-semibold text-brand-700 hover:bg-brand-50 lg:hidden">{{ __('My account') }}</a>
                    @endunless
                @else
                    <a href="{{ route('login') }}" @class(['rounded-xl px-3.5 py-2.5 text-[15px] font-semibold text-brand-700 hover:bg-brand-50', 'hidden lg:block' => $mall])>{{ __('Sign in') }}</a>
                    <a href="{{ route('register') }}" class="hidden rounded-xl bg-brand-600 px-4 py-2.5 text-[15px] font-semibold text-white hover:bg-brand-700 lg:block">{{ __('Create account') }}</a>
                @endauth
            </div>
        </div>
    </header>

    <main id="main">
        @if (session('status'))
            <div class="mx-auto mt-5 max-w-[1280px] px-4 sm:px-10">
                <p class="flex items-center gap-2.5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status"><x-icon name="check" class="size-[18px] shrink-0" />{{ session('status') }}</p>
            </div>
        @endif
        {{ $slot }}
    </main>

    @if ($mall)
        <footer class="mt-16 border-t border-slate-200 bg-white">
            <div class="mx-auto flex max-w-[1280px] flex-col gap-8 px-4 pb-8 pt-12 sm:px-10">
                <div class="flex flex-wrap gap-x-16 gap-y-8">
                    <div class="flex flex-[1_1_260px] flex-col gap-2.5">
                        <span class="flex items-center gap-2.5"><x-brand-mark size="md" /><span class="text-base font-semibold">{{ $mall->name }}</span></span>
                        <span class="text-sm leading-5 text-muted">{{ $mall->address }}, {{ $mall->city }}</span>
                    </div>
                    <nav class="flex flex-[0_1_160px] flex-col gap-2.5 text-sm" aria-label="{{ __('Visit') }}">
                        <span class="text-[13px] font-semibold">{{ __('Visit') }}</span>
                        <a href="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="text-slate-600 hover:text-brand-700">{{ __('Shops') }}</a>
                        @if (Route::has('products.index'))<a href="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="text-slate-600 hover:text-brand-700">{{ __('Products') }}</a>@endif
                        @if (Route::has('maps.show'))<a href="{{ route('maps.show', ['publicMall' => $mall->slug]) }}" class="text-slate-600 hover:text-brand-700">{{ __('Map') }}</a>@endif
                        @if (Route::has('facilities.index'))<a href="{{ route('facilities.index', ['publicMall' => $mall->slug]) }}" class="text-slate-600 hover:text-brand-700">{{ __('Facilities') }}</a>@endif
                    </nav>
                    <nav class="flex flex-[0_1_160px] flex-col gap-2.5 text-sm" aria-label="{{ __('My account') }}">
                        <span class="text-[13px] font-semibold">{{ __('My account') }}</span>
                        <a href="{{ $savedUrl }}" class="text-slate-600 hover:text-brand-700">{{ __('Saved') }}</a>
                        <a href="{{ $user ? route('orders.index') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Orders') }}</a>
                        <a href="{{ $user ? route('account.purchases.index') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Purchases & receipts') }}</a>
                        <a href="{{ $user ? route('account.lists.index') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Shopping lists') }}</a>
                    </nav>
                    <nav class="flex flex-[0_1_160px] flex-col gap-2.5 text-sm" aria-label="{{ __('For businesses') }}">
                        <span class="text-[13px] font-semibold">{{ __('For businesses') }}</span>
                        <a href="{{ $user ? route('shop-applications.create') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Open a shop') }}</a>
                        <a href="{{ $user ? route('account.show') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Shop workspace') }}</a>
                        <a href="{{ $user ? route('account.show') : route('login') }}" class="text-slate-600 hover:text-brand-700">{{ __('Mall admin') }}</a>
                    </nav>
                </div>
                <div class="flex flex-wrap justify-between gap-3 border-t border-slate-100 pt-5 text-[13px] text-muted"><span>{{ $mall->name }} · {{ __('Powered by Smart Mall') }}</span><span>English · বাংলা</span></div>
            </div>
        </footer>

        <nav class="fixed inset-x-0 bottom-0 z-40 grid h-[76px] grid-cols-5 border-t border-slate-200 bg-white/95 px-2 pb-[max(10px,env(safe-area-inset-bottom))] pt-1.5 shadow-[0_-4px_20px_rgb(15_23_42/0.06)] backdrop-blur lg:hidden" aria-label="{{ __('Mobile navigation') }}">
            @foreach ($tabs as $tab)
                <a href="{{ $tab['url'] }}" @if ($tab['active']) aria-current="page" @endif @class([
                    'flex flex-col items-center justify-center gap-1 rounded-xl text-[11px]',
                    'font-semibold text-brand-600' => $tab['active'],
                    'font-medium text-slate-600' => ! $tab['active'],
                ])>
                    <span @class(['flex h-[30px] items-center justify-center', 'w-[52px] rounded-[15px] bg-brand-50' => $tab['active']])><x-icon :name="$tab['icon']" class="size-5" /></span>{{ $tab['label'] }}
                </a>
            @endforeach
        </nav>
    @endif
</body>
</html>

@props(['title' => null, 'mall' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ $mall?->name ?? 'Smart Mall' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-slate-50 pb-20 font-sans text-slate-900 antialiased sm:pb-0">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:shadow-lg">
        {{ __('Skip to content') }}
    </a>

    <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center gap-4 px-5 py-3 sm:px-8">
            <a href="{{ $mall ? route('malls.show', ['publicMall' => $mall->slug]) : route('home') }}" class="flex min-w-0 items-center gap-3">
                <x-brand-mark size="lg" />
                <span class="min-w-0">
                    <strong class="block truncate text-base font-semibold leading-tight text-slate-950 sm:text-lg">{{ $mall?->name ?? 'Smart Mall' }}</strong>
                    @if ($mall?->city)
                        <small class="hidden text-xs text-slate-500 sm:block">{{ $mall->city }}</small>
                    @endif
                </span>
            </a>

            @if ($mall)
                <nav class="ml-6 hidden items-center gap-1 text-sm lg:flex" aria-label="{{ __('Main') }}">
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

            <div class="ml-auto flex items-center gap-2 text-sm">
                <form method="POST" action="{{ route('locale.update') }}" class="flex rounded-xl border border-slate-200 p-1" aria-label="{{ __('Language') }}">
                    @csrf
                    @foreach (['en' => 'EN', 'bn' => 'বাং'] as $code => $label)
                        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" @class([
                            'rounded-lg px-2.5 py-1.5 text-xs font-semibold',
                            'bg-brand-600 text-white' => app()->getLocale() === $code,
                            'text-slate-600 hover:bg-slate-100' => app()->getLocale() !== $code,
                        ]) @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</button>
                    @endforeach
                </form>
                @if ($mall)
                    @auth
                        <a href="{{ route('account.saved') }}" class="hidden rounded-xl p-2 text-slate-600 hover:bg-brand-50 hover:text-brand-700 sm:block" aria-label="{{ __('Saved') }}"><x-icon name="heart" /></a>
                    @endauth
                @endif
                @auth
                    <a href="{{ route('account.show') }}" class="hidden rounded-xl px-3 py-2 font-semibold text-brand-700 hover:bg-brand-50 sm:block">{{ __('My account') }}</a>
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                        @csrf
                        <button type="submit" class="rounded-xl px-3 py-2 font-semibold text-slate-600 hover:bg-slate-100">{{ __('Sign out') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="hidden rounded-xl px-3 py-2 font-semibold text-brand-700 hover:bg-brand-50 sm:block">{{ __('Sign in') }}</a>
                    <a href="{{ route('register') }}" class="hidden rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white shadow-sm hover:bg-brand-700 sm:block">{{ __('Create account') }}</a>
                @endauth
            </div>
        </div>
    </header>

    <main id="main">
        @if (session('status'))
            <div class="mx-auto mt-5 max-w-7xl px-5 sm:px-8">
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">{{ session('status') }}</p>
            </div>
        @endif
        {{ $slot }}
    </main>

    @if ($mall)
        <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 shadow-[0_-8px_24px_rgb(15_23_42_/_0.06)] backdrop-blur sm:hidden" aria-label="{{ __('Mobile navigation') }}">
            <div class="mx-auto grid max-w-md grid-cols-5 gap-1">
                @php($mobileLinks = [
                    ['label' => __('Home'), 'icon' => 'home', 'url' => route('malls.show', ['publicMall' => $mall->slug]), 'active' => request()->routeIs('malls.show')],
                    ['label' => __('Shops'), 'icon' => 'shops', 'url' => route('shops.index', ['publicMall' => $mall->slug]), 'active' => request()->routeIs('shops.*')],
                    ['label' => __('Map'), 'icon' => 'map', 'url' => Route::has('maps.show') ? route('maps.show', ['publicMall' => $mall->slug]) : '#', 'active' => request()->routeIs('maps.*')],
                    ['label' => __('Saved'), 'icon' => 'heart', 'url' => auth()->check() ? route('account.saved') : route('login'), 'active' => request()->routeIs('account.saved')],
                    ['label' => __('Account'), 'icon' => 'users', 'url' => auth()->check() ? route('account.show') : route('login'), 'active' => request()->routeIs('account.*')],
                ])
                @foreach ($mobileLinks as $link)
                    <a href="{{ $link['url'] }}" @class([
                        'flex flex-col items-center gap-1 rounded-xl px-2 py-1.5 text-xs font-medium',
                        'bg-brand-50 text-brand-700' => $link['active'],
                        'text-slate-600' => ! $link['active'],
                    ])><x-icon :name="$link['icon']" class="size-6" /><span>{{ $link['label'] }}</span></a>
                @endforeach
            </div>
        </nav>

        <footer class="mt-16 border-t border-slate-200 bg-white">
            <div class="mx-auto grid max-w-7xl gap-10 px-5 py-10 sm:grid-cols-2 sm:px-8 lg:grid-cols-4">
                <div class="sm:col-span-2 lg:col-span-1"><div class="flex items-center gap-3"><x-brand-mark /><strong>{{ $mall->name }}</strong></div><p class="mt-3 text-sm text-slate-500">{{ $mall->address }}, {{ $mall->city }}</p></div>
                <div><h2 class="text-sm font-semibold text-slate-950">{{ __('Visit') }}</h2><div class="mt-3 grid gap-2 text-sm text-slate-600"><a href="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="hover:text-brand-700">{{ __('Shops') }}</a><a href="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="hover:text-brand-700">{{ __('Products') }}</a><a href="{{ route('maps.show', ['publicMall' => $mall->slug]) }}" class="hover:text-brand-700">{{ __('Map') }}</a><a href="{{ route('facilities.index', ['publicMall' => $mall->slug]) }}" class="hover:text-brand-700">{{ __('Facilities') }}</a></div></div>
                <div><h2 class="text-sm font-semibold text-slate-950">{{ __('My account') }}</h2><div class="mt-3 grid gap-2 text-sm text-slate-600"><a href="{{ auth()->check() ? route('account.saved') : route('login') }}" class="hover:text-brand-700">{{ __('Saved') }}</a><a href="{{ auth()->check() ? route('orders.index') : route('login') }}" class="hover:text-brand-700">{{ __('Orders') }}</a><a href="{{ auth()->check() ? route('account.purchases.index') : route('login') }}" class="hover:text-brand-700">{{ __('Purchases & receipts') }}</a><a href="{{ auth()->check() ? route('account.lists.index') : route('login') }}" class="hover:text-brand-700">{{ __('Shopping lists') }}</a></div></div>
                <div><h2 class="text-sm font-semibold text-slate-950">{{ __('For businesses') }}</h2><div class="mt-3 grid gap-2 text-sm text-slate-600"><a href="{{ auth()->check() ? route('shop-applications.create') : route('login') }}" class="hover:text-brand-700">{{ __('Open a shop') }}</a><a href="{{ auth()->check() ? route('account.show') : route('login') }}" class="hover:text-brand-700">{{ __('Shop workspace') }}</a><a href="{{ auth()->check() ? route('account.show') : route('login') }}" class="hover:text-brand-700">{{ __('Mall admin') }}</a></div></div>
            </div>
            <div class="border-t border-slate-100"><div class="mx-auto flex max-w-7xl flex-wrap justify-between gap-3 px-5 py-5 text-xs text-slate-500 sm:px-8"><span>{{ $mall->name }} · {{ __('Powered by Smart Mall') }}</span><span>English · বাংলা</span></div></div>
        </footer>
    @endif
</body>
</html>

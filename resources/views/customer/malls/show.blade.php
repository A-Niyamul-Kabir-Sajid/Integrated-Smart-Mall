<x-layouts.customer :title="__('Home')" :mall="$mall">
    <section class="bg-brand-900 text-white">
        <div class="mx-auto grid max-w-7xl gap-10 px-5 py-12 sm:px-8 lg:grid-cols-[1fr_1.05fr] lg:items-center lg:py-16">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-sm text-white/85"><x-icon name="pin" class="size-4" />{{ $mall->address }}, {{ $mall->city }}</p>
                <h1 class="mt-6 max-w-xl text-4xl font-semibold tracking-tight sm:text-5xl">{{ __('Welcome to :mall', ['mall' => $mall->name]) }}</h1>
                <p class="mt-5 max-w-xl text-base leading-7 text-white/75 sm:text-lg">{{ __('Find shops and products, then get directions inside the mall.') }}</p>
                <form method="GET" action="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="mt-8 max-w-2xl rounded-2xl bg-white p-2 shadow-xl" role="search">
                    <label for="mall-q" class="sr-only">{{ __('Search shops or products') }}</label>
                    <div class="flex items-center gap-2">
                        <div class="hidden shrink-0 rounded-xl bg-slate-100 p-1 sm:flex">
                            <span class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-sm">{{ __('Shops') }}</span>
                            @if (Route::has('products.index'))
                                <a href="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="rounded-lg px-3 py-2 text-sm font-medium text-slate-500 hover:text-slate-900">{{ __('Products') }}</a>
                            @endif
                        </div>
                        <input id="mall-q" name="q" type="search" maxlength="100" placeholder="{{ __('Find a shop, e.g. coffee') }}" class="min-w-0 flex-1 border-0 bg-transparent px-3 py-3 text-base text-slate-950 outline-none placeholder:text-slate-400 focus:ring-0">
                        <button type="submit" class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-brand-600 px-4 py-3 text-sm font-semibold text-white hover:bg-brand-700 sm:px-5">{{ __('Search') }}<x-icon name="arrow-right" class="size-5" /></button>
                    </div>
                </form>
                <div class="mt-5 flex flex-wrap gap-3 text-sm">
                    <a href="{{ route('shops.index', ['publicMall' => $mall->slug, 'open_now' => 1]) }}" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 font-medium hover:bg-white/15"><span class="size-2 rounded-full bg-emerald-300"></span>{{ __(':open of :total shops open now', ['open' => $openShopCount, 'total' => $shopCount]) }}</a>
                    @if (Route::has('assistant.show'))
                        <a href="{{ route('assistant.show', ['publicMall' => $mall->slug]) }}" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 font-medium hover:bg-white/15"><x-icon name="message" class="size-4" />{{ __('Ask the assistant') }}</a>
                    @endif
                </div>
            </div>
            <div class="hidden rounded-3xl border border-white/10 bg-white/10 p-4 lg:block">
                <div class="flex items-center justify-between px-3 pb-3 text-sm text-white/80"><span>{{ __('Ground Floor') }}</span><div class="flex gap-1 rounded-lg bg-black/10 p-1"><span class="rounded-md px-3 py-1 text-white/60">B1</span><span class="rounded-md bg-white px-3 py-1 font-semibold text-brand-900">G</span><span class="rounded-md px-3 py-1 text-white/60">F1</span></div></div>
                <div class="grid grid-cols-4 gap-2 rounded-2xl bg-black/10 p-3">
                    @foreach ($openShops->take(4) as $openShop)
                        <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $openShop->slug]) }}" class="flex min-h-24 flex-col justify-end rounded-xl bg-brand-700 p-3 text-left transition hover:bg-saffron-400 hover:text-slate-950"><span class="text-xs font-semibold">{{ $openShop->name }}</span><small class="mt-1 text-[11px] opacity-70">{{ $openShop->units->first()?->unit_code ?? __('On this floor') }}</small></a>
                    @endforeach
                    @if ($openShops->isEmpty())
                        <div class="col-span-4 rounded-xl bg-brand-700 p-8 text-center text-sm text-white/70">{{ __('Shop locations will appear here.') }}</div>
                    @endif
                </div>
                <div class="mt-3 flex items-center justify-between rounded-2xl bg-brand-700/80 px-4 py-3 text-sm"><span>{{ __('Browse the directory') }}</span><a href="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="rounded-lg bg-white px-3 py-2 font-semibold text-brand-900">{{ __('Explore') }} <span aria-hidden="true">→</span></a></div>
            </div>
        </div>
    </section>

    <div class="relative z-10 mx-auto -mt-7 grid max-w-7xl gap-3 px-5 sm:grid-cols-2 sm:px-8 lg:grid-cols-4">
        @php($quickLinks = [
            ['label' => __('Find a shop'), 'hint' => __(':count shops on :floors floors', ['count' => $shopCount, 'floors' => $floors->count()]), 'icon' => 'shops', 'url' => route('shops.index', ['publicMall' => $mall->slug])],
            ['label' => __('Compare prices'), 'hint' => __('One product, every shop'), 'icon' => 'tag', 'url' => Route::has('products.compare') ? route('products.compare', ['publicMall' => $mall->slug]) : route('products.index', ['publicMall' => $mall->slug])],
            ['label' => __('Map and directions'), 'hint' => __('Scan a checkpoint to start'), 'icon' => 'map', 'url' => route('maps.show', ['publicMall' => $mall->slug])],
            ['label' => __('Facilities'), 'hint' => __('Washrooms, lifts, prayer rooms'), 'icon' => 'facility', 'url' => route('facilities.index', ['publicMall' => $mall->slug])],
        ])
        @foreach ($quickLinks as $link)
            <a href="{{ $link['url'] }}" class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-card transition hover:-translate-y-0.5 hover:border-brand-200">
                <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-icon :name="$link['icon']" class="size-6" /></span>
                <span class="min-w-0"><strong class="block text-sm font-semibold text-slate-950">{{ $link['label'] }}</strong><small class="mt-1 block truncate text-xs text-slate-500">{{ $link['hint'] }}</small></span><span class="ml-auto text-xl text-slate-400 transition group-hover:translate-x-1 group-hover:text-brand-600">→</span>
            </a>
        @endforeach
    </div>

    <div class="mx-auto max-w-7xl space-y-16 px-5 py-14 sm:px-8">
        <section aria-labelledby="categories-heading">
            <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-sm font-semibold uppercase tracking-wider text-brand-600">{{ __('Explore') }}</p><h2 id="categories-heading" class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Browse by category') }}</h2></div><a href="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('All shops') }} <span aria-hidden="true">→</span></a></div>
            <ul class="mt-6 grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-7">
                @php($categoryIcons = ['food-drinks' => 'facility', 'fashion' => 'star', 'electronics' => 'phone', 'groceries' => 'shops', 'health-beauty' => 'heart', 'books-stationery' => 'book', 'services' => 'building'])
                @foreach ($categories as $category)
                    <li><a href="{{ route('shops.index', ['publicMall' => $mall->slug, 'category' => $category->slug]) }}" class="block h-full rounded-2xl border border-slate-200 bg-white p-4 transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-card"><span class="grid size-10 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon :name="$categoryIcons[$category->slug] ?? 'shops'" /></span><strong class="mt-5 block text-sm font-semibold">{{ __($category->name) }}</strong><span class="mt-1 block text-xs text-slate-500">{{ trans_choice(':count shop|:count shops', $category->shops_count, ['count' => $category->shops_count]) }}</span></a></li>
                @endforeach
            </ul>
        </section>

        <section class="grid gap-8 lg:grid-cols-[1fr_280px]" aria-labelledby="open-heading">
            <div><div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-sm font-semibold uppercase tracking-wider text-brand-600">{{ __('Right now') }}</p><h2 id="open-heading" class="mt-1 text-2xl font-semibold tracking-tight">{{ __('Open now') }}</h2></div><a href="{{ route('shops.index', ['publicMall' => $mall->slug, 'open_now' => 1]) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('See all open shops') }} <span aria-hidden="true">→</span></a></div><div class="mt-6 grid gap-3 sm:grid-cols-2">@forelse ($openShops as $openShop)<a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $openShop->slug]) }}" class="group rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-brand-300 hover:shadow-card"><div class="flex items-start justify-between gap-3"><span class="grid size-11 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="shops" /></span><span class="rounded-xl p-2 text-slate-400 group-hover:text-brand-600" aria-label="{{ __('Save :shop', ['shop' => $openShop->name]) }}"><x-icon name="heart" class="size-5" /></span></div><strong class="mt-4 block text-lg">{{ $openShop->name }}</strong><span class="block text-sm text-slate-500">{{ __($openShop->category?->name ?? 'Services') }}</span><p class="mt-4 line-clamp-2 text-sm text-slate-600">{{ $openShop->description ?: __('Find products and services at this shop.') }}</p><div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4 text-xs text-slate-500"><span class="inline-flex items-center gap-1"><x-icon name="pin" class="size-3.5" />{{ $openShop->units->first()?->floor?->name ?? __('Mall') }} · {{ $openShop->units->first()?->unit_code ?? '—' }}</span><x-open-badge :open="true" /></div></a>@empty<p class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-sm text-slate-600 sm:col-span-2">{{ __('No shops are open right now.') }}</p>@endforelse</div></div>
            <aside aria-labelledby="floors-heading"><div class="flex items-end justify-between gap-3"><h2 id="floors-heading" class="text-2xl font-semibold tracking-tight">{{ __('Floors') }}</h2><a href="{{ route('maps.show', ['publicMall' => $mall->slug]) }}" class="text-sm font-semibold text-brand-700">{{ __('Map') }}</a></div><ul class="mt-6 grid gap-3">@foreach ($floors as $floor)<li><a href="{{ route('shops.index', ['publicMall' => $mall->slug, 'floor' => $floor->code]) }}" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-brand-300"><span class="grid size-11 place-items-center rounded-xl bg-brand-900 font-semibold text-white">{{ $floor->code }}</span><span class="min-w-0"><strong class="block text-sm">{{ __($floor->name) }}</strong><small class="mt-1 block text-xs text-slate-500">{{ __('Browse shops on this floor') }}</small></span><span class="ml-auto text-slate-400">→</span></a></li>@endforeach</ul></aside>
        </section>

        @if (Route::has('announcements.index'))
            <x-mall-news :mall="$mall" />
        @endif

        <section class="grid gap-8 rounded-3xl bg-brand-900 p-7 text-white sm:p-10 lg:grid-cols-2 lg:items-center" aria-labelledby="assistant-heading">
            <div><p class="text-sm font-semibold uppercase tracking-wider text-saffron-400">{{ __('Need a hand?') }}</p><h2 id="assistant-heading" class="mt-3 text-2xl font-semibold sm:text-3xl">{{ __('Not sure where to go?') }}</h2><p class="mt-3 max-w-lg leading-7 text-white/75">{{ __('Ask the assistant. It answers from the mall’s own shop, product and facility records.') }}</p>@if (Route::has('assistant.show'))<a href="{{ route('assistant.show', ['publicMall' => $mall->slug]) }}" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 font-semibold text-brand-900 hover:bg-brand-50">{{ __('Ask the assistant') }} <span aria-hidden="true">→</span></a>@endif</div><div class="grid gap-2 text-sm text-white/80"><div class="rounded-xl bg-white/10 px-4 py-3">{{ __('Where can I buy a USB-C charger?') }}</div><div class="rounded-xl bg-white/10 px-4 py-3">{{ __('Which shops are open after 22:00?') }}</div><div class="rounded-xl bg-white/10 px-4 py-3">{{ __('Where is the prayer room?') }}</div></div>
        </section>
    </div>
</x-layouts.customer>

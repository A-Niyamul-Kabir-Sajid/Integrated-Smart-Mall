@php
    $slug = $mall->slug;
    $floorsWithShops = $floors->filter(fn ($floor) => $floor->listed_shops_count > 0)->count();
    $parkingByFloor ??= [];
    $savedShopIds ??= [];
    $hasParking = $parkingByFloor !== [];
    // The preview splits a floor's units into two rows either side of a corridor.
    $previewUnits = $previewFloor?->shopUnits->take(8)->values() ?? collect();
    $topRow = $previewUnits->take((int) ceil($previewUnits->count() / 2))->values();
    $bottomRow = $previewUnits->slice($topRow->count())->values();
    // Highlight an open shop near the middle of the top row, so the drawn route crosses the corridor.
    $middle = ($topRow->count() - 1) * 0.6;
    $featuredUnit = $topRow->filter(fn ($unit) => in_array($unit->shop_id, $openShopIds, true))->sortBy(fn ($unit, $index) => abs($index - $middle))->first()
        ?? $previewUnits->first(fn ($unit) => in_array($unit->shop_id, $openShopIds, true))
        ?? $previewUnits->first();
    $featuredIndex = $featuredUnit ? $topRow->search(fn ($unit) => $unit->is($featuredUnit)) : false;
    $featuredX = $featuredIndex === false ? null : round(($featuredIndex + 0.5) / max(1, $topRow->count()) * 100, 2);
@endphp

<x-layouts.customer :title="__('Home')" :mall="$mall">
    <section class="bg-brand-900 text-white">
        <div class="mx-auto grid max-w-[1280px] items-center gap-12 px-4 pb-24 pt-14 sm:px-10 lg:grid-cols-2">
            <div class="flex flex-col gap-5">
                <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-white/10 px-3 py-1.5 text-[13px] text-brand-100"><x-icon name="pin" class="size-4" />{{ $mall->address }}, {{ $mall->city }}</span>
                <h1 class="text-4xl font-semibold leading-[1.08] tracking-[-0.03em] sm:text-[54px]">{{ __('Welcome to :mall', ['mall' => $mall->name]) }}</h1>
                <p class="max-w-[520px] text-lg leading-7 text-[#cdeae5]">{{ __('Find shops and products, then get directions inside the mall.') }}</p>

                <form method="GET" action="{{ route('shops.index', ['publicMall' => $slug]) }}" role="search" id="home-search"
                    data-shops-action="{{ route('shops.index', ['publicMall' => $slug]) }}"
                    data-products-action="{{ Route::has('products.index') ? route('products.index', ['publicMall' => $slug]) : '' }}"
                    data-shops-placeholder="{{ __('Find a shop, e.g. coffee') }}" data-products-placeholder="{{ __('Find a product, e.g. charger') }}"
                    class="mt-2 flex flex-wrap gap-2 rounded-[18px] bg-white p-2 shadow-[0_16px_40px_-12px_rgb(0_0_0_/_0.35)]">
                    @if (Route::has('products.index'))
                        <fieldset class="inline-flex rounded-xl bg-slate-100 p-[3px]">
                            <legend class="sr-only">{{ __('Search in') }}</legend>
                            <label class="cursor-pointer"><input type="radio" name="search_in" value="shops" class="peer sr-only" checked><span class="block rounded-[9px] px-3.5 py-2 text-sm font-semibold text-slate-600 peer-checked:bg-white peer-checked:text-ink peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ __('Shops') }}</span></label>
                            <label class="cursor-pointer"><input type="radio" name="search_in" value="products" class="peer sr-only"><span class="block rounded-[9px] px-3.5 py-2 text-sm font-semibold text-slate-600 peer-checked:bg-white peer-checked:text-ink peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ __('Products') }}</span></label>
                        </fieldset>
                    @endif
                    <label for="mall-q" class="sr-only">{{ __('Search shops or products') }}</label>
                    <input id="mall-q" name="q" type="search" maxlength="100" placeholder="{{ __('Find a shop, e.g. coffee') }}" class="h-[46px] min-w-0 flex-[1_1_200px] border-0 bg-transparent px-2 text-base text-ink placeholder:text-slate-500 focus:outline-none">
                    <button type="submit" class="inline-flex h-[46px] items-center gap-2 rounded-xl bg-brand-600 px-[22px] text-[15px] font-semibold text-white hover:bg-brand-700"><x-icon name="search" class="size-[18px]" />{{ __('Search') }}</button>
                </form>

                <div class="flex flex-wrap gap-2.5">
                    <a href="{{ route('shops.index', ['publicMall' => $slug, 'open_now' => 1]) }}" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-2 text-sm font-medium hover:bg-white/15"><span class="size-2 rounded-full bg-emerald-400"></span>{{ __(':open of :total shops open now', ['open' => $openShopCount, 'total' => $shopCount]) }}</a>
                    @if (Route::has('assistant.show'))
                        <a href="{{ route('assistant.show', ['publicMall' => $slug]) }}" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-2 text-sm font-medium hover:bg-white/15"><x-icon name="message" class="size-4" />{{ __('Ask the assistant') }}</a>
                    @endif
                </div>
            </div>

            @if ($previewFloor && $featuredUnit)
                <div class="hidden flex-col gap-4 rounded-3xl border border-white/10 bg-brand-800 p-5 lg:flex">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <span class="text-sm font-semibold text-brand-100" data-floor-name>{{ __($previewFloor->name) }}</span>
                        <a href="{{ route('maps.show', ['publicMall' => $slug]) }}" class="inline-flex gap-1 rounded-[10px] bg-black/20 p-[3px]" aria-label="{{ __('Open the mall map') }}">
                            @foreach ($floors->sortBy('sort_order') as $floor)
                                <span @class(['grid h-[30px] w-10 place-items-center rounded-[7px] text-[13px] font-semibold', 'bg-white text-brand-900' => $floor->is($previewFloor), 'text-[#cdeae5]' => ! $floor->is($previewFloor)])>{{ $floor->code }}</span>
                            @endforeach
                        </a>
                    </div>
                    <div class="relative flex h-[280px] flex-col gap-0 rounded-2xl bg-brand-900 p-3" role="img" aria-label="{{ __('Schematic of the :floor with :shop highlighted', ['floor' => __($previewFloor->name), 'shop' => $featuredUnit->shop->name]) }}">
                        <div class="flex flex-1 gap-2">
                            @foreach ($topRow as $unit)
                                <span @class(['flex flex-1 flex-col justify-end rounded-[10px] p-2 text-[11px] leading-tight', 'bg-saffron-400 text-saffron-900' => $unit->is($featuredUnit), 'bg-[#1b5f5a] text-[#cdeae5]' => ! $unit->is($featuredUnit)])><span @class(['font-semibold', 'text-white' => ! $unit->is($featuredUnit)])>{{ $unit->shop->name }}</span>{{ $unit->unit_code }}</span>
                            @endforeach
                        </div>
                        <div class="relative h-12">
                            <span class="absolute left-[5%] top-1/2 size-[18px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-white shadow-[0_0_0_6px_rgb(255_255_255_/_0.25)]"></span>
                            <span class="absolute left-[5%] top-1/2 mt-3 -translate-x-3 whitespace-nowrap rounded-md bg-white px-2 py-0.5 text-[11px] font-bold text-brand-900">{{ __('Checkpoint') }}</span>
                            @if ($featuredX !== null)
                                <span class="absolute top-1/2 h-0 border-t-[3px] border-dotted border-white" style="left: 5%; width: {{ max(0, $featuredX - 5) }}%"></span>
                                <span class="absolute bottom-1/2 h-[calc(50%+4px)] border-l-[3px] border-dotted border-white" style="left: {{ $featuredX }}%"></span>
                            @endif
                        </div>
                        <div class="flex flex-1 gap-2">
                            @foreach ($bottomRow as $unit)
                                <span @class(['flex flex-1 flex-col justify-end rounded-[10px] p-2 text-[11px] leading-tight', 'bg-saffron-400 text-saffron-900' => $unit->is($featuredUnit), 'bg-[#1b5f5a] text-[#cdeae5]' => ! $unit->is($featuredUnit)])><span @class(['font-semibold', 'text-white' => ! $unit->is($featuredUnit)])>{{ $unit->shop->name }}</span>{{ $unit->unit_code }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 rounded-[14px] bg-white/[0.06] px-3.5 py-3">
                        <div class="flex min-w-0 flex-[1_1_180px] flex-col gap-0.5"><span class="text-[15px] font-semibold">{{ $featuredUnit->shop->name }}</span><span class="text-[13px] text-[#cdeae5]">{{ __($previewFloor->name) }} · {{ $featuredUnit->unit_code }} · {{ __('from a checkpoint') }}</span></div>
                        @if (Route::has('maps.show'))
                            <a href="{{ route('maps.show', ['publicMall' => $slug, 'to' => 'unit:'.$featuredUnit->unit_code]) }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-brand-900 hover:bg-brand-50">{{ __('Start directions') }}<x-icon name="arrow-right" class="size-4" /></a>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </section>

    <div class="relative mx-auto -mt-12 max-w-[1280px] px-4 sm:px-10">
        @php($quickLinks = array_values(array_filter([
            ['label' => __('Find a shop'), 'hint' => trans_choice(':count shop on :floors floors|:count shops on :floors floors', $shopCount, ['count' => $shopCount, 'floors' => $floorsWithShops]), 'icon' => 'shops', 'url' => route('shops.index', ['publicMall' => $slug])],
            Route::has('products.index') ? ['label' => __('Compare prices'), 'hint' => __('One product, every shop'), 'icon' => 'tag', 'url' => route('products.index', ['publicMall' => $slug])] : null,
            Route::has('maps.show') ? ['label' => __('Map and directions'), 'hint' => __('Scan a checkpoint to start'), 'icon' => 'map', 'url' => route('maps.show', ['publicMall' => $slug])] : null,
            Route::has('facilities.index') ? ['label' => __('Facilities'), 'hint' => __('Washrooms, lifts, prayer rooms'), 'icon' => 'facility', 'url' => route('facilities.index', ['publicMall' => $slug])] : null,
        ])))
        <ul class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($quickLinks as $link)
                <li>
                    <a href="{{ $link['url'] }}" class="group flex h-full flex-col gap-2.5 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-lift transition hover:border-brand-200 sm:flex-row sm:items-center sm:gap-3.5 sm:rounded-[18px] sm:p-[18px]">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 sm:size-12 sm:rounded-[14px]"><x-icon :name="$link['icon']" class="size-5 sm:size-6" /></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5"><span class="text-[15px] font-semibold sm:text-base">{{ $link['label'] }}</span><span class="hidden text-[13px] text-muted sm:block">{{ $link['hint'] }}</span></span>
                        <x-icon name="chevron-right" class="hidden size-[18px] text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-brand-600 sm:block" />
                    </a>
                </li>
            @endforeach
        </ul>
        @if (Route::has('maps.location.store'))
            <x-my-location :mall="$mall" class="mt-4" />
        @endif
    </div>

    <div class="mx-auto flex max-w-[1280px] flex-col gap-14 px-4 pb-4 pt-14 sm:px-10">
        <section class="flex flex-col gap-5" aria-labelledby="categories-heading">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 id="categories-heading" class="text-2xl font-semibold leading-8 tracking-[-0.015em]">{{ __('Browse by category') }}</h2>
                <a href="{{ route('shops.index', ['publicMall' => $slug]) }}" class="text-[15px] font-semibold text-brand-600 hover:text-brand-700">{{ __('All shops') }}</a>
            </div>
            <ul class="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(min(100%,160px),1fr))]">
                @foreach ($categories as $category)
                    <li>
                        <a href="{{ route('shops.index', ['publicMall' => $slug, 'category' => $category->slug]) }}" class="flex h-full flex-col gap-3.5 rounded-[18px] border border-slate-200 bg-white p-[18px] transition hover:border-brand-500">
                            <span class="grid size-11 place-items-center rounded-full bg-brand-50 text-brand-600"><x-category-icon :slug="$category->slug" class="size-[22px]" /></span>
                            <span class="flex flex-col gap-0.5"><span class="text-[15px] font-semibold">{{ __($category->name) }}</span><span class="text-[13px] text-muted">{{ trans_choice(':count shop|:count shops', $category->shops_count, ['count' => $category->shops_count]) }}</span></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="flex flex-wrap items-start gap-8 border-t border-slate-200/90 pt-10">
            <section class="flex min-w-0 flex-[999_1_560px] flex-col gap-5" aria-labelledby="open-heading">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 id="open-heading" class="text-2xl font-semibold leading-8 tracking-[-0.015em]">{{ __('Open now') }}</h2>
                    <a href="{{ route('shops.index', ['publicMall' => $slug, 'open_now' => 1]) }}" class="text-[15px] font-semibold text-brand-600 hover:text-brand-700">{{ __('See all open shops') }}</a>
                </div>
                @if ($openShops->isEmpty())
                    <p class="rounded-[18px] border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">{{ __('No shops are open right now.') }}</p>
                @else
                    {{-- A row to swipe on phones, a grid from sm. --}}
                    <ul class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:gap-4 sm:overflow-visible sm:px-0 sm:pb-0 sm:[grid-template-columns:repeat(auto-fill,minmax(min(100%,300px),1fr))]">
                        @foreach ($openShops as $openShop)
                            @php($unit = $openShop->units->where('status', '!=', 'archived')->sortBy('unit_code')->first())
                            @php($saved = in_array($openShop->getKey(), $savedShopIds, true))
                            <li class="flex w-[260px] shrink-0 snap-start flex-col gap-3 rounded-[18px] border border-slate-200 bg-white p-4 shadow-card sm:w-auto sm:p-[18px]">
                                <div class="flex items-start gap-3">
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-category-icon :slug="$openShop->category?->slug" class="size-[22px]" /></span>
                                    <span class="flex min-w-0 flex-1 flex-col gap-0.5"><a href="{{ route('shops.show', ['publicMall' => $slug, 'publicShop' => $openShop->slug]) }}" class="text-base font-semibold hover:text-brand-700">{{ $openShop->name }}</a><span class="text-[13px] text-muted">{{ __($openShop->category?->name ?? '') }}</span></span>
                                    @auth
                                        <form method="POST" action="{{ route($saved ? 'favourites.shops.destroy' : 'favourites.shops.store', $openShop->getKey()) }}" data-integration="favourites">
                                            @csrf
                                            @if ($saved) @method('DELETE') @endif
                                            <button type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? __('Remove :shop from saved', ['shop' => $openShop->name]) : __('Save :shop', ['shop' => $openShop->name]) }}" @class(['grid size-10 place-items-center rounded-xl border', 'border-brand-200 bg-brand-50 text-brand-600' => $saved, 'border-slate-200 text-slate-600 hover:text-brand-600' => ! $saved])><x-icon name="heart" :class="'size-[18px]'.($saved ? ' fill-current' : '')" /></button>
                                        </form>
                                    @else
                                        <a href="{{ route('login') }}" class="grid size-10 place-items-center rounded-xl border border-slate-200 text-slate-600 hover:text-brand-600" aria-label="{{ __('Sign in to save :shop', ['shop' => $openShop->name]) }}"><x-icon name="heart" class="size-[18px]" /></a>
                                    @endauth
                                </div>
                                @if ($openShop->description)<p class="hidden text-sm leading-5 text-slate-600 sm:line-clamp-2">{{ $openShop->description }}</p>@endif
                                <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                    <span class="inline-flex items-center gap-1.5 text-[13px] text-slate-600"><x-icon name="pin" class="size-4" />{{ $unit ? __($unit->floor->name).' · '.$unit->unit_code : __('In the mall') }}</span>
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"><span class="size-1.5 rounded-full bg-emerald-600"></span>{{ match (true) { $openShop->closes_at === '24h' => __('Open 24 hours'), $openShop->closes_at !== null => __('Open until :time', ['time' => $openShop->closes_at]), default => __('Open now') } }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="flex min-w-0 flex-[1_1_300px] flex-col gap-5" aria-labelledby="floors-heading">
                <h2 id="floors-heading" class="text-2xl font-semibold leading-8 tracking-[-0.015em]">{{ __('Floors') }}</h2>
                <ul class="flex flex-col gap-3">
                    @foreach ($floors->sortByDesc('sort_order') as $floor)
                        @php($parking = $parkingByFloor[$floor->getKey()] ?? null)
                        <li>
                            <a href="{{ $floor->listed_shops_count > 0 || ! $parking ? route('shops.index', ['publicMall' => $slug, 'floor' => $floor->code]) : route('facilities.index', ['publicMall' => $slug]).'#parking' }}" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white px-4 py-3.5 hover:border-brand-500">
                                <span class="grid size-12 shrink-0 place-items-center rounded-[14px] bg-brand-900 text-base font-bold text-white">{{ $floor->code }}</span>
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="text-[15px] font-semibold">{{ __($floor->name) }}</span>
                                    <span class="text-[13px] text-muted">
                                        @if ($floor->listed_shops_count > 0)
                                            {{ trans_choice(':count shop|:count shops', $floor->listed_shops_count, ['count' => $floor->listed_shops_count]) }}
                                        @elseif ($parking)
                                            {{ trans_choice(':count zone|:count zones', $parking['zones'], ['count' => $parking['zones']]) }} · {{ trans_choice(':count space|:count spaces', $parking['spaces'], ['count' => $parking['spaces']]) }}
                                        @else
                                            {{ __('No shops on this floor yet') }}
                                        @endif
                                    </span>
                                </span>
                                <x-icon name="chevron-right" class="size-[18px] text-slate-400" />
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($hasParking && Route::has('facilities.index'))
                    <a href="{{ route('facilities.index', ['publicMall' => $slug]) }}#parking" class="flex items-center gap-3.5 rounded-2xl bg-saffron-100 p-4 hover:bg-saffron-200">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-saffron-400 text-saffron-900"><x-icon name="parking" class="size-[22px]" /></span>
                        <span class="flex flex-1 flex-col gap-0.5"><span class="text-[15px] font-semibold">{{ __('Save my parking spot') }}</span><span class="text-[13px] text-saffron-800">{{ __('Find your car again on the way out') }}</span></span>
                    </a>
                @endif
            </section>
        </div>

        @if (Route::has('announcements.index'))
            <div class="border-t border-slate-200/90 pt-10 empty:hidden">
                <x-mall-news :mall="$mall" />
            </div>
        @endif

        @if (Route::has('assistant.show'))
            <section class="mt-2 flex flex-wrap items-center gap-x-10 gap-y-6 rounded-3xl bg-brand-900 p-6 text-white sm:p-10" aria-labelledby="assistant-heading">
                <div class="flex flex-[1_1_320px] flex-col gap-2.5">
                    <h2 id="assistant-heading" class="text-[26px] font-semibold leading-[34px] tracking-[-0.015em]">{{ __('Not sure where to go?') }}</h2>
                    <p class="text-base leading-6 text-[#cdeae5]">{{ __('Ask the assistant. It answers from the mall’s own shop, product and facility records.') }}</p>
                    <a href="{{ route('assistant.show', ['publicMall' => $slug]) }}" class="mt-1.5 inline-flex items-center gap-2 self-start rounded-xl bg-white px-[18px] py-3 text-[15px] font-semibold text-brand-900 hover:bg-brand-50">{{ __('Ask the assistant') }}<x-icon name="arrow-right" class="size-4" /></a>
                </div>
                <ul class="flex flex-[1_1_360px] flex-col gap-2.5">
                    @foreach ([__('Where can I buy a USB-C charger?'), __('Which shops are open after 22:00?'), __('Where is the prayer room?')] as $question)
                        <li>
                            @if (Route::has('assistant.messages.store'))
                                <form method="POST" action="{{ route('assistant.messages.store', ['publicMall' => $slug]) }}">
                                    @csrf
                                    <input type="hidden" name="message" value="{{ $question }}">
                                    <button type="submit" class="block w-full rounded-[14px] bg-white/[0.08] px-4 py-3 text-left text-[15px] hover:bg-white/[0.14]">{{ $question }}</button>
                                </form>
                            @else
                                <a href="{{ route('assistant.show', ['publicMall' => $slug]) }}" class="block rounded-[14px] bg-white/[0.08] px-4 py-3 text-[15px] hover:bg-white/[0.14]">{{ $question }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <script>
        (() => {
            const form = document.getElementById('home-search');
            if (!form) return;
            const input = form.querySelector('input[name=q]');
            form.addEventListener('change', (event) => {
                if (event.target.name !== 'search_in') return;
                const products = event.target.value === 'products' && form.dataset.productsAction;
                form.action = products ? form.dataset.productsAction : form.dataset.shopsAction;
                input.placeholder = products ? form.dataset.productsPlaceholder : form.dataset.shopsPlaceholder;
            });
            form.addEventListener('submit', () => form.querySelectorAll('input[name=search_in]').forEach((radio) => radio.disabled = true));
        })();
    </script>
</x-layouts.customer>

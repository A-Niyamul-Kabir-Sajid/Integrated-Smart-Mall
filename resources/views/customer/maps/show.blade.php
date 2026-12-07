@php
    $slug = $mall->slug;
    $mapShops ??= collect();
    $mapCategories ??= collect();
    $mapFloors ??= collect();
    $mapFacilities ??= collect();
    $parkingByFloor ??= [];
    $selectedShop ??= null;
    $selectedUnit ??= null;
    $hiddenFloors ??= [];
    $publishedMaps ??= [];
    $activeMapId ??= null;
    $hiddenFloorSet = array_flip(array_map(fn ($code): string => strtolower((string) $code), $hiddenFloors));
    $isFloorHidden = fn (string $code): bool => isset($hiddenFloorSet[strtolower($code)]);
    $selectedUnitHidden = $selectedUnit?->floor !== null && $isFloorHidden($selectedUnit->floor->code);
    $search = trim((string) request()->query('q', ''));
    $category = request()->query('category');
    $category = is_string($category) ? $category : null;
    // Links keep the visitor's starting point (a scanned checkpoint) while they choose where to go.
    $mapUrl = fn (array $query = []): string => route('maps.show', array_filter(['publicMall' => $slug, 'from' => $from ?? null, ...$query], fn ($value) => $value !== null && $value !== ''));
    $facilityTypes = [
        'lift' => ['label' => __('Lifts'), 'icon' => 'lift'],
        'toilet' => ['label' => __('Washrooms'), 'icon' => 'person'],
        'prayer_room' => ['label' => __('Prayer room'), 'icon' => 'moon'],
        'atm' => ['label' => __('ATM'), 'icon' => 'receipt'],
        'information' => ['label' => __('Information desk'), 'icon' => 'facility'],
        'exit' => ['label' => __('Exits'), 'icon' => 'arrow-right'],
        'other' => ['label' => __('Other facilities'), 'icon' => 'facility'],
    ];
    $needle = mb_strtolower($search);
    $results = $search === '' && $category === null ? collect() : $mapShops
        ->filter(fn ($shop) => $category === null || $shop->category?->slug === $category)
        ->filter(fn ($shop) => $needle === '' || str_contains(mb_strtolower($shop->name.' '.$shop->description.' '.($shop->category?->name ?? '')), $needle))
        ->filter(fn ($shop) => $shop->units->isNotEmpty())
        ->take(8);
    $facilityResults = $needle === '' ? collect() : $mapFacilities->filter(fn ($facility) => str_contains(mb_strtolower(($facilityTypes[$facility['type']]['label'] ?? $facility['type']).' '.str_replace('_', ' ', $facility['type'])), $needle));
    $openUntil = fn ($shop): string => match (true) { ! $shop->is_open_now => __('Closed now'), $shop->closes_at === '24h' => __('Open 24 hours'), $shop->closes_at !== null => __('Open until :time', ['time' => $shop->closes_at]), default => __('Open now') };
    $floorCodes = $mapFloors->sortBy('sort_order')->pluck('code');
    $currentFloor = $selectedUnit?->floor?->code;
    // With the map a floor row switches its floor; without it the row opens that floor's shops, or the parking page for a parking floor.
    $floorLink = fn ($floor): ?string => match (true) {
        (bool) $embedUrl => null,
        $floor->listed_shops_count > 0 => route('shops.index', ['publicMall' => $slug, 'floor' => $floor->code]),
        isset($parkingByFloor[$floor->getKey()]) => route('facilities.index', ['publicMall' => $slug]).'#parking',
        default => null,
    };
@endphp

<x-layouts.customer :title="__('Map')" :mall="$mall">
    <div class="mx-auto flex max-w-[1280px] flex-col gap-4 px-3 py-4 sm:gap-6 sm:px-10 sm:py-9">
        <div class="flex flex-wrap items-end justify-between gap-3 sm:gap-5">
            <div>
                <nav aria-label="{{ __('Breadcrumb') }}" class="flex items-center gap-1.5 text-xs text-muted sm:text-sm"><a href="{{ route('malls.show', ['publicMall' => $slug]) }}" class="hover:text-brand-700">{{ __('Home') }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ __('Map') }}</span></nav>
                <h1 class="mt-1.5 text-2xl font-semibold leading-8 tracking-tight sm:mt-2 sm:text-[40px] sm:leading-[48px]">{{ __('Mall map') }}</h1>
                <div class="mt-2 flex flex-wrap gap-1.5 sm:mt-3 sm:gap-2">
                    @isset($openShopCount)
                        <a href="{{ route('shops.index', ['publicMall' => $slug, 'open_now' => 1]) }}" class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 sm:gap-2 sm:px-3 sm:py-1.5 sm:text-[13px]"><span class="size-2 rounded-full bg-emerald-600"></span>{{ __(':open of :total shops open now', ['open' => $openShopCount, 'total' => $shopCount]) }}</a>
                    @endisset
                    @if ($floorCodes->isNotEmpty())
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 sm:px-3 sm:py-1.5 sm:text-[13px]">{{ trans_choice(':count floor|:count floors', $floorCodes->count(), ['count' => $floorCodes->count()]) }} · {{ $floorCodes->implode(', ') }}</span>
                    @endif
                </div>
            </div>
            @if (Route::has('assistant.show'))
                <a href="{{ route('assistant.show', ['publicMall' => $slug]) }}" class="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-sm font-semibold text-brand-700 hover:border-brand-500 sm:h-12 sm:px-4 sm:text-[15px]"><x-icon name="message" class="size-4 sm:size-5" />{{ __('Ask the assistant') }}</a>
            @endif
        </div>

        @if ($notice)
            <p class="flex items-start gap-2.5 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-950" role="status"><x-icon name="warning" class="mt-px size-[18px] shrink-0" />{{ $notice }}</p>
        @endif
        <p id="map-live-notice" hidden class="flex items-start gap-2.5 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-950" role="alert"><x-icon name="warning" class="mt-px size-[18px] shrink-0" /><span id="map-live-notice-text"></span></p>

        {{-- Two columns from lg; on phones the columns dissolve (display: contents) and order-* stacks the map right under the search. --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:gap-6">
            <div class="contents lg:flex lg:w-[340px] lg:shrink-0 lg:flex-col lg:gap-6 xl:w-[400px]">
            {{-- Find on the map --}}
            <section class="order-3 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 sm:gap-4 sm:rounded-[22px] sm:p-5 lg:order-none" aria-labelledby="find-map-heading">
                <h2 id="find-map-heading" class="text-lg font-semibold sm:text-xl">{{ __('Find on the map') }}</h2>
                <form method="GET" action="{{ route('maps.show', ['publicMall' => $slug]) }}" role="search" class="flex gap-2">
                    @if ($from ?? null)<input type="hidden" name="from" value="{{ $from }}">@endif
                    <label for="map-q" class="sr-only">{{ __('Shop or facility') }}</label>
                    <input id="map-q" name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="{{ __('Shop or facility, e.g. prayer room') }}" class="h-11 min-w-0 flex-1 rounded-xl border border-slate-200 px-3.5 text-[15px] placeholder:text-slate-500 focus:border-brand-600 focus:outline-none focus:ring-4 focus:ring-brand-600/15 sm:h-12">
                    <button type="submit" class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-600 text-white hover:bg-brand-700 sm:size-12" aria-label="{{ __('Search') }}"><x-icon name="search" class="size-5" /></button>
                </form>
                @if ($mapCategories->isNotEmpty())
                    <ul class="flex flex-nowrap gap-2 overflow-x-auto pb-1 sm:flex-wrap sm:overflow-visible sm:pb-0" aria-label="{{ __('Categories') }}">
                        <li class="shrink-0"><a href="{{ $mapUrl(['q' => $search]) }}" @if ($category === null) aria-current="true" @endif @class(['inline-block rounded-full border px-3 py-1.5 text-sm font-medium whitespace-nowrap', 'border-brand-600 bg-brand-600 text-white' => $category === null, 'border-slate-200 text-slate-700 hover:border-brand-500' => $category !== null])>{{ __('All shops') }}</a></li>
                        @foreach ($mapCategories as $option)
                            <li class="shrink-0"><a href="{{ $mapUrl(['q' => $search, 'category' => $option->slug]) }}" @if ($category === $option->slug) aria-current="true" @endif @class(['inline-block rounded-full border px-3 py-1.5 text-sm font-medium whitespace-nowrap', 'border-brand-600 bg-brand-600 text-white' => $category === $option->slug, 'border-slate-200 text-slate-700 hover:border-brand-500' => $category !== $option->slug])>{{ __($option->name) }}</a></li>
                        @endforeach
                    </ul>
                @endif
                @if ($search !== '' || $category !== null)
                    <ul class="flex flex-col divide-y divide-slate-100 border-t border-slate-100" aria-label="{{ __('Places found') }}">
                        @foreach ($facilityResults as $facility)
                            <li><a href="{{ $mapUrl(['to' => 'facility-type:'.$facility['type']]) }}" class="flex items-center gap-3 py-2.5 hover:text-brand-700"><span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-brand-50 text-brand-600"><x-icon :name="$facilityTypes[$facility['type']]['icon'] ?? 'facility'" class="size-[18px]" /></span><span class="flex-1 text-sm font-medium">{{ __('Nearest: :place', ['place' => $facilityTypes[$facility['type']]['label'] ?? $facility['type']]) }}</span><x-icon name="chevron-right" class="size-4 text-slate-400" /></a></li>
                        @endforeach
                        @foreach ($results as $shop)
                            @php($unit = $shop->units->first())
                            <li><a href="{{ $mapUrl(['to' => 'unit:'.$unit->unit_code]) }}" class="flex items-center gap-3 py-2.5 hover:text-brand-700"><span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-brand-50 text-brand-600"><x-category-icon :slug="$shop->category?->slug" class="size-[18px]" /></span><span class="flex min-w-0 flex-1 flex-col"><span class="truncate text-sm font-medium">{{ $shop->name }}</span><span class="text-xs text-muted">{{ __($unit->floor->name) }} · {{ $unit->unit_code }}</span></span><x-icon name="chevron-right" class="size-4 text-slate-400" /></a></li>
                        @endforeach
                        @if ($results->isEmpty() && $facilityResults->isEmpty())
                            <li class="py-3 text-sm text-slate-600">{{ $search !== '' ? __('Nothing on the map matches “:search”.', ['search' => $search]) : __('No shops in this category yet.') }}</li>
                        @endif
                    </ul>
                @endif
            </section>

            {{-- The chosen shop --}}
            @if ($selectedShop)
                <section class="order-2 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5 lg:order-none" aria-labelledby="chosen-shop-heading">
                    <div class="flex items-start gap-3.5">
                        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-saffron-100 text-saffron-800"><x-category-icon :slug="$selectedShop->category?->slug" class="size-7" /></span>
                        <div class="min-w-0 flex-1">
                            <h2 id="chosen-shop-heading" class="text-[22px] font-semibold leading-7">{{ $selectedShop->name }}</h2>
                            @if ($selectedShop->category)<span class="mt-1 inline-block rounded-full bg-slate-100 px-2.5 py-0.5 text-[13px] font-medium text-slate-600">{{ __($selectedShop->category->name) }}</span>@endif
                        </div>
                    </div>
                    @if ($selectedShop->description)<p class="text-[15px] leading-6 text-slate-600">{{ $selectedShop->description }}</p>@endif
                    <ul class="flex flex-col gap-1.5 text-[15px] text-slate-700">
                        <li class="flex items-center gap-2.5"><x-icon name="pin" class="size-5 text-brand-600" />{{ __($selectedUnit->floor->name) }} · {{ $selectedUnit->unit_code }}</li>
                        <li class="flex items-center gap-2.5"><x-icon name="clock" class="size-5 text-brand-600" />{{ $openUntil($selectedShop) }}</li>
                    </ul>
                    <div class="flex flex-wrap gap-2.5">
                        @if ($selectedUnitHidden)
                            <span class="inline-flex h-12 flex-[1_1_150px] items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 text-center text-sm font-medium text-amber-900">{{ __('Floor unavailable (3D & AR off)') }}</span>
                        @else
                            <a href="#map-area" data-navigate="unit:{{ $selectedUnit->unit_code }}" class="inline-flex h-12 flex-[1_1_150px] items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-[15px] font-semibold text-white hover:bg-brand-700">{{ __('Start directions') }}<x-icon name="arrow-right" class="size-4" /></a>
                            @if ($embedUrl)
                                <button type="button" data-open-ar="unit:{{ $selectedUnit->unit_code }}" class="inline-flex h-12 flex-[1_1_140px] items-center justify-center gap-2 rounded-xl border border-brand-600 bg-brand-50 px-4 text-[15px] font-semibold text-brand-700 hover:bg-brand-100"><x-icon name="scan" class="size-4" />{{ __('AR navigation') }}</button>
                            @endif
                        @endif
                        <a href="{{ route('shops.show', ['publicMall' => $slug, 'publicShop' => $selectedShop->slug]) }}" class="inline-flex h-12 flex-[1_1_110px] items-center justify-center rounded-xl border border-slate-300 px-4 text-[15px] font-semibold text-brand-700 hover:border-brand-500">{{ __('View shop') }}</a>
                    </div>
                </section>
            @endif

            {{-- Directions --}}
            <section class="order-4 flex flex-col gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 sm:gap-4 sm:rounded-[22px] sm:p-5" aria-labelledby="directions-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="directions-heading" class="text-xl font-semibold">{{ __('Directions') }}</h2>
                    <span id="map-route-summary" class="text-sm text-muted" aria-live="polite"></span>
                </div>
                <ol id="map-route-steps" class="flex flex-col gap-3.5 text-[15px] leading-6 text-slate-700">
                    <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-semibold text-brand-700">1</span><span>{{ $startLabel ? __('Start at :place.', ['place' => $startLabel]) : __('Start at your nearest checkpoint.') }}</span></li>
                    <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-semibold text-brand-700">2</span><span>{{ $selectedShop ? __('The route to :place is drawn on the map.', ['place' => $selectedShop->name]) : __('Choose a destination in the map.') }}</span></li>
                    <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-semibold text-brand-700">3</span><span>{{ __('Follow the route on the 2D plan or open AR on a supported Android phone.') }}</span></li>
                </ol>
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-surface p-3.5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[10px] bg-saffron-100 text-saffron-800"><x-icon name="scan" class="size-5" /></span>
                    <span class="flex flex-col"><span class="text-[15px] font-semibold">{{ $startLabel ? __('You are at: :place', ['place' => $startLabel]) : __('Scan a checkpoint') }}</span><span class="text-sm text-muted">{{ __('Point your phone camera at a QR sign to update where you are.') }}</span></span>
                </div>
                <p class="text-xs leading-5 text-muted">{{ __('Step-free routes use lifts and ramps only. Routes change at once when a walkway or lift is closed.') }}</p>
            </section>

            {{-- Floors --}}
            @if ($mapFloors->isNotEmpty())
                <section class="order-5 flex flex-col gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 sm:gap-4 sm:rounded-[22px] sm:p-5" aria-labelledby="map-floors-heading">
                    <h2 id="map-floors-heading" class="text-xl font-semibold">{{ __('Floors') }}</h2>
                    <ul class="flex flex-col gap-2.5">
                        @foreach ($mapFloors as $floor)
                            @php($parking = $parkingByFloor[$floor->getKey()] ?? null)
                            @php($floorHidden = $isFloorHidden($floor->code))
                            @php($floorHref = $floorHidden ? null : $floorLink($floor))
                            @php($floorTag = $embedUrl ? 'button' : ($floorHref ? 'a' : 'div'))
                            <li>
                                <{{ $floorTag }} @if ($embedUrl) type="button" data-floor="{{ $floor->code }}" aria-pressed="{{ ! $floorHidden && $floor->code === $currentFloor ? 'true' : 'false' }}"@if ($floorHidden) disabled data-floor-hidden="1" title="{{ __('Unavailable (3D & AR off)') }}"@endif @elseif ($floorHref) href="{{ $floorHref }}" @endif @class([
                                    'flex w-full items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-3 text-left',
                                    'hover:border-brand-500' => $floorTag !== 'div' && ! $floorHidden,
                                    'disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:border-slate-200 aria-pressed:border-brand-500 aria-pressed:bg-brand-50' => $floorTag === 'button',
                                    'opacity-60' => $floorHidden && $floorTag !== 'button',
                                ])>
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-900 text-[15px] font-bold text-white">{{ $floor->code }}</span>
                                    <span class="flex min-w-0 flex-1 flex-col"><span class="text-base font-semibold">{{ __($floor->name) }}</span><span class="text-sm text-muted">
                                        @if ($floor->listed_shops_count > 0)
                                            {{ trans_choice(':count shop|:count shops', $floor->listed_shops_count, ['count' => $floor->listed_shops_count]) }}
                                        @elseif ($parking)
                                            {{ trans_choice(':count zone|:count zones', $parking['zones'], ['count' => $parking['zones']]) }} · {{ trans_choice(':count space|:count spaces', $parking['spaces'], ['count' => $parking['spaces']]) }}
                                        @else
                                            {{ __('No shops on this floor yet') }}
                                        @endif
                                        @if ($floorHidden)
                                            <span class="text-amber-700">· {{ __('Unavailable (3D & AR off)') }}</span>
                                        @elseif ($embedUrl)
                                            <span data-floor-missing hidden class="text-amber-700">· {{ __('Not on the map yet') }}</span>
                                        @endif
                                    </span></span>
                                    @if ($floorTag === 'a')
                                        <x-icon name="chevron-right" class="size-4 shrink-0 text-slate-400" />
                                    @endif
                                </{{ $floorTag }}>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            </div>

            <div class="contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-6">
            {{-- The map --}}
            <section id="map-area" class="order-1 flex scroll-mt-20 flex-col gap-2.5 rounded-2xl bg-brand-900 p-2.5 text-white sm:scroll-mt-24 sm:gap-3 sm:rounded-[28px] sm:p-4 lg:order-none" aria-label="{{ __('Indoor map') }}">
                @if (count($publishedMaps) > 1)
                    <div class="flex flex-wrap items-center gap-2 px-1" role="navigation" aria-label="{{ __('Maps') }}">
                        <span class="text-xs font-semibold uppercase tracking-wide text-[#a7d8d1]">{{ __('Map') }}:</span>
                        <div class="inline-flex flex-wrap gap-1 rounded-[14px] bg-white/[0.08] p-1">
                            @foreach ($publishedMaps as $publishedMap)
                                @php($isCurrentMap = $publishedMap['id'] === $activeMapId)
                                <a
                                    href="{{ $mapUrl(['map' => $publishedMap['id'], 'from_map' => $from ? $activeMapId : null]) }}"
                                    @if ($isCurrentMap) aria-current="page" @endif
                                    @class([
                                        'inline-flex h-9 items-center rounded-[10px] px-3 text-sm font-semibold',
                                        'bg-white text-brand-900' => $isCurrentMap,
                                        'text-[#cdeae5] hover:bg-white/10' => ! $isCurrentMap,
                                    ])
                                >{{ $publishedMap['name'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if ($embedUrl)
                    <div class="flex flex-wrap items-center gap-2 px-0.5 sm:px-1">
                        @if ($floorCodes->isNotEmpty())
                            <div class="inline-flex max-w-full gap-1 overflow-x-auto rounded-[12px] bg-white/[0.08] p-1 sm:rounded-[14px]" role="group" aria-label="{{ __('Floor') }}">
                                @foreach ($floorCodes as $code)
                                    @php($pillHidden = $isFloorHidden($code))
                                    <button type="button" data-floor="{{ $code }}" aria-pressed="{{ ! $pillHidden && $code === $currentFloor ? 'true' : 'false' }}"@if ($pillHidden) disabled data-floor-hidden="1" title="{{ __('Unavailable (3D & AR off)') }}"@endif class="h-9 min-w-10 shrink-0 rounded-[9px] px-2.5 text-sm font-semibold text-[#cdeae5] hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent aria-pressed:bg-white aria-pressed:text-brand-900 sm:h-10 sm:min-w-12 sm:rounded-[10px] sm:px-3 sm:text-[15px]">{{ $code }}</button>
                                @endforeach
                            </div>
                        @endif
                        <div class="ml-auto flex shrink-0 items-center gap-2.5">
                            <span class="hidden text-[13px] text-[#a7d8d1] xl:block">{{ __('Choose where you are and where to go in the map.') }}</span>
                            <button
                                type="button"
                                id="map-ar-btn"
                                data-open-ar=""
                                class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-[11px] bg-saffron-400 px-3 text-sm font-semibold text-saffron-900 shadow-sm hover:bg-saffron-200 sm:h-10 sm:gap-2 sm:rounded-[12px] sm:px-3.5"
                            >
                                <x-icon name="scan" class="size-4" />
                                {{ __('AR navigation') }}
                            </button>
                        </div>
                    </div>
                @endif
                @if ($embedUrl)
                    <iframe id="mall-map" src="{{ $embedUrl }}" title="{{ __('Indoor map of :mall', ['mall' => $mall->name]) }}" height="640" class="block h-[76svh] min-h-[560px] max-h-[760px] w-full rounded-[14px] border-0 bg-white sm:h-[calc(100svh_-_7rem)] sm:min-h-[640px] sm:max-h-[1100px] sm:rounded-[18px]" allow="fullscreen; xr-spatial-tracking" referrerpolicy="no-referrer"></iframe>
                @else
                    <div class="grid min-h-[360px] place-items-center rounded-[18px] bg-black/15 p-8 text-center lg:min-h-[560px]">
                        <div class="max-w-sm"><x-icon name="map" class="mx-auto size-10 text-[#a7d8d1]" /><h2 class="mt-4 text-xl font-semibold">{{ __('The map is unavailable') }}</h2><p class="mt-2 text-sm text-[#cdeae5]">{{ __('Start the map service to view indoor directions for this mall.') }}</p></div>
                    </div>
                @endif
            </section>

            {{-- Facilities --}}
            @if ($mapFacilities->isNotEmpty() || $parkingByFloor !== [])
                <section class="order-6 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5" aria-labelledby="map-facilities-heading">
                    <h2 id="map-facilities-heading" class="text-xl font-semibold">{{ __('Facilities') }}</h2>
                    <ul class="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(min(100%,200px),1fr))]">
                        @foreach ($mapFacilities as $facility)
                            @php($type = $facilityTypes[$facility['type']] ?? ['label' => str_replace('_', ' ', $facility['type']), 'icon' => 'facility'])
                            <li><a href="{{ $mapUrl(['to' => 'facility-type:'.$facility['type']]) }}" class="flex h-full items-center gap-3 rounded-[14px] border border-slate-200 bg-surface p-3.5 hover:border-brand-500"><span class="grid size-10 shrink-0 place-items-center rounded-[10px] bg-white text-brand-600"><x-icon :name="$type['icon']" class="size-5" /></span><span class="flex min-w-0 flex-col"><span class="text-[15px] font-semibold">{{ $type['label'] }}</span><span class="text-[13px] text-muted">{{ count($facility['floors']) === 1 ? __($facility['floors'][0]) : trans_choice(':count on :floors floors|:count on :floors floors', $facility['count'], ['count' => $facility['count'], 'floors' => count($facility['floors'])]) }}</span></span></a></li>
                        @endforeach
                        @foreach ($mapFloors->filter(fn ($floor) => isset($parkingByFloor[$floor->getKey()])) as $floor)
                            @php($parking = $parkingByFloor[$floor->getKey()])
                            <li><a href="{{ route('facilities.index', ['publicMall' => $slug]) }}#parking" class="flex h-full items-center gap-3 rounded-[14px] border border-slate-200 bg-surface p-3.5 hover:border-brand-500"><span class="grid size-10 shrink-0 place-items-center rounded-[10px] bg-white text-brand-600"><x-icon name="parking" class="size-5" /></span><span class="flex min-w-0 flex-col"><span class="text-[15px] font-semibold">{{ __('Parking') }}</span><span class="text-[13px] text-muted">{{ __($floor->name) }} · {{ trans_choice(':count zone|:count zones', $parking['zones'], ['count' => $parking['zones']]) }} · {{ trans_choice(':count space|:count spaces', $parking['spaces'], ['count' => $parking['spaces']]) }}</span></span></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            </div>
        </div>
    </div>

    @if ($embedUrl)
        <script>
            (() => {
                const origin = @json($mapOrigin);
                const frame = document.getElementById('mall-map');
                const summary = document.getElementById('map-route-summary');
                const steps = document.getElementById('map-route-steps');
                const liveNotice = document.getElementById('map-live-notice');
                const liveNoticeText = document.getElementById('map-live-notice-text');
                const words = {{ Js::from([
                    'min' => __('min'),
                    'm' => __('m'),
                    'floor' => __('Floor'),
                    'missing' => __('Not on the map yet'),
                    'differentMaps' => __('Connect two map feature is not implemented yet.'),
                    'arPickTo' => __('Choose a destination (To) first to start AR navigation.'),
                    'arAndroidOnly' => __('AR navigation is only available in Chrome on an Android phone (WebAR).'),
                ]) }};
                let selectedTo = @json($selectedUnit ? 'unit:'.$selectedUnit->unit_code : (is_string(request()->query('to')) ? request()->query('to') : ''));
                let pendingArTab = null;

                const send = (message) => frame.contentWindow && frame.contentWindow.postMessage(message, origin);
                const markFloor = (code) => document.querySelectorAll('[data-floor]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.floor === code)));
                const showLiveNotice = (message) => {
                    if (!liveNotice || !liveNoticeText) return;
                    liveNoticeText.textContent = message;
                    liveNotice.hidden = false;
                    liveNotice.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                };
                const isAndroidPhone = () => /Android/i.test(navigator.userAgent)
                    || (navigator.userAgentData && navigator.userAgentData.platform === 'Android');
                const checkAndroidWebAr = async () => {
                    if (window.isSecureContext && navigator.xr && typeof navigator.xr.isSessionSupported === 'function') {
                        try {
                            if (await navigator.xr.isSessionSupported('immersive-ar')) return true;
                        } catch (error) {
                            if (isAndroidPhone()) return true;
                        }
                    }
                    return isAndroidPhone();
                };

                document.querySelectorAll('[data-floor]').forEach((button) => button.addEventListener('click', () => {
                    markFloor(button.dataset.floor);
                    send({ type: 'ism-map:floor', floor: button.dataset.floor });
                }));
                document.querySelectorAll('[data-navigate]').forEach((link) => link.addEventListener('click', () => {
                    selectedTo = link.dataset.navigate || selectedTo;
                    send({ type: 'ism-map:navigate', to: link.dataset.navigate });
                }));
                document.querySelectorAll('[data-open-ar]').forEach((button) => button.addEventListener('click', async () => {
                    const targetTo = (button.dataset.openAr || selectedTo || '').trim();
                    if (!targetTo) {
                        showLiveNotice(words.arPickTo);
                        return;
                    }
                    const maybeSupported = isAndroidPhone() || (window.isSecureContext && Boolean(navigator.xr));
                    if (!maybeSupported) {
                        showLiveNotice(words.arAndroidOnly);
                        return;
                    }
                    const tab = window.open('', '_blank');
                    const supported = await checkAndroidWebAr();
                    if (!supported) {
                        if (tab) tab.close();
                        showLiveNotice(words.arAndroidOnly);
                        return;
                    }
                    if (liveNotice) liveNotice.hidden = true;
                    pendingArTab = tab;
                    send({ type: 'ism-map:request-ar-link', to: targetTo });
                }));

                window.addEventListener('message', (event) => {
                    if (event.origin !== origin || !event.data || event.data.source !== 'ism-map') return;
                    // The mall's directory can list floors the published map does not draw yet: those cannot be switched to.
                    if (event.data.type === 'ism-map:ready' && Array.isArray(event.data.floors)) {
                        document.querySelectorAll('[data-floor]').forEach((button) => {
                            if (button.dataset.floorHidden === '1') {
                                button.disabled = true;
                                return;
                            }
                            const missing = !event.data.floors.includes(button.dataset.floor);
                            button.disabled = missing;
                            button.title = missing ? words.missing : '';
                            button.querySelector('[data-floor-missing]')?.toggleAttribute('hidden', !missing);
                        });
                    }
                    if (event.data.type === 'ism-map:selection' && typeof event.data.to === 'string') {
                        selectedTo = event.data.to;
                    }
                    if (event.data.type === 'ism-map:ar-status' && event.data.message) {
                        showLiveNotice(event.data.message);
                    }
                    if (event.data.type === 'ism-map:ar-link') {
                        const tab = pendingArTab;
                        pendingArTab = null;
                        if (typeof event.data.url === 'string' && event.data.url !== '') {
                            if (tab) tab.location.href = event.data.url;
                            else window.open(event.data.url, '_blank', 'noopener');
                        } else {
                            if (tab) tab.close();
                            showLiveNotice(event.data.error || words.arAndroidOnly);
                        }
                        return;
                    }
                    if (event.data.type === 'ism-map:floor' && typeof event.data.floor === 'string') markFloor(event.data.floor);
                    if (event.data.type === 'ism-map:error') {
                        summary.textContent = '';
                        if (event.data.reason === 'different_maps' && liveNotice && liveNoticeText) {
                            liveNoticeText.textContent = event.data.message || words.differentMaps;
                            liveNotice.hidden = false;
                        }
                    }
                    if (event.data.type !== 'ism-map:route') return;
                    if (liveNotice) liveNotice.hidden = true;
                    summary.textContent = `${Math.round(event.data.total.length_m)} ${words.m} · ${event.data.total.minutes} ${words.min}`;
                    if (!Array.isArray(event.data.steps) || event.data.steps.length === 0) return;
                    steps.replaceChildren(...event.data.steps.map((step, index) => {
                        const item = document.createElement('li');
                        item.className = 'flex gap-3';
                        const number = document.createElement('span');
                        number.className = 'grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-semibold text-brand-700';
                        number.textContent = String(index + 1);
                        const text = document.createElement('span');
                        text.textContent = step.instruction;
                        if (step.length_m > 0) {
                            const meta = document.createElement('span');
                            meta.className = 'block text-xs text-slate-500';
                            meta.textContent = `${Math.round(step.length_m)} ${words.m} · ${words.floor} ${step.floor_code}`;
                            text.appendChild(meta);
                        }
                        item.append(number, text);
                        return item;
                    }));
                });
            })();
        </script>
    @endif
</x-layouts.customer>

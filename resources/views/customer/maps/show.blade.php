@php
    $slug = $mall->slug;
    $mapShops ??= collect();
    $mapCategories ??= collect();
    $mapFloors ??= collect();
    $mapFacilities ??= collect();
    $parkingByFloor ??= [];
    $selectedShop ??= null;
    $selectedUnit ??= null;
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
    <div class="mx-auto flex max-w-[1280px] flex-col gap-6 px-4 py-7 sm:px-10 sm:py-9">
        <div class="flex flex-wrap items-end justify-between gap-5">
            <div>
                <nav aria-label="{{ __('Breadcrumb') }}" class="flex items-center gap-1.5 text-sm text-muted"><a href="{{ route('malls.show', ['publicMall' => $slug]) }}" class="hover:text-brand-700">{{ __('Home') }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ __('Map') }}</span></nav>
                <h1 class="mt-2 text-[34px] font-semibold leading-10 tracking-tight sm:text-[40px] sm:leading-[48px]">{{ __('Mall map') }}</h1>
                <div class="mt-3 flex flex-wrap gap-2">
                    @isset($openShopCount)
                        <a href="{{ route('shops.index', ['publicMall' => $slug, 'open_now' => 1]) }}" class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-[13px] font-semibold text-emerald-700"><span class="size-2 rounded-full bg-emerald-600"></span>{{ __(':open of :total shops open now', ['open' => $openShopCount, 'total' => $shopCount]) }}</a>
                    @endisset
                    @if ($floorCodes->isNotEmpty())
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1.5 text-[13px] font-medium text-slate-600">{{ trans_choice(':count floor|:count floors', $floorCodes->count(), ['count' => $floorCodes->count()]) }} · {{ $floorCodes->implode(', ') }}</span>
                    @endif
                </div>
            </div>
            @if (Route::has('assistant.show'))
                <a href="{{ route('assistant.show', ['publicMall' => $slug]) }}" class="inline-flex h-12 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-[15px] font-semibold text-brand-700 hover:border-brand-500"><x-icon name="message" class="size-5" />{{ __('Ask the assistant') }}</a>
            @endif
        </div>

        @if ($notice)
            <p class="flex items-start gap-2.5 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-950" role="status"><x-icon name="warning" class="mt-px size-[18px] shrink-0" />{{ $notice }}</p>
        @endif

        {{-- Two columns from lg; on phones the columns dissolve (display: contents) and order-* stacks the map right under the search. --}}
        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            <div class="contents lg:flex lg:w-[340px] lg:shrink-0 lg:flex-col lg:gap-6 xl:w-[400px]">
            {{-- Find on the map --}}
            <section class="order-1 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5" aria-labelledby="find-map-heading">
                <h2 id="find-map-heading" class="text-xl font-semibold">{{ __('Find on the map') }}</h2>
                <form method="GET" action="{{ route('maps.show', ['publicMall' => $slug]) }}" role="search" class="flex gap-2">
                    @if ($from ?? null)<input type="hidden" name="from" value="{{ $from }}">@endif
                    <label for="map-q" class="sr-only">{{ __('Shop or facility') }}</label>
                    <input id="map-q" name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="{{ __('Shop or facility, e.g. prayer room') }}" class="h-12 min-w-0 flex-1 rounded-xl border border-slate-200 px-3.5 text-[15px] placeholder:text-slate-500 focus:border-brand-600 focus:outline-none focus:ring-4 focus:ring-brand-600/15">
                    <button type="submit" class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-600 text-white hover:bg-brand-700" aria-label="{{ __('Search') }}"><x-icon name="search" class="size-5" /></button>
                </form>
                @if ($mapCategories->isNotEmpty())
                    <ul class="flex flex-wrap gap-2" aria-label="{{ __('Categories') }}">
                        <li><a href="{{ $mapUrl(['q' => $search]) }}" @if ($category === null) aria-current="true" @endif @class(['inline-block rounded-full border px-3 py-1.5 text-sm font-medium', 'border-brand-600 bg-brand-600 text-white' => $category === null, 'border-slate-200 text-slate-700 hover:border-brand-500' => $category !== null])>{{ __('All shops') }}</a></li>
                        @foreach ($mapCategories as $option)
                            <li><a href="{{ $mapUrl(['q' => $search, 'category' => $option->slug]) }}" @if ($category === $option->slug) aria-current="true" @endif @class(['inline-block rounded-full border px-3 py-1.5 text-sm font-medium', 'border-brand-600 bg-brand-600 text-white' => $category === $option->slug, 'border-slate-200 text-slate-700 hover:border-brand-500' => $category !== $option->slug])>{{ __($option->name) }}</a></li>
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
                <section class="order-3 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5" aria-labelledby="chosen-shop-heading">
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
                        <a href="#map-area" data-navigate="unit:{{ $selectedUnit->unit_code }}" class="inline-flex h-12 flex-[1_1_150px] items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-[15px] font-semibold text-white hover:bg-brand-700">{{ __('Start directions') }}<x-icon name="arrow-right" class="size-4" /></a>
                        <a href="{{ route('shops.show', ['publicMall' => $slug, 'publicShop' => $selectedShop->slug]) }}" class="inline-flex h-12 flex-[1_1_110px] items-center justify-center rounded-xl border border-slate-300 px-4 text-[15px] font-semibold text-brand-700 hover:border-brand-500">{{ __('View shop') }}</a>
                    </div>
                </section>
            @endif

            {{-- Directions --}}
            <section class="order-4 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5" aria-labelledby="directions-heading">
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
                <section class="order-5 flex flex-col gap-4 rounded-[22px] border border-slate-200 bg-white p-5" aria-labelledby="map-floors-heading">
                    <h2 id="map-floors-heading" class="text-xl font-semibold">{{ __('Floors') }}</h2>
                    <ul class="flex flex-col gap-2.5">
                        @foreach ($mapFloors as $floor)
                            @php($parking = $parkingByFloor[$floor->getKey()] ?? null)
                            @php($floorHref = $floorLink($floor))
                            @php($floorTag = $embedUrl ? 'button' : ($floorHref ? 'a' : 'div'))
                            <li>
                                <{{ $floorTag }} @if ($embedUrl) type="button" data-floor="{{ $floor->code }}" aria-pressed="{{ $floor->code === $currentFloor ? 'true' : 'false' }}" @elseif ($floorHref) href="{{ $floorHref }}" @endif @class([
                                    'flex w-full items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-3 text-left',
                                    'hover:border-brand-500' => $floorTag !== 'div',
                                    'disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:border-slate-200 aria-pressed:border-brand-500 aria-pressed:bg-brand-50' => $floorTag === 'button',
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
                                        @if ($embedUrl)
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
            <section id="map-area" class="order-2 flex scroll-mt-24 flex-col gap-3 rounded-[28px] bg-brand-900 p-3 text-white sm:p-4" aria-label="{{ __('Indoor map') }}">
                @if ($embedUrl && $floorCodes->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2 px-1">
                        <div class="inline-flex gap-1 rounded-[14px] bg-white/[0.08] p-1" role="group" aria-label="{{ __('Floor') }}">
                            @foreach ($floorCodes as $code)
                                <button type="button" data-floor="{{ $code }}" aria-pressed="{{ $code === $currentFloor ? 'true' : 'false' }}" class="h-10 min-w-12 rounded-[10px] px-3 text-[15px] font-semibold text-[#cdeae5] hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent aria-pressed:bg-white aria-pressed:text-brand-900">{{ $code }}</button>
                            @endforeach
                        </div>
                        <span class="ml-auto hidden text-[13px] text-[#a7d8d1] sm:block">{{ __('Choose where you are and where to go in the map.') }}</span>
                    </div>
                @endif
                @if ($embedUrl)
                    <iframe id="mall-map" src="{{ $embedUrl }}" title="{{ __('Indoor map of :mall', ['mall' => $mall->name]) }}" height="640" class="block h-[75svh] min-h-[560px] max-h-[760px] w-full rounded-[18px] border-0 bg-white sm:h-[calc(100svh_-_7rem)] sm:min-h-[640px] sm:max-h-[1100px]" allow="fullscreen; xr-spatial-tracking" referrerpolicy="no-referrer"></iframe>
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
                const words = {{ Js::from(['min' => __('min'), 'm' => __('m'), 'floor' => __('Floor'), 'missing' => __('Not on the map yet')]) }};
                const send = (message) => frame.contentWindow && frame.contentWindow.postMessage(message, origin);
                const markFloor = (code) => document.querySelectorAll('[data-floor]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.floor === code)));

                document.querySelectorAll('[data-floor]').forEach((button) => button.addEventListener('click', () => {
                    markFloor(button.dataset.floor);
                    send({ type: 'ism-map:floor', floor: button.dataset.floor });
                }));
                document.querySelectorAll('[data-navigate]').forEach((link) => link.addEventListener('click', () => send({ type: 'ism-map:navigate', to: link.dataset.navigate })));

                window.addEventListener('message', (event) => {
                    if (event.origin !== origin || !event.data || event.data.source !== 'ism-map') return;
                    // The mall's directory can list floors the published map does not draw yet: those cannot be switched to.
                    if (event.data.type === 'ism-map:ready' && Array.isArray(event.data.floors)) {
                        document.querySelectorAll('[data-floor]').forEach((button) => {
                            const missing = !event.data.floors.includes(button.dataset.floor);
                            button.disabled = missing;
                            button.title = missing ? words.missing : '';
                            button.querySelector('[data-floor-missing]')?.toggleAttribute('hidden', !missing);
                        });
                    }
                    if (event.data.type === 'ism-map:floor' && typeof event.data.floor === 'string') markFloor(event.data.floor);
                    if (event.data.type === 'ism-map:error') summary.textContent = '';
                    if (event.data.type !== 'ism-map:route') return;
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

<x-layouts.customer :title="__('Map')" :mall="$mall">
    <div class="mx-auto max-w-7xl space-y-6 px-5 py-8 sm:px-8">
        <div class="flex flex-wrap items-end justify-between gap-5"><div><p class="text-sm font-medium text-slate-500">{{ __('Home') }} / {{ __('Map') }}</p><h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Mall map') }}</h1><div class="mt-3 flex flex-wrap gap-2"><x-badge tone="success"><span class="size-1.5 rounded-full bg-current"></span>{{ __(':count shops open now', ['count' => $openShopCount ?? '—']) }}</x-badge><x-badge>{{ __('Indoor directions') }}</x-badge></div></div><div class="flex flex-wrap items-center gap-3">@if (Route::has('assistant.show'))<a href="{{ route('assistant.show', ['publicMall' => $mall->slug]) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-800 hover:border-brand-500 hover:text-brand-700"><x-icon name="message" class="size-5" />{{ __('Ask the assistant') }}</a>@endif</div></div>

        @if ($notice)
            <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ $notice }}</p>
        @endif

        @if ($embedUrl)
            <div class="grid gap-6 lg:grid-cols-[320px_1fr]">
                <aside class="space-y-4">
                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card" aria-labelledby="find-map-heading"><h2 id="find-map-heading" class="text-lg font-semibold">{{ __('Find on the map') }}</h2><p class="mt-2 text-sm leading-6 text-slate-600">{{ __('Choose a shop or facility in the embedded map to see its location and route.') }}</p><div class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-600"><div class="flex items-center gap-3"><span class="grid size-10 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="pin" /></span><span>@if ($startLabel)<strong class="block text-slate-900">{{ __('You are at: :place', ['place' => $startLabel]) }}</strong><span>{{ __('Starting point for this route') }}</span>@else<strong class="block text-slate-900">{{ __('Your starting point') }}</strong><span>{{ __('Scan a checkpoint or choose a start') }}</span>@endif</span></div></div></section>
                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card" aria-labelledby="directions-heading"><div class="flex items-center justify-between gap-3"><h2 id="directions-heading" class="text-lg font-semibold">{{ __('Directions') }}</h2><span id="map-route-summary" class="text-sm text-slate-500" aria-live="polite"></span></div><ol class="mt-5 space-y-4 text-sm text-slate-700"><li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 font-semibold text-brand-700">1</span><span>{{ $startLabel ? __('Start at :place.', ['place' => $startLabel]) : __('Start at your nearest checkpoint.') }}</span></li><li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 font-semibold text-brand-700">2</span><span>{{ __('Choose a destination in the map.') }}</span></li><li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-50 font-semibold text-brand-700">3</span><span>{{ __('Follow the route on the 2D plan or open AR on a supported Android phone.') }}</span></li></ol></section>
                    <p class="px-1 text-xs leading-5 text-slate-500">{{ __('Step-free routes use lifts and ramps only. Routes change at once when a walkway or lift is closed.') }}</p>
                </aside>
                <div class="overflow-hidden rounded-3xl border border-slate-200 bg-brand-900 p-2 shadow-card sm:p-4"><iframe id="mall-map" src="{{ $embedUrl }}" title="{{ __('Indoor map of :mall', ['mall' => $mall->name]) }}" height="640" class="block h-[min(74vh,900px)] min-h-[560px] w-full rounded-2xl border-0" allow="fullscreen; xr-spatial-tracking" referrerpolicy="no-referrer"></iframe></div>
            </div>
            <script>
                (() => {
                    const origin = @json($mapOrigin);
                    const summary = document.getElementById('map-route-summary');
                    const words = @json(['min' => __('min'), 'm' => __('m')]);
                    window.addEventListener('message', (event) => {
                        if (event.origin !== origin || !event.data || event.data.source !== 'ism-map') return;
                        if (event.data.type === 'ism-map:route') summary.textContent = `${event.data.total.minutes} ${words.min} · ${Math.round(event.data.total.length_m)} ${words.m}`;
                        if (event.data.type === 'ism-map:error') summary.textContent = '';
                    });
                })();
            </script>
        @else
            <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center"><x-icon name="map" class="mx-auto size-10 text-slate-300" /><h2 class="mt-4 text-xl font-semibold">{{ __('The map is unavailable') }}</h2><p class="mt-2 text-sm text-slate-600">{{ __('Start the map service to view indoor directions for this mall.') }}</p></div>
        @endif
    </div>
</x-layouts.customer>

@props(['mall', 'compact' => false])

@php
    // Set My Location (ISM-205): the place this visitor set in this mall by scanning a QR sign, kept in their session.
    $locations = app(\App\Modules\MapsNavigation\Services\VisitorLocationService::class);
    $location = $locations->present($mall, $locations->current($mall));
    $headingId = 'my-location-heading-'.$mall->slug;
    $config = [
        'url' => route('maps.location.store', ['publicMall' => $mall->slug]),
        'csrf' => csrf_token(),
        'location' => $location,
        'words' => [
            'notSet' => __('Not set. Scan a QR location sign so directions start where you are.'),
            'setAt' => __('Set at :time', ['time' => ':time']),
            'set' => __('Set my location'),
            'again' => __('Scan again'),
            'checking' => __('Checking the QR code…'),
            'clearing' => __('Clearing…'),
            'unreachable' => __('Could not reach the server. Your location was not changed.'),
            'noCamera' => __('The camera is not available here. Take a photo of the QR code instead.'),
            'cameraDenied' => __('Camera access was refused. Allow the camera, or take a photo of the QR code instead.'),
            'noCodeInPhoto' => __('No QR code was found in the photo. Try again closer to the sign.'),
            'looking' => __('Point the camera at the QR code on a location sign.'),
        ],
    ];
@endphp

<section data-my-location {{ $attributes->class(['rounded-2xl border border-slate-200 bg-white', 'p-3.5' => $compact, 'p-4 sm:p-5' => ! $compact]) }} aria-labelledby="{{ $headingId }}">
    <script type="application/json" data-my-location-config>@json($config)</script>
    <div class="flex items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-[10px] bg-saffron-100 text-saffron-800"><x-icon name="pin" class="size-5" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="{{ $headingId }}" class="text-[15px] font-semibold">{{ __('Your location') }}</h2>
            <p data-location-text class="text-sm text-slate-700">{{ $location['text'] ?? __('Not set. Scan a QR location sign so directions start where you are.') }}</p>
            <p data-location-time @class(['text-xs text-muted', 'hidden' => ! $location])>{{ $location ? __('Set at :time', ['time' => $location['set_at_label']]) : '' }}</p>
        </div>
    </div>
    <p class="mt-2 text-xs leading-5 text-muted">{{ __('This is where you scanned, not live tracking. It stays until you scan again or clear it.') }}</p>
    <div class="mt-3 flex flex-wrap gap-2">
        <button type="button" data-location-scan class="inline-flex h-10 items-center gap-2 rounded-xl bg-brand-600 px-3.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60"><x-icon name="scan" class="size-4" /><span data-location-scan-label>{{ $location ? __('Scan again') : __('Set my location') }}</span></button>
        <a data-location-map href="{{ $location['map_url'] ?? '#' }}" @class(['inline-flex h-10 items-center rounded-xl border border-slate-300 px-3.5 text-sm font-semibold text-brand-700 hover:border-brand-500', 'hidden' => ! $location])>{{ __('View on map') }}</a>
        <button type="button" data-location-clear @class(['inline-flex h-10 items-center rounded-xl border border-slate-300 px-3.5 text-sm font-semibold text-slate-700 hover:border-rose-400 disabled:opacity-60', 'hidden' => ! $location])>{{ __('Clear') }}</button>
    </div>
    <p data-location-status class="mt-2 text-sm text-slate-700 empty:hidden" role="status" aria-live="polite"></p>

    <dialog data-location-dialog class="m-auto w-[min(92vw,480px)] rounded-2xl p-0 backdrop:bg-black/60" aria-labelledby="{{ $headingId }}-scan">
        <div class="flex flex-col gap-3 p-4">
            <h3 id="{{ $headingId }}-scan" class="text-lg font-semibold">{{ __('Scan a location sign') }}</h3>
            <video data-location-video class="aspect-square w-full rounded-xl bg-slate-900 object-cover" playsinline muted></video>
            <p data-location-dialog-status class="text-sm text-slate-700" aria-live="polite">{{ __('Point the camera at the QR code on a location sign.') }}</p>
            <div class="flex flex-wrap gap-2">
                <label class="inline-flex h-10 cursor-pointer items-center rounded-xl border border-slate-300 px-3.5 text-sm font-semibold text-brand-700 hover:border-brand-500">
                    {{ __('Take a photo instead') }}
                    <input data-location-photo type="file" accept="image/*" capture="environment" class="sr-only">
                </label>
                <button type="button" data-location-cancel class="ml-auto inline-flex h-10 items-center rounded-xl border border-slate-300 px-3.5 text-sm font-semibold text-slate-700">{{ __('Cancel') }}</button>
            </div>
        </div>
    </dialog>
</section>

@once
    @vite('resources/js/my-location.js')
@endonce

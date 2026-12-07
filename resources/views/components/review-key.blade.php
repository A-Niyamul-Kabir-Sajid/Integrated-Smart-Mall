@props(['secret', 'label', 'mallSlug', 'listingId', 'reviewable' => true, 'expiresAt' => null, 'reviewLink' => true])

@php
    // The QR code opens the product's review page with the key in the fragment, which the
    // browser never sends to the server; that page fills it in. Without a page, the code holds the key itself.
    $reviewUrl = $reviewable
        ? route('listings.reviews.index', ['publicMall' => $mallSlug, 'publicListing' => $listingId]).'#review-key='.$secret
        : null;
    $fieldId = 'review-key-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10));
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-start gap-4 rounded-xl border border-slate-200 bg-white p-4']) }} data-review-key>
    <x-qr-code :data="$reviewUrl ?? $secret" :label="__('QR code of the review key for :name', ['name' => $label])" />

    <div class="min-w-60 flex-1 space-y-2">
        <p class="font-medium">{{ $label }}</p>
        <label for="{{ $fieldId }}" class="block text-xs font-medium text-slate-600">{{ __('Review verification key') }}</label>
        <div class="flex flex-wrap items-center gap-2">
            <input id="{{ $fieldId }}" type="text" readonly value="{{ $secret }}" spellcheck="false" autocomplete="off"
                class="min-w-0 flex-1 rounded-lg bg-slate-50 px-3 py-2 font-mono text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">
            <button type="button" data-copy-target="{{ $fieldId }}" data-copied-label="{{ __('Copied') }}" aria-live="polite"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium hover:bg-slate-50 print:hidden">{{ __('Copy') }}</button>
        </div>
        @if ($expiresAt)
            <p class="text-xs text-slate-500">{{ __('Use it once, by :date.', ['date' => $expiresAt->timezone('Asia/Dhaka')->format('d M Y')]) }}</p>
        @endif
        <p class="text-xs text-slate-500">{{ $reviewUrl ? __('Scanning the QR code opens the review page with the key filled in.') : __('Scanning the QR code shows the key.') }}</p>
        @if ($reviewUrl && $reviewLink)
            <a href="{{ $reviewUrl }}" class="inline-block text-sm font-medium text-brand-700 hover:underline print:hidden">{{ __('Write a review with this key') }}</a>
        @endif
    </div>
</div>

@once
    <script>
        // Copy buttons of review keys: the clipboard where the browser allows it, otherwise the
        // key is selected and copied the older way; the button says when it worked.
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-copy-target]');
            var field = button && document.getElementById(button.dataset.copyTarget);

            if (!field) {
                return;
            }

            var done = function () {
                button.dataset.label = button.dataset.label || button.textContent;
                button.textContent = button.dataset.copiedLabel;
                setTimeout(function () { button.textContent = button.dataset.label; }, 2000);
            };
            var fallback = function () {
                field.focus();
                field.select();

                try {
                    if (document.execCommand('copy')) {
                        done();
                    }
                } catch (error) {
                    // The key stays selected so it can be copied by hand.
                }
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(done, fallback);
            } else {
                fallback();
            }
        });
    </script>
@endonce

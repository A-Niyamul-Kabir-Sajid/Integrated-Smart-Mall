<x-layouts.customer :title="__('Receipt')">
    <div class="mx-auto max-w-2xl px-4 py-8">
        <a href="{{ $backUrl }}" class="text-sm font-medium text-brand-700 hover:underline print:hidden">&larr; {{ __('Back') }}</a>

        <article class="mt-3 rounded-xl border border-slate-200 bg-white p-6" aria-labelledby="receipt-heading">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 id="receipt-heading" class="text-xl font-semibold">{{ $purchase->shop->name }}</h1>
                    <p class="text-sm text-slate-600">{{ $purchase->shop->mall->name }}</p>
                </div>
                <div class="text-right text-sm">
                    <p class="font-mono font-medium">{{ $receipt?->receipt_number ?? '—' }}</p>
                    <p class="text-slate-600">{{ $purchase->purchased_at->timezone('Asia/Dhaka')->format('d M Y H:i') }}</p>
                    <p class="text-slate-600">{{ __('Ref :ref', ['ref' => $purchase->external_receipt_ref]) }}</p>
                </div>
            </header>

            @if ($purchase->status->value !== 'completed')
                <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ __('This sale is :status.', ['status' => $purchase->status->value]) }}</p>
            @endif

            <table class="mt-5 w-full text-left text-sm">
                <thead class="text-xs uppercase text-slate-500">
                    <tr>
                        <th scope="col" class="py-2">{{ __('Product') }}</th>
                        <th scope="col" class="py-2 text-right">{{ __('Qty') }}</th>
                        <th scope="col" class="py-2 text-right">{{ __('Price') }}</th>
                        <th scope="col" class="py-2 text-right">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($purchase->items as $item)
                        <tr>
                            <td class="py-2">{{ $item->product_label_snapshot }}@if ((float) $item->line_discount_amount > 0) <span class="block text-xs text-slate-500">{{ __('Discount') }} −৳{{ number_format((float) $item->line_discount_amount, 2) }}</span>@endif</td>
                            <td class="py-2 text-right tabular-nums">{{ $item->quantity }}</td>
                            <td class="py-2 text-right tabular-nums">৳{{ number_format((float) $item->unit_price_amount, 2) }}</td>
                            <td class="py-2 text-right tabular-nums">৳{{ number_format((float) $item->line_total_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-slate-300">
                    <tr><td colspan="3" class="py-2 text-right font-semibold">{{ __('Total') }}</td><td class="py-2 text-right font-semibold tabular-nums">৳{{ number_format((float) $purchase->total_amount, 2) }}</td></tr>
                </tfoot>
            </table>
            <p class="mt-4 text-xs text-slate-500">{{ __('Recorded by the shop. No payment was processed through this site.') }}</p>
        </article>

        @if (! empty($reviewKeys))
            <section class="mt-6" aria-labelledby="review-keys-heading">
                <h2 id="review-keys-heading" class="text-lg font-semibold">{{ __('Review verification keys') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('Each product you bought has its own key. Use it once to show a Verified purchase badge on your review of that product.') }}</p>
                <div class="mt-3 space-y-3">
                    @foreach ($purchase->items as $item)
                        @php($key = $reviewKeys[$item->getKey()] ?? null)
                        @continue($key === null)
                        @if ($key->secret !== null)
                            <x-review-key :secret="$key->secret" :label="$item->product_label_snapshot" :mall-slug="$purchase->shop->mall->slug"
                                :listing-id="$key->shopProductId" :reviewable="$key->listingActive" :expires-at="$key->expiresAt" />
                        @else
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                                <span class="font-medium">{{ $item->product_label_snapshot }}</span>
                                <span class="text-slate-600">{{ $key->state->value === 'active' ? __('Ask the shop for a new key.') : $key->state->label() }}</span>
                            </div>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif

        @isset($returnForm)
            @include('receipts._return-form', ['purchase' => $purchase, 'returnForm' => $returnForm])
        @endisset

        <p class="mt-4 print:hidden"><button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50">{{ __('Print') }}</button></p>
    </div>
</x-layouts.customer>

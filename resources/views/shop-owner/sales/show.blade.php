@php($completed = $purchase->status->value === 'completed')

<x-layouts.staff :title="__('Sale :ref', ['ref' => $purchase->external_receipt_ref])">
    <div class="mx-auto max-w-4xl px-4 py-8">
        <a href="{{ route('workspace.sales.index', $shop) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ __('Counter sales') }}</a>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $purchase->external_receipt_ref }}</h1>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-medium">{{ ucfirst($purchase->status->value) }}</span>
        </div>
        <p class="text-slate-600">{{ $purchase->purchased_at->timezone('Asia/Dhaka')->format('d M Y H:i') }} · {{ $purchase->buyer?->display_name ?? __('Walk-in customer') }} · ৳{{ number_format((float) $purchase->total_amount, 2) }}</p>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror

        @if (session('review_keys'))
            <section class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4" aria-labelledby="new-keys-heading">
                <h2 id="new-keys-heading" class="font-semibold text-amber-950">{{ trans_choice('Review verification key (shown only now)|Review verification keys (shown only now)', count(session('review_keys'))) }}</h2>
                <p class="mt-1 text-sm text-amber-900">
                    {{ __('Let the customer scan the QR code or copy the key. Each key verifies one review of its product, once.') }}
                    @if ($purchase->buyer_user_id)
                        {{ __('The customer also finds the keys in their purchases.') }}
                    @else
                        {{ __('This is a walk-in sale: whoever presents a key first can use it, so give it only to the buyer.') }}
                    @endif
                </p>
                <div class="mt-3 space-y-3">
                    @foreach (session('review_keys') as $newKey)
                        <x-review-key :secret="$newKey['secret']" :label="$newKey['label']" :mall-slug="$mallSlug" :listing-id="$newKey['listing']"
                            :expires-at="\Carbon\CarbonImmutable::parse($newKey['expires_at'])" :review-link="false" />
                    @endforeach
                </div>
            </section>
        @endif

        <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-2">{{ __('Product') }}</th>
                        <th scope="col" class="px-4 py-2 text-right">{{ __('Qty') }}</th>
                        <th scope="col" class="px-4 py-2 text-right">{{ __('Price') }}</th>
                        <th scope="col" class="px-4 py-2 text-right">{{ __('Total') }}</th>
                        <th scope="col" class="px-4 py-2">{{ __('Review key') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($purchase->items as $item)
                        <tr>
                            <td class="px-4 py-2">{{ $item->product_label_snapshot }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $item->quantity }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">৳{{ number_format((float) $item->unit_price_amount, 2) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">৳{{ number_format((float) $item->line_total_amount, 2) }}</td>
                            <td class="px-4 py-2">
                                @php($key = $reviewKeys[$item->getKey()] ?? null)
                                @php($keyTone = ['active' => 'success', 'used' => 'brand'][$key?->state->value] ?? 'neutral')
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($key)
                                        <x-badge :tone="$keyTone">{{ $key->state->label() }}</x-badge>
                                        @if ($key->state->value === 'active')
                                            <span class="text-xs text-slate-500">{{ __('until :date', ['date' => $key->expiresAt->timezone('Asia/Dhaka')->format('d M Y')]) }}</span>
                                        @endif
                                    @endif
                                    @if ($completed && ($key === null || $key->state->canBeReplaced()))
                                        <form method="POST" action="{{ route('workspace.sales.review-key', [$shop, $purchase, $item]) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium hover:bg-slate-50"
                                                aria-label="{{ $key ? __('Replace the review key for :name', ['name' => $item->product_label_snapshot]) : __('Issue a review key for :name', ['name' => $item->product_label_snapshot]) }}">{{ $key ? __('New key') : __('Issue key') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-4">
            <a href="{{ route('workspace.sales.receipt', [$shop, $purchase]) }}" class="font-medium text-brand-700 hover:underline">{{ __('Open the receipt') }}@if ($receipt) ({{ $receipt->receipt_number }})@endif</a>
        </div>

        @include('receipts._return-form', ['purchase' => $purchase, 'returnForm' => $returnForm])

        @if ($completed)
            <form method="POST" action="{{ route('workspace.sales.void', [$shop, $purchase]) }}" class="mt-8 flex flex-wrap items-end gap-2 border-t border-slate-200 pt-6">
                @csrf
                <div>
                    <label for="void-reason" class="block text-xs font-medium">{{ __('Entered by mistake? Reason for voiding') }}</label>
                    <input id="void-reason" name="reason" required minlength="3" maxlength="500" class="mt-1 w-72 rounded-lg px-3 py-2 text-sm ring-1 ring-slate-300">
                </div>
                <button type="submit" class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-medium text-rose-800 hover:bg-rose-50">{{ __('Void the sale') }}</button>
            </form>
        @endif
    </div>
</x-layouts.staff>

@php
    $shopStatus = $shop->status->value;
    $statusLabel = ['draft' => __('Waiting for mall approval'), 'active' => __('Active'), 'closed' => __('Suspended'), 'archived' => __('Archived')][$shopStatus] ?? ucfirst($shopStatus);
    $statusTone = ['draft' => 'warning', 'active' => 'success', 'closed' => 'danger', 'archived' => 'neutral'][$shopStatus] ?? 'neutral';
    $periodRevenue = $analytics['metrics']['sales_revenue'] ?? null;
    $ratingAverage = $analytics['metrics']['rating_average'] ?? null;
    $reviewCount = (int) ($analytics['metrics']['reviews_published'] ?? 0);
    $salesBars = array_slice($analytics['daily_sales'] ?? [], -14, null, true);
    $salesPeak = max(1, ...array_values($salesBars ?: [0]));
    $taka = fn ($amount): string => number_format((float) $amount, 0).' BDT';
    $attention = collect([
        $ordersToConfirm !== null ? ['label' => __('Orders waiting for you to confirm'), 'count' => $ordersToConfirm, 'icon' => 'bag', 'tone' => 'amber', 'url' => route('workspace.orders.index', [$shop, 'status' => 'requested'])] : null,
        $returnsRequested !== null ? ['label' => __('Return and exchange requests'), 'count' => $returnsRequested, 'icon' => 'undo', 'tone' => 'amber', 'url' => route('workspace.returns.index', [$shop, 'status' => 'requested'])] : null,
        $unansweredMessages !== null ? ['label' => __('Unanswered customer messages'), 'count' => $unansweredMessages, 'icon' => 'message', 'tone' => 'blue', 'url' => route('workspace.support.index', [$shop, 'status' => 'open'])] : null,
        in_array(\App\Modules\ShopOwnerOperations\Enums\ShopArea::Stock, $areas, true) ? ['label' => __('Listings low on stock'), 'count' => $lowStock, 'icon' => 'layers', 'tone' => 'red', 'url' => route('workspace.stock.index', [$shop, 'low' => 1]), 'hint' => $lowStock > 0 ? trans_choice(':count item low|:count items low', $lowStock, ['count' => $lowStock]) : null] : null,
    ])->filter()->values();
    $tones = ['amber' => 'bg-amber-100 text-amber-800', 'blue' => 'bg-blue-50 text-blue-700', 'red' => 'bg-red-50 text-red-700'];
@endphp

<x-layouts.staff area="workspace" :shop="$shop" :title="__('Overview')">
    <div class="space-y-7 px-4 py-7 sm:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-[32px] font-semibold leading-10 tracking-tight">{{ __('Overview') }}</h1>
                <div class="mt-2 flex flex-wrap items-center gap-2.5">
                    <x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge>
                    <span class="text-sm text-slate-600">{{ __('Your role: :role', ['role' => $roleLabel]) }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2.5">
                @can('work-in-shop', $shop)
                    @if (Route::has('workspace.catalogue.create'))
                        <a href="{{ route('workspace.catalogue.create', $shop) }}" class="inline-flex h-11 items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 text-[15px] font-semibold text-ink hover:border-brand-500 hover:text-brand-700"><x-icon name="plus" class="size-[18px]" />{{ __('New product') }}</a>
                    @endif
                @endcan
                @if (in_array(\App\Modules\ShopOwnerOperations\Enums\ShopArea::Orders, $areas, true) && Route::has('workspace.sales.create'))
                    <a href="{{ route('workspace.sales.create', $shop) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-brand-600 px-[18px] text-[15px] font-semibold text-white hover:bg-brand-700"><x-icon name="receipt" class="size-[18px]" />{{ __('Record a sale') }}</a>
                @endif
            </div>
        </div>

        @if ($shopStatus !== 'active')
            <p class="flex items-start gap-2.5 rounded-xl bg-amber-100 px-4 py-3 text-sm leading-5 text-amber-950" role="status">
                <x-icon name="warning" class="mt-px size-[18px] shrink-0" />
                <span>
                    @if ($shopStatus === 'draft')
                        {{ __('The mall has not approved this shop yet. Stock, orders, promotions and support open once it is active. You can already complete the profile.') }}
                    @elseif ($shopStatus === 'closed')
                        {{ __('The mall suspended this shop. Contact the mall office to reopen it.') }}
                    @else
                        {{ __('This shop is archived.') }}
                    @endif
                    @if ($application?->decision_reason)
                        <span class="mt-1 block"><span class="font-medium">{{ __('Reason') }}:</span> {{ $application->decision_reason }}</span>
                    @endif
                </span>
            </p>
        @endif

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @if ($analytics !== null)
                <div class="rounded-[18px] border border-slate-200 bg-white p-[18px]"><dt class="text-[13px] text-muted">{{ __('Sales today') }}</dt><dd class="mt-1.5 text-[28px] font-semibold leading-[34px] tracking-tight">{{ $taka($salesToday) }}</dd><dd class="mt-1.5 text-xs text-muted">{{ __(':amount in the last 30 days', ['amount' => $taka($periodRevenue)]) }}</dd></div>
            @endif
            @if ($ordersToConfirm !== null)
                <div class="rounded-[18px] border border-slate-200 bg-white p-[18px]"><dt class="text-[13px] text-muted">{{ __('Orders to confirm') }}</dt><dd class="mt-1.5 text-[28px] font-semibold leading-[34px] tracking-tight">{{ $ordersToConfirm }}</dd><dd class="mt-1.5 text-xs text-muted">{{ __('Pickup and reservations') }}</dd></div>
            @endif
            @if (in_array(\App\Modules\ShopOwnerOperations\Enums\ShopArea::Stock, $areas, true))
                <div class="rounded-[18px] border border-slate-200 bg-white p-[18px]"><dt class="text-[13px] text-muted">{{ __('Low on stock') }}</dt><dd class="mt-1.5 text-[28px] font-semibold leading-[34px] tracking-tight">{{ $lowStock }}</dd><dd class="mt-1.5 text-xs text-muted">{{ __('listings below their alert level') }}</dd></div>
            @endif
            @if ($analytics !== null)
                <div class="rounded-[18px] border border-slate-200 bg-white p-[18px]"><dt class="text-[13px] text-muted">{{ __('Average rating') }}</dt><dd class="mt-1.5 flex items-center gap-1.5 text-[28px] font-semibold leading-[34px] tracking-tight">{{ $ratingAverage === null ? '—' : number_format((float) $ratingAverage, 1) }}<svg class="size-[22px]" viewBox="0 0 24 24" fill="#f5b544" stroke="#d99a1e" stroke-width="1" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3z"/></svg></dd><dd class="mt-1.5 text-xs text-muted">{{ trans_choice(':count published review in 30 days|:count published reviews in 30 days', $reviewCount, ['count' => $reviewCount]) }}</dd></div>
            @endif
        </dl>

        <div class="flex flex-wrap items-stretch gap-5">
            <section id="attention" class="flex min-w-0 flex-[1_1_340px] scroll-mt-6 flex-col gap-3 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="attention-heading">
                <h2 id="attention-heading" class="text-lg font-semibold leading-[26px]">{{ __('Needs attention') }}</h2>
                <ul class="flex flex-col">
                    @if ($shopStatus === 'draft' && Gate::allows('manage-shop', $shop))
                        <li><a href="{{ route('workspace.profile.edit', $shop) }}" class="flex items-center gap-3 border-b border-slate-100 px-1 py-3 hover:bg-slate-50"><span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-amber-100 text-amber-800"><x-icon name="building" class="size-[18px]" /></span><span class="flex-1 text-sm font-medium">{{ __('Complete your shop profile') }}</span><x-icon name="chevron-right" class="size-4 text-slate-400" /></a></li>
                    @endif
                    @forelse ($attention as $row)
                        <li>
                            <a href="{{ $row['url'] }}" @class(['flex items-center gap-3 px-1 py-3 hover:bg-slate-50', 'border-b border-slate-100' => ! $loop->last])>
                                <span class="grid size-9 shrink-0 place-items-center rounded-[10px] {{ $tones[$row['tone']] }}"><x-icon :name="$row['icon']" class="size-[18px]" /></span>
                                <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ $row['label'] }}</span>@if ($row['hint'] ?? null)<span class="block text-xs text-muted">{{ $row['hint'] }}</span>@endif</span>
                                <span class="text-sm font-bold tabular-nums">{{ $row['count'] }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-600">{{ __('Nothing needs your attention right now.') }}</li>
                    @endforelse
                </ul>
            </section>

            @if ($analytics !== null)
                <section class="flex min-w-0 flex-[1.4_1_420px] flex-col gap-3.5 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="sales-heading">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="sales-heading" class="text-lg font-semibold leading-[26px]">{{ __('Sales, last 14 days') }}</h2>
                        @if (Route::has('workspace.insights.index'))<a href="{{ route('workspace.insights.index', $shop) }}" class="text-sm font-semibold text-brand-600 hover:text-brand-700">{{ __('Open Performance') }}</a>@endif
                    </div>
                    @if (array_sum($salesBars) > 0)
                        <ol class="flex min-h-[200px] flex-1 items-end gap-2 border-b border-slate-200 pt-3" aria-label="{{ __('Recorded sales per day') }}">
                            @foreach ($salesBars as $day => $value)
                                <li class="flex h-full flex-1 items-end"><span @class(['block w-full rounded-t-md', 'bg-brand-600' => $loop->last, 'bg-brand-100' => ! $loop->last]) style="height: {{ max(3, round(((float) $value / $salesPeak) * 100)) }}%" title="{{ $day }}: {{ $taka($value) }}"><span class="sr-only">{{ $day }}: {{ $taka($value) }}</span></span></li>
                            @endforeach
                        </ol>
                        <p class="text-xs text-muted">{{ __('Recorded sales per day; today is the dark bar.') }}</p>
                    @else
                        <div class="grid min-h-[200px] flex-1 place-items-center rounded-xl bg-surface text-center"><div><x-icon name="chart" class="mx-auto size-8 text-slate-300" /><p class="mt-2 text-sm text-slate-600">{{ __('No recorded sales in the last 14 days.') }}</p></div></div>
                    @endif
                </section>
            @endif
        </div>

        @if ($stockWatch !== null)
            <section class="flex flex-col gap-3.5 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="stock-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="stock-heading" class="text-lg font-semibold leading-[26px]">{{ __('Stock watch') }}</h2>
                    <a href="{{ route('workspace.stock.index', $shop) }}" class="text-sm font-semibold text-brand-600 hover:text-brand-700">{{ __('Open Stock') }}</a>
                </div>
                @if ($stockWatch->isEmpty())
                    <p class="rounded-xl bg-surface p-5 text-sm text-slate-600">{{ __('No active listings yet.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] border-collapse text-left text-sm">
                            <thead><tr class="text-xs uppercase tracking-[0.06em] text-muted"><th class="border-b border-slate-200 px-2 py-2.5 font-semibold">{{ __('Product') }}</th><th class="border-b border-slate-200 px-2 py-2.5 font-semibold">{{ __('Variant') }}</th><th class="border-b border-slate-200 px-2 py-2.5 text-right font-semibold">{{ __('Price') }}</th><th class="border-b border-slate-200 px-2 py-2.5 text-right font-semibold">{{ __('On hand') }}</th><th class="border-b border-slate-200 px-2 py-2.5 font-semibold">{{ __('Status') }}</th></tr></thead>
                            <tbody>
                                @foreach ($stockWatch as $listing)
                                    @php($onHand = $listing->stock?->on_hand)
                                    <tr>
                                        <td class="border-b border-slate-100 px-2 py-3 font-semibold"><a href="{{ route('workspace.stock.show', [$shop, $listing]) }}" class="hover:text-brand-700">{{ $listing->variant->product->name }}</a></td>
                                        <td class="border-b border-slate-100 px-2 py-3 text-slate-600">{{ $listing->variant->label }}</td>
                                        <td class="border-b border-slate-100 px-2 py-3 text-right tabular-nums">{{ number_format((float) $listing->price_amount, 0) }} {{ $listing->currency }}</td>
                                        <td class="border-b border-slate-100 px-2 py-3 text-right tabular-nums">{{ $onHand ?? '—' }}</td>
                                        <td class="border-b border-slate-100 px-2 py-3">
                                            @if ($onHand === null)
                                                <x-badge>{{ __('Not tracked') }}</x-badge>
                                            @elseif ($onHand === 0)
                                                <x-badge tone="danger">{{ __('Out of stock') }}</x-badge>
                                            @elseif ($listing->stock->isLow())
                                                <x-badge tone="warning">{{ __('Low stock') }}</x-badge>
                                            @else
                                                <x-badge tone="success">{{ __('In stock') }}</x-badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.staff>

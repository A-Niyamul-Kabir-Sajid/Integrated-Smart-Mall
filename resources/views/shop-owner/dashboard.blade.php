@php
    $shopStatus = $shop->status->value;
    $statusLabel = ['draft' => __('Waiting for mall approval'), 'active' => __('Active'), 'closed' => __('Suspended'), 'archived' => __('Archived')][$shopStatus] ?? ucfirst($shopStatus);
    $statusTone = ['draft' => 'warning', 'active' => 'success', 'closed' => 'danger', 'archived' => 'neutral'][$shopStatus] ?? 'neutral';
    $salesToday = $analytics['metrics']['sales_revenue'] ?? null;
    $ordersPlaced = $analytics['metrics']['orders_placed'] ?? null;
    $ratingAverage = $analytics['metrics']['rating_average'] ?? null;
    $salesBars = array_slice($analytics['daily_sales'] ?? [], -14, null, true);
    $salesPeak = max(1, ...array_values($salesBars ?: [0]));
@endphp

<x-layouts.staff area="workspace" :shop="$shop">
    <div class="mx-auto max-w-7xl space-y-8 px-5 py-8 sm:px-8 sm:py-10">
        <x-page-header :title="__('Overview')" :subtitle="__('A focused view of what needs your attention today.')">
            <x-slot:actions>
                @if (Route::has('workspace.catalogue.create'))
                    <a href="{{ route('workspace.catalogue.create', $shop) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-3 font-semibold text-slate-900 hover:border-brand-500 hover:text-brand-700"><x-icon name="plus" class="size-5" />{{ __('New product') }}</a>
                @endif
                @if (Route::has('workspace.sales.create'))
                    <a href="{{ route('workspace.sales.create', $shop) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-3 font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="receipt" class="size-5" />{{ __('Record a sale') }}</a>
                @endif
            </x-slot:actions>
        </x-page-header>

        <div class="flex flex-wrap items-center gap-3">
            <x-badge :tone="$statusTone"><span class="size-1.5 rounded-full bg-current"></span>{{ $statusLabel }}</x-badge>
            @if ($function)
                <span class="text-sm text-slate-600">{{ __('Your role: :role', ['role' => $function->label()]) }}</span>
            @endif
            <span class="text-sm text-slate-400">{{ $shop->mall->name }} · {{ $shop->units->first()?->unit_code ?? __('No unit assigned') }}</span>
        </div>

        @if ($shopStatus !== 'active')
            <div class="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950" role="status"><x-icon name="warning" class="mt-0.5 size-5 shrink-0" /><p>@if ($shopStatus === 'draft'){{ __('The mall has not approved this shop yet. Profile editing is available while you wait.') }}@elseif ($shopStatus === 'closed'){{ __('The mall suspended this shop. Contact the mall office to reopen it.') }}@else{{ __('This shop is archived.') }}@endif @if ($application?->decision_reason)<span class="mt-1 block"><strong>{{ __('Reason') }}:</strong> {{ $application->decision_reason }}</span>@endif</p></div>
        @endif

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card"><dt class="text-sm text-slate-500">{{ __('Sales today') }}</dt><dd class="mt-3 text-3xl font-semibold tracking-tight">{{ $salesToday === null ? '—' : '৳'.number_format((float) $salesToday, 2) }}</dd><p class="mt-2 text-sm text-slate-500">{{ $analytics ? trans_choice(':count receipt|:count receipts', $analytics['metrics']['sales_count'] ?? 0, ['count' => $analytics['metrics']['sales_count'] ?? 0]) : __('Open Performance for recorded sales') }}</p></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card"><dt class="text-sm text-slate-500">{{ __('Orders to confirm') }}</dt><dd class="mt-3 text-3xl font-semibold tracking-tight">{{ $ordersPlaced === null ? '—' : $ordersPlaced }}</dd><p class="mt-2 text-sm text-slate-500">{{ __('Pickup and reservations') }}</p></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card"><dt class="text-sm text-slate-500">{{ __('Low on stock') }}</dt><dd class="mt-3 text-3xl font-semibold tracking-tight">{{ $lowStock }}</dd><p class="mt-2 text-sm text-slate-500">{{ __('Listings below their alert level') }}</p></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card"><dt class="text-sm text-slate-500">{{ __('Average rating') }}</dt><dd class="mt-3 flex items-center gap-2 text-3xl font-semibold tracking-tight">{{ $ratingAverage === null ? '—' : number_format((float) $ratingAverage, 1) }} @if ($ratingAverage !== null)<span class="text-saffron-400">★</span>@endif</dd><p class="mt-2 text-sm text-slate-500">{{ __('Published reviews') }}</p></div>
        </dl>

        <div class="grid gap-6 xl:grid-cols-[1fr_1.2fr]">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="attention-heading">
                <div class="flex items-center justify-between gap-4"><h2 id="attention-heading" class="text-xl font-semibold">{{ __('Needs attention') }}</h2><span class="text-sm text-slate-500">{{ __('Today') }}</span></div>
                <ul class="mt-5 divide-y divide-slate-100">
                    @if ($lowStock > 0 && Route::has('workspace.stock.index'))
                        <li><a href="{{ route('workspace.stock.index', $shop) }}" class="flex items-center gap-3 py-4 first:pt-0"><span class="grid size-11 place-items-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="layers" /></span><span class="min-w-0 flex-1"><strong class="block">{{ __('Listings out of stock or low') }}</strong><small class="text-slate-500">{{ trans_choice(':count listing needs a stock check|:count listings need a stock check', $lowStock, ['count' => $lowStock]) }}</small></span><strong>{{ $lowStock }}</strong></a></li>
                    @endif
                    @if ($shopStatus === 'draft')
                        <li><a href="{{ route('workspace.profile.edit', $shop) }}" class="flex items-center gap-3 py-4"><span class="grid size-11 place-items-center rounded-xl bg-amber-100 text-amber-800"><x-icon name="building" /></span><span class="min-w-0 flex-1"><strong class="block">{{ __('Complete your shop profile') }}</strong><small class="text-slate-500">{{ __('The mall can review your shop once the details are ready.') }}</small></span><span class="text-slate-400">→</span></a></li>
                    @endif
                    @if (($lowStock === 0) && $shopStatus === 'active')
                        <li class="py-5 text-sm text-slate-600">{{ __('Nothing needs your attention right now.') }}</li>
                    @endif
                </ul>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="sales-heading">
                <div class="flex items-start justify-between gap-4"><div><h2 id="sales-heading" class="text-xl font-semibold">{{ __('Sales, last 14 days') }}</h2><p class="mt-1 text-sm text-slate-500">{{ $analytics ? __('Recorded revenue in the current reporting period') : __('Sales history appears here for shop owners.') }}</p></div>@if (Route::has('workspace.insights.index'))<a href="{{ route('workspace.insights.index', $shop) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('Open Performance') }}</a>@endif</div>
                @if ($salesBars !== [])
                    <div class="mt-8 flex h-44 items-end gap-2" aria-label="{{ __('Sales for the last 14 days') }}">@foreach ($salesBars as $day => $value)<div class="group flex min-w-0 flex-1 flex-col items-center justify-end gap-2"><div class="w-full max-w-10 rounded-t-lg {{ $loop->last ? 'bg-brand-600' : 'bg-brand-100' }}" style="height: {{ max(8, round(((float) $value / $salesPeak) * 100)) }}%"><span class="sr-only">{{ $day }}: ৳{{ number_format((float) $value, 2) }}</span></div></div>@endforeach</div>
                    <p class="mt-4 text-xs text-slate-500">{{ __('Recorded sales only; use Performance for the full report.') }}</p>
                @else
                    <div class="mt-8 grid min-h-44 place-items-center rounded-xl bg-slate-50 text-center"><div><x-icon name="chart" class="mx-auto size-8 text-slate-300" /><p class="mt-3 text-sm text-slate-600">{{ __('No recorded sales in this period.') }}</p></div></div>
                @endif
            </section>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="stock-heading">
            <div class="flex flex-wrap items-center justify-between gap-4"><div><h2 id="stock-heading" class="text-xl font-semibold">{{ __('Stock watch') }}</h2><p class="mt-1 text-sm text-slate-500">{{ __('Keep active listings available for visitors.') }}</p></div>@if (Route::has('workspace.stock.index'))<a href="{{ route('workspace.stock.index', $shop) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('Open Stock') }}</a>@endif</div>
            @if ($analytics && $analytics['products'] !== [])
                <div class="mt-5 overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase tracking-wider text-slate-500"><tr><th class="px-2 py-3">{{ __('Product') }}</th><th class="px-2 py-3">{{ __('Variant') }}</th><th class="px-2 py-3 text-right">{{ __('On hand') }}</th><th class="px-2 py-3">{{ __('Status') }}</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach (array_slice($analytics['products'], 0, 5) as $product)<tr><td class="px-2 py-3 font-semibold">{{ $product['label'] }}</td><td class="px-2 py-3 text-slate-500">{{ __('Current listing') }}</td><td class="px-2 py-3 text-right">{{ $product['on_hand'] ?? '—' }}</td><td class="px-2 py-3"><x-badge :tone="($product['on_hand'] ?? 1) === 0 ? 'danger' : (($product['slow_moving'] ?? false) ? 'warning' : 'success')">{{ ($product['on_hand'] ?? 1) === 0 ? __('Out of stock') : (($product['slow_moving'] ?? false) ? __('Low movement') : __('In stock')) }}</x-badge></td></tr>@endforeach</tbody></table></div>
            @else
                <p class="mt-5 rounded-xl bg-slate-50 p-5 text-sm text-slate-600">{{ __('Stock details will appear once this shop has active listings with stock tracking.') }}</p>
            @endif
        </section>
    </div>
</x-layouts.staff>

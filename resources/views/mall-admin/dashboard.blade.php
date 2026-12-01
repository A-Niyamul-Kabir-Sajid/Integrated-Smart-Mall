<x-layouts.staff area="admin" :mall="$mall">
    <div class="mx-auto max-w-7xl space-y-8 px-5 py-8 sm:px-8 sm:py-10">
        <x-page-header :title="__('Overview')" :eyebrow="$mall->name" :subtitle="__('A clear view of tenants, operations and customer care across the mall.')">
            <x-slot:actions>
                @if (Route::has('mall-admin.shops.create'))
                    <a href="{{ route('mall-admin.shops.create', $mall) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-3 font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="plus" class="size-5" />{{ __('New shop') }}</a>
                @endif
            </x-slot:actions>
        </x-page-header>

        <section aria-labelledby="attention-heading">
            <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-sm font-semibold uppercase tracking-wider text-brand-600">{{ __('Today') }}</p><h2 id="attention-heading" class="mt-1 text-2xl font-semibold tracking-tight">{{ __('Needs attention') }}</h2></div><x-badge tone="success"><span class="size-1.5 rounded-full bg-current"></span>{{ ucfirst($mall->status->value) }}</x-badge></div>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($queues as $queue)
                    <a href="{{ $queue['url'] }}" @class(['group rounded-2xl border bg-white p-5 transition hover:-translate-y-0.5 hover:shadow-card', 'border-saffron-400/60 bg-saffron-100/70' => $queue['count'] > 0, 'border-slate-200' => $queue['count'] === 0])><div class="flex items-start justify-between gap-3"><strong class="text-3xl tracking-tight">{{ $queue['count'] }}</strong><span class="text-xl {{ $queue['count'] > 0 ? 'text-saffron-800' : 'text-slate-400' }} transition group-hover:translate-x-1">→</span></div><span class="mt-5 block text-sm font-semibold">{{ $queue['label'] }}</span></a>
                @endforeach
            </div>
            <p class="mt-3 text-sm text-slate-500">{{ __('A queue turns amber when something is waiting; empty queues stay white.') }}</p>
        </section>

        <div class="grid gap-6 xl:grid-cols-[1.25fr_1fr]">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="tenants-heading">
                <div class="flex items-center justify-between gap-4"><h2 id="tenants-heading" class="text-xl font-semibold">{{ __('Tenants & floors') }}</h2>@if (Route::has('mall-admin.shops.index'))<a href="{{ route('mall-admin.shops.index', $mall) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('Open Shops') }}</a>@endif</div>
                <dl class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-2xl bg-emerald-50 p-4"><dt class="text-sm text-emerald-800">{{ __('Active') }}</dt><dd class="mt-2 text-3xl font-semibold text-emerald-950">{{ $shops['active'] }}</dd></div>
                    <div class="rounded-2xl bg-saffron-100 p-4"><dt class="text-sm text-saffron-800">{{ __('Waiting for approval') }}</dt><dd class="mt-2 text-3xl font-semibold text-saffron-900">{{ $shops['draft'] }}</dd></div>
                    <div class="rounded-2xl bg-rose-50 p-4"><dt class="text-sm text-rose-800">{{ __('Suspended') }}</dt><dd class="mt-2 text-3xl font-semibold text-rose-900">{{ $shops['closed'] }}</dd></div>
                    <div class="rounded-2xl bg-slate-100 p-4"><dt class="text-sm text-slate-600">{{ __('Archived') }}</dt><dd class="mt-2 text-3xl font-semibold text-slate-900">{{ $shops['archived'] }}</dd></div>
                </dl>
                <div class="mt-7"><h3 class="text-sm font-semibold text-slate-700">{{ __('Shops by floor') }}</h3><div class="mt-4 space-y-4">@forelse ($floorsWithShopCounts as $floor)<div class="flex items-center gap-3"><span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-900 text-sm font-semibold text-white">{{ $floor->code }}</span><span class="w-28 shrink-0 text-sm">{{ __($floor->name) }}</span><span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-brand-500" style="width: {{ min(100, max(8, $floor->shops_count * 14)) }}%"></span></span><strong class="w-16 text-right text-sm">{{ $floor->shops_count }} {{ __('shops') }}</strong></div>@empty<p class="text-sm text-slate-500">{{ __('No active floors yet.') }}</p>@endforelse</div></div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="quick-links-heading"><div class="flex items-center justify-between gap-4"><h2 id="quick-links-heading" class="text-xl font-semibold">{{ __('Quick links') }}</h2><x-icon name="arrow-right" class="text-slate-400" /></div><ul class="mt-4 divide-y divide-slate-100">@foreach ($tools->take(6) as $tool)<li><a href="{{ $tool['url'] }}" class="group flex items-center gap-4 py-4"><span class="min-w-0 flex-1"><strong class="block text-sm">{{ $tool['label'] }}</strong><small class="mt-1 block text-sm text-slate-500">{{ $tool['hint'] }}</small></span><span class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-brand-600">→</span></a></li>@endforeach</ul></section>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card" aria-labelledby="changes-heading"><div class="flex flex-wrap items-center justify-between gap-4"><div><h2 id="changes-heading" class="text-xl font-semibold">{{ __('Recent changes') }}</h2><p class="mt-1 text-sm text-slate-500">{{ __('The latest activity recorded for this mall.') }}</p></div>@if (Route::has('mall-admin.activity.index'))<a href="{{ route('mall-admin.activity.index', $mall) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('Open Audit log') }}</a>@endif</div><div class="mt-5 rounded-xl bg-slate-50 p-5 text-sm text-slate-600">{{ __('Open the audit log to review who changed what, and when.') }}</div></section>
    </div>
</x-layouts.staff>

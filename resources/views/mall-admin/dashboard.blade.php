@php
    $mallStatus = $mall->status->value;
    $floorRows = $floorsWithShopCounts->sortByDesc('sort_order')->values();
    $mostShops = max(1, (int) $floorRows->max('shops_count'));
    $tenantTiles = [
        ['label' => __('Active'), 'count' => $shops['active'], 'box' => 'bg-emerald-50', 'label_tone' => 'text-emerald-800', 'value_tone' => 'text-emerald-950'],
        ['label' => __('Waiting for approval'), 'count' => $shops['draft'], 'box' => 'bg-amber-100', 'label_tone' => 'text-amber-900', 'value_tone' => 'text-amber-900'],
        ['label' => __('Suspended'), 'count' => $shops['closed'], 'box' => 'bg-red-50', 'label_tone' => 'text-red-800', 'value_tone' => 'text-red-900'],
        ['label' => __('Archived'), 'count' => $shops['archived'], 'box' => 'bg-slate-100', 'label_tone' => 'text-slate-600', 'value_tone' => 'text-slate-800'],
    ];
@endphp

<x-layouts.staff area="admin" :mall="$mall" :title="__('Overview')">
    <div class="space-y-8 px-4 py-7 sm:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm text-muted">{{ $mall->name }}</p>
                <h1 class="mt-2 text-[32px] font-semibold leading-10 tracking-tight">{{ __('Overview') }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <x-badge :tone="$mallStatus === 'active' ? 'success' : ($mallStatus === 'draft' ? 'warning' : 'neutral')" class="px-3 text-[13px]">{{ __(ucfirst($mallStatus)) }}</x-badge>
                @if (Route::has('mall-admin.shops.create'))
                    <a href="{{ route('mall-admin.shops.create', $mall) }}" class="inline-flex h-11 items-center gap-2 rounded-xl bg-brand-600 px-[18px] text-[15px] font-semibold text-white hover:bg-brand-700"><x-icon name="plus" class="size-[18px]" />{{ __('New shop') }}</a>
                @endif
            </div>
        </div>

        <section id="attention" class="scroll-mt-6" aria-labelledby="attention-heading">
            <h2 id="attention-heading" class="text-xl font-semibold leading-7">{{ __('Needs attention') }}</h2>
            <ul class="mt-3.5 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr))]">
                @foreach ($queues as $queue)
                    <li>
                        <a href="{{ $queue['url'] }}" @class([
                            'flex h-full flex-col gap-3 rounded-2xl border p-4 transition hover:shadow-card',
                            'border-amber-200 bg-amber-50' => $queue['count'] > 0,
                            'border-slate-200 bg-white' => $queue['count'] === 0,
                        ])>
                            <span class="flex items-center justify-between"><span class="text-[26px] font-semibold leading-[30px] tabular-nums">{{ $queue['count'] }}</span><x-icon name="chevron-right" :class="'size-[18px] '.($queue['count'] > 0 ? 'text-amber-800' : 'text-slate-400')" /></span>
                            <span class="text-sm font-semibold">{{ $queue['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-xs text-muted">{{ __('A queue turns amber when something is waiting; empty queues stay white.') }}</p>
        </section>

        <div class="flex flex-wrap items-stretch gap-5">
            <section class="flex min-w-0 flex-[1.3_1_420px] flex-col gap-4 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="tenants-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="tenants-heading" class="text-lg font-semibold leading-[26px]">{{ __('Tenants & floors') }}</h2>
                    @if (Route::has('mall-admin.shops.index'))<a href="{{ route('mall-admin.shops.index', $mall) }}" class="text-sm font-semibold text-brand-600 hover:text-brand-700">{{ __('Open Shops') }}</a>@endif
                </div>
                <dl class="grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(min(100%,120px),1fr))]">
                    @foreach ($tenantTiles as $tile)
                        <div class="flex flex-col gap-1 rounded-[14px] p-3.5 {{ $tile['box'] }}"><dt class="text-xs {{ $tile['label_tone'] }}">{{ $tile['label'] }}</dt><dd class="text-[26px] font-semibold leading-[30px] tabular-nums {{ $tile['value_tone'] }}">{{ $tile['count'] }}</dd></div>
                    @endforeach
                </dl>
                <div class="flex flex-col gap-3">
                    <h3 class="text-[13px] font-semibold text-slate-700">{{ __('Shops by floor') }}</h3>
                    @forelse ($floorRows as $floor)
                        @php($parking = $parkingByFloor[$floor->getKey()] ?? null)
                        <div class="flex items-center gap-3">
                            <span class="grid h-7 w-9 shrink-0 place-items-center rounded-lg bg-brand-900 text-xs font-bold text-white">{{ $floor->code }}</span>
                            <span class="w-28 shrink-0 text-sm">{{ __($floor->name) }}</span>
                            @if ($floor->shops_count === 0 && $parking)
                                <span class="flex-1 text-[13px] text-muted">{{ trans_choice(':count parking zone|:count parking zones', $parking['zones'], ['count' => $parking['zones']]) }} · {{ trans_choice(':count space|:count spaces', $parking['spaces'], ['count' => $parking['spaces']]) }}</span>
                            @else
                                <span class="h-2.5 flex-1 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-brand-500" style="width: {{ round($floor->shops_count / $mostShops * 100) }}%"></span></span>
                                <span class="min-w-16 shrink-0 whitespace-nowrap text-right text-sm font-semibold">{{ trans_choice(':count shop|:count shops', $floor->shops_count, ['count' => $floor->shops_count]) }}</span>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-muted">{{ __('No active floors yet.') }}</p>
                    @endforelse
                </div>
            </section>

            <section class="flex min-w-0 flex-[1_1_340px] flex-col gap-3 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="quick-links-heading">
                <h2 id="quick-links-heading" class="text-lg font-semibold leading-[26px]">{{ __('Quick links') }}</h2>
                <ul class="flex flex-col">
                    @foreach ($quickLinks as $link)
                        <li><a href="{{ $link['url'] }}" @class(['flex items-center gap-3 px-1 py-[11px] hover:bg-slate-50', 'border-b border-slate-100' => ! $loop->last])><span class="flex flex-1 flex-col gap-0.5"><span class="text-sm font-semibold">{{ $link['label'] }}</span><span class="text-[13px] text-muted">{{ $link['hint'] }}</span></span><x-icon name="chevron-right" class="size-4 text-slate-400" /></a></li>
                    @endforeach
                </ul>
            </section>
        </div>

        <section class="flex flex-col gap-3 rounded-[18px] border border-slate-200 bg-white p-5" aria-labelledby="changes-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="changes-heading" class="text-lg font-semibold leading-[26px]">{{ __('Recent changes') }}</h2>
                @if (Route::has('mall-admin.activity.index'))<a href="{{ route('mall-admin.activity.index', $mall) }}" class="text-sm font-semibold text-brand-600 hover:text-brand-700">{{ __('Open Audit log') }}</a>@endif
            </div>
            <ul class="flex flex-col">
                @forelse ($recentChanges as $entry)
                    @php($actor = $entry->actor_name ?? ($entry->actor_id === null ? __('System') : __('Removed account')))
                    <li @class(['flex items-center gap-3 px-1 py-3', 'border-b border-slate-100' => ! $loop->last])>
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-50 text-xs font-bold text-brand-700" aria-hidden="true">{{ str($actor)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') }}</span>
                        <span class="min-w-0 flex-1 text-sm text-slate-700"><span class="font-semibold text-ink">{{ $actor }}</span> · <span class="break-all font-mono text-[13px]">{{ $entry->action }}</span></span>
                        <time class="shrink-0 text-[13px] text-muted" datetime="{{ $entry->occurred_at->toIso8601String() }}">{{ $entry->occurred_at->diffForHumans() }}</time>
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-600">{{ __('No changes recorded for this mall yet.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.staff>

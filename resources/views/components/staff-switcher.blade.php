@props(['inverse' => false, 'name', 'hint' => null, 'others', 'shop' => null])

{{-- The shop (workspace) or mall (admin) the menu works on; opens a list of the others the account may switch to. --}}
@php
    $initials = str($name)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    $card = 'flex w-full items-center gap-2.5 rounded-[14px] border p-2.5 text-left '.($inverse ? 'border-white/15 bg-white/[0.06] text-white' : 'border-slate-200 bg-surface text-ink');
@endphp

@if ($others->isNotEmpty())
    <details class="group relative">
        <summary class="{{ $card }} cursor-pointer list-none" aria-label="{{ $inverse ? __('Switch mall') : __('Switch shop') }}">
            @include('components.staff-switcher-face')
            <x-icon name="selector" :class="'size-4 shrink-0 '.($inverse ? 'text-[#a7d8d1]' : 'text-slate-500')" />
        </summary>
        <ul class="absolute inset-x-0 z-40 mt-1.5 rounded-xl border border-slate-200 bg-white p-1.5 text-sm text-ink shadow-lift">
            @foreach ($others as $other)
                <li><a href="{{ $other['url'] }}" class="block rounded-lg px-3 py-2 hover:bg-slate-50"><span class="block font-medium">{{ $other['name'] }}</span>@if ($other['hint'])<span class="block text-xs text-slate-500">{{ $other['hint'] }}</span>@endif</a></li>
            @endforeach
        </ul>
    </details>
@else
    <div class="{{ $card }}">@include('components.staff-switcher-face')</div>
@endif

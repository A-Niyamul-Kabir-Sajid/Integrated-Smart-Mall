@props(['tone' => 'neutral'])

@php
    $tones = [
        'success' => 'bg-emerald-50 text-emerald-700',
        'warning' => 'bg-amber-100 text-amber-900',
        'danger' => 'bg-rose-50 text-rose-700',
        'info' => 'bg-blue-50 text-blue-700',
        'brand' => 'bg-brand-50 text-brand-700',
        'neutral' => 'bg-slate-100 text-slate-600',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold '.($tones[$tone] ?? $tones['neutral'])]) }}>
    {{ $slot }}
</span>

@props(['tone' => 'neutral'])

@php
    // Status colours from the UI refresh foundations: success, warning, danger, info, brand and neutral.
    $tones = [
        'success' => 'bg-emerald-50 text-emerald-700',
        'warning' => 'bg-amber-100 text-amber-800',
        'danger' => 'bg-red-50 text-red-700',
        'info' => 'bg-blue-50 text-blue-700',
        'brand' => 'bg-brand-100 text-brand-700',
        'offer' => 'bg-saffron-100 text-saffron-800',
        'neutral' => 'bg-slate-100 text-slate-600',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold leading-4 '.($tones[$tone] ?? $tones['neutral'])]) }}>
    {{ $slot }}
</span>

@props(['size' => 'md', 'inverse' => false])

@php
    $sizes = [
        'sm' => 'size-8',
        'md' => 'size-10',
        'lg' => 'size-12',
    ];
@endphp

<svg {{ $attributes->merge(['class' => $sizes[$size] ?? $sizes['md']]) }} viewBox="0 0 48 48" fill="none" role="img" aria-label="{{ __('Smart Mall') }}">
    <path d="M7 38V21.5L16 14l8 6.5 8-7L41 21v17" stroke="{{ $inverse ? '#fff' : '#078f83' }}" stroke-width="2.8" stroke-linejoin="round" />
    <path d="M10 38h28M13 38V25h22v13M19 38V29h10v9M5 38h38" stroke="{{ $inverse ? '#fff' : '#078f83' }}" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" />
    <path d="M17 14V9l7-5 7 5v4" stroke="{{ $inverse ? '#fff' : '#078f83' }}" stroke-width="2.8" stroke-linejoin="round" />
    <path d="M20 11h8" stroke="{{ $inverse ? '#f8b43a' : '#f8b43a' }}" stroke-width="2.8" stroke-linecap="round" />
</svg>

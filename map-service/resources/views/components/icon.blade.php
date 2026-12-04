@props(['name'])
<svg {{ $attributes->merge(['class' => 'icon']) }} aria-hidden="true" focusable="false"><use href="{{ asset('theme/icons.svg') }}?v=2#{{ $name }}"></use></svg>

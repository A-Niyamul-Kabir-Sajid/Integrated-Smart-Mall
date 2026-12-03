@props(['name'])

<svg {{ $attributes->has('class') ? $attributes : $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('home')
            <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z" />
            @break
        @case('shops')
            <path d="M4 9h16l-1.5-5h-13zM5 9v11h14V9M9 20v-6h6v6" />
            @break
        @case('search')
            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" />
            @break
        @case('map')
            <path d="m9 4-6 2.5v13L9 17l6 2.5 6-2.5v-13L15 6.5zM9 4v13M15 6.5v13" />
            @break
        @case('pin')
            <path d="M12 21s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z" /><circle cx="12" cy="9" r="2.5" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />
            @break
        @case('phone')
            <path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2" />
            @break
        @case('facility')
            <circle cx="12" cy="12" r="9" /><path d="M12 8h.01M11 12h1v4h1" />
            @break
        @case('chart')
            <path d="M4 20V10M10 20V4M16 20v-7M22 20H2" />
            @break
        @case('box')
            <path d="m21 8-9-5-9 5 9 5zM3 8v8l9 5 9-5V8M12 13v8" />
            @break
        @case('grid')
            <rect x="4" y="4" width="6" height="6" rx="1" /><rect x="14" y="4" width="6" height="6" rx="1" /><rect x="4" y="14" width="6" height="6" rx="1" /><rect x="14" y="14" width="6" height="6" rx="1" />
            @break
        @case('bell')
            <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
            @break
        @case('heart')
            <path d="M20.8 8.8c0 5.4-8.8 10.2-8.8 10.2S3.2 14.2 3.2 8.8A4.8 4.8 0 0 1 12 6.2a4.8 4.8 0 0 1 8.8 2.6Z" />
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14" />
            @break
        @case('arrow-right')
            <path d="M5 12h14M13 6l6 6-6 6" />
            @break
        @case('arrow-left')
            <path d="M19 12H5M11 18l-6-6 6-6" />
            @break
        @case('bag')
            <path d="M5 8h14l1 12H4L5 8ZM9 8V6a3 3 0 0 1 6 0v2" />
            @break
        @case('receipt')
            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3" />
            @break
        @case('undo')
            <path d="M9 7 4 12l5 5M4 12h10a6 6 0 0 1 6 6" />
            @break
        @case('tag')
            <path d="m20 13-7 7-9-9V4h7l9 9Z" /><circle cx="8" cy="8" r="1" />
            @break
        @case('layers')
            <path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5" />
            @break
        @case('message')
            <path d="M20 17a3 3 0 0 1-3 3H8l-4 2v-5a3 3 0 0 1-1-2V7a3 3 0 0 1 3-3h11a3 3 0 0 1 3 3v10Z" />
            @break
        @case('star')
            <path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-2.9-5.6 2.9 1.1-6.2L3 9.6l6.2-.9L12 3Z" />
            @break
        @case('wrench')
            <path d="M14 6a5 5 0 0 0-6.6 6.6L3 17l4 4 4.4-4.4A5 5 0 0 0 18 10l-3 3-4-4 3-3Z" />
            @break
        @case('clipboard')
            <path d="M8 5h8v3H8zM6 6H4v15h16V6h-2M8 12h8M8 16h5" />
            @break
        @case('warning')
            <path d="m12 3 9 17H3L12 3ZM12 9v5M12 17h.01" />
            @break
        @case('shield')
            <path d="M12 3 20 6v5c0 5-3.5 8.4-8 10-4.5-1.6-8-5-8-10V6l8-3Z" />
            @break
        @case('file')
            <path d="M6 3h8l4 4v14H6V3ZM14 3v5h5M9 12h6M9 16h6" />
            @break
        @case('eye')
            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z" /><circle cx="12" cy="12" r="2.5" />
            @break
        @case('building')
            <path d="M4 21V5l8-3 8 3v16M8 9h2M14 9h2M8 13h2M14 13h2M8 17h2M14 17h2M2 21h20" />
            @break
        @case('users')
            <circle cx="9" cy="8" r="3" /><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v1" />
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 10h18" />
            @break
        @case('book')
            <path d="M5 4h12a2 2 0 0 1 2 2v14H7a2 2 0 0 1-2-2V4ZM5 18a2 2 0 0 0 2 2M8 8h7M8 12h7" />
            @break
        @case('list')
            <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" />
            @break
        @case('inbox')
            <path d="M4 5h16l2 10v4H2v-4L4 5ZM3 14h5l1 2h6l1-2h5" />
            @break
        @case('chevron-right')
            <path d="m9 6 6 6-6 6" />
            @break
        @case('chevron-down')
            <path d="m6 9 6 6 6-6" />
            @break
        @case('selector')
            <path d="m8 9 4-4 4 4M16 15l-4 4-4-4" />
            @break
        @case('external')
            <path d="M7 17 17 7M8 7h9v9" />
            @break
        @case('menu')
            <path d="M3 6h18M3 12h18M3 18h18" />
            @break
        @case('close')
            <path d="M18 6 6 18M6 6l12 12" />
            @break
        @case('user')
            <path d="M20 21a8 8 0 0 0-16 0M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0" />
            @break
        @case('cup')
            <path d="M17 8h1a4 4 0 0 1 0 8h-1M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V8zM6 2v3M10 2v3M14 2v3" />
            @break
        @case('shirt')
            <path d="M20.4 6.6 16 4a4 4 0 0 1-8 0L3.6 6.6l1.9 4 2.5-1V20h8V9.6l2.5 1 1.9-4z" />
            @break
        @case('cart')
            <path d="M3 3h2l2.4 12.2a2 2 0 0 0 2 1.8h8.2a2 2 0 0 0 2-1.6L21 8H6M10 21h.01M18 21h.01" />
            @break
        @case('drop')
            <path d="m12 2.7 5.7 5.6a8 8 0 1 1-11.4 0L12 2.7z" />
            @break
        @case('briefcase')
            <path d="M4 7h16v13H4zM9 7V4h6v3M4 13h16" />
            @break
        @case('device')
            <path d="M7 2h10a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM11 18h2" />
            @break
        @case('parking')
            <path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM9 17V7h4a3 3 0 0 1 0 6H9" />
            @break
        @case('scan')
            <path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 12h8" />
            @break
        @case('moon')
            <path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z" />
            @break
        @case('person')
            <path d="M12 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM9 21v-6H7.5l1.2-5.4A2 2 0 0 1 10.7 8h2.6a2 2 0 0 1 2 1.6l1.2 5.4H15v6" />
            @break
        @case('lift')
            <path d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM10 9l2-2 2 2M10 15l2 2 2-2" />
            @break
        @case('megaphone')
            <path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1zM16 8a5 5 0 0 1 0 8M19 5a9 9 0 0 1 0 14" />
            @break
        @case('percent')
            <path d="M19 5 5 19M9 7.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0M18 16.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0" />
            @break
        @case('check')
            <path d="M20 6 9 17l-5-5" />
            @break
        @default
            <circle cx="12" cy="12" r="9" />
    @endswitch
</svg>

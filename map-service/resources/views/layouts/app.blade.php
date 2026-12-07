<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Map service' }} · ISM Map Service</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=1" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=1" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=1">
    <meta name="theme-color" content="#2563eb">
    {{-- Every page uses the light indoor theme (decision D-027). --}}
    <link rel="stylesheet" href="{{ asset('theme/indoor.css') }}?v=10">
    <script src="{{ asset('theme/admin.js') }}?v=7" defer></script>
</head>
<body class="{{ trim('indoor '.($bodyClass ?? '')) }}">
@auth
@php
    $sections = [
        ['route' => 'admin.maps.index', 'active' => ['admin.maps.*', 'admin.scans.*'], 'icon' => 'map', 'label' => 'Maps', 'note' => 'Import, QR codes, closures'],
        ['route' => 'admin.api-keys.index', 'active' => ['admin.api-keys.*'], 'icon' => 'key', 'label' => 'API keys', 'note' => 'Apps and allowed sites'],
        ['route' => 'docs', 'active' => ['docs'], 'icon' => 'book', 'label' => 'API docs', 'note' => 'Public reference'],
    ];
@endphp
<div class="shell">
    <aside class="side">
        <a class="brand" href="{{ route('admin.maps.index') }}">
            <span class="brand-mark"><x-icon name="pin" /></span>
            <span><strong>ISM Map Service</strong><small>Indoor maps and routes</small></span>
        </a>
        <p class="side-label">Explore</p>
        <nav aria-label="Main">
            @foreach ($sections as $section)
                @php($current = request()->routeIs(...$section['active']))
                <a href="{{ route($section['route']) }}" @class(['on' => $current]) @if ($current) aria-current="page" @endif>
                    <x-icon :name="$section['icon']" />
                    <span>{{ $section['label'] }}<small>{{ $section['note'] }}</small></span>
                </a>
            @endforeach
        </nav>
        <div class="side-note">
            <x-icon name="cube" />
            <span><b>3D editor</b>Open a map from Maps to place signs, points and paths.</span>
        </div>
    </aside>
    <div class="page">
        <header class="topbar">
            <span class="crumbs">ISM Map Service · <b>{{ $title ?? 'Map service' }}</b></span>
            <span class="who"><span class="avatar"><x-icon name="user" /></span><span>{{ auth()->user()->email }}</span></span>
            <form method="post" action="{{ route('logout') }}">@csrf<button><x-icon name="logout" />Sign out</button></form>
        </header>
        <main>
            @include('layouts.partials.messages')
            @yield('content')
        </main>
    </div>
</div>
@else
<main>
    @include('layouts.partials.messages')
    @yield('content')
</main>
@endauth
</body>
</html>

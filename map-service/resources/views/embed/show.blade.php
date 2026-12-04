<!doctype html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="dark">
    <title>{{ $map->name }}</title>
    {{-- The indoor theme's colour tokens (decisions D-027, D-028); the visitor map's own look is in embed.css. --}}
    <link rel="stylesheet" href="{{ asset('theme/indoor.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('embed/embed.css') }}?v=8">
    <script type="importmap" nonce="{{ $nonce }}">{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js","three/addons/":"https://cdn.jsdelivr.net/npm/three@0.170.0/examples/jsm/"}}</script>
</head>
<body>
<div id="app" class="app" aria-busy="true">
    <header class="mast">
        <div class="title">
            <span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span>
            <div><span class="eyebrow" data-t="indoor">Indoor navigation</span><h1>{{ $map->name }}</h1></div>
        </div>
        <label class="search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <span class="sr" data-t="search">Find a destination</span>
            <input id="search" type="search" autocomplete="off" aria-controls="directory">
        </label>
    </header>
    <div class="workspace">
        <aside class="sidebar">
            <details id="browse" open><summary data-t="directory">Directory</summary><div id="directory"></div></details>
            <form id="ask" class="ask" autocomplete="off">
                <label class="field"><span data-t="from">From</span>
                    <select id="from" name="from"></select>
                </label>
                <label class="field grow"><span data-t="to">To</span>
                    <select id="to" name="to"></select>
                </label>
                <label class="check"><input type="checkbox" id="step-free"> <span data-t="stepFree">Step-free</span></label>
                <div class="actions-row">
                    <button type="submit" id="go" class="go" data-t="go">Show route</button>
                    <button type="button" id="ar" class="ar" hidden data-t="ar">View in AR</button>
                </div>
            </form>
        </aside>
        <main class="canvas-panel">
            <div id="summary" class="summary" role="status" aria-live="polite"></div>
            <div class="body">
                <div class="mapbox">
                    <div id="floors" class="floors" role="tablist" aria-label="Floors"></div>
                    <div class="modes"><button type="button" id="flat" aria-pressed="true">2D</button><button type="button" id="model" aria-pressed="false" disabled>3D</button></div>
                    <div id="scene" hidden></div><div id="model-status" role="status"></div>
                    <svg id="map" class="map" role="img" aria-labelledby="map-title" tabindex="0"><title id="map-title">{{ $map->name }}</title></svg>
                    <div class="zoom">
                        <button type="button" id="zoom-in" aria-label="Zoom in">+</button>
                        <button type="button" id="zoom-out" aria-label="Zoom out">−</button>
                        <button type="button" id="zoom-fit" aria-label="Fit" data-t="fit">Fit</button>
                    </div>
                </div>
                <ol id="steps" class="steps" aria-label="Steps"></ol>
            </div>
        </main>
    </div>
</div>
<script type="application/json" id="embed-config">@json($config)</script>
<script src="{{ asset('embed/embed.js') }}?v=10" defer></script>
</body>
</html>

<!doctype html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#07111e">
    <title>{{ $map->name }} · AR</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=1" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=1" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=1">
    <link rel="stylesheet" href="{{ asset('ar/ar.css') }}?v=2">
</head>
<body>
<video id="camera" class="camera" autoplay playsinline muted></video>
<div class="scrim" aria-hidden="true"></div>

<div id="hud" class="hud" aria-busy="true">
    <header class="hud-top">
        <div class="dest-pill">
            <p class="eyebrow" data-t="title">AR Navigation</p>
            <h1 id="destination">{{ $map->name }}</h1>
            <p id="trip" class="trip"></p>
        </div>
        <button type="button" id="exit" class="icon-btn" aria-label="Exit">✕</button>
    </header>

    <div id="from-bar" class="from-bar" hidden>
        <label for="from-select" data-t="fromLabel">From</label>
        <select id="from-select"></select>
        <span id="cam-badge" class="cam-badge" hidden>LIVE</span>
    </div>

    <div id="camera-prompt" class="camera-prompt" hidden>
        <p id="camera-status" role="status" aria-live="polite"></p>
        <button type="button" id="start-camera" class="pill-btn primary" data-t="enableCamera">Enable camera</button>
    </div>

    <main id="floating-guide" class="floating-guide">
        <div id="floating-arrow" class="floating-arrow" aria-hidden="true">
            <span id="icon" class="arrow-glyph">↑</span>
        </div>
        <section id="instruction-card" class="instruction-card" aria-live="polite">
            <p id="say" class="say" data-t="loading">Loading route…</p>
            <p id="meta" class="meta"></p>
            <p id="next-preview" class="next-preview" hidden></p>
        </section>
    </main>

    <section id="steps-sheet" class="steps-sheet" hidden aria-label="Route steps">
        <div class="sheet-head">
            <h2 data-t="routeSteps">Route steps</h2>
            <button type="button" id="close-steps" class="sheet-close" aria-label="Close">✕</button>
        </div>
        <ol id="steps-list" class="steps-list"></ol>
    </section>

    <footer class="hud-bottom">
        <div class="progress-track" aria-hidden="true">
            <div id="progress-fill" class="progress-fill"></div>
        </div>
        <div class="controls-row">
            <button type="button" id="prev-step" class="ctrl-btn" data-t="prev">‹ Prev</button>
            <button type="button" id="toggle-steps" class="ctrl-btn steps-btn">
                <span data-t="steps">Steps</span>
                <span id="step-count" class="step-count"></span>
            </button>
            <button type="button" id="next-step" class="ctrl-btn primary" data-t="next">Next ›</button>
        </div>
    </footer>

    <div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
</div>

<script type="application/json" id="ar-config">@json($config)</script>
<script type="module" src="{{ asset('ar/ar.js') }}?v=3"></script>
</body>
</html>

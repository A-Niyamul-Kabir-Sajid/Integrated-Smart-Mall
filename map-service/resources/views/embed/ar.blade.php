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
    <link rel="stylesheet" href="{{ asset('ar/ar.css') }}?v=11">
</head>
<body>
<video id="camera" class="camera" autoplay playsinline muted></video>
<canvas id="xr-webgl" class="xr-webgl" aria-hidden="true"></canvas>

<div id="xr-overlay" class="xr-overlay">
<canvas id="ar-canvas" class="ar-canvas" aria-hidden="true"></canvas>
<div id="ar-billboards" class="ar-billboards" aria-hidden="true"></div>
<div class="scrim" aria-hidden="true"></div>

<div id="hud" class="hud" aria-busy="true">
    <div class="hud-header-stack">
        <header class="hud-top">
            <div class="dest-pill">
                <p class="eyebrow" data-t="title">AR Live View</p>
                <h1 id="destination">{{ $map->name }}</h1>
                <p id="trip" class="trip"></p>
            </div>
            <button type="button" id="align-btn" class="icon-btn align-btn" aria-label="Align direction" title="Align direction">🧭</button>
            <button type="button" id="voice-toggle" class="icon-btn voice-btn" aria-label="Voice guidance" aria-pressed="false" title="Voice guidance">🔇</button>
            <button type="button" id="exit" class="icon-btn" aria-label="Exit">✕</button>
        </header>

        <div id="from-bar" class="from-bar" hidden>
            <label for="from-select" data-t="fromLabel">From</label>
            <select id="from-select"></select>
            <span id="cam-badge" class="cam-badge" hidden>LIVE</span>
        </div>

        <div id="camera-prompt" class="camera-prompt" hidden>
            <p id="camera-status" role="status" aria-live="polite"></p>
            <div class="prompt-actions">
                <a id="open-chrome" class="pill-btn primary" href="#" hidden data-t="openInChrome">Open in Chrome</a>
                <button type="button" id="start-camera" class="pill-btn primary" data-t="enableCamera">Enable camera</button>
                <button type="button" id="back-to-map" class="pill-btn" data-t="backToMap">Back to map</button>
            </div>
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
    </div>

    <section id="align-panel" class="align-panel" hidden aria-live="polite">
        <p id="align-eyebrow" class="align-eyebrow"></p>
        <h2 id="align-title" class="align-title"></h2>
        <p id="align-hint" class="align-hint"></p>
        <div class="align-actions">
            <button type="button" id="quick-align-btn" class="pill-btn" hidden data-t="quickAlign">Quick align ahead</button>
            <button type="button" id="realign-btn" class="pill-btn primary" hidden data-t="realign">Re-align</button>
            <button type="button" id="confirm-floor-btn" class="pill-btn primary" hidden></button>
            <button type="button" id="done-ar-btn" class="pill-btn primary" hidden data-t="doneExit">Done · Back to map</button>
        </div>
    </section>

    <section id="wall-panel" class="align-panel wall-panel" hidden aria-live="polite">
        <p id="wall-eyebrow" class="align-eyebrow"></p>
        <h2 id="wall-title" class="align-title"></h2>
        <svg class="wall-figure" viewBox="0 0 160 72" role="img" aria-label="Phone held flat against the wall at the QR code">
            <rect x="6" y="4" width="14" height="64" rx="2" class="wall-figure-wall"/>
            <rect x="22" y="22" width="16" height="16" class="wall-figure-code"/>
            <rect x="24" y="24" width="5" height="5" class="wall-figure-dot"/>
            <rect x="31" y="24" width="5" height="5" class="wall-figure-dot"/>
            <rect x="24" y="31" width="5" height="5" class="wall-figure-dot"/>
            <rect x="40" y="10" width="9" height="40" rx="3" class="wall-figure-phone"/>
            <path d="M64 30 H108 M100 24 L108 30 L100 36" class="wall-figure-arrow"/>
            <text x="116" y="34" class="wall-figure-label">hold</text>
        </svg>
        <p id="wall-hint" class="align-hint"></p>
        <div id="wall-progress" class="wall-progress" hidden aria-hidden="true">
            <div id="wall-progress-fill" class="wall-progress-fill"></div>
        </div>
        <p id="wall-status" class="wall-status" role="status"></p>
        <div class="align-actions">
            <button type="button" id="wall-connect-btn" class="pill-btn primary" hidden data-t="wallConnect">Connect to Wall</button>
            <button type="button" id="wall-retry-btn" class="pill-btn primary" hidden data-t="wallRetry">Try again</button>
            <button type="button" id="wall-skip-btn" class="pill-btn" hidden data-t="wallSkip">Continue without calibration</button>
            <button type="button" id="wall-cancel-btn" class="pill-btn" hidden data-t="wallCancel">Cancel</button>
        </div>
    </section>

    <pre id="ar-debug" class="ar-debug" hidden></pre>

    <div class="hud-footer-stack">
        <div id="turn-cue" class="turn-cue" role="status" aria-live="polite" hidden></div>

        <div class="footer-row">
            <div id="minimap-wrap" class="minimap-wrap" hidden aria-hidden="true">
                <canvas id="minimap" width="184" height="184"></canvas>
                <span id="minimap-floor" class="minimap-floor"></span>
            </div>
            <button type="button" id="recal-btn" class="xr-pill recal-pill" hidden data-t="wallConnect">Connect to Wall</button>
            <button type="button" id="xr-btn" class="xr-pill" hidden data-t="enableXr">⚡ Live 6-DoF AR</button>
        </div>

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
    </div>

    <div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
</div>
</div>

<script type="application/json" id="ar-config">@json($config)</script>
<script type="module" src="{{ asset('ar/ar.js') }}?v=21"></script>
</body>
</html>

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { existsSync } from 'node:fs';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { promisify } from 'node:util';

const browser = [
    process.env.CHROME_BIN,
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    '/usr/bin/chromium',
    '/usr/bin/google-chrome',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
].find((path) => path && existsSync(path));

async function visitAr(exercise, options = {}) {
    const root = new URL('../../', import.meta.url);
    const config = {
        mapId: 'map-1',
        token: 'tok-1',
        dataUrl: '/data',
        routeUrl: '/route',
        from: null,
        to: 'facility-type:exit',
        stepFree: false,
        cost: 'time',
        lang: 'en',
        ...(options.config || {}),
    };
    const markup = (await readFile(new URL('resources/views/embed/ar.blade.php', root), 'utf8'))
        .replace('{{ $lang }}', config.lang)
        .replaceAll('{{ $map->name }}', options.data?.map?.name || 'Test Mall')
        .replaceAll("{{ asset('ar/ar.css') }}", '/ar.css')
        .replaceAll("{{ asset('ar/ar.js') }}", '/ar.js')
        .replaceAll("{{ asset('favicon.svg') }}", '/favicon.svg')
        .replaceAll("{{ asset('favicon.ico') }}", '/favicon.ico')
        .replaceAll("{{ asset('apple-touch-icon.png') }}", '/apple-touch-icon.png')
        .replace('@json($config)', JSON.stringify(config))
        .replace('<head>', '<head>' + (options.headScript ? `<script>${options.headScript}</script>` : ''))
        .replace('</body>', '<output></output><script>window.onload=' + exercise.toString() + '</script></body>');

    const arJs = await readFile(new URL('public/ar/ar.js', root));
    const arCss = await readFile(new URL('public/ar/ar.css', root));
    const arMath = await readFile(new URL('public/ar/ar-math.js', root));
    const codeScanner = await readFile(new URL('public/ar/code-scanner.js', root));
    const wallCalibration = await readFile(new URL('public/ar/wall-calibration.js', root));
    const xrRenderer = await readFile(new URL('public/ar/xr-renderer.js', root));
    const annotationsJs = await readFile(new URL('public/viewer/annotations.js', root));
    const scheduleJs = await readFile(new URL('public/viewer/schedule.js', root));

    const data = options.data || {
        map: { id: 'map-1', name: 'Test Mall', mall_ref: 'niagara-city-mall' },
        floors: [
            { floor_code: 'G', name: 'Ground floor', elevation_m: 0 },
            { floor_code: 'F1', name: 'First floor', elevation_m: 3.3 },
        ],
        nodes: [
            { code: 'G-ENT', floor: 'G', type: 'junction', x: 0, y: 0, z: 0 },
            { code: 'G-EXIT', floor: 'G', type: 'endpoint', x: 10, y: 0, z: 0 },
        ],
        edges: [['G-ENT', 'G-EXIT', 'G', 'open']],
        qr_codes: [],
        annotations: [
            {
                id: 'ann-ad-g',
                kind: 'advertisement',
                ad_scope: 'mall',
                floor_code: 'G',
                unit_code: null,
                text: 'Flash Weekend Deal',
                subtitle: 'Up to 50% Off',
                shop_name: null,
                background: '#f59e0b',
                color: '#ffffff',
                image: null,
                lift_m: 1.5,
                position: { x: 6, y: 1.5, z: 0 },
            },
            {
                id: 'ann-sign-g',
                kind: 'shop_sign',
                ad_scope: null,
                floor_code: 'G',
                unit_code: 'G-05',
                text: 'Scent-26k',
                subtitle: 'Luxury Perfumes',
                shop_name: 'Scent-26k',
                background: '#059669',
                color: '#ffffff',
                image: null,
                lift_m: 2.2,
                position: { x: 8, y: -1.2, z: 0 },
            },
            {
                id: 'ann-ad-f1',
                kind: 'advertisement',
                ad_scope: 'mall',
                floor_code: 'F1',
                unit_code: null,
                text: 'First Floor Ad',
                subtitle: 'Not on ground floor',
                shop_name: null,
                background: '#1e293b',
                color: '#ffffff',
                image: null,
                lift_m: 1.5,
                position: { x: 5, y: 0, z: 3.3 },
            },
        ],
        signs: {},
        labels: {},
        places: {
            checkpoints: [],
            shops: [],
            units: [],
            facilities: [{ name: 'Main Exit', floor_code: 'G', open_now: true, place: 'point:exit1' }],
            end_points: [
                { key: 'ent1', kind: 'node', name: 'Main Entrance', floor_code: 'G', open_now: true, place: 'point:ent1' },
                { key: 'exit1', kind: 'node', name: 'Main Exit', floor_code: 'G', open_now: true, place: 'point:exit1' },
            ],
            facility_types: [{ type: 'exit', place: 'facility-type:exit' }],
        },
    };

    const server = createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        if (options.onRequest && options.onRequest(url, res)) return;
        if (url.pathname === '/route') {
            const from = url.searchParams.get('from') || 'point:ent1';
            const route = from === 'point:exit1'
                ? {
                    from: { label: 'Main Exit' },
                    to: [{ place: 'facility-type:exit', label: 'Nearest exit' }],
                    floors: ['G'],
                    total: { length_m: 12, seconds: 10, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Main Exit.', floor_code: 'G', length_m: 0 },
                        { type: 'walk', instruction: 'Walk 12 m toward North Exit.', floor_code: 'G', length_m: 12 },
                        { type: 'arrive', instruction: 'Arrive at Nearest exit.', floor_code: 'G', length_m: 0 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: 'G-EXIT', position: { x: 10, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-NEXIT', position: { x: 22, y: 0, z: 0 } },
                    ],
                }
                : {
                    from: { label: 'Main Entrance' },
                    to: [{ place: 'facility-type:exit', label: 'Nearest exit' }],
                    floors: ['G', 'F1'],
                    total: { length_m: 24, seconds: 20, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Main Entrance.', floor_code: 'G', length_m: 0, path_index: 0 },
                        { type: 'walk', instruction: 'Walk 14 m straight ahead.', floor_code: 'G', length_m: 14, path_index: 0 },
                        { type: 'walk', instruction: 'Turn right and walk 10 m.', floor_code: 'G', length_m: 10, path_index: 1 },
                        { type: 'arrive', instruction: 'Arrive at Nearest exit.', floor_code: 'G', length_m: 0, path_index: 2 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: 'G-ENT', position: { x: 0, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-MID', position: { x: 14, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-EXIT', position: { x: 14, y: 10, z: 0 } },
                    ],
                };
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ data: route }));
            return;
        }
        const files = {
            '/': ['text/html', markup],
            '/data': ['application/json', JSON.stringify({ data })],
            '/ar.js': ['text/javascript', arJs],
            '/ar.css': ['text/css', arCss],
            '/ar-math.js': ['text/javascript', arMath],
            '/code-scanner.js': ['text/javascript', codeScanner],
            '/wall-calibration.js': ['text/javascript', wallCalibration],
            '/xr-renderer.js': ['text/javascript', xrRenderer],
            '/viewer/annotations.js': ['text/javascript', annotationsJs],
            '/viewer/schedule.js': ['text/javascript', scheduleJs],
        };
        const file = files[url.pathname];
        res.writeHead(file ? 200 : 404, { 'Content-Type': file?.[0] || 'text/plain' });
        res.end(file?.[1] || '');
    });

    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const profile = await mkdtemp(join(tmpdir(), 'ism-ar-'));
    try {
        const { stdout } = await promisify(execFile)(
            browser,
            [
                '--headless',
                '--disable-gpu',
                '--no-first-run',
                '--disable-extensions',
                '--window-size=412,915',
                '--user-data-dir=' + profile,
                '--virtual-time-budget=8000',
                '--dump-dom',
                'http://127.0.0.1:' + server.address().port,
            ],
            { timeout: 45000, windowsHide: true }
        );
        return JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}');
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

const mockCameraScript = `
    window.__gumCalls = 0;
    window.__spoken = [];
    window.SpeechSynthesisUtterance = function (text) { this.text = text; this.lang = ''; this.rate = 1; };
    Object.defineProperty(window, 'speechSynthesis', {
        configurable: true,
        value: {
            cancel() {},
            speak(u) { window.__spoken.push(u.text); },
        },
    });
    const fakeStream = () => ({ getTracks: () => [{ stop() {} }] });
    HTMLVideoElement.prototype.play = async () => {};
    Object.defineProperty(HTMLMediaElement.prototype, 'srcObject', {
        configurable: true,
        get() { return this.__srcObj || null; },
        set(v) { this.__srcObj = v; },
    });
    Object.defineProperty(navigator, 'mediaDevices', {
        configurable: true,
        value: {
            getUserMedia: async () => { window.__gumCalls++; return fakeStream(); },
        },
    });
    Object.defineProperty(navigator, 'xr', {
        configurable: true,
        value: {
            isSessionSupported: async (mode) => mode === 'immersive-ar',
        },
    });
`;

test('AR page immediately opens the camera and shows floating step-by-step instructions with zero QR codes', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseDirectCamera() {
        const get = (id) => document.getElementById(id);
        for (let i = 0; i < 100 && get('hud').getAttribute('aria-busy') === 'true'; i++) await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));

        const initialSay = get('say').textContent;
        const initialIcon = get('icon').textContent;
        const initialCount = get('step-count').textContent;
        const camPromptHidden = get('camera-prompt').hidden;
        const fromVal = get('from-select').value;
        const arCanvasReady = get('ar-canvas').width > 0 && get('ar-canvas').height > 0;
        const minimapVisible = !get('minimap-wrap').hidden && get('minimap').width > 0;
        const xrBtnVisible = !get('xr-btn').hidden;
        const visibleArAnnotations = [...(window.ismAr?.state?.visibleArAnnotations || [])].sort();

        // Simulate 360-degree phone rotation away from corridor -> turn cue appears
        window.dispatchEvent(Object.assign(new Event('deviceorientation'), { alpha: 0, beta: 90, gamma: 0 }));
        await window.ismAr.alignToRoute();
        window.dispatchEvent(Object.assign(new Event('deviceorientation'), { alpha: 180, beta: 90, gamma: 0 }));
        window.ismAr.selectStep(1);
        const turnCueWhenFacingAway = !get('turn-cue').hidden;
        // Re-align back to corridor -> turn cue clears
        await window.ismAr.alignToRoute();
        const turnCueAfterAlign = !get('turn-cue').hidden;

        get('voice-toggle').click();
        const voicePressed = get('voice-toggle').getAttribute('aria-pressed') === 'true';

        get('next-step').click();
        const afterNextSay = get('say').textContent;
        const afterNextIcon = get('icon').textContent;

        get('toggle-steps').click();
        const sheetVisible = !get('steps-sheet').hidden;
        const sheetItems = get('steps-list').querySelectorAll('button').length;
        get('steps-list').querySelectorAll('button')[3]?.click();
        const arrivedSay = get('say').textContent;

        get('from-select').value = 'point:exit1';
        get('from-select').dispatchEvent(new Event('change'));
        for (let i = 0; i < 100 && get('say').textContent === arrivedSay; i++) await new Promise((r) => setTimeout(r, 20));
        const switchedSay = get('say').textContent;

        document.querySelector('output').textContent = JSON.stringify({
            gumCalls: window.__gumCalls,
            hasVideoSrc: Boolean(get('camera').srcObject),
            camPromptHidden,
            fromVal,
            arCanvasReady,
            minimapVisible,
            xrBtnVisible,
            turnCueWhenFacingAway,
            turnCueAfterAlign,
            visibleArAnnotations,
            voicePressed,
            spokenCount: window.__spoken.length,
            initialSay,
            initialIcon,
            initialCount,
            afterNextSay,
            afterNextIcon,
            sheetVisible,
            sheetItems,
            arrivedSay,
            switchedSay,
        });
    }, { headScript: mockCameraScript });

    assert.deepEqual(result, {
        gumCalls: 1,
        hasVideoSrc: true,
        camPromptHidden: true,
        fromVal: 'point:ent1',
        arCanvasReady: true,
        minimapVisible: true,
        xrBtnVisible: true,
        turnCueWhenFacingAway: true,
        turnCueAfterAlign: false,
        visibleArAnnotations: ['ann-ad-g', 'ann-sign-g'],
        voicePressed: true,
        spokenCount: 4,
        initialSay: 'Walk 14 m straight ahead.',
        initialIcon: '↑',
        initialCount: '2/4',
        afterNextSay: 'Turn right and walk 10 m.',
        afterNextIcon: '→',
        sheetVisible: true,
        sheetItems: 4,
        arrivedSay: 'Arrive at Nearest exit.',
        switchedSay: 'Walk 12 m toward North Exit.',
    });
});

test('AR page keeps floating instructions usable when camera permission is denied', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const deniedScript = `
        Object.defineProperty(navigator, 'mediaDevices', {
            configurable: true,
            value: {
                getUserMedia: async () => {
                    const err = new Error('Denied');
                    err.name = 'NotAllowedError';
                    throw err;
                },
            },
        });
    `;

    const result = await visitAr(async function exerciseDeniedCamera() {
        const get = (id) => document.getElementById(id);
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));

        document.querySelector('output').textContent = JSON.stringify({
            promptHidden: get('camera-prompt').hidden,
            retryHidden: get('start-camera').hidden,
            statusText: get('camera-status').textContent,
            sayText: get('say').textContent,
            nextDisabled: get('next-step').disabled,
        });
    }, { headScript: deniedScript });

    assert.equal(result.promptHidden, false);
    assert.equal(result.retryHidden, false);
    assert.match(result.statusText, /Camera access was denied/);
    assert.equal(result.sayText, 'Walk 14 m straight ahead.');
    assert.equal(result.nextDisabled, false);
});

test('Inside an app\'s built-in browser the AR page does not start the camera, offers Chrome and keeps the steps', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const instagram = mockCameraScript + `
        Object.defineProperty(navigator, 'userAgent', {
            configurable: true,
            get: () => 'Mozilla/5.0 (Linux; Android 14; SM-S918B; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 Instagram 361.0.0.35.82 Android',
        });
    `;

    const result = await visitAr(async function exerciseInAppBrowser() {
        const get = (id) => document.getElementById(id);
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));
        const before = {
            gumCalls: window.__gumCalls,
            promptHidden: get('camera-prompt').hidden,
            statusText: get('camera-status').textContent,
            chromeHidden: get('open-chrome').hidden,
            chromeText: get('open-chrome').textContent,
            chromeHref: get('open-chrome').getAttribute('href'),
            retryHidden: get('start-camera').hidden,
            sayText: get('say').textContent,
            nextDisabled: get('next-step').disabled,
        };
        // Coming back to the tab does not start the camera on its own either.
        document.dispatchEvent(new Event('visibilitychange'));
        await new Promise((r) => setTimeout(r, 40));
        const afterVisible = window.__gumCalls;
        // Enable camera still lets the visitor try.
        get('start-camera').click();
        for (let i = 0; i < 50 && !window.__gumCalls; i++) await new Promise((r) => setTimeout(r, 20));

        document.querySelector('output').textContent = JSON.stringify({ ...before, afterVisible, afterTry: window.__gumCalls, port: location.port });
    }, { headScript: instagram });

    assert.equal(result.gumCalls, 0, 'the camera is not started on its own');
    assert.equal(result.afterVisible, 0);
    assert.equal(result.promptHidden, false);
    assert.equal(result.statusText, 'This page is open inside Instagram, which often blocks the camera. Open it in Chrome to use AR. The steps below work here too.');
    assert.equal(result.chromeHidden, false);
    assert.equal(result.chromeText, 'Open in Chrome');
    assert.equal(
        result.chromeHref,
        `intent://127.0.0.1:${result.port}/#Intent;scheme=http;package=com.android.chrome;S.browser_fallback_url=${encodeURIComponent(`http://127.0.0.1:${result.port}/`)};end`,
    );
    assert.equal(result.retryHidden, false);
    assert.equal(result.sayText, 'Walk 14 m straight ahead.');
    assert.equal(result.nextDisabled, false);
    assert.equal(result.afterTry, 1);
});

test('In Chrome the AR page has no Open in Chrome link', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseChrome() {
        const get = (id) => document.getElementById(id);
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        document.querySelector('output').textContent = JSON.stringify({ chromeHidden: get('open-chrome').hidden, gumCalls: window.__gumCalls });
    }, { headScript: mockCameraScript });

    assert.deepEqual(result, { chromeHidden: true, gumCalls: 1 });
});

test('With the camera on, any QR code of the map it sees lines the view up and starts the route there', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const cameraWithCodes = mockCameraScript + `
        window.__qr = [];
        window.BarcodeDetector = class {
            static async getSupportedFormats() { return ['qr_code']; }
            async detect() { return window.__qr; }
        };
        Object.defineProperty(HTMLMediaElement.prototype, 'readyState', { configurable: true, get: () => 4 });
        Object.defineProperty(HTMLVideoElement.prototype, 'videoWidth', { configurable: true, get: () => 480 });
        Object.defineProperty(HTMLVideoElement.prototype, 'videoHeight', { configurable: true, get: () => 640 });
    `;
    const code = (slug, centreX) => ({
        rawValue: `https://mall.example/malls/niagara-city-mall/map/qr/${slug}`,
        cornerPoints: [{ x: centreX - 40, y: 280 }, { x: centreX + 40, y: 280 }, { x: centreX + 40, y: 360 }, { x: centreX - 40, y: 360 }],
    });

    const result = await visitAr(async function exerciseQrWhileGuiding() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        window.dispatchEvent(Object.assign(new Event('deviceorientation'), { alpha: 30, beta: 90, gamma: 0 }));
        await new Promise((r) => setTimeout(r, 60));
        const facing = () => {
            const value = Math.atan2(Math.sin(ar.state.sensor.smoothBasis.yaw + ar.state.sensor.mallOffset), Math.cos(ar.state.sensor.smoothBasis.yaw + ar.state.sensor.mallOffset));
            return Math.round((value * 180) / Math.PI);
        };
        const startFrom = ar.state.from;
        const startSay = get('say').textContent;

        // The camera sees G-C05 (facing +y, yaw 90) in the middle of the picture: the visitor looks at it.
        window.__qr = [window.__code('gc05slug1234', 240)];
        for (let i = 0; i < 150 && ar.state.from !== 'checkpoint:gc05slug1234'; i++) await new Promise((r) => setTimeout(r, 20));
        for (let i = 0; i < 100 && get('say').textContent === startSay; i++) await new Promise((r) => setTimeout(r, 20));
        window.__qr = [];
        const watched = { from: ar.state.from, say: get('say').textContent, toast: get('toast').textContent, facing: facing(), floor: ar.state.confirmedFloor };

        // The same code again right away is left alone; six seconds later it lines the view up again.
        ar.state.sensor.mallOffset = 0;
        const t0 = ar.state.qrAligned.at;
        const again = await ar.handleCameraCodes([window.__code('gc05slug1234', 240)], 480, 640, t0 + 1000);
        const offsetAfterAgain = ar.state.sensor.mallOffset;
        // Code at the right edge of the 48° portrait picture: the camera looks 24° left of it.
        const later = await ar.handleCameraCodes([window.__code('gc05slug1234', 480)], 480, 640, t0 + 7000);
        const facingLater = facing();

        // Back at G-L22 (facing +x, yaw 0): the route starts there again.
        const back = await ar.handleCameraCodes([window.__code('gl22slug1234', 240)], 480, 640, t0 + 8000);
        const backFrom = ar.state.from;
        const facingBack = facing();

        // A QR code that is not on this map changes nothing and says so once.
        get('toast').textContent = '';
        const foreign = await ar.handleCameraCodes([{ rawValue: 'https://other.example/qr/foreign999999' }], 480, 640, t0 + 9000);
        const foreignToast = get('toast').textContent;
        get('toast').textContent = '';
        await ar.handleCameraCodes([{ rawValue: 'https://other.example/qr/foreign999999' }], 480, 640, t0 + 9500);

        document.querySelector('output').textContent = JSON.stringify({
            startFrom, startSay, watched, again, offsetAfterAgain, later, facingLater, back, backFrom, facingBack,
            foreign, foreignToast, foreignToastAgain: get('toast').textContent, fromAfterForeign: ar.state.from,
        });
    }, {
        headScript: cameraWithCodes + `window.__code = ${code.toString()};`,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-C05', floor: 'G', type: 'checkpoint', x: 6, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-C05', 'G', 'open'], ['G-C05', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
                { slug: 'gc05slug1234', checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', node_code: 'G-C05', qr: { x: 6, y: -0.8, z: 1.4, yaw: 90, height: 1.4, width: 0.18 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [
                    { checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' },
                    { checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', place: 'checkpoint:gc05slug1234' },
                ],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            const fromPillar = url.searchParams.get('from') === 'checkpoint:gc05slug1234';
            const start = fromPillar ? { label: 'Pillar by the lift', code: 'G-C05', x: 6 } : { label: 'Near room 422', code: 'G-L22', x: 0 };
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                data: {
                    from: { label: start.label },
                    to: [{ place: 'shop:style-avenue', label: 'Style Avenue' }],
                    floors: ['G'],
                    total: { length_m: 12 - start.x, seconds: 10, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: `Start at ${start.label}.`, floor_code: 'G', length_m: 0, path_index: 0 },
                        { type: 'walk', instruction: `Walk ${12 - start.x} m to Style Avenue.`, floor_code: 'G', length_m: 12 - start.x, path_index: 0 },
                        { type: 'arrive', instruction: 'Arrive at Style Avenue.', floor_code: 'G', length_m: 0, path_index: 1 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: start.code, position: { x: start.x, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-STYLE', position: { x: 12, y: 0, z: 0 } },
                    ],
                },
            }));
            return true;
        },
    });

    assert.equal(result.startFrom, 'checkpoint:gl22slug1234');
    assert.equal(result.startSay, 'Walk 12 m to Style Avenue.');
    assert.deepEqual(result.watched, { from: 'checkpoint:gc05slug1234', say: 'Walk 6 m to Style Avenue.', toast: 'Aligned to G-C05.', facing: -90, floor: 'G' });
    assert.equal(result.again, false);
    assert.equal(result.offsetAfterAgain, 0, 'the same code within six seconds is left alone');
    assert.equal(result.later, true);
    assert.equal(result.facingLater, -66);
    assert.equal(result.back, true);
    assert.equal(result.backFrom, 'checkpoint:gl22slug1234');
    assert.equal(Math.abs(result.facingBack), 180);
    assert.equal(result.foreign, false);
    assert.equal(result.foreignToast, 'This QR code is not on this map.');
    assert.equal(result.foreignToastAgain, '', 'the same foreign code is reported once');
    assert.equal(result.fromAfterForeign, 'checkpoint:gl22slug1234');
});

test('In live 6-DoF mode a QR code of the map seen while guiding lines the view up again, once per code for a while', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseXrGuidingCodes() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const M = await import('/ar-math.js');

        // A camera 1 m in front of the code, looking straight at it (WebXR frame, y up).
        const f = 1 / Math.tan(Math.PI / 6);
        const projection = new Float32Array(16);
        Object.assign(projection, { 0: f / 0.75, 5: f, 10: -1.001, 11: -1, 14: -0.1 });
        const camera = Float64Array.from([1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1.4, 0, 1]);
        const view = M.invertRigid(camera);
        const corners = M.codeCorners([0, 1.4, -1], -Math.PI / 2, 0.1).map((corner) => M.projectToNdc(projection, view, corner));
        const seen = [{ text: 'https://mall.example/malls/niagara-city-mall/map/qr/gl22slug1234', corners }];
        const snapshot = { projection, transform: camera };

        ar.setPhase('guiding');
        ar.state.xr.frame = null;
        const firstLooks = [ar.handleXrCodes(seen, snapshot), ar.handleXrCodes(seen, snapshot)];
        const frameAfterTwo = ar.state.xr.frame !== null;
        ar.handleXrCodes(seen, snapshot);
        const locked = { frame: ar.state.xr.frame !== null, code: ar.state.xr.alignedCode, phase: ar.state.phase, toast: get('toast').textContent };

        // Seen again straight away: left alone, no new sightings.
        ar.state.xr.frame = null;
        const skipped = ar.handleXrCodes(seen, snapshot);
        const afterSkip = { frame: ar.state.xr.frame, sightings: ar.state.xr.sightings.length };

        // After six seconds the same code lines the view up again.
        ar.state.xr.alignedAt -= 7000;
        ar.handleXrCodes(seen, snapshot);
        ar.handleXrCodes(seen, snapshot);
        ar.handleXrCodes(seen, snapshot);

        document.querySelector('output').textContent = JSON.stringify({ firstLooks, frameAfterTwo, locked, skipped, afterSkip, relocked: ar.state.xr.frame !== null });
    }, {
        headScript: mockCameraScript,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [{ checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' }],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
    });

    assert.deepEqual(result.firstLooks, [true, true]);
    assert.equal(result.frameAfterTwo, true, 'two steady sightings are enough');
    assert.deepEqual(result.locked, { frame: true, code: 'G-L22', phase: 'guiding', toast: 'Aligned to G-L22.' });
    assert.equal(result.skipped, false);
    assert.deepEqual(result.afterSkip, { frame: null, sightings: 0 });
    assert.equal(result.relocked, true);
});

test('AR page preserves selected shop destination, shows explicit alignment/lost/arrived states, and refuses foreign QR codes', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseStates() {
        const get = (id) => document.getElementById(id);
        for (let i = 0; i < 100 && get('hud').getAttribute('aria-busy') === 'true'; i++) await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));

        const destHeading = get('destination').textContent;

        // Enter aligning state -> shows "Point your camera at the checkpoint" and touch/quick buttons
        window.ismAr.setPhase('aligning');
        const aligningVisible = !get('align-panel').hidden;
        const aligningTitle = get('align-title').textContent;

        // Foreign QR code is refused (never sets xr.frame)
        const foreignAccepted = window.ismAr.handleXrCodes(
            [{ text: 'https://other.example/qr/foreign999999', corners: [[0, 0], [0.1, 0], [0.1, 0.1], [0, 0.1]] }],
            { projection: new Float64Array(16), transform: new Float64Array(16) }
        );
        const frameStillNull = window.ismAr.state.xr.frame === null;

        // Tracking lost pauses overlays & preserves destination with Re-align button
        window.ismAr.setPhase('lost');
        const lostVisible = !get('align-panel').hidden && !get('realign-btn').hidden;
        const lostHint = get('align-hint').textContent;

        // Floor transition prompts confirmation
        window.ismAr.setPhase('floor_change', { nextFloor: 'F1' });
        const floorBtnText = get('confirm-floor-btn').textContent;

        // Arrived state shows destination name & Done button
        window.ismAr.setPhase('arrived');
        const arrivedTitle = get('align-title').textContent;
        const doneVisible = !get('done-ar-btn').hidden;

        document.querySelector('output').textContent = JSON.stringify({
            destHeading,
            aligningVisible,
            aligningTitle,
            foreignAccepted,
            frameStillNull,
            lostVisible,
            lostHint,
            floorBtnText,
            arrivedTitle,
            doneVisible,
        });
    }, {
        headScript: mockCameraScript,
        config: { to: 'shop:style-avenue' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [
                { floor_code: 'G', name: 'Ground floor', elevation_m: 0 },
                { floor_code: 'F1', name: 'First floor', elevation_m: 3.3 },
            ],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.18 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [{ checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' }],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                data: {
                    from: { label: 'Near room 422' },
                    to: [{ place: 'shop:style-avenue', label: 'Style Avenue' }],
                    floors: ['G'],
                    total: { length_m: 12, seconds: 10, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Near room 422.', floor_code: 'G', length_m: 0, path_index: 0 },
                        { type: 'walk', instruction: 'Walk 12 m to Style Avenue.', floor_code: 'G', length_m: 12, path_index: 0 },
                        { type: 'arrive', instruction: 'Arrive at Style Avenue.', floor_code: 'G', length_m: 0, path_index: 1 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: 'G-L22', position: { x: 0, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-STYLE', position: { x: 12, y: 0, z: 0 } },
                    ],
                },
            }));
            return true;
        },
    });

    assert.equal(result.destHeading, 'To Style Avenue');
    assert.equal(result.aligningVisible, true);
    assert.equal(result.aligningTitle, 'Point your camera at the checkpoint');
    assert.equal(result.foreignAccepted, false);
    assert.equal(result.frameStillNull, true);
    assert.equal(result.lostVisible, true);
    assert.match(result.lostHint, /Style Avenue/);
    assert.match(result.floorBtnText, /First floor/);
    assert.equal(result.arrivedTitle, 'Arrived at Style Avenue');
    assert.equal(result.doneVisible, true);
});

test('The compass and live tracking work together: learned at a QR code, a rough start without one, the real distance of a misprinted code, and a drift warning', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const cameraWithCodes = mockCameraScript + `
        window.BarcodeDetector = class {
            static async getSupportedFormats() { return ['qr_code']; }
            async detect() { return []; }
        };
    `;
    const result = await visitAr(async function exerciseCompassWithTracking() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        const M = ar.maths;
        const deg = (radians) => Math.round((M.wrapAngle(radians) * 180) / Math.PI);
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const compass = () => window.dispatchEvent(Object.assign(new Event('deviceorientationabsolute'), { alpha: 30, beta: 90, gamma: 0 }));

        // 1. Camera and compass mode: a QR code seen while the compass reads teaches the map's compass turn.
        // Chrome sends readings only when the phone turns: a phone held still for 5 s keeps its last one.
        compass();
        ar.state.sensor.lastAt -= 5000;
        const before = localStorage.getItem('ism-ar-compass:map-1');
        await ar.handleCameraCodes([{
            rawValue: 'https://mall.example/malls/niagara-city-mall/map/qr/gc05slug1234',
            cornerPoints: [{ x: 200, y: 280 }, { x: 280, y: 280 }, { x: 280, y: 360 }, { x: 200, y: 360 }],
        }], 480, 640, 1000);
        const saved = JSON.parse(localStorage.getItem('ism-ar-compass:map-1') || '[]');
        const learned = { before, count: saved.length, turn: deg(saved[0]?.turn), offset: deg(ar.state.sensor.mallOffset), absolute: ar.state.sensor.absolute };

        // 2. Live mode before any QR code: the learned turn lines the view up roughly at the route's start.
        const camera = (headingDeg) => {
            // Camera at (0, 1.5, 0) looking along WebXR heading headingDeg (yaw about +y; 90° is -z).
            const yaw = ((headingDeg - 90) * Math.PI) / 180;
            return Float64Array.from([Math.cos(yaw), 0, -Math.sin(yaw), 0, 0, 1, 0, 0, Math.sin(yaw), 0, Math.cos(yaw), 0, 0, 1.5, 0, 1]);
        };
        ar.state.xr.frame = null;
        ar.state.xr.compassStart = true;
        ar.setPhase('aligning');
        compass();
        ar.tryCompassStart(camera(90));
        const frame = ar.state.xr.frame;
        const standing = frame ? M.toMall(frame, [0, 0, 0]) : null;
        const looking = frame ? deg(Math.PI / 2 - frame.angle) : null;
        const againAfterStart = ar.state.xr.compassStart;
        const toastAfterStart = get('toast').textContent;
        // A phone that sends no readings during the session: an old one counts only while it has not turned.
        const stale = (headingDeg) => {
            ar.state.xr.session = {};
            ar.state.xr.lastCamMat = camera(90);
            compass();
            ar.state.sensor.lastAt -= 5000;
            ar.state.xr.lastCamMat = camera(headingDeg);
            ar.state.xr.frame = null;
            ar.state.xr.compassStart = true;
            ar.setPhase('aligning');
            ar.tryCompassStart(camera(headingDeg));
            const lined = ar.state.xr.frame !== null;
            ar.state.xr.session = null;
            return lined;
        };
        const staleStill = stale(91);
        const staleTurned = stale(110);
        ar.state.xr.frame = frame;
        ar.state.xr.roughCompass = true;
        ar.setPhase('guiding');
        const rough = {
            staleStill, staleTurned,
            phase: ar.state.phase, rough: ar.state.xr.roughCompass, toast: toastAfterStart,
            at: standing && [Math.round(standing.x * 100) / 100, Math.round(standing.y * 100) / 100],
            looking, expected: deg(ar.state.sensor.smoothBasis.yaw + saved[0].turn), again: againAfterStart,
        };

        // 3. A code printed 5 cm wide while the map says 10 cm, 1 m in front of the camera on a wall a hit test found.
        const f = 1 / Math.tan(Math.PI / 6);
        const projection = new Float32Array(16);
        Object.assign(projection, { 0: f / 0.75, 5: f, 10: -1.001, 11: -1, 14: -0.1 });
        const eyeCamera = Float64Array.from([1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1.4, 0, 1]);
        const corners = M.codeCorners([0, 1.4, -1], -Math.PI / 2, 0.05).map((corner) => M.projectToNdc(projection, M.invertRigid(eyeCamera), corner));
        const seen = [{ text: 'https://mall.example/malls/niagara-city-mall/map/qr/gl22slug1234', corners }];
        const snapshot = { projection, transform: eyeCamera };
        const lineUp = (wallHit) => {
            ar.state.xr.frame = null;
            ar.state.xr.alignedSlug = null;
            ar.state.xr.sightings = [];
            ar.state.xr.codeScales.clear();
            ar.setPhase('aligning');
            for (let i = 0; i < 3; i++) {
                ar.state.xr.wallHit = wallHit && { ...wallHit, at: performance.now() };
                ar.handleXrCodes(seen, snapshot);
            }
            const code = M.toMall(ar.state.xr.frame, [0, 1.4, -1]);
            return Math.round(Math.hypot(code.x - 0, code.y - 0, code.z - 1.4) * 100) / 100;
        };
        const offByWidth = lineUp(null);
        get('toast').textContent = '';
        const offMeasured = lineUp({ point: [0.4, 1.1, -1], normal: [0, 0, 1] });
        const known = ar.state.xr.codeScales.get('gl22slug1234');
        const measured = { offByWidth, offMeasured, scale: known && { scale: Math.round(known.scale * 1000) / 1000, source: known.source }, rough: ar.state.xr.roughCompass };
        await new Promise((r) => setTimeout(r, 3600));
        measured.sizeToast = get('toast').textContent;

        // 4. After the QR line-up, tracking turning 35° away from a steady compass warns once.
        ar.state.xr.lastCamMat = camera(90);
        get('toast').textContent = '';
        let now = 100000;
        for (let i = 0; i < 25; i++, now += 100) { compass(); ar.watchCompassDrift(camera(90), now); }
        const quiet = get('toast').textContent;
        for (let i = 0; i < 70; i++, now += 100) { compass(); ar.watchCompassDrift(camera(125), now); }
        const drift = { quiet, warned: get('toast').textContent, offDeg: Math.round(ar.state.xr.drift.offDeg) };

        document.querySelector('output').textContent = JSON.stringify({ learned, rough, measured, drift });
    }, {
        headScript: cameraWithCodes,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-C05', floor: 'G', type: 'checkpoint', x: 6, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-C05', 'G', 'open'], ['G-C05', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
                { slug: 'gc05slug1234', checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', node_code: 'G-C05', qr: { x: 6, y: -0.8, z: 1.4, yaw: 90, height: 1.4, width: 0.18 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [
                    { checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' },
                    { checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', place: 'checkpoint:gc05slug1234' },
                ],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            const fromPillar = url.searchParams.get('from') === 'checkpoint:gc05slug1234';
            const start = fromPillar ? { label: 'Pillar by the lift', code: 'G-C05', x: 6 } : { label: 'Near room 422', code: 'G-L22', x: 0 };
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                data: {
                    from: { label: start.label },
                    to: [{ place: 'shop:style-avenue', label: 'Style Avenue' }],
                    floors: ['G'],
                    total: { length_m: 12 - start.x, seconds: 10, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: `Start at ${start.label}.`, floor_code: 'G', length_m: 0, path_index: 0 },
                        { type: 'walk', instruction: `Walk ${12 - start.x} m to Style Avenue.`, floor_code: 'G', length_m: 12 - start.x, path_index: 0 },
                        { type: 'arrive', instruction: 'Arrive at Style Avenue.', floor_code: 'G', length_m: 0, path_index: 1 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: start.code, position: { x: start.x, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-STYLE', position: { x: 12, y: 0, z: 0 } },
                    ],
                },
            }));
            return true;
        },
    });

    // 1. The code faces +y (yaw 90) and sits in the middle of the picture: the camera looks at -90°.
    assert.equal(result.learned.before, null);
    assert.equal(result.learned.absolute, true);
    assert.equal(result.learned.count, 1);
    assert.equal(result.learned.turn, result.learned.offset, 'the learned turn is the camera mode\'s compass offset');
    // 2.
    assert.equal(result.rough.phase, 'guiding');
    assert.equal(result.rough.rough, true);
    assert.equal(result.rough.again, false, 'only once per start');
    assert.equal(result.rough.toast, 'Roughly lined up by the compass. Point at a QR code for an exact line-up.');
    assert.deepEqual(result.rough.at, [6, 0], 'the camera stands at the start of the route (the pillar code G-C05)');
    assert.equal(result.rough.looking, result.rough.expected, 'it looks the way the compass says');
    assert.equal(result.rough.staleStill, true, 'an old reading counts while the phone has not turned');
    assert.equal(result.rough.staleTurned, false, 'but not after it turned 20° without a new reading');
    // 3. By the map's width the code is put 1 m too far; the wall puts it right and the size is reported.
    assert.equal(result.measured.offByWidth, 1);
    assert.equal(result.measured.offMeasured, 0);
    assert.deepEqual(result.measured.scale, { scale: 0.5, source: 'wall' });
    assert.equal(result.measured.rough, false, 'a QR code replaces the compass line-up');
    assert.equal(result.measured.sizeToast, 'G-L22 looks about 5 cm wide, but the map says 10 cm. The camera measured the distance instead.');
    // 4.
    assert.equal(result.drift.quiet, '');
    assert.equal(result.drift.warned, 'The arrows may have drifted. Point the camera at the next QR code.');
    assert.ok(result.drift.offDeg > 30, `off by ${result.drift.offDeg}°`);
});

test('The step card follows the visitor along the route: the walk at the start, arrival near the end, and back after a new line-up', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseStepsFollowPosition() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const at = (x) => {
            ar.updateLiveNavigationFromMallPos({ x, y: 0.3, z: 0 });
            return [ar.state.stepIndex, get('say').textContent, ar.state.phase];
        };
        ar.state.xr.session = {};
        ar.setPhase('guiding');
        // A wrong line-up had put the card on the last step; standing at the start brings it back.
        ar.state.stepIndex = 2;
        const start = at(1.5);
        const middle = at(6);
        const nearEnd = at(10.5);
        const backAtStart = at(2);
        // Next pressed by hand stays until the position moves into another step.
        ar.nextStep();
        const manual = at(2.5);
        ar.state.xr.session = null;
        document.querySelector('output').textContent = JSON.stringify({ start, middle, nearEnd, backAtStart, manual });
    }, {
        headScript: mockCameraScript,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [{ checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' }],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                data: {
                    from: { label: 'Near room 422' },
                    to: [{ place: 'shop:style-avenue', label: 'Style Avenue' }],
                    floors: ['G'],
                    total: { length_m: 12, seconds: 10, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Near room 422.', floor_code: 'G', node_code: 'G-L22', length_m: 0 },
                        { type: 'walk', instruction: 'Walk 12 m to Style Avenue.', floor_code: 'G', node_code: 'G-L22', length_m: 12 },
                        { type: 'arrive', instruction: 'Arrive at Style Avenue.', floor_code: 'G', node_code: 'G-STYLE', length_m: 0 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: 'G-L22', position: { x: 0, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-STYLE', position: { x: 12, y: 0, z: 0 } },
                    ],
                },
            }));
            return true;
        },
    });

    assert.deepEqual(result.start, [1, 'Walk 12 m to Style Avenue.', 'guiding'], 'at the start: the walk, not the arrival');
    assert.deepEqual(result.middle, [1, 'Walk 12 m to Style Avenue.', 'guiding']);
    assert.deepEqual(result.nearEnd, [2, 'Arrive at Style Avenue.', 'arrived']);
    assert.deepEqual(result.backAtStart, [1, 'Walk 12 m to Style Avenue.', 'guiding'], 'a new line-up at the start brings the walk back');
    assert.equal(result.manual[0], 2, 'Next by hand is kept while the position stays in the same step');
});

test('In camera mode the view turns by the gyroscope: a magnet or steel pulling the compass does not turn the route', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseGyroscopeView() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        const M = ar.maths;
        const deg = (radians) => Math.round((M.wrapAngle(radians) * 180) / Math.PI);
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const send = (type, alpha) => window.dispatchEvent(Object.assign(new Event(type), { alpha, beta: 90, gamma: 0 }));
        const view = () => deg(ar.state.sensor.smoothBasis.yaw + ar.state.sensor.mallOffset);
        const settle = (gyro, compass) => { for (let i = 0; i < 30; i++) { send('deviceorientation', gyro); send('deviceorientationabsolute', compass); } };

        // A phone that has sent only compass readings so far, lined up by Align: the view follows the compass.
        settle(undefined, 60);
        ar.state.sensor.mallOffset = M.wrapAngle(Math.PI / 2 - ar.state.sensor.smoothBasis.yaw);
        const compassOnly = { view: view(), gyro: ar.state.sensor.relativeSeen };
        // The first gyroscope reading (another zero) takes over without turning the view.
        settle(10, 60);
        const switched = { view: view(), gyro: ar.state.sensor.relativeSeen };
        // A magnet pulls the compass 40°: the view stays.
        settle(10, 100);
        const magnet = view();
        // The phone really turns 30° left: the view turns 30°.
        settle(40, 130);
        const turned = view();
        // A QR code of the map lines the view up and teaches the compass turn against the compass, not the gyroscope.
        await ar.handleCameraCodes([{
            rawValue: 'https://mall.example/malls/niagara-city-mall/map/qr/gc05slug1234',
            cornerPoints: [{ x: 200, y: 280 }, { x: 280, y: 280 }, { x: 280, y: 360 }, { x: 200, y: 360 }],
        }], 480, 640, 1000);
        const saved = JSON.parse(localStorage.getItem('ism-ar-compass:map-1') || '[]');
        const compassYaw = deg(ar.state.sensor.compassBasis.yaw);
        document.querySelector('output').textContent = JSON.stringify({
            compassOnly, switched, magnet, turned, afterCode: view(), learned: deg(saved[0]?.turn), expectedLearned: deg(-Math.PI / 2 - ar.state.sensor.compassBasis.yaw), compassYaw,
        });
    }, {
        headScript: mockCameraScript + `
            window.BarcodeDetector = class {
                static async getSupportedFormats() { return ['qr_code']; }
                async detect() { return []; }
            };
            window.addEventListener('deviceorientation', (e) => { if (e.alpha === undefined) e.stopImmediatePropagation(); }, true);
        `,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-C05', floor: 'G', type: 'checkpoint', x: 6, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
            ],
            edges: [['G-L22', 'G-C05', 'G', 'open'], ['G-C05', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
                { slug: 'gc05slug1234', checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', node_code: 'G-C05', qr: { x: 6, y: -0.8, z: 1.4, yaw: 90, height: 1.4, width: 0.18 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [
                    { checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' },
                    { checkpoint_code: 'G-C05', label: 'Pillar by the lift', floor_code: 'G', place: 'checkpoint:gc05slug1234' },
                ],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
    });

    assert.deepEqual(result.compassOnly, { view: 90, gyro: false });
    assert.deepEqual(result.switched, { view: 90, gyro: true }, 'the switch to the gyroscope keeps the heading');
    assert.equal(result.magnet, 90, 'a compass pulled 40° does not turn the view');
    assert.equal(result.turned, 120, 'a real 30° turn left turns the view 30°');
    assert.equal(result.afterCode, -90, 'the QR code (facing +y) lines the view up: looking at it is -90°');
    assert.equal(result.learned, result.expectedLearned, 'the learned turn is against the compass');
});

test('In camera mode the counted place does not jump when the step card moves on to the turn', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseCountedPlaceKept() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const place = () => {
            const origin = ar.activeFloorSlice().origin;
            return [Math.round(origin.x * 100) / 100, Math.round(origin.y * 100) / 100];
        };
        ar.setPhase('guiding');
        ar.selectStep(1);
        // Strides counted 8.5 m down the 10 m corridor: 1.5 m before the turn the card shows the turn.
        ar.state.walk.offsetM = 8.5;
        const beforeCard = place();
        ar.updateLiveNavigationFromMallPos(ar.activeFloorSlice().origin);
        const card = [ar.state.stepIndex, get('say').textContent];
        const afterCard = place();
        const offset = ar.state.walk.offsetM;
        // Three more strides go round the corner.
        ar.state.walk.offsetM += 2.16;
        ar.updateLiveNavigationFromMallPos(ar.activeFloorSlice().origin);
        const roundCorner = place();
        document.querySelector('output').textContent = JSON.stringify({ beforeCard, card, afterCard, roundCorner, offset });
    }, {
        headScript: mockCameraScript,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: {
            map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
            floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
            nodes: [
                { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
                { code: 'G-J1', floor: 'G', type: 'junction', x: 10, y: 0, z: 0 },
                { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 10, y: 5, z: 0 },
            ],
            edges: [['G-L22', 'G-J1', 'G', 'open'], ['G-J1', 'G-STYLE', 'G', 'open']],
            qr_codes: [
                { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
            ],
            annotations: [],
            signs: {},
            labels: { 'G-STYLE': 'Style Avenue' },
            places: {
                checkpoints: [{ checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' }],
                shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
                units: [],
                facilities: [],
                end_points: [],
                facility_types: [],
            },
        },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                data: {
                    from: { label: 'Near room 422' },
                    to: [{ place: 'shop:style-avenue', label: 'Style Avenue' }],
                    floors: ['G'],
                    total: { length_m: 15, seconds: 12, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Near room 422.', floor_code: 'G', node_code: 'G-L22', length_m: 0 },
                        { type: 'walk', instruction: 'Walk 10 m.', floor_code: 'G', node_code: 'G-L22', length_m: 10 },
                        { type: 'walk', instruction: 'Turn left and walk 5 m to Style Avenue.', floor_code: 'G', node_code: 'G-J1', length_m: 5 },
                        { type: 'arrive', instruction: 'Arrive at Style Avenue.', floor_code: 'G', node_code: 'G-STYLE', length_m: 0 },
                    ],
                    path: [
                        { floor_code: 'G', node_code: 'G-L22', position: { x: 0, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-J1', position: { x: 10, y: 0, z: 0 } },
                        { floor_code: 'G', node_code: 'G-STYLE', position: { x: 10, y: 5, z: 0 } },
                    ],
                },
            }));
            return true;
        },
    });

    assert.deepEqual(result.beforeCard, [8.5, 0]);
    assert.deepEqual(result.card, [2, 'Turn left and walk 5 m to Style Avenue.'], 'the turn shows 1.5 m before it');
    assert.deepEqual(result.afterCard, [8.5, 0], 'the visitor stays 1.5 m before the corner, not at it');
    assert.equal(result.offset, -1.5, 'counted from the turn, so before it is below zero');
    assert.deepEqual(result.roundCorner, [10, 0.66], 'three strides later the visitor is round the corner');
});

/** One QR code (G-L22, 10 cm wide, facing +x on the map) and a straight route from it, for the wall touch tests. */
const wallTouchData = {
    map: { id: 'map-1', name: 'Niagara City Mall', mall_ref: 'niagara-city-mall' },
    floors: [{ floor_code: 'G', name: 'Ground floor', elevation_m: 0 }],
    nodes: [
        { code: 'G-L22', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
        { code: 'G-STYLE', floor: 'G', type: 'shop_entrance', x: 12, y: 0, z: 0 },
    ],
    edges: [['G-L22', 'G-STYLE', 'G', 'open']],
    qr_codes: [
        { slug: 'gl22slug1234', checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', node_code: 'G-L22', qr: { x: 0, y: 0, z: 1.4, yaw: 0, height: 1.4, width: 0.1 } },
    ],
    annotations: [],
    signs: {},
    labels: { 'G-STYLE': 'Style Avenue' },
    places: {
        checkpoints: [{ checkpoint_code: 'G-L22', label: 'Near room 422', floor_code: 'G', place: 'checkpoint:gl22slug1234' }],
        shops: [{ shop_id: 'style-avenue', name: 'Style Avenue', codes: ['G-08'], place: 'shop:style-avenue' }],
        units: [],
        facilities: [],
        end_points: [],
        facility_types: [],
    },
};

test('Live tracking: a verified QR code offers Connect to Wall; the touch corrects the facing, a failure says why, and a reset drops the line-up', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const result = await visitAr(async function exerciseWallTouch() {
        const get = (id) => document.getElementById(id);
        const visible = (id) => !get(id).hidden;
        const ar = window.ismAr;
        const M = ar.maths;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const round = (value, digits = 1) => Math.round(value * 10 ** digits) / 10 ** digits;

        // The camera 1 m in front of the code, looking straight at it: the QR line-up (code facing WebXR heading -90°).
        const f = 1 / Math.tan(Math.PI / 6);
        const projection = new Float32Array(16);
        Object.assign(projection, { 0: f / 0.75, 5: f, 10: -1.001, 11: -1, 14: -0.1 });
        const eyeCamera = Float64Array.from([1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1.4, 0, 1]);
        const corners = M.codeCorners([0, 1.4, -1], -Math.PI / 2, 0.1).map((corner) => M.projectToNdc(projection, M.invertRigid(eyeCamera), corner));
        const seen = [{ text: 'https://mall.example/malls/niagara-city-mall/map/qr/gl22slug1234', corners }];
        const snapshot = { projection, transform: eyeCamera };
        // A camera at a WebXR heading (degrees) and place.
        const camera = (headingDeg, at) => {
            const yaw = ((headingDeg - 90) * Math.PI) / 180;
            return Float64Array.from([Math.cos(yaw), 0, -Math.sin(yaw), 0, 0, 1, 0, 0, Math.sin(yaw), 0, Math.cos(yaw), 0, at[0], at[1], at[2], 1]);
        };
        const still = { gravity: [0, 9.81, 0], rotation: { alpha: 0, beta: 0, gamma: 0 }, accel: [0, 0, 0], yawTotal: 0 };
        let now = 10000;
        // Walk up to the wall looking into it, cover the camera on it for 1.6 s, then take it away for 0.7 s.
        const touch = (approachDeg, liftDeg) => {
            for (let i = 0; i < 10; i++, now += 50) ar.wallStep({ time: now, pose: camera(approachDeg, [0, 1.4, -0.9]), ...still });
            for (let i = 0; i < 33; i++, now += 50) ar.wallStep({ time: now, pose: null, ...still });
            for (let i = 0; i < 16 && ar.state.wall.calibration; i++, now += 50) ar.wallStep({ time: now, pose: camera(liftDeg, [0, 1.4, -0.5]), ...still });
        };

        ar.state.xr.session = {};
        ar.setPhase('aligning');
        ar.handleXrCodes(seen, snapshot);
        ar.handleXrCodes(seen, snapshot);
        const offer = {
            phase: ar.state.phase,
            panel: visible('wall-panel'), alignPanel: visible('align-panel'),
            eyebrow: get('wall-eyebrow').textContent, title: get('wall-title').textContent, hint: get('wall-hint').textContent,
            connect: visible('wall-connect-btn'), skip: visible('wall-skip-btn'), retry: visible('wall-retry-btn'), cancel: visible('wall-cancel-btn'),
            qrAngle: round((ar.state.xr.frame.angle * 180) / Math.PI), fix: Boolean(ar.state.xr.qrFix), source: ar.state.xr.headingSource,
        };

        // Continue without calibration: guided by the QR code, with Connect to Wall still offered.
        get('wall-skip-btn').click();
        const skipped = { phase: ar.state.phase, panel: visible('wall-panel'), recal: visible('recal-btn'), recalText: get('recal-btn').textContent, source: ar.state.xr.headingSource };

        // Connect to Wall: waiting for the touch.
        get('recal-btn').click();
        const waiting = { phase: ar.state.phase, title: get('wall-title').textContent, status: get('wall-status').textContent, cancel: visible('wall-cancel-btn'), progress: visible('wall-progress') };

        // The real wall faces 5° away from what the small code said.
        touch(95, 95);
        const success = {
            phase: ar.state.phase, toast: get('toast').textContent, source: ar.state.xr.headingSource,
            angle: round((ar.state.xr.frame.angle * 180) / Math.PI), correction: round(ar.state.wall.result.headingCorrectionDeg),
            recalText: get('recal-btn').textContent, calibrated: ar.state.wall.calibratedSlug,
        };
        const calibratedFrame = ar.state.xr.frame;

        // The same code seen again later does not replace the wall's facing with its own.
        ar.state.xr.alignedAt -= 7000;
        const seenAgain = { lined: ar.handleXrCodes(seen, snapshot), kept: ar.state.xr.frame === calibratedFrame };

        // Tracking comes back turned by 10°: not used, and the reason is shown.
        get('recal-btn').click();
        touch(95, 105);
        const moved = {
            phase: ar.state.phase, warn: get('wall-panel').classList.contains('is-warn'),
            title: get('wall-title').textContent, status: get('wall-status').textContent,
            retry: visible('wall-retry-btn'), skip: visible('wall-skip-btn'), connect: visible('wall-connect-btn'),
            kept: ar.state.xr.frame === calibratedFrame,
        };
        get('wall-skip-btn').click();
        const afterFailure = { phase: ar.state.phase, kept: ar.state.xr.frame === calibratedFrame };

        // Darkness alone (a phone lying on a table: not upright) is not a touch.
        get('recal-btn').click();
        for (let i = 0; i < 10; i++, now += 50) ar.wallStep({ time: now, pose: camera(95, [0, 1.4, -0.9]), ...still });
        for (let i = 0; i < 40; i++, now += 50) ar.wallStep({ time: now, pose: null, ...still, gravity: [0, 0, 9.81] });
        const flat = { phase: ar.state.phase, status: get('wall-status').textContent, running: Boolean(ar.state.wall.calibration) };
        get('wall-cancel-btn').click();
        const cancelled = { phase: ar.state.phase, kept: ar.state.xr.frame === calibratedFrame };

        // The tracking frame is reset while the phone is on the wall: the line-up is dropped, scan a QR code again.
        get('recal-btn').click();
        ar.handleTrackingReset();
        const resetPending = ar.state.wall.resetPending;
        ar.wallStep({ time: now, pose: null, reset: true, ...still });
        const reset = {
            pending: resetPending, phase: ar.state.phase, frame: ar.state.xr.frame, fix: ar.state.xr.qrFix,
            toast: get('toast').textContent, hint: get('align-hint').textContent, recal: visible('recal-btn'),
        };
        ar.state.xr.session = null;

        document.querySelector('output').textContent = JSON.stringify({ offer, skipped, waiting, success, seenAgain, moved, afterFailure, flat, cancelled, reset });
    }, {
        headScript: mockCameraScript,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: wallTouchData,
    });

    assert.deepEqual(result.offer, {
        phase: 'verified', panel: true, alignPanel: false,
        eyebrow: 'QR code verified', title: 'Ground floor — Near room 422',
        hint: 'Place the back of your phone flat against the wall at the scanned QR code. Keep your phone upright and hold it still.',
        connect: true, skip: true, retry: false, cancel: false,
        qrAngle: -90, fix: true, source: 'qr',
    });
    assert.deepEqual(result.skipped, { phase: 'guiding', panel: false, recal: true, recalText: 'Connect to Wall', source: 'qr' });
    assert.deepEqual(result.waiting, { phase: 'calibrating', title: 'Phone flat on the wall', status: 'Waiting for wall contact', cancel: true, progress: true });
    assert.deepEqual(result.success, {
        phase: 'guiding', toast: 'Calibration successful. Heading corrected by 5.0°.', source: 'wall',
        angle: -85, correction: 5, recalText: 'Recalibrate', calibrated: 'gl22slug1234',
    });
    assert.deepEqual(result.seenAgain, { lined: false, kept: true });
    assert.deepEqual(result.moved, {
        phase: 'calibrating', warn: true, title: 'Calibration could not be verified',
        status: 'Tracking came back turned by 10.0°, so the result was not used.',
        retry: true, skip: true, connect: false, kept: true,
    });
    assert.deepEqual(result.afterFailure, { phase: 'guiding', kept: true });
    assert.deepEqual(result.flat, { phase: 'calibrating', status: 'Keep your phone upright', running: true });
    assert.deepEqual(result.cancelled, { phase: 'guiding', kept: true });
    assert.deepEqual(result.reset, {
        pending: true, phase: 'aligning', frame: null, fix: null,
        toast: 'Tracking restarted while the phone was on the wall.',
        hint: 'Tracking restarted. Point the camera at a QR code again.', recal: false,
    });
});

test('Camera mode: after a QR code, Connect to Wall turns the view by the touched wall (the camera turning dark plus the sensors)', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const cameraWithCodes = mockCameraScript + `
        window.BarcodeDetector = class {
            static async getSupportedFormats() { return ['qr_code']; }
            async detect() { return []; }
        };
        localStorage.setItem('ism-ar-debug', '1');
    `;
    const result = await visitAr(async function exerciseCameraWallTouch() {
        const get = (id) => document.getElementById(id);
        const ar = window.ismAr;
        const M = ar.maths;
        while (get('hud').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        window.dispatchEvent(Object.assign(new Event('deviceorientation'), { alpha: 30, beta: 90, gamma: 0 }));
        await new Promise((r) => setTimeout(r, 60));

        await ar.handleCameraCodes([{
            rawValue: 'https://mall.example/malls/niagara-city-mall/map/qr/gl22slug1234',
            cornerPoints: [{ x: 200, y: 280 }, { x: 280, y: 280 }, { x: 280, y: 360 }, { x: 200, y: 360 }],
        }], 480, 640, 1000);
        const offered = { phase: ar.state.phase, recal: !get('recal-btn').hidden, text: get('recal-btn').textContent };
        const offsetBefore = ar.state.sensor.mallOffset;

        get('recal-btn').click();
        const started = { phase: ar.state.phase, mode: ar.state.wall.mode };
        // On the wall the gyroscope says the camera looks 4° further left than the QR line-up assumed.
        const onWall = M.deviceCameraBasis(34, 90, 0);
        const away = M.deviceCameraBasis(30, 90, 0);
        const still = { gravity: [0, 9.81, 0], rotation: { alpha: 0, beta: 0, gamma: 0 }, accel: [0, 0, 0] };
        const bright = { mean: 0.45, darkShare: 0.04 };
        const dark = { mean: 0.03, darkShare: 0.97 };
        let now = 5000;
        for (let i = 0; i < 12; i++, now += 50) ar.wallStep({ time: now, pose: null, luma: bright, basis: away, ...still });
        const statusBright = get('wall-status').textContent;
        for (let i = 0; i < 34; i++, now += 50) ar.wallStep({ time: now, pose: null, luma: dark, basis: onWall, ...still });
        for (let i = 0; i < 16 && ar.state.wall.calibration; i++, now += 50) ar.wallStep({ time: now, pose: null, luma: bright, basis: away, ...still });
        const wallHeading = M.wrapAngle(M.basisHeading(onWall) + Math.PI);
        await new Promise((r) => setTimeout(r, 300));
        const debug = { shown: !get('ar-debug').hidden, text: get('ar-debug').textContent };

        document.querySelector('output').textContent = JSON.stringify({
            offered, started, statusBright, debug,
            phase: ar.state.phase, toast: get('toast').textContent,
            offset: Math.round(M.wrapAngle(ar.state.sensor.mallOffset) * 1e6) / 1e6,
            expected: Math.round(M.wrapAngle(0 - wallHeading) * 1e6) / 1e6,
            turnedDeg: Math.round((M.wrapAngle(ar.state.sensor.mallOffset - offsetBefore) * 180) / Math.PI),
        });
    }, {
        headScript: cameraWithCodes,
        config: { to: 'shop:style-avenue', from: 'checkpoint:gl22slug1234' },
        data: wallTouchData,
    });

    assert.deepEqual(result.offered, { phase: 'guiding', recal: true, text: 'Connect to Wall' });
    assert.deepEqual(result.started, { phase: 'calibrating', mode: 'camera' });
    assert.equal(result.statusBright, 'Waiting for wall contact');
    assert.equal(result.phase, 'guiding');
    assert.match(result.toast, /^Calibration successful\. Heading corrected by 4\.0°\.$/);
    assert.equal(result.offset, result.expected, 'the view turns so the touched wall faces the way the map says');
    assert.equal(Math.abs(result.turnedDeg), 4);
    // The hidden diagnostics panel (localStorage ism-ar-debug = 1, or #debug) shows what the line-up is based on.
    assert.equal(result.debug.shown, true);
    assert.match(result.debug.text, /phase guiding · camera mode/);
    assert.match(result.debug.text, /last result camera at gl22slug1234: corrected -4\.0° .* orientation/);
});

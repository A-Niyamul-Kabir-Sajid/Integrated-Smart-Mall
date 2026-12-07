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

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
                }
                : {
                    from: { label: 'Main Entrance' },
                    to: [{ place: 'facility-type:exit', label: 'Nearest exit' }],
                    floors: ['G', 'F1'],
                    total: { length_m: 24, seconds: 20, minutes: 1 },
                    steps: [
                        { type: 'start', instruction: 'Start at Main Entrance.', floor_code: 'G', length_m: 0 },
                        { type: 'walk', instruction: 'Walk 14 m straight ahead.', floor_code: 'G', length_m: 14 },
                        { type: 'walk', instruction: 'Turn right and walk 10 m.', floor_code: 'G', length_m: 10 },
                        { type: 'arrive', instruction: 'Arrive at Nearest exit.', floor_code: 'G', length_m: 0 },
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

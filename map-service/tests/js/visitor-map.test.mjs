import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { existsSync } from 'node:fs';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { promisify } from 'node:util';

const browser = [process.env.CHROME_BIN, 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/chromium', '/usr/bin/google-chrome',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find(path => path && existsSync(path));

/**
 * Serves the embedded map with a two-floor demo map, opens it in the headless browser,
 * runs `exercise` in the page once it loads and returns what that wrote to <output>.
 */
async function visit(exercise, browserArgs = [], options = {}) {
    const root = new URL('../../', import.meta.url);
    const config = {
        lang: 'en',
        origins: [],
        to: [],
        dataUrl: '/data',
        routeUrl: '/route',
        arLinkUrl: '/ar-link',
        ...(options.config || {}),
    };
    const markup = (await readFile(new URL('resources/views/embed/show.blade.php', root), 'utf8'))
        .replace(/<script type="importmap"[\s\S]*?<\/script>/, '')
        .replace('@json($config)', JSON.stringify(config))
        .replaceAll('{{ $map->name }}', options.data?.map?.name || 'Demo')
        .replaceAll("{{ asset('embed/embed.js') }}", '/embed.js')
        .replaceAll("{{ asset('embed/embed.css') }}", '/embed.css')
        .replaceAll("{{ asset('theme/indoor.css') }}", '/indoor.css')
        .replace('<head>', '<head>' + (options.headScript ? `<script>${options.headScript}</script>` : ''))
        .replace('</body>', '<output></output><script>window.onload=' + exercise.toString() + '</script></body>');
    const data = options.data || { map: { name: 'Demo' }, nodes: [], edges: [], floors: [
        { floor_code: 'G', name: 'Ground', model_url: '/floor.glb' }, { floor_code: 'F1', name: 'First' }],
    places: { units: [{ unit_code: 'G-101', place: 'unit:G-101' }], checkpoints: [], facility_types: [], facilities: [] } };
    const js = await readFile(new URL('public/embed/embed.js', root));
    const css = await readFile(new URL('public/embed/embed.css', root));
    const theme = await readFile(new URL('public/theme/indoor.css', root));
    const tinyPng = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
    const server = createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const path = url.pathname;
        if (options.onRequest && options.onRequest(url, res)) return;
        const files = {
            '/': ['text/html', markup],
            '/data': ['application/json', JSON.stringify({ data })],
            '/embed.js': ['text/javascript', js],
            '/embed.css': ['text/css', css],
            '/indoor.css': ['text/css', theme],
            '/plan-g.png': ['image/png', tinyPng],
            '/plan-f1.png': ['image/png', tinyPng],
            ...(options.extraFiles || {}),
        };
        const file = files[path];
        res.writeHead(file ? 200 : 404, { 'Content-Type': file?.[0] || 'text/plain' });
        res.end(file?.[1]);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = await mkdtemp(join(tmpdir(), 'ism-visitor-'));
    try {
        const { stdout } = await promisify(execFile)(browser, ['--headless', '--disable-gpu', '--no-first-run',
            '--disable-extensions', ...browserArgs, '--user-data-dir=' + profile, '--virtual-time-budget=10000', '--dump-dom',
            'http://127.0.0.1:' + server.address().port], { timeout: 45000, windowsHide: true });
        return JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}');
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

async function findAndFallBack() {
    const get = id => document.getElementById(id);
    while (get('app').getAttribute('aria-busy') === 'true') await new Promise(resolve => setTimeout(resolve, 20));
    const search = text => {
        get('search').value = text;
        get('search').dispatchEvent(new Event('input'));
    };
    search('g-101');
    const openOnSearch = !get('directory').hidden;
    get('directory').querySelector('button').click();
    const closedOnPick = get('directory').hidden;
    const chosen = get('to').value;
    search('no matching shop');
    const empty = get('directory').textContent;
    get('model').click();
    while (get('model-status').textContent.startsWith('Loading')) await new Promise(resolve => setTimeout(resolve, 20));
    const fallback = get('model-status').textContent;
    get('floors').lastElementChild.click();
    document.querySelector('output').textContent = JSON.stringify({ openOnSearch, closedOnPick, chosen, empty, fallback, disabled: get('model').disabled, plan: get('scene').hidden, placeholder: get('search').placeholder });
}

async function phoneLayout() {
    const get = id => document.getElementById(id);
    while (get('app').getAttribute('aria-busy') === 'true') await new Promise(resolve => setTimeout(resolve, 20));
    const box = selector => document.querySelector(selector).getBoundingClientRect();
    document.querySelector('output').textContent = JSON.stringify({
        phone: innerWidth <= 640,
        planFirst: box('.canvas-panel').bottom <= box('.sidebar').top,
        zoomButtonsInView: box('.zoom').bottom <= innerHeight,
        planAtLeast300: box('.mapbox').height >= 300,
    });
}

async function zooming() {
    const get = id => document.getElementById(id);
    while (get('app').getAttribute('aria-busy') === 'true') await new Promise(resolve => setTimeout(resolve, 20));
    const svg = get('map');
    const box = svg.getBoundingClientRect();
    // Whole pixels: mouse and wheel events round their position, touch events do not.
    const at = { x: Math.round(box.left + box.width * 0.3), y: Math.round(box.top + box.height * 0.6) };
    const width = () => Number(svg.getAttribute('viewBox').split(' ')[2]);
    // From the whole floor, runs `act` and returns [how many times closer the plan is, how many pixels the place first under `from` ends up from `to`].
    const measure = (act, from = at, to = from) => {
        get('zoom-fit').click();
        const before = width();
        const place = new DOMPoint(from.x, from.y).matrixTransform(svg.getScreenCTM().inverse());
        act();
        const after = new DOMPoint(place.x, place.y).matrixTransform(svg.getScreenCTM());
        return [Math.round((before / width()) * 100) / 100, Math.round(Math.hypot(after.x - to.x, after.y - to.y))];
    };
    const touch = (type, id, point) => svg.dispatchEvent(new PointerEvent(type, { pointerId: id, pointerType: 'touch', isPrimary: id === 2, clientX: point.x, clientY: point.y, bubbles: true }));
    const result = {
        wheel: measure(() => svg.dispatchEvent(new WheelEvent('wheel', { deltaY: -100, clientX: at.x, clientY: at.y, bubbles: true, cancelable: true }))),
        doubleClick: measure(() => svg.dispatchEvent(new MouseEvent('dblclick', { clientX: at.x, clientY: at.y, bubbles: true, cancelable: true }))),
        doubleTap: measure(() => { for (let tap = 0; tap < 2; tap++) { touch('pointerdown', 2, at); touch('pointerup', 2, at); } }),
        // Two fingers 40 px apart spread to 80 px while their midpoint moves 20 px to the right.
        pinch: measure(() => {
            touch('pointerdown', 2, { x: at.x - 20, y: at.y });
            touch('pointerdown', 3, { x: at.x + 20, y: at.y });
            touch('pointermove', 3, { x: at.x + 60, y: at.y });
            touch('pointerup', 3, { x: at.x + 60, y: at.y });
            touch('pointerup', 2, { x: at.x - 20, y: at.y });
        }, at, { x: at.x + 20, y: at.y }),
    };
    get('zoom-fit').click();
    for (let press = 0; press < 40; press++) get('zoom-in').click();
    result.closestMetresAcross = width();
    for (let press = 0; press < 60; press++) get('zoom-out').click();
    result.farthestMetresAcross = width();
    document.querySelector('output').textContent = JSON.stringify(result);
}

test('a visitor can find a destination and keep using the plan after a failed 3D load', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    assert.deepEqual(await visit(findAndFallBack), {
        openOnSearch: true, closedOnPick: true, chosen: 'unit:G-101', empty: 'No matching destinations', fallback: '3D unavailable. Showing the floor plan.', disabled: true, plan: true, placeholder: 'Find a destination',
    });
});

test('on a phone the plan and its zoom buttons come first, before the directory and the route form', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    assert.deepEqual(await visit(phoneLayout, ['--window-size=400,640']), {
        phone: true, planFirst: true, zoomButtonsInView: true, planAtLeast300: true,
    });
});

test('the plan zooms at the pointer by wheel, double click, double tap and pinch, from 2 km down to 3 m across', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    assert.deepEqual(await visit(zooming), {
        wheel: [1.15, 0], doubleClick: [1.8, 0], doubleTap: [1.8, 0], pinch: [2, 0],
        closestMetresAcross: 3, farthestMetresAcross: 2000,
    });
});

test('zero-walkway map renders 2D plans, preserves floor and destination across 2D/3D toggles, and hides AR', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const stubScene = `export async function loadFloorScene(container, url) {
        container.dataset.loadedUrl = url;
        return { mount() {}, route() {}, dispose() {} };
    }`;
    const zeroGraphData = {
        map: { name: 'Zero Graph' },
        nodes: [],
        edges: [],
        floors: [
            { floor_code: 'G', name: 'Ground floor', model_url: '/g.glb', plan: { url: '/plan-g.png', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
            { floor_code: 'F1', name: 'First floor', model_url: '/f1.glb', plan: { url: '/plan-f1.png', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
        ],
        places: { units: [{ unit_code: 'F1-101', place: 'unit:F1-101' }], checkpoints: [], facility_types: [], facilities: [] },
    };

    const result = await visit(async function exerciseZeroGraph() {
        const get = (id) => document.getElementById(id);
        while (get('app').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const gPlanHref = get('map').querySelector('image')?.getAttribute('href');
        const initialSummary = get('summary').textContent;
        const initialArHidden = get('ar').hidden;

        get('to').value = 'unit:F1-101';
        get('floors').children[1].click();
        const f1PlanHref = get('map').querySelector('image')?.getAttribute('href');

        get('model').click();
        while (get('model-status').textContent.startsWith('Loading') || get('scene').hidden) await new Promise((r) => setTimeout(r, 20));
        const in3dFloor = get('floors').children[1].getAttribute('aria-selected');
        const in3dDest = get('to').value;
        const loadedUrl = get('scene').dataset.loadedUrl;

        get('flat').click();
        document.querySelector('output').textContent = JSON.stringify({
            gPlanHref,
            f1PlanHref,
            initialSummary,
            initialArHidden,
            in3dFloor,
            in3dDest,
            loadedUrl,
            backTo2dFloor: get('floors').children[1].getAttribute('aria-selected'),
            backTo2dDest: get('to').value,
            sceneHiddenAfter2d: get('scene').hidden,
        });
    }, [], {
        data: zeroGraphData,
        extraFiles: { '/floor-scene.js': ['text/javascript', stubScene] },
    });

    assert.deepEqual(result, {
        gPlanHref: '/plan-g.png',
        f1PlanHref: '/plan-f1.png',
        initialSummary: 'Directions are not available yet. You can explore the 2D and 3D floor views.',
        initialArHidden: true,
        in3dFloor: 'true',
        in3dDest: 'unit:F1-101',
        loadedUrl: '/f1.glb',
        backTo2dFloor: 'true',
        backTo2dDest: 'unit:F1-101',
        sceneHiddenAfter2d: true,
    });
});

test('AR Navigation button needs only To set, refuses non-Android desktops, and launches Chrome WebAR on Android/WebXR', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const arLinksRequested = [];
    const routeData = {
        map: { name: 'Connected' },
        nodes: [
            { code: 'G-C01', floor: 'G', type: 'checkpoint', x: 0, y: 0, z: 0 },
            { code: 'E-G-101', floor: 'G', type: 'entrance', x: 10, y: 0, z: 0 },
        ],
        edges: [['G-C01', 'E-G-101', 'G', 'open']],
        floors: [{ floor_code: 'G', name: 'Ground floor', model_url: null, plan: { url: '/plan-g.png', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } }],
        places: {
            checkpoints: [{ checkpoint_code: 'G-C01', label: 'Entrance', floor_code: 'G', place: 'checkpoint:abc123' }],
            units: [{ unit_code: 'G-101', place: 'unit:G-101' }, { unit_code: 'G-102', place: 'unit:G-102' }],
            facility_types: [],
            facilities: [],
        },
    };

    // 1. Desktop (non-Android, no WebXR): button is visible; clicking with no To prompts for To;
    //    clicking with To set shows Android WebAR requirement and does NOT request /ar-link.
    const desktopResult = await visit(async function exerciseDesktopAr() {
        const get = (id) => document.getElementById(id);
        while (get('app').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));
        const buttonVisible = !get('ar').hidden;
        let openCalls = 0;
        window.open = () => { openCalls++; return { location: {}, close() {} }; };

        get('ar').click();
        await new Promise((r) => setTimeout(r, 30));
        const noToMessage = get('summary').textContent;

        get('to').value = 'unit:G-101';
        get('to').dispatchEvent(new Event('change'));
        get('ar').click();
        await new Promise((r) => setTimeout(r, 30));
        const desktopMessage = get('summary').textContent;

        document.querySelector('output').textContent = JSON.stringify({ buttonVisible, openCalls, noToMessage, desktopMessage });
    }, [], {
        data: routeData,
        headScript: 'Object.defineProperty(navigator, "xr", { value: undefined, configurable: true });',
        onRequest(url, res) {
            if (url.pathname === '/ar-link') {
                arLinksRequested.push(url.searchParams.toString());
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ data: { url: 'http://127.0.0.1:8100/embed/maps/m1/ar?signature=ok' } }));
                return true;
            }
            return false;
        },
    });

    assert.deepEqual(desktopResult, {
        buttonVisible: true,
        openCalls: 0,
        noToMessage: 'Choose a destination (To) first to start AR navigation.',
        desktopMessage: 'AR navigation is only available in Chrome on an Android phone (WebAR).',
    });
    assert.equal(arLinksRequested.length, 0);

    // 2. Android phone / WebXR AR-capable browser: ONLY To is set (From is empty, no Show route click) -> launches WebAR!
    const androidResult = await visit(async function exerciseAndroidAr() {
        const get = (id) => document.getElementById(id);
        while (get('app').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        await new Promise((r) => setTimeout(r, 40));
        const buttonVisible = !get('ar').hidden;

        get('from').value = '';
        get('to').value = 'unit:G-101';
        get('to').dispatchEvent(new Event('change'));

        let opened = null;
        window.open = () => ({ location: { set href(val) { opened = val; } }, close() {} });
        get('ar').click();
        while (!opened) await new Promise((r) => setTimeout(r, 20));

        document.querySelector('output').textContent = JSON.stringify({ buttonVisible, opened });
    }, [], {
        data: routeData,
        headScript: 'Object.defineProperty(navigator, "xr", { value: { isSessionSupported: async (m) => m === "immersive-ar" }, configurable: true });',
        onRequest(url, res) {
            if (url.pathname === '/ar-link') {
                arLinksRequested.push(url.searchParams.toString());
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ data: { url: 'http://127.0.0.1:8100/embed/maps/m1/ar?signature=ok' } }));
                return true;
            }
            return false;
        },
    });

    assert.deepEqual(androidResult, {
        buttonVisible: true,
        opened: 'http://127.0.0.1:8100/embed/maps/m1/ar?signature=ok',
    });
    assert.equal(arLinksRequested.length, 1);
    assert.match(arLinksRequested[0], /to=unit%3AG-101/);
    assert.doesNotMatch(arLinksRequested[0], /from=/);
});

test('switching back from 3D to 2D automatically fetches and applies updated 2D plan and map title', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    const stubScene = `export async function loadFloorScene(container, url) {
        return { mount() {}, route() {}, dispose() {} };
    }`;
    const v1 = {
        map: { name: 'Lsh45' },
        nodes: [],
        edges: [],
        floors: [
            { floor_code: 'G', name: 'Ground floor', model_url: '/g.glb', plan: { url: '/plan-g.png?v=1', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
            { floor_code: 'F1', name: 'First floor', model_url: '/f1.glb', plan: { url: '/plan-f1.png?v=1', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
        ],
        places: { units: [{ unit_code: 'F1-101', place: 'unit:F1-101' }], checkpoints: [], facility_types: [], facilities: [] },
    };
    const v2 = {
        ...v1,
        map: { name: 'Niagara Grand Atrium' },
        floors: [
            { floor_code: 'G', name: 'Ground floor', model_url: '/g.glb', plan: { url: '/plan-g.png?v=2', width_px: 200, height_px: 100, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
            { floor_code: 'F1', name: 'First floor', model_url: '/f1.glb', plan: { url: '/plan-f1.png?v=2', width_px: 220, height_px: 120, metres_per_pixel: 0.05, world_origin_x_m: -5, world_origin_y_m: 5 } },
        ],
    };
    let fetchCount = 0;

    const result = await visit(async function exerciseAutoSync() {
        const get = (id) => document.getElementById(id);
        while (get('app').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        get('floors').children[1].click();
        get('to').value = 'unit:F1-101';
        const initialHref = get('map').querySelector('image')?.getAttribute('href');
        const initialTitle = document.querySelector('.mast h1').textContent;

        get('model').click();
        while (get('model-status').textContent.startsWith('Loading') || get('scene').hidden) await new Promise((r) => setTimeout(r, 20));

        get('flat').click();
        while (get('map').querySelector('image')?.getAttribute('href') === initialHref) await new Promise((r) => setTimeout(r, 20));

        document.querySelector('output').textContent = JSON.stringify({
            initialHref,
            initialTitle,
            updatedHref: get('map').querySelector('image')?.getAttribute('href'),
            updatedTitle: document.querySelector('.mast h1').textContent,
            keptFloor: get('floors').children[1].getAttribute('aria-selected'),
            keptDest: get('to').value,
        });
    }, [], {
        data: v1,
        extraFiles: { '/floor-scene.js': ['text/javascript', stubScene] },
        onRequest(url, res) {
            if (url.pathname === '/data') {
                fetchCount++;
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ data: fetchCount === 1 ? v1 : v2 }));
                return true;
            }
            return false;
        },
    });

    assert.deepEqual(result, {
        initialHref: '/plan-f1.png?v=1',
        initialTitle: 'Lsh45',
        updatedHref: '/plan-f1.png?v=2',
        updatedTitle: 'Niagara Grand Atrium',
        keptFloor: 'true',
        keptDest: 'unit:F1-101',
    });
});

test('a long floor opens on where the visitor stands, then on the route, and Fit still shows the whole floor', { skip: !browser && 'Set CHROME_BIN' }, async () => {
    // A 200 m corridor: fitted whole it is a thin strip, so the plan opens 30 m around the QR start.
    const corridor = {
        map: { name: 'Corridor' },
        nodes: [
            { code: 'G-C01', floor: 'G', type: 'checkpoint', x: 100, y: 0, z: 0 },
            { code: 'E-G-101', floor: 'G', type: 'entrance', x: 106, y: 0, z: 0 },
            { code: 'E-G-109', floor: 'G', type: 'entrance', x: 160, y: 0, z: 0 },
        ],
        edges: [['G-C01', 'E-G-101', 'G', 'open'], ['E-G-101', 'E-G-109', 'G', 'open']],
        floors: [{ floor_code: 'G', name: 'Ground floor', model_url: null, plan: { url: '/plan-g.png', width_px: 2000, height_px: 200, metres_per_pixel: 0.1, world_origin_x_m: 0, world_origin_y_m: 10 } }],
        places: {
            checkpoints: [{ checkpoint_code: 'G-C01', node_code: 'G-C01', label: 'Information Desk', floor_code: 'G', place: 'checkpoint:abc123' }],
            units: [{ unit_code: 'G-101', place: 'unit:G-101' }, { unit_code: 'G-109', place: 'unit:G-109' }],
            facility_types: [],
            facilities: [],
        },
    };
    const path = (x) => [0, 0, 0].map((zero, index) => ({ floor_code: 'G', node_code: ['G-C01', 'E-G-101', 'E-G-109'][index], position: { x: [100, 106, 160][index], y: 0, z: 0 } })).filter((point) => point.position.x <= x);
    const result = await visit(async function exerciseFocus() {
        const get = (id) => document.getElementById(id);
        while (get('app').getAttribute('aria-busy') === 'true') await new Promise((r) => setTimeout(r, 20));
        const view = () => get('map').getAttribute('viewBox').split(' ').map(Number);
        const opened = view();

        get('to').value = 'unit:G-101';
        get('to').dispatchEvent(new Event('change'));
        while (view().join() === opened.join()) await new Promise((r) => setTimeout(r, 20));
        const shortRoute = view();

        get('to').value = 'unit:G-109';
        get('to').dispatchEvent(new Event('change'));
        while (view().join() === shortRoute.join()) await new Promise((r) => setTimeout(r, 20));
        const longRoute = view();

        get('zoom-fit').click();
        document.querySelector('output').textContent = JSON.stringify({ opened, shortRoute, longRoute, fitted: view() });
    }, [], {
        data: corridor,
        config: { from: 'checkpoint:abc123' },
        onRequest(url, res) {
            if (url.pathname !== '/route') return false;
            const far = url.searchParams.getAll('to[]')[0] === 'unit:G-109';
            const points = path(far ? 160 : 106);
            const length = points[points.length - 1].position.x - 100;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ data: { path: points, floors: ['G'], total: { minutes: 1, length_m: length }, steps: [], from: 'checkpoint:abc123', to: url.searchParams.getAll('to[]'), step_free: false } }));
            return true;
        },
    });

    assert.deepEqual(result, {
        opened: [85, -15, 30, 30],
        shortRoute: [88, -15, 30, 30],
        longRoute: [96, -15, 68, 30],
        fitted: [-12, -22, 224, 44],
    });
});

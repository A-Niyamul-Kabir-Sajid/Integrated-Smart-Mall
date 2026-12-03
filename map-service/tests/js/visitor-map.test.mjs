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
async function visit(exercise, browserArgs = []) {
    const root = new URL('../../', import.meta.url);
    const config = { lang: 'en', origins: [], to: [], dataUrl: '/data' };
    const markup = (await readFile(new URL('resources/views/embed/show.blade.php', root), 'utf8'))
        .replace(/<script type="importmap"[\s\S]*?<\/script>/, '')
        .replace('@json($config)', JSON.stringify(config))
        .replaceAll("{{ asset('embed/embed.js') }}", '/embed.js')
        .replaceAll("{{ asset('embed/embed.css') }}", '/embed.css')
        .replaceAll("{{ asset('theme/indoor.css') }}", '/indoor.css')
        .replace('</body>', '<output></output><script>window.onload=' + exercise.toString() + '</script></body>');
    const data = { map: { name: 'Demo' }, nodes: [], edges: [], floors: [
        { floor_code: 'G', name: 'Ground', model_url: '/floor.glb' }, { floor_code: 'F1', name: 'First' }],
    places: { units: [{ unit_code: 'G-101', place: 'unit:G-101' }], checkpoints: [], facility_types: [], facilities: [] } };
    const js = await readFile(new URL('public/embed/embed.js', root));
    const css = await readFile(new URL('public/embed/embed.css', root));
    const theme = await readFile(new URL('public/theme/indoor.css', root));
    const server = createServer((req, res) => {
        const path = req.url.split('?')[0];
        const files = { '/': ['text/html', markup], '/data': ['application/json', JSON.stringify({ data })],
            '/embed.js': ['text/javascript', js], '/embed.css': ['text/css', css], '/indoor.css': ['text/css', theme] };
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
    get('directory').querySelector('button').click();
    const chosen = get('to').value;
    search('no matching shop');
    const empty = get('directory').textContent;
    get('model').click();
    while (get('model-status').textContent.startsWith('Loading')) await new Promise(resolve => setTimeout(resolve, 20));
    const fallback = get('model-status').textContent;
    get('floors').lastElementChild.click();
    document.querySelector('output').textContent = JSON.stringify({ chosen, empty, fallback, disabled: get('model').disabled, plan: get('scene').hidden, placeholder: get('search').placeholder });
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
        chosen: 'unit:G-101', empty: 'No matching destinations', fallback: '3D unavailable. Showing the floor plan.', disabled: true, plan: true, placeholder: 'Find a destination',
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

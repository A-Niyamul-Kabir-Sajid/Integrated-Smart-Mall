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

async function exercise() {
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

test('a visitor can find a destination and keep using the plan after a failed 3D load', { skip: !browser && 'Set CHROME_BIN' }, async () => {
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
            '--disable-extensions', '--user-data-dir=' + profile, '--virtual-time-budget=10000', '--dump-dom',
            'http://127.0.0.1:' + server.address().port], { timeout: 45000, windowsHide: true });
        assert.deepEqual(JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}'), {
            chosen: 'unit:G-101', empty: 'No matching destinations', fallback: '3D unavailable. Showing the floor plan.', disabled: true, plan: true, placeholder: 'Find a destination',
        });
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
});

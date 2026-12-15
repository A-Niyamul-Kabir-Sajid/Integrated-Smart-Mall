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

const SIGN = 'http://127.0.0.1:8000/malls/demo-mall/map/qr/k3j9x2m1q8wa';
const place = (start, text) => ({ label: text, text, checkpoint_code: 'G-C01', floor_code: 'G', start, set_at: start + '-t', set_at_label: '14:05', map_url: '/malls/demo-mall/map?from=' + encodeURIComponent(start) });
const words = { notSet: 'Not set.', setAt: 'Set at :time', set: 'Set my location', again: 'Scan again', checking: 'Checking…', clearing: 'Clearing…',
    unreachable: 'Could not reach the server.', noCamera: 'No camera here.', cameraDenied: 'Camera refused.', noCodeInPhoto: 'No QR code in the photo.', looking: 'Point the camera…' };

/**
 * Real time, not --virtual-time-budget: under virtual time the fake camera
 * never answers. The card's markup with the hooks the Blade component renders (the PHP
 * feature test checks the component has each of them), the scanner module
 * from resources/js, a stand-in decoder, and a server that plays the
 * Smart Mall app's location endpoint.
 */
async function visit(exercise, { media = 'real' } = {}) {
    const root = new URL('../../', import.meta.url);
    const module = await readFile(new URL('resources/js/location-scanner.js', root));
    const config = { url: '/location', csrf: 'token', location: null, words };
    const card = `<section data-my-location>
<script type="application/json" data-my-location-config>${JSON.stringify(config)}</script>
<p data-location-text>Not set.</p><p data-location-time class="hidden"></p>
<button type="button" data-location-scan><span data-location-scan-label>Set my location</span></button>
<a data-location-map class="hidden" href="#">View on map</a><button type="button" data-location-clear class="hidden">Clear</button>
<p data-location-status></p>
<dialog data-location-dialog><video data-location-video playsinline muted></video><p data-location-dialog-status></p>
<input data-location-photo type="file"><button type="button" data-location-cancel>Cancel</button></dialog></section>`;
    const page = `<!doctype html><html><head><meta charset="utf-8"><style>.hidden{display:none}</style></head><body>${card}<output></output>
<script type="module">
import { mountMyLocation } from '/location-scanner.js';
const realFetch = window.fetch.bind(window);
window.answered = 0;
// A dropped connection, as the browser reports it (a server that hangs up gets the request sent again).
window.fetch = (url, options) => (options && options.body && options.body.includes('"broken"') ? Promise.reject(new TypeError('Failed to fetch')) : realFetch(url, options)).finally(() => { window.answered++; });
let calls = 0;
window.decoded = 0;
const decode = () => (++calls > 3 && window.codeInView ? (window.decoded++, window.codeInView) : null);
const media = ${media === 'none' ? 'null' : 'navigator.mediaDevices'};
window.api = mountMyLocation(document.querySelector('[data-my-location]'), { decode, media });
window.shown = [];
new MutationObserver(() => window.shown.push(document.querySelector('[data-location-text]').textContent)).observe(document.querySelector('[data-location-text]'), { childList: true, characterData: true, subtree: true });
window.events = [];
document.addEventListener('ism:location-changed', (event) => window.events.push(event.detail ? event.detail.start : null));
(${exercise.toString()})()
    .catch((error) => { document.querySelector('output').textContent = JSON.stringify({ error: String(error && error.stack || error) }); })
    .finally(() => realFetch('/finish'));
</script><img src="/hold" alt=""></body></html>`;
    // The server's own record, changed in the order requests arrive, as the session would be.
    let kept = null;
    const asked = [];
    // The page's load event waits for /hold, answered once the page says it is done, so the DOM is read after the exercise.
    let release = () => {};
    const finished = new Promise((resolve) => { release = resolve; });
    const server = createServer(async (req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        if (url.pathname === '/hold') {
            await Promise.race([finished, new Promise((resolve) => setTimeout(resolve, 40000))]);
            res.writeHead(404);
            return res.end();
        }
        if (url.pathname === '/finish') {
            release();
            res.writeHead(204);
            return res.end();
        }
        if (url.pathname === '/location') {
            let body = '';
            for await (const chunk of req) body += chunk;
            const code = body ? JSON.parse(body).code : null;
            asked.push(req.method + (code ? ' ' + code : '') + (req.headers['x-csrf-token'] === 'token' ? '' : ' (no token)'));
            const answer = (status, payload, delay = 0) => setTimeout(() => { res.writeHead(status, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(payload)); }, delay);
            if (req.method === 'GET') return answer(200, { data: kept });
            if (req.method === 'DELETE') { kept = null; return answer(200, { message: 'Your location is cleared.', data: null }); }
            if (code === 'other-mall') return answer(422, { message: 'This QR code belongs to another mall.', reason: 'other_mall', data: kept });
            const found = { [SIGN]: place('checkpoint:k3j9x2m1q8wa', 'Main entrance, floor G'), slow: place('checkpoint:slow', 'Slow place'), fast: place('checkpoint:fast', 'Fast place') }[code];
            if (!found) return answer(422, { message: 'This QR code is not known.', reason: 'unknown', data: kept });
            kept = found;
            return answer(200, { message: `Your location is set to ${found.label}.`, data: found }, code === 'slow' ? 700 : 0);
        }
        const files = { '/': ['text/html', page], '/location-scanner.js': ['text/javascript', module] };
        const file = files[url.pathname];
        res.writeHead(file ? 200 : 404, { 'Content-Type': file?.[0] || 'text/plain' });
        res.end(file?.[1]);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = await mkdtemp(join(tmpdir(), 'ism-location-'));
    try {
        const { stdout } = await promisify(execFile)(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required',
            '--user-data-dir=' + profile, '--dump-dom', 'http://127.0.0.1:' + server.address().port],
        { timeout: 60000, windowsHide: true });
        return { page: JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}'), asked };
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

const skip = !browser && 'no Chrome or Edge found';

test('scanning a sign with the camera sets the place, stops the camera and tells the page', { skip }, async () => {
    const { page, asked } = await visit(async () => {
        const $ = (s) => document.querySelector(s);
        const wait = async (until) => { for (let i = 0; i < 400 && !until(); i++) await new Promise(r => setTimeout(r, 20)); };
        window.codeInView = 'http://127.0.0.1:8000/malls/demo-mall/map/qr/k3j9x2m1q8wa';
        $('[data-location-scan]').click();
        await wait(() => window.api.isCameraOn());
        const cameraOn = window.api.isCameraOn();
        const video = $('[data-location-video]');
        const tracks = () => (video.srcObject ? video.srcObject.getTracks() : []);
        let liveTracks = [];
        await wait(() => { liveTracks = tracks().length ? tracks() : liveTracks; return window.decoded > 0; });
        await wait(() => $('[data-location-text]').textContent.includes('Main entrance'));
        document.querySelector('output').textContent = JSON.stringify({
            cameraOn,
            cameraOff: !window.api.isCameraOn(),
            tracksEnded: liveTracks.length > 0 && liveTracks.every(t => t.readyState === 'ended'),
            dialogClosed: !$('[data-location-dialog]').open,
            text: $('[data-location-text]').textContent,
            time: $('[data-location-time]').textContent,
            timeShown: !$('[data-location-time]').classList.contains('hidden'),
            scanLabel: $('[data-location-scan-label]').textContent,
            mapShown: !$('[data-location-map]').classList.contains('hidden'),
            mapHref: $('[data-location-map]').getAttribute('href'),
            clearShown: !$('[data-location-clear]').classList.contains('hidden'),
            status: $('[data-location-status]').textContent,
            events: window.events,
        });
    });

    assert.equal(page.cameraOn, true);
    assert.equal(page.cameraOff, true);
    assert.equal(page.tracksEnded, true);
    assert.equal(page.dialogClosed, true);
    assert.deepEqual(asked, ['POST ' + SIGN]);
    assert.equal(page.text, 'Main entrance, floor G');
    assert.equal(page.time, 'Set at 14:05');
    assert.equal(page.timeShown, true);
    assert.equal(page.scanLabel, 'Scan again');
    assert.equal(page.mapShown, true);
    assert.equal(page.mapHref, '/malls/demo-mall/map?from=checkpoint%3Ak3j9x2m1q8wa');
    assert.equal(page.clearShown, true);
    assert.equal(page.status, 'Your location is set to Main entrance, floor G.');
    assert.deepEqual(page.events, ['checkpoint:k3j9x2m1q8wa']);
});

test('an older scan that answers late is ignored, and the page then shows what the server kept', { skip }, async () => {
    const { page, asked } = await visit(async () => {
        const wait = async (until) => { for (let i = 0; i < 400 && !until(); i++) await new Promise(r => setTimeout(r, 20)); };
        window.api.submit('slow');
        window.api.submit('fast');
        // Two scans and the follow-up read have answered.
        await wait(() => window.answered >= 3);
        await new Promise(r => setTimeout(r, 100));
        document.querySelector('output').textContent = JSON.stringify({ shown: window.shown, text: document.querySelector('[data-location-text]').textContent, events: window.events });
    });

    assert.deepEqual(asked, ['POST slow', 'POST fast', 'GET']);
    // The slow answer came last but was never shown; the server kept the newer scan.
    assert.ok(!page.shown.includes('Slow place'), JSON.stringify(page.shown));
    assert.equal(page.text, 'Fast place');
    assert.deepEqual(page.events, ['checkpoint:fast']);
});

test('a refused scan says why and keeps the place; a lost connection changes nothing; Clear removes it', { skip }, async () => {
    const { page, asked } = await visit(async () => {
        const $ = (s) => document.querySelector(s);
        const wait = async (until) => { for (let i = 0; i < 400 && !until(); i++) await new Promise(r => setTimeout(r, 20)); };
        const after = async (count) => { await wait(() => window.answered >= count); await new Promise(r => setTimeout(r, 50)); };
        const snap = () => ({ text: $('[data-location-text]').textContent, status: $('[data-location-status]').textContent, map: !$('[data-location-map]').classList.contains('hidden'), clear: !$('[data-location-clear]').classList.contains('hidden'), label: $('[data-location-scan-label]').textContent });
        window.api.submit('http://127.0.0.1:8000/malls/demo-mall/map/qr/k3j9x2m1q8wa');
        await after(1);
        window.api.submit('other-mall');
        await after(2);
        const refused = snap();
        window.api.submit('broken');
        await after(3);
        const lost = snap();
        $('[data-location-clear]').click();
        await after(4);
        const cleared = snap();
        document.querySelector('output').textContent = JSON.stringify({ refused, lost, cleared, events: window.events });
    });

    // The dropped request never reached the server.
    assert.deepEqual(asked, ['POST ' + SIGN, 'POST other-mall', 'DELETE']);
    assert.deepEqual(page.refused, { text: 'Main entrance, floor G', status: 'This QR code belongs to another mall.', map: true, clear: true, label: 'Scan again' });
    assert.deepEqual(page.lost, { text: 'Main entrance, floor G', status: 'Could not reach the server.', map: true, clear: true, label: 'Scan again' });
    assert.deepEqual(page.cleared, { text: 'Not set.', status: 'Your location is cleared.', map: false, clear: false, label: 'Set my location' });
    assert.deepEqual(page.events, ['checkpoint:k3j9x2m1q8wa', null]);
});

test('Cancel lets the camera go, and without a camera the photo is offered', { skip }, async () => {
    const cancelled = await visit(async () => {
        const $ = (s) => document.querySelector(s);
        const wait = async (until) => { for (let i = 0; i < 400 && !until(); i++) await new Promise(r => setTimeout(r, 20)); };
        $('[data-location-scan]').click();
        await wait(() => window.api.isCameraOn());
        const tracks = $('[data-location-video]').srcObject.getTracks();
        const on = window.api.isCameraOn();
        $('[data-location-cancel]').click();
        document.querySelector('output').textContent = JSON.stringify({ on, off: !window.api.isCameraOn(), ended: tracks.every(t => t.readyState === 'ended'), closed: !$('[data-location-dialog]').open, decoded: window.decoded });
    });
    assert.deepEqual(cancelled.page, { on: true, off: true, ended: true, closed: true, decoded: 0 });
    assert.deepEqual(cancelled.asked, []);

    const noCamera = await visit(async () => {
        const $ = (s) => document.querySelector(s);
        $('[data-location-scan]').click();
        await new Promise(r => setTimeout(r, 50));
        document.querySelector('output').textContent = JSON.stringify({ open: $('[data-location-dialog]').open, status: $('[data-location-dialog-status]').textContent, on: window.api.isCameraOn() });
    }, { media: 'none' });
    assert.deepEqual(noCamera.page, { open: true, status: 'No camera here.', on: false });
});

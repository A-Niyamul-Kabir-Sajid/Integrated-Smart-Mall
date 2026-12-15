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

const graph = { status: 'draft', nodes: 9, nodes_without_walkways: 1, floors: [{ floor_code: 'G', name: 'Ground', nodes: 5 }, { floor_code: '1', name: 'First', nodes: 4 }],
    edges_open: 14, edges_closed: 2, connectors: [{ name: 'East Escalator', type: 'escalator' }], qr_codes: 3 };
const route = to => ({ graph, error: null, connectors_used: [{ name: 'East Escalator', type: 'escalator', from_floor: 'G', to_floor: '1' }],
    route: { from: { label: 'Centre G' }, to: [{ label: to }], total: { length_m: 29.8, seconds: 29 }, cost: 'time', step_free: false, floors: ['G', '1'] },
    segments: [
        { from: 'G-C01', to: 'G-X-East-Escalator', floor_code: 'G', to_floor_code: 'G', length_m: 12.4, seconds: 9, step_free: true, connector: null },
        { from: 'G-X-East-Escalator', to: '1-X-East-Escalator', floor_code: 'G', to_floor_code: '1', length_m: 17.4, seconds: 20, step_free: false, connector: { name: 'East Escalator' } },
    ] });
const refusal = { graph, route: null, segments: [], connectors_used: [], error: { reason: 'unreachable', message: 'There is no open route there.',
    explanation: ['From Centre G the routes reach 5 of 9 nodes, on floor G; Shop 1-205 is not among them.', 'No walkway joins the start\'s part of the map to the place; they are separate parts.'] } };

/**
 * The admin tester page around a fake visitors' map in the frame. The frame
 * posts what embed.js posts: a selection, then a route (or an error). The
 * diagnostics for unit:1-205 answer slowly, so a newer route arrives first.
 */
async function visit() {
    const root = new URL('../../', import.meta.url);
    const blade = await readFile(new URL('resources/views/admin/maps/directions.blade.php', root), 'utf8');
    const tester = blade.match(/<div class="directions-test"[\s\S]*?<\/section>\s*<\/div>/)[0]
        .replace(/data-diagnostics-url="[^"]*"/, 'data-diagnostics-url="/diagnostics"')
        .replace(/src="\{\{ \$viewerUrl \}\}"/, 'src="/frame"')
        .replaceAll('{{ $map->name }}', 'Demo');
    const exercise = async () => {
        const get = id => document.getElementById(id);
        const wait = async (until) => { for (let i = 0; i < 300 && !until(); i++) await new Promise(r => setTimeout(r, 20)); };
        const hiddenAtFirst = get('diagnostics').hidden;
        // A message from this page itself (not the frame) is ignored.
        window.postMessage({ source: 'ism-map', type: 'ism-map:selection', from: 'node:G-C01', to: 'unit:EVIL' }, location.origin);
        window.postMessage({ source: 'ism-map', type: 'ism-map:route' }, location.origin);
        get('diagnostics-toggle').click();
        const shownWhenOn = !get('diagnostics').hidden;
        get('directions-viewer').contentWindow.postMessage('go', location.origin);
        await wait(() => document.querySelectorAll('.directions-segments tbody tr').length === 2);
        // The server answers /settled only once the slow, older answer has gone out; then it has had its chance to overwrite the newer one.
        await fetch('/settled');
        await new Promise(r => setTimeout(r, 200));
        const routeText = get('diagnostics-route').textContent;
        const graphText = get('diagnostics-graph').textContent;
        get('directions-viewer').contentWindow.postMessage('unreachable', location.origin);
        await wait(() => get('diagnostics-route').textContent.includes('No route'));
        document.querySelector('output').textContent = JSON.stringify({
            hiddenAtFirst, shownWhenOn, routeText, graphText,
            refusal: get('diagnostics-route').textContent,
            why: [...document.querySelectorAll('.directions-why li')].map(li => li.textContent),
            remembered: localStorage.getItem('ism-directions-diagnostics'),
        });
    };
    const host = `<!doctype html><html><head><meta charset="utf-8"></head><body>${tester}<output></output>
<script src="/directions-test.js"></script><script>window.onload=${exercise.toString()}</script></body></html>`;
    const frame = `<!doctype html><script>
const post = message => parent.postMessage({ source: 'ism-map', ...message }, location.origin);
addEventListener('message', async event => {
    if (event.data === 'go') {
        post({ type: 'ism-map:selection', from: 'node:G-C01', to: 'unit:1-205', step_free: false });
        post({ type: 'ism-map:route' });
        // No timer between: headless virtual time stands still while a request is out, so both must be asked at once.
        post({ type: 'ism-map:selection', from: 'node:G-C01', to: 'unit:1-206', step_free: true });
        post({ type: 'ism-map:route' });
    } else if (event.data === 'unreachable') {
        post({ type: 'ism-map:selection', from: 'node:G-C01', to: 'unit:1-999', step_free: false });
        post({ type: 'ism-map:error' });
    }
});
</script>`;
    const js = await readFile(new URL('public/theme/directions-test.js', root));
    const asked = [];
    let slowSent = () => {};
    const slowDone = new Promise(resolve => { slowSent = resolve; });
    const server = createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        if (url.pathname === '/diagnostics') {
            const to = url.searchParams.getAll('to[]')[0];
            asked.push({ to, stepFree: url.searchParams.get('step_free') });
            const body = to === 'unit:1-999' ? refusal : route(to === 'unit:1-205' ? 'Shop 1-205 (old)' : 'Shop 1-206');
            setTimeout(() => {
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ data: body }));
                if (to === 'unit:1-205') slowSent();
            }, to === 'unit:1-205' ? 600 : 0);
            return;
        }
        if (url.pathname === '/settled') {
            slowDone.then(() => setTimeout(() => { res.writeHead(200); res.end('ok'); }, 100));
            return;
        }
        const files = { '/': ['text/html', host], '/frame': ['text/html', frame], '/directions-test.js': ['text/javascript', js] };
        const file = files[url.pathname];
        res.writeHead(file ? 200 : 404, { 'Content-Type': file?.[0] || 'text/plain' });
        res.end(file?.[1]);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = await mkdtemp(join(tmpdir(), 'ism-directions-'));
    try {
        const { stdout } = await promisify(execFile)(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--user-data-dir=' + profile, '--virtual-time-budget=15000', '--dump-dom', 'http://127.0.0.1:' + server.address().port],
        { timeout: 45000, windowsHide: true });
        return { page: JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}'), asked };
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

test('the tester describes each route from the frame, ignores older answers and other windows, and explains a refusal', { skip: !browser && 'no Chrome or Edge found' }, async () => {
    const { page, asked } = await visit();

    assert.equal(page.hiddenAtFirst, true);
    assert.equal(page.shownWhenOn, true);
    assert.equal(page.remembered, '1');
    // Only the frame's selections were asked about, with step-free passed on.
    assert.deepEqual(asked, [
        { to: 'unit:1-205', stepFree: null },
        { to: 'unit:1-206', stepFree: '1' },
        { to: 'unit:1-999', stepFree: null },
    ]);
    // The slow answer for the older route never replaced the newer one.
    assert.match(page.routeText, /Centre G → Shop 1-206: 29\.8 m, 29 s, by time; floors G, 1\./);
    assert.doesNotMatch(page.routeText, /\(old\)/);
    assert.match(page.routeText, /Takes: East Escalator \(escalator, G → 1\)/);
    assert.match(page.routeText, /2 segments/);
    assert.match(page.routeText, /G → 1.*17\.4 m.*20 s.*no.*East Escalator/);
    assert.match(page.graphText, /draft/);
    assert.match(page.graphText, /9 \(Ground \(G\): 5 · First \(1\): 4\)/);
    assert.match(page.graphText, /14 open, 2 closed/);
    assert.match(page.refusal, /No route.*There is no open route there\. \(unreachable\)/);
    assert.deepEqual(page.why, refusal.error.explanation);
});

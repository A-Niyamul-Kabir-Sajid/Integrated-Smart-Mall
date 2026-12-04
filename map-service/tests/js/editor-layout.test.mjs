// Run with node --test tests/js/editor-layout.test.mjs. Set CHROME_BIN to use another Chromium installation.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { pathToFileURL } from 'node:url';
import { spawnSync } from 'node:child_process';

const browser = [process.env.CHROME_BIN, 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/chromium', '/usr/bin/google-chrome',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find((path) => path && existsSync(path));

function measure() {
    const rectangles = [...document.querySelectorAll('iframe')].map((frame) => {
        const doc = frame.contentDocument;
        const hint = doc.getElementById('hint');
        const point = doc.getElementById('add-point');
        hint.textContent = 'Click the floor at each corner of the path. Click Finish path when done.';
        hint.style.display = 'block';
        point.hidden = false;
        const h = hint.getBoundingClientRect();
        const v = doc.getElementById('views').getBoundingClientRect();
        const panel = doc.getElementById('viewer-sidebar');
        const toggle = doc.getElementById('toggle-sidebar');
        const divider = doc.getElementById('panel-divider');
        const mobile = frame.contentWindow.innerWidth <= 800;
        const dimension = mobile ? 'offsetHeight' : 'offsetWidth';
        const extent = doc.getElementById('app')[dimension];
        const defaultSize = mobile ? extent * 0.7 : Math.min(extent / 2, 720);
        const expanded = Math.abs(panel[dimension] - defaultSize) <= 1;
        divider.dispatchEvent(new KeyboardEvent('keydown', { key: mobile ? 'ArrowDown' : 'ArrowLeft' }));
        const resized = panel[dimension];
        const adjustable = resized < defaultSize - 2;
        toggle.click();
        const hidden = panel[dimension] === 0 && toggle.getAttribute('aria-expanded') === 'false'
            && Math.abs(doc.querySelector('main')[dimension] - extent) <= 1;
        toggle.click();
        const section = point.closest('.panel-section');
        const editor = doc.getElementById('editor');
        editor.hidden = false;
        const done = editor.querySelector('button#annotation-done');
        const doneAvailable = done?.textContent === 'Done' && done.type === 'button' && done.getBoundingClientRect().width > 0;
        editor.hidden = true;
        section.querySelector('summary').click();
        const collapsed = !section.open;
        section.querySelector('summary').click();
        return {
            doneAvailable, expanded, adjustable, hidden, restored: panel[dimension] === resized, toggled: collapsed && section.open,
            width: frame.contentWindow.innerWidth,
            visible: point.getBoundingClientRect().bottom <= frame.contentWindow.innerHeight,
            clear: h.bottom <= v.top || v.bottom <= h.top || h.right <= v.left || v.right <= h.left,
        };
    });
    document.querySelector('output').textContent = JSON.stringify(rectangles);
}

test('dragging point height updates the readout and preview before saving', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const source = readFileSync(new URL('../../public/viewer/point-height.js', import.meta.url), 'utf8');
    const moduleUrl = 'data:text/javascript;base64,' + Buffer.from(source).toString('base64');
    const work = mkdtempSync(join(tmpdir(), 'ism-point-height-'));
    try {
        const page = join(work, 'height.html');
        writeFileSync(page, `<output></output><script type="module">
            import { pointHeightField, setMarkerHeight } from '${moduleUrl}';
            const stem = { scale: {}, position: {} }, head = { position: {} };
            const label = pointHeightField(1.55, false, value => setMarkerHeight(stem, head, value));
            document.body.append(label);
            const slider = label.querySelector('input');
            const values = [slider.type, slider.value];
            for (const metres of [2.2, 0]) {
                slider.value = metres;
                slider.dispatchEvent(new Event('input'));
                values.push([label.querySelector('span').textContent, stem.visible, stem.position.y, head.position.y]);
            }
            const qr = pointHeightField(1.4, true, () => {}).querySelector('input');
            values.push([qr.min, qr.max]);
            document.querySelector('output').textContent = JSON.stringify(values);
        </script>`);
        const run = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--user-data-dir=' + join(work, 'profile'), '--dump-dom', pathToFileURL(page).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        assert.deepEqual(JSON.parse(run.stdout.match(/<output>([^<]+)<\/output>/)[1]), ['range', '1.55',
            ['2.20 m above the floor', true, 1.1, 2.2], ['0.00 m above the floor', false, 0, 0], ['0.2', '3']]);
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
});

test('tool instructions clear the camera controls and Add point is reachable on phones', { skip: !browser && 'Set CHROME_BIN to run the browser layout test' }, () => {
    const viewer = new URL('../../public/viewer/index.html', import.meta.url);
    // Exercise the real markup and styles without fetching the 3D engine or needing a map.
    const markup = readFileSync(viewer, 'utf8').replace(/<script type="(?:module|importmap)"[^>]*>[\s\S]*?<\/script>/gi, '')
        .replace('<head>', '<head><base href="' + new URL('.', viewer).href + '">');
    const work = mkdtempSync(join(tmpdir(), 'ism-viewer-layout-'));
    try {
        const page = join(work, 'measure.html');
        const widths = [320, 390, 1360];
        const frames = widths.map((width) => '<iframe style="border:0;width:' + width + 'px;height:844px" src="viewer.html"></iframe>').join('');
        writeFileSync(join(work, 'viewer.html'), markup);
        writeFileSync(page, frames + '<output></output><script>window.onload = ' + measure.toString() + ';</script>');
        const run = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--allow-file-access-from-files', '--user-data-dir=' + join(work, 'profile'), '--dump-dom', pathToFileURL(page).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        const measured = JSON.parse(run.stdout.match(/<output>(\[[^<]+\])<\/output>/)?.[1] ?? '[]');
        assert.deepEqual(measured, widths.map((width) => ({ doneAvailable: true, expanded: true, adjustable: true, hidden: true, restored: true, toggled: true, width, visible: true, clear: true })));
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
});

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

test('shop sign picker supports keyboard selection, provisional input reveal/validation and empty or failed directory states', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const viewerHtml = readFileSync(new URL('../../public/viewer/index.html', import.meta.url), 'utf8');
    const listsSource = readFileSync(new URL('../../public/viewer/map-lists.js', import.meta.url), 'utf8');
    const listsUrl = 'data:text/javascript;base64,' + Buffer.from(listsSource).toString('base64');
    const work = mkdtempSync(join(tmpdir(), 'ism-shop-picker-'));
    try {
        const page = join(work, 'picker.html');
        const stripped = viewerHtml
            .replace(/<script type="(?:module|importmap)"[^>]*>[\s\S]*?<\/script>/gi, '')
            .replace(/<script src="\.\/sidebar\.js[^"]*"><\/script>/gi, '');
        writeFileSync(page, stripped.replace('</body>', `<output id="test-out"></output><script type="module">
            import * as L from '${listsUrl}';
            const $ = (id) => document.getElementById(id);
            $('editor').hidden = false;
            const directory = [
                { shop_id: 'cafe-1', name: 'Café Example', codes: ['G-101'] },
                { shop_id: 'book-1', name: 'Bookshop Example', codes: ['G-102', 'F1-204'] },
            ];
            const sign = { id: 'ann-0001', kind: 'shop_sign', shop_id: null, shop_name: null, unit_code: null, text: 'Keep Title', subtitle: 'Keep Sub', node_code: 'G-N0002' };
            let forceNew = false;
            const render = (loadState = 'loaded', dir = directory, editorMallId = 'mall-a', error = '') => {
                const res = L.signShopChoices(dir, { annotation: sign, forceNew });
                $('f-shop-select').replaceChildren(...res.options.map((o) => new Option(o.label, o.value)));
                $('f-shop-select').value = res.value;
                $('f-new-unit-block').hidden = res.value !== L.SIGN_SHOP_NEW;
                const notes = L.signShopNotes({ hasService: true, loadState, error, editorMallId, directoryCount: dir.length, annotation: sign, selectedValue: res.value });
                $('f-shop-note').textContent = notes.directoryNote;
                $('f-shop-note').hidden = !notes.directoryNote;
            };
            render();
            const labels = [...$('f-shop-select').options].map((o) => o.textContent);
            // Keyboard choose "+ New (not in mall yet)" -> reveals and focuses provisional input.
            $('f-shop-select').focus();
            $('f-shop-select').value = L.SIGN_SHOP_NEW;
            forceNew = true;
            render();
            $('f-new-unit').focus();
            const newFocused = document.activeElement === $('f-new-unit') && !$('f-new-unit-block').hidden;
            // Invalid provisional code shows problem; valid normalises.
            const invalidMsg = L.unitCodeProblem('bad code!');
            const validNorm = L.normaliseUnitCode(' f1-205 ');
            sign.unit_code = validNorm;
            // Switch to multi-unit directory choice and verify unrelated fields untouched.
            forceNew = false;
            const parsed = L.parseSignShopValue(L.signShopOptionValue('book-1', 'F1-204'));
            sign.shop_id = parsed.shop_id;
            sign.unit_code = parsed.unit_code;
            render();
            const hiddenAfterDir = $('f-new-unit-block').hidden;
            // Failed lookup keeps existing selection and keeps "+ New" available.
            render('error', [], null, 'HTTP 503');
            const failedHasNew = [...$('f-shop-select').options].some((o) => o.value === L.SIGN_SHOP_NEW);
            const failedPreserved = sign.shop_id === 'book-1' && sign.unit_code === 'F1-204' && $('f-shop-select').value === L.SIGN_SHOP_UNAVAILABLE;
            const failedNote = $('f-shop-note').textContent;
            $('test-out').textContent = JSON.stringify({
                labels, newFocused, invalidMsg: Boolean(invalidMsg), validNorm, hiddenAfterDir,
                failedHasNew, failedPreserved, failedNoteHasError: failedNote.includes('HTTP 503'),
                preservedFields: [sign.text, sign.subtitle, sign.node_code],
            });
        </script></body>`));
        const run = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--allow-file-access-from-files', '--user-data-dir=' + join(work, 'profile'), '--dump-dom', pathToFileURL(page).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        const out = JSON.parse(run.stdout.match(/<output id="test-out">([^<]+)<\/output>/)[1]);
        assert.deepEqual(out, {
            labels: ['No shop linked', 'Bookshop Example — G-102', 'Bookshop Example — F1-204', 'Café Example — G-101', '+ New (not in mall yet)'],
            newFocused: true,
            invalidMsg: true,
            validNorm: 'F1-205',
            hiddenAfterDir: true,
            failedHasNew: true,
            failedPreserved: true,
            failedNoteHasError: true,
            preservedFields: ['Keep Title', 'Keep Sub', 'G-N0002'],
        });
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
});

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
    /** Checks to make after the page's observers have run. */
    const later = [];
    const results = [...document.querySelectorAll('iframe')].map((frame) => {
        const doc = frame.contentDocument;
        const win = frame.contentWindow;
        const $ = (id) => doc.getElementById(id);
        const app = $('app');
        const tools = $('tools-panel');
        const inspector = $('inspector-panel');
        const canvas = $('canvas-host');
        const shown = (element) => element.offsetWidth > 0 && element.offsetHeight > 0;
        const hint = $('hint');
        const point = $('add-point');
        hint.textContent = 'Click the floor at each corner of the path. Click Finish path when done.';
        hint.style.display = 'block';
        point.hidden = false;
        // The sections a map from the service shows (the test has no map).
        for (const id of ['edits-section', 'closures-section', 'qr-section', 'shops-section', 'facilities-section', 'displays-section']) $(id).hidden = false;
        win.ismPanels.renderCatalogues(); // the observer would do it after this task
        const mobile = win.innerWidth <= 900;
        const ids = [...doc.querySelectorAll('[id]')].map((element) => element.id);
        const result = {
            width: win.innerWidth,
            uniqueIds: new Set(ids).size === ids.length,
            // The edit form, the new point box and the sign fields have one home: the Inspector's Selected section.
            oneInspector: ['edit-form', 'point-new', 'edit-error', 'editor'].every((id) => $(id).closest('.selection-body') && inspector.contains($(id))),
            toolsSections: [...tools.querySelectorAll(':scope > section')].map((section) => section.id).join(' '),
            inspectorSections: [...inspector.querySelectorAll(':scope > section')].map((section) => section.id).join(' '),
        };
        const pills = (id) => [...$(id).querySelectorAll('button')].map((pill) => pill.textContent);
        // Each panel's head (title, map name, save state, shortcuts) stays whole above its first section.
        const headClear = (panel) => panel.querySelector('.panel-head').getBoundingClientRect().bottom <= panel.querySelector(':scope > section').getBoundingClientRect().top + 0.5;
        result.shortcuts = { tools: pills('tools-catalogue').join(', '), inspector: pills('inspector-catalogue').join(', ') };

        if (!mobile) {
            const before = { tools: tools.offsetWidth, inspector: inspector.offsetWidth, canvas: canvas.offsetWidth };
            result.headsClear = headClear(tools) && headClear(inspector);
            result.defaults = Math.abs(before.tools - win.innerWidth * 0.24) <= 1 && Math.abs(before.inspector - win.innerWidth * 0.26) <= 1;
            // Picking measures the canvas itself: with both panels it starts right of the left panel and its divider.
            result.canvasBetween = Math.abs(canvas.getBoundingClientRect().left - (tools.getBoundingClientRect().right + 10)) <= 1
                && Math.abs(canvas.getBoundingClientRect().right - (inspector.getBoundingClientRect().left - 10)) <= 1;
            $('tools-divider').dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft' }));
            $('inspector-divider').dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
            const resized = { tools: tools.offsetWidth, inspector: inspector.offsetWidth };
            result.resizable = resized.tools < before.tools - 2 && resized.inspector < before.inspector - 2 && canvas.offsetWidth > before.canvas + 4;
            // Collapse each panel: the canvas takes its space and the button says it can show the panel again.
            $('toggle-tools').click();
            const toolsHidden = !shown(tools) && $('toggle-tools').getAttribute('aria-expanded') === 'false' && canvas.offsetWidth >= before.canvas + resized.tools;
            $('toggle-inspector').click();
            const bothHidden = !shown(inspector) && Math.abs(canvas.offsetWidth - win.innerWidth) <= 1;
            const toggles = [$('toggle-tools'), $('toggle-inspector')].map((button) => button.getBoundingClientRect());
            const views = $('views').getBoundingClientRect();
            const overlaps = (a, b) => !(a.bottom <= b.top || b.bottom <= a.top || a.right <= b.left || b.right <= a.left);
            result.reopenReachable = toggles.every((box) => box.width > 0 && !overlaps(box, views));
            $('toggle-tools').click();
            $('toggle-inspector').click();
            result.collapse = toolsHidden && bothHidden && tools.offsetWidth === resized.tools && inspector.offsetWidth === resized.inspector;
            // A shortcut opens its section and scrolls its own panel only.
            const qr = $('qr-section');
            qr.querySelector('.panel-section').open = false;
            const toolsScroll = tools.scrollTop;
            [...$('inspector-catalogue').querySelectorAll('button')].find((pill) => pill.textContent === 'QR codes').click();
            result.shortcutOpens = qr.querySelector('.panel-section').open && tools.scrollTop === toolsScroll && doc.scrollingElement.scrollTop === 0;
            const editor = $('editor');
            editor.hidden = false;
            const done = $('annotation-done');
            const doneShown = done.textContent === 'Done' && done.type === 'button' && done.getBoundingClientRect().width > 0;
            later.push(() => {
                result.doneAvailable = doneShown && app.classList.contains('has-selection');
                editor.hidden = true;
            });
        } else {
            const bar = $('drawer-bar').getBoundingClientRect();
            result.mapFirst = !shown(tools) && !shown(inspector) && bar.bottom === win.innerHeight && bar.height > 40;
            $('drawer-tools').click();
            const toolsOpen = shown(tools) && !shown(inspector) && $('drawer-tools').getAttribute('aria-expanded') === 'true';
            result.headsClear = headClear(tools);
            const drawerTop = tools.getBoundingClientRect().top;
            result.mapStaysVisible = drawerTop >= win.innerHeight * 0.3;
            const reach = point.getBoundingClientRect();
            result.addPointReachable = reach.width > 0 && reach.bottom <= tools.getBoundingClientRect().bottom;
            // While a tool waits for a click on the map, the drawer leaves most of the map free.
            app.classList.add('tool-active');
            result.toolLeavesMap = tools.getBoundingClientRect().top >= win.innerHeight * 0.55;
            app.classList.remove('tool-active');
            $('drawer-inspector').click();
            const swapped = !shown(tools) && shown(inspector) && $('drawer-tools').getAttribute('aria-expanded') === 'false';
            $('drawer-inspector').click();
            result.oneDrawer = toolsOpen && swapped && !shown(inspector);
            // A selection marks the Inspector tab instead of opening it.
            $('edit-form').hidden = false;
            later.push(() => {
                result.selectionDot = app.classList.contains('has-selection') && !shown(inspector);
                $('edit-form').hidden = true;
            });
        }
        return result;
    });
    // The MutationObserver that marks a selection runs after this task: read the results in the next one.
    setTimeout(() => {
        later.forEach((check) => check());
        document.querySelector('output').textContent = JSON.stringify(results);
    }, 0);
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

test('two side panels on desktop and one drawer at a time on phones keep every control in one place', { skip: !browser && 'Set CHROME_BIN to run the browser layout test' }, () => {
    const viewer = new URL('../../public/viewer/index.html', import.meta.url);
    // Exercise the real markup, styles and panel script without fetching the 3D engine or needing a map.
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
            '--allow-file-access-from-files', '--user-data-dir=' + join(work, 'profile'), '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(page).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        const measured = JSON.parse((run.stdout.match(/<output>(\[[^<]+\])<\/output>/)?.[1] ?? '[]').replaceAll('&amp;', '&'));
        const common = {
            uniqueIds: true,
            oneInspector: true,
            toolsSections: 'authoring-tools view-section edits-section closures-section package-section',
            inspectorSections: 'selection-section signs-section qr-section shops-section facilities-section displays-section',
            shortcuts: { tools: 'Add in 3D, View, Points & graph, Closures, Package', inspector: 'Selected, Signs & ads, QR codes, Mall shops, Mall facilities, Mall ads & signs' },
        };
        const phone = (width) => ({ ...common, width, headsClear: true, mapFirst: true, mapStaysVisible: true, addPointReachable: true, toolLeavesMap: true, oneDrawer: true, selectionDot: true });
        assert.deepEqual(measured, [phone(320), phone(390), {
            ...common, width: 1360, headsClear: true, defaults: true, canvasBetween: true, resizable: true, reopenReachable: true, collapse: true, shortcutOpens: true, doneAvailable: true,
        }]);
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
            // At this window's width the Inspector is a drawer: open it, as the administrator would to type.
            $('app').classList.add('drawer-inspector');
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

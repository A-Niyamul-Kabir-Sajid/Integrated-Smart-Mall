// Run with node --test tests/js/maps-table.test.mjs. Set CHROME_BIN to use another Chromium installation.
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

const css = readFileSync(new URL('../../public/theme/indoor.css', import.meta.url), 'utf8');
const adminJs = readFileSync(new URL('../../public/theme/admin.js', import.meta.url), 'utf8');

function fixtureHtml({ reopenedWithError = false } = {}) {
    const map1 = {
        id: '133eef6a-8c8f-463f-bae8-fc6592632674',
        name: 'Lsh45',
        mall_ref: 'niagara-city-mall',
        timezone: 'Asia/Dhaka',
        shop_editor_mall_id: '01a24c63-c05f-71dd-ae7c-ea0bd70741a5',
    };
    const map2 = {
        id: '69bdb371-e04e-4b0a-b3b2-a0a518f283e3',
        name: 'Niagara 2Floor',
        mall_ref: '',
        timezone: '',
        shop_editor_mall_id: '',
    };
    const isErr = reopenedWithError;
    // The Mall list as the Maps page renders it (D-037): No mall, then the known malls.
    const mallOptions = (saved) => ['', 'niagara-city-mall'].map((slug) => `<option value="${slug}"${slug === saved ? ' selected' : ''}>${slug || 'No mall'}</option>`).join('');
    return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>${css}</style>
</head>
<body class="indoor">
<main>
<div class="card">
    <h2>Imported maps</h2>
    <form method="get" action="#search" class="search-form" role="search">
        <input type="search" name="q" value="" placeholder="Search by name, mall or id" aria-label="Search imported maps" data-filter="#map-rows">
        <button type="submit">Search</button>
    </form>
    <div class="table-scroll" role="region" aria-label="Imported maps" tabindex="0">
        <table class="maps-table">
            <thead><tr><th>Name</th><th>Status</th><th>Contents</th><th>Actions</th></tr></thead>
            <tbody id="map-rows">
                <tr class="map-summary-row" data-map-row="${map1.id}" data-search="${map1.name} ${map1.mall_ref} ${map1.id}">
                    <td>
                        <div class="map-name">${map1.name}</div>
                        <div class="map-id-wrap"><code class="map-id">${map1.id}</code></div>
                    </td>
                    <td><span class="badge ok">published</span></td>
                    <td class="muted contents">floors <b>G</b></td>
                    <td class="actions">
                        <a class="button primary" href="#editor-1">Open 3D editor</a>
                        <button type="button" class="map-edit-toggle" aria-expanded="false" aria-controls="map-editor-${map1.id}" aria-label="Edit ${map1.name}" data-map-edit-toggle="${map1.id}">Edit</button>
                    </td>
                </tr>
                <tr class="map-editor-row" id="map-editor-${map1.id}" data-detail-for="${map1.id}" hidden>
                    <td colspan="4">
                        <div class="map-editor-panel" role="region" aria-labelledby="map-editor-heading-${map1.id}">
                            <div class="map-editor-head">
                                <h3 id="map-editor-heading-${map1.id}" tabindex="-1">Edit ${map1.name}</h3>
                                <div class="map-editor-meta">Map ID <code class="map-id">${map1.id}</code></div>
                            </div>
                            <form method="post" action="#save-1" class="map-settings-form" data-map-settings-form="${map1.id}">
                                <input type="hidden" name="q" value="" data-sync-search>
                                <div class="map-settings-grid">
                                    <div class="map-field">
                                        <label for="map-name-${map1.id}">Map name</label>
                                        <input type="text" id="map-name-${map1.id}" name="name" value="${map1.name}" data-saved-value="${map1.name}">
                                    </div>
                                    <div class="map-field">
                                        <label for="map-mall-${map1.id}">Mall</label>
                                        <select id="map-mall-${map1.id}" name="mall_ref" data-saved-value="${map1.mall_ref}">${mallOptions(map1.mall_ref)}</select>
                                    </div>
                                    <div class="map-field">
                                        <label for="map-timezone-${map1.id}">Time zone</label>
                                        <input type="text" id="map-timezone-${map1.id}" name="timezone" value="${map1.timezone}" data-saved-value="${map1.timezone}">
                                    </div>
                                    <div class="map-field">
                                        <label for="map-shop-editor-${map1.id}">Shop editor mall ID</label>
                                        <input type="text" id="map-shop-editor-${map1.id}" name="shop_editor_mall_id" class="mono-input" value="${map1.shop_editor_mall_id}" data-saved-value="${map1.shop_editor_mall_id}">
                                    </div>
                                </div>
                                <div class="map-settings-actions">
                                    <button type="submit" class="primary">Save changes</button>
                                    <button type="button" data-map-edit-cancel="${map1.id}">Cancel</button>
                                </div>
                            </form>
                            <div class="map-secondary-actions">
                                <div class="map-secondary-links">
                                    <a class="button" href="#qr-1">QR codes</a>
                                    <a class="button" href="#closures-1">Closures</a>
                                </div>
                                <div class="map-lifecycle-actions">
                                    <form method="post" action="#status-1" class="inline"><button type="submit">Unpublish</button></form>
                                    <form method="post" action="#delete-1" class="inline" data-confirm="Delete Lsh45?"><button class="danger" type="submit">Delete</button></form>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>

                <tr class="map-summary-row${isErr ? ' is-expanded' : ''}" data-map-row="${map2.id}" data-search="${map2.name} ${map2.id}">
                    <td>
                        <div class="map-name">${map2.name}</div>
                        <div class="map-id-wrap"><code class="map-id">${map2.id}</code></div>
                    </td>
                    <td><span class="badge off">draft</span><div class="muted"><span class="warn">No mall</span></div></td>
                    <td class="muted contents">floors <b>G, F1</b></td>
                    <td class="actions">
                        <a class="button primary" href="#editor-2">Open 3D editor</a>
                        <button type="button" class="map-edit-toggle${isErr ? ' active' : ''}" aria-expanded="${isErr ? 'true' : 'false'}" aria-controls="map-editor-${map2.id}" aria-label="Edit ${map2.name}" data-map-edit-toggle="${map2.id}">Edit</button>
                    </td>
                </tr>
                <tr class="map-editor-row" id="map-editor-${map2.id}" data-detail-for="${map2.id}"${isErr ? '' : ' hidden'}>
                    <td colspan="4">
                        <div class="map-editor-panel" role="region" aria-labelledby="map-editor-heading-${map2.id}">
                            <div class="map-editor-head">
                                <h3 id="map-editor-heading-${map2.id}" tabindex="-1">Edit ${map2.name}</h3>
                                <div class="map-editor-meta">Map ID <code class="map-id">${map2.id}</code></div>
                            </div>
                            <form method="post" action="#save-2" class="map-settings-form" data-map-settings-form="${map2.id}">
                                <input type="hidden" name="q" value="" data-sync-search>
                                <div class="map-settings-grid">
                                    <div class="map-field">
                                        <label for="map-name-${map2.id}">Map name</label>
                                        <input type="text" id="map-name-${map2.id}" name="name" value="${isErr ? 'Attempted Name' : map2.name}" data-saved-value="${map2.name}">
                                    </div>
                                    <div class="map-field">
                                        <label for="map-mall-${map2.id}">Mall</label>
                                        <select id="map-mall-${map2.id}" name="mall_ref" data-saved-value="${map2.mall_ref}">${mallOptions(map2.mall_ref)}</select>
                                    </div>
                                    <div class="map-field${isErr ? ' has-error' : ''}">
                                        <label for="map-timezone-${map2.id}">Time zone</label>
                                        <input type="text" id="map-timezone-${map2.id}" name="timezone" value="${isErr ? 'Mars/Olympus' : map2.timezone}" data-saved-value="${map2.timezone}"${isErr ? ` aria-invalid="true" aria-describedby="map-timezone-hint-${map2.id} map-timezone-error-${map2.id}"` : ` aria-describedby="map-timezone-hint-${map2.id}"`}>
                                        <p class="field-hint" id="map-timezone-hint-${map2.id}">Inheriting service default (Asia/Dhaka (default)).</p>
                                        ${isErr ? `<p class="field-error" id="map-timezone-error-${map2.id}" role="alert">The timezone field must be a valid timezone.</p>` : ''}
                                    </div>
                                    <div class="map-field">
                                        <label for="map-shop-editor-${map2.id}">Shop editor mall ID</label>
                                        <input type="text" id="map-shop-editor-${map2.id}" name="shop_editor_mall_id" class="mono-input" value="${map2.shop_editor_mall_id}" data-saved-value="${map2.shop_editor_mall_id}">
                                    </div>
                                </div>
                                <div class="map-settings-actions">
                                    <button type="submit" class="primary">Save changes</button>
                                    <button type="button" data-map-edit-cancel="${map2.id}">Cancel</button>
                                </div>
                            </form>
                            <div class="map-secondary-actions">
                                <div class="map-secondary-links">
                                    <a class="button" href="#qr-2">QR codes</a>
                                    <a class="button" href="#closures-2">Closures</a>
                                </div>
                                <div class="map-lifecycle-actions">
                                    <form method="post" action="#status-2" class="inline"><button type="submit" id="publish-2">Publish</button></form>
                                    <form method="post" action="#delete-2" class="inline" data-confirm="Delete Niagara 2Floor?"><button class="danger" type="submit" id="delete-2">Delete</button></form>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
</main>
<script>${adminJs}</script>
</body>
</html>`;
}

function runBrowserScript(html, script, width = 1360) {
    const work = mkdtempSync(join(tmpdir(), 'ism-maps-table-'));
    try {
        writeFileSync(join(work, 'page.html'), html);
        const runner = join(work, 'runner.html');
        writeFileSync(runner, `<iframe style="border:0;width:${width}px;height:900px" src="page.html"></iframe><output></output>
            <script>
                window.onload = function () {
                    var frame = document.querySelector('iframe');
                    var result = (${script.toString()})(frame.contentDocument, frame.contentWindow);
                    document.querySelector('output').textContent = JSON.stringify(result);
                };
            </script>`);
        const run = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--allow-file-access-from-files', '--user-data-dir=' + join(work, 'profile'), '--dump-dom', pathToFileURL(runner).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        const match = run.stdout.match(/<output>([^<]+)<\/output>/);
        assert.ok(match, 'Browser did not render output');
        return JSON.parse(match[1]);
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

test('expandable row editor toggles, cancels, filters, isolates secondary actions, and adapts across desktop and mobile', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const scenario = (doc, win) => {
        const id1 = '133eef6a-8c8f-463f-bae8-fc6592632674';
        const id2 = '69bdb371-e04e-4b0a-b3b2-a0a518f283e3';
        const toggle1 = doc.querySelector(`[data-map-edit-toggle="${id1}"]`);
        const toggle2 = doc.querySelector(`[data-map-edit-toggle="${id2}"]`);
        const detail1 = doc.getElementById(`map-editor-${id1}`);
        const detail2 = doc.getElementById(`map-editor-${id2}`);
        const summary2 = doc.querySelector(`tr[data-map-row="${id2}"]`);
        const form2 = doc.querySelector(`[data-map-settings-form="${id2}"]`);
        const name2 = doc.getElementById(`map-name-${id2}`);
        const mall2 = doc.getElementById(`map-mall-${id2}`);
        const cancel2 = doc.querySelector(`[data-map-edit-cancel="${id2}"]`);
        const search = doc.querySelector('input[data-filter]');

        let settingsSubmits = 0;
        form2.addEventListener('submit', (e) => { settingsSubmits++; e.preventDefault(); });
        let statusSubmits = 0;
        doc.querySelector('form[action="#status-2"]').addEventListener('submit', (e) => { statusSubmits++; e.preventDefault(); });

        // 1. Collapsed state: panels hidden and zero height (not tabbable).
        const collapsedHidden = detail1.hidden && detail2.hidden && detail2.getBoundingClientRect().height === 0;

        // 2. Click Edit on Map 2: expands directly under Map 2, focuses first input, Map 1 stays collapsed.
        toggle2.click();
        const expanded = !detail2.hidden && detail1.hidden && toggle2.getAttribute('aria-expanded') === 'true'
            && toggle1.getAttribute('aria-expanded') === 'false'
            && doc.activeElement === name2;

        // Layout check: 2 columns on desktop (> 720px), 1 column on narrow screens (<= 720px), inputs fit panel.
        const nameRect = name2.getBoundingClientRect();
        const mallRect = mall2.getBoundingClientRect();
        const panelRect = detail2.querySelector('.map-editor-panel').getBoundingClientRect();
        const twoColsDesktop = win.innerWidth > 720 ? Math.abs(nameRect.top - mallRect.top) < 5 && mallRect.left > nameRect.right : true;
        const oneColMobile = win.innerWidth <= 720 ? mallRect.top > nameRect.bottom : true;
        const inputsFit = nameRect.right <= panelRect.right + 1 && mallRect.right <= panelRect.right + 1;

        // 3. Filtering while Map 2 is open hides Map 2 AND its expanded panel, and syncs hidden search input.
        search.value = 'Lsh45';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const hiddenByFilter = summary2.hidden && detail2.hidden && form2.querySelector('input[data-sync-search]').value === 'Lsh45';

        // Clearing filter brings Map 2 and its open panel back.
        search.value = '';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const restoredAfterFilter = !summary2.hidden && !detail2.hidden;

        // 4. Secondary action inside open panel does NOT submit the settings form.
        name2.value = 'Unsaved Edit';
        mall2.value = 'niagara-city-mall';
        doc.getElementById('publish-2').click();
        const secondaryIsolated = statusSubmits === 1 && settingsSubmits === 0;

        // 5. Cancel restores saved values, collapses panel, returns focus to Map 2's Edit button, no submit.
        cancel2.click();
        const cancelled = detail2.hidden && toggle2.getAttribute('aria-expanded') === 'false'
            && name2.value === 'Niagara 2Floor' && mall2.value === ''
            && doc.activeElement === toggle2 && settingsSubmits === 0;

        return {
            width: win.innerWidth,
            collapsedHidden,
            expanded,
            twoColsDesktop,
            oneColMobile,
            inputsFit,
            hiddenByFilter,
            restoredAfterFilter,
            secondaryIsolated,
            cancelled,
        };
    };

    for (const width of [1360, 390]) {
        const res = runBrowserScript(fixtureHtml(), scenario, width);
        assert.deepEqual(res, {
            width,
            collapsedHidden: true,
            expanded: true,
            twoColsDesktop: true,
            oneColMobile: true,
            inputsFit: true,
            hiddenByFilter: true,
            restoredAfterFilter: true,
            secondaryIsolated: true,
            cancelled: true,
        });
    }
});

test('reopened panel after failed validation focuses the first invalid field and Cancel clears errors and restores saved values', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const scenario = (doc) => {
        const id2 = '69bdb371-e04e-4b0a-b3b2-a0a518f283e3';
        const toggle2 = doc.querySelector(`[data-map-edit-toggle="${id2}"]`);
        const detail2 = doc.getElementById(`map-editor-${id2}`);
        const name2 = doc.getElementById(`map-name-${id2}`);
        const tz2 = doc.getElementById(`map-timezone-${id2}`);
        const cancel2 = doc.querySelector(`[data-map-edit-cancel="${id2}"]`);

        const focusedInvalid = !detail2.hidden && doc.activeElement === tz2 && tz2.getAttribute('aria-invalid') === 'true';

        cancel2.click();
        return {
            focusedInvalid,
            collapsed: detail2.hidden && toggle2.getAttribute('aria-expanded') === 'false',
            restoredName: name2.value,
            restoredTz: tz2.value,
            errorCleared: tz2.getAttribute('aria-invalid') === null && detail2.querySelectorAll('.field-error').length === 0,
            hintKept: tz2.getAttribute('aria-describedby') === `map-timezone-hint-${id2}`,
            focusReturned: doc.activeElement === toggle2,
        };
    };

    const res = runBrowserScript(fixtureHtml({ reopenedWithError: true }), scenario, 1360);
    assert.deepEqual(res, {
        focusedInvalid: true,
        collapsed: true,
        restoredName: 'Niagara 2Floor',
        restoredTz: '',
        errorCleared: true,
        hintKept: true,
        focusReturned: true,
    });
});

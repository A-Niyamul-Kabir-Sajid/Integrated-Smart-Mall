// Run with node --test tests/js/api-keys-form.test.mjs. Set CHROME_BIN to use another Chromium installation.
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

const indoorCss = readFileSync(new URL('../../public/theme/indoor.css', import.meta.url), 'utf8');
const adminJs = readFileSync(new URL('../../public/theme/admin.js', import.meta.url), 'utf8');
const blade = readFileSync(new URL('../../resources/views/admin/api-keys/index.blade.php', import.meta.url), 'utf8');
const scopedCss = blade.match(/<style>([\s\S]*?)<\/style>/)?.[1] ?? '';

function fixtureHtml() {
    const fakeKey = 'ism_0123456789abcdefghijklmnopqrstuvwxyzABCD';
    return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>${indoorCss}\n${scopedCss}</style>
</head>
<body class="indoor">
<main>
<div class="card ak-new-key-card" id="new-key-card">
    <h2>Your new key</h2>
    <div class="new-key">
        <code class="key copy" id="new-key-value" role="button" tabindex="0" data-copy="${fakeKey}" data-copied="API key copied to clipboard." data-copy-fail="Select and copy manually" data-copy-status="#new-key-copy-status" data-copy-target="#new-key-value">${fakeKey}</code>
        <button type="button" class="ak-copy-icon-btn ak-copy-icon-btn--primary" id="copy-new-key-button" aria-label="Copy API key" title="Copy API key" data-copy="${fakeKey}" data-copied="API key copied to clipboard." data-copy-fail="Select and copy manually" data-copy-status="#new-key-copy-status" data-copy-target="#new-key-value"><svg class="icon"><use href="#copy"></use></svg></button>
    </div>
    <p class="ak-copy-status muted" id="new-key-copy-status" role="status" aria-live="polite"></p>
</div>

<div class="card">
    <h2>Create a key</h2>
    <form method="post" action="#store" class="ak-form" id="create-key" data-mall-id-scope>
        <input type="hidden" name="_create_key" value="1">
        <div class="ak-row-two">
            <div class="ak-field">
                <label for="create-key-name">Recipient name</label>
                <input type="text" id="create-key-name" name="name" value="" required placeholder="e.g. Niagara City Mall">
            </div>
            <div class="ak-field">
                <label for="create-key-expires">Expires after (days)</label>
                <input type="number" id="create-key-expires" name="expires_in_days" value="" min="1" max="3650" placeholder="Optional">
                <p class="ak-hint">Leave empty to create a key with no expiry.</p>
            </div>
        </div>

        <fieldset class="ak-section">
            <legend>Maps this key can use</legend>
            <input type="search" class="ak-map-search" placeholder="Search maps" aria-label="Search maps this key can use" data-filter="#new-key-maps">
            <div class="ak-map-picks" id="new-key-maps">
                <label class="ak-map-row" data-search="Lsh45 niagara-city-mall 133eef6a-8c8f-463f-bae8-fc6592632674">
                    <input type="checkbox" name="maps[]" value="map-1">
                    <span class="ak-map-name">Lsh45</span>
                    <span class="badge off">Draft</span>
                    <span class="ak-map-slug">niagara-city-mall</span>
                </label>
                <label class="ak-map-row" data-search="Niagara Very Long Annex Floor Name west-wing-extended-slug 69bdb371-e04e-4b0a-b3b2-a0a518f283e3">
                    <input type="checkbox" name="maps[]" value="map-2">
                    <span class="ak-map-name">Niagara Very Long Annex Floor Name</span>
                    <span class="badge ok">Published</span>
                    <span class="ak-map-slug">west-wing-extended-slug</span>
                </label>
                <p class="ak-map-empty muted" data-filter-empty hidden>No maps match your search.</p>
            </div>
        </fieldset>

        <fieldset class="ak-section">
            <legend>Permissions</legend>
            <div class="ak-perm-list">
                <label class="ak-perm-row">
                    <input type="checkbox" name="abilities[]" value="maps:read" data-create-ability="maps:read" data-ability-box="maps:read" checked>
                    <span class="ak-perm-body"><span class="ak-perm-head"><span class="ak-perm-title">Read maps</span><code>maps:read</code></span><span class="ak-perm-desc">View published maps and their contents.</span></span>
                </label>
                <label class="ak-perm-row">
                    <input type="checkbox" name="abilities[]" value="annotations:write" data-create-ability="annotations:write" data-ability-box="annotations:write">
                    <span class="ak-perm-body"><span class="ak-perm-head"><span class="ak-perm-title">Manage signs and advertisements</span><code>annotations:write</code></span><span class="ak-perm-desc">Directly edit annotations via API.</span></span>
                </label>
                <label class="ak-perm-row">
                    <input type="checkbox" name="abilities[]" value="shops:sync" data-create-ability="shops:sync" data-ability-box="shops:sync" data-requires-mall-id="true">
                    <span class="ak-perm-body"><span class="ak-perm-head"><span class="ak-perm-title">Sync mall shops</span><code>shops:sync</code></span><span class="ak-perm-desc">Sync mall shops onto maps.</span></span>
                </label>
                <label class="ak-perm-row">
                    <input type="checkbox" name="abilities[]" value="displays:sync" data-create-ability="displays:sync" data-ability-box="displays:sync" data-requires-mall-id="true">
                    <span class="ak-perm-body"><span class="ak-perm-head"><span class="ak-perm-title">Sync mall displays</span><code>displays:sync</code></span><span class="ak-perm-desc">Sync directory ads and signs onto maps.</span></span>
                </label>
            </div>

            <div class="ak-field ak-mall-id-box">
                <div class="ak-label-row">
                    <label for="create-key-mall-id">Smart Mall mall ID</label>
                    <span class="badge off" id="create-key-mall-id-req" data-mall-id-badge>Optional for selected permissions</span>
                </div>
                <input type="text" id="create-key-mall-id" name="mall_id" class="ak-mono-input" data-mall-id-input value="" maxlength="64" placeholder="Full mall ID">
            </div>
        </fieldset>

        <div class="ak-section">
            <div class="ak-field">
                <label for="create-key-origins">Allowed embed sites</label>
                <textarea id="create-key-origins" name="allowed_origins" rows="3">http://127.0.0.1:8000</textarea>
            </div>
        </div>

        <div class="ak-footer">
            <button class="primary" type="submit">Create key</button>
        </div>
    </form>
</div>
</main>
<script>${adminJs}</script>
</body>
</html>`;
}

function runBrowserScript(html, script, width = 1360) {
    const work = mkdtempSync(join(tmpdir(), 'ism-api-keys-form-'));
    try {
        writeFileSync(join(work, 'page.html'), html);
        const runner = join(work, 'runner.html');
        writeFileSync(runner, `<iframe style="border:0;width:${width}px;height:1200px" src="page.html"></iframe><output></output>
            <script>
                window.onload = async function () {
                    var frame = document.querySelector('iframe');
                    var result = await (${script.toString()})(frame.contentDocument, frame.contentWindow);
                    document.querySelector('output').textContent = JSON.stringify(result);
                };
            </script>`);
        const run = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--allow-file-access-from-files', '--virtual-time-budget=2000', '--user-data-dir=' + join(work, 'profile'), '--dump-dom', pathToFileURL(runner).href],
        { windowsHide: true, encoding: 'utf8', timeout: 30000 });
        assert.equal(run.status, 0, run.error?.message || run.stderr);
        const match = run.stdout.match(/<output>([^<]+)<\/output>/);
        assert.ok(match, 'Browser did not render output');
        return JSON.parse(match[1]);
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

test('Create a key layout, map search preserving selections, mall ID indicator, and full-key copy (text, icon, keyboard, failure) work at desktop and mobile widths', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const scenario = async (doc, win) => {
        const form = doc.getElementById('create-key');
        const nameInput = doc.getElementById('create-key-name');
        const expInput = doc.getElementById('create-key-expires');
        const mallInput = doc.getElementById('create-key-mall-id');
        const mallBadge = doc.getElementById('create-key-mall-id-req');
        const search = form.querySelector('input[data-filter="#new-key-maps"]');
        const empty = form.querySelector('[data-filter-empty]');
        const mapRows = [...form.querySelectorAll('.ak-map-row')];
        const cardRect = form.closest('.card').getBoundingClientRect();

        // 1. Top row alignment: top-aligned side-by-side on desktop, stacked on mobile.
        const nameRect = nameInput.getBoundingClientRect();
        const expRect = expInput.getBoundingClientRect();
        const topRowDesktop = win.innerWidth > 720 ? Math.abs(nameRect.top - expRect.top) < 4 && expRect.left > nameRect.right : true;
        const topRowMobile = win.innerWidth <= 720 ? expRect.top > nameRect.bottom : true;

        // 2. Clicking map labels toggles checkboxes, and filtering preserves checked maps + shows empty state.
        mapRows[0].click();
        mapRows[1].click();
        search.value = 'Lsh45';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const filteredOneVisible = !mapRows[0].hidden && mapRows[1].hidden && empty.hidden;
        const keptWhileFiltered = new FormData(form).getAll('maps[]');

        search.value = 'nothing-matches-this';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const emptyStateVisible = mapRows[0].hidden && mapRows[1].hidden && !empty.hidden;
        const keptWhileEmpty = new FormData(form).getAll('maps[]');

        search.value = '';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const restoredAllMaps = !mapRows[0].hidden && !mapRows[1].hidden && empty.hidden;

        // 3. Mall ID requirement updates on mall-scoped permissions without clearing an already entered UUID.
        const uuid = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        mallInput.value = uuid;
        const annBox = form.querySelector('input[value="annotations:write"]');
        const shopsBox = form.querySelector('input[value="shops:sync"]');
        const displaysBox = form.querySelector('input[value="displays:sync"]');

        annBox.closest('label').click();
        const notRequiredForAnnotations = !mallInput.required && mallBadge.textContent.includes('Optional');

        shopsBox.closest('label').click();
        displaysBox.closest('label').click();
        const requiredForSync = mallInput.required && mallBadge.textContent === 'Required for shops:sync, displays:sync' && mallInput.value === uuid;

        shopsBox.closest('label').click();
        displaysBox.closest('label').click();
        const preservedAfterUncheck = !mallInput.required && mallInput.value === uuid;

        // 4. Inputs and key card fit inside card bounds without horizontal overflow.
        const mallRect = mallInput.getBoundingClientRect();
        const noOverflow = mallRect.right <= cardRect.right + 1 && doc.documentElement.scrollWidth <= win.innerWidth + 1;

        // 5. Full API key copy: failure selects key & shows "Select and copy manually";
        //    clicking icon, clicking text, and pressing Enter on text all copy exact full key.
        const keyText = doc.getElementById('new-key-value');
        const copyBtn = doc.getElementById('copy-new-key-button');
        const statusEl = doc.getElementById('new-key-copy-status');
        let copiedText = null;

        const iconAccessibleName = copyBtn.getAttribute('aria-label') === 'Copy API key';

        Object.defineProperty(win.navigator, 'clipboard', {
            configurable: true,
            value: { writeText: () => Promise.reject(new Error('denied')) },
        });
        doc.execCommand = () => false;
        copyBtn.click();
        await new Promise((r) => setTimeout(r, 20));
        const failHandled = !copyBtn.classList.contains('copied')
            && statusEl.classList.contains('is-fail')
            && statusEl.textContent === 'Select and copy manually'
            && win.getSelection().toString() === copyBtn.dataset.copy;

        Object.defineProperty(win.navigator, 'clipboard', {
            configurable: true,
            value: { writeText: (t) => { copiedText = t; return Promise.resolve(); } },
        });
        copyBtn.click();
        await new Promise((r) => setTimeout(r, 20));
        const iconSuccess = copiedText === copyBtn.dataset.copy
            && copyBtn.classList.contains('copied')
            && statusEl.classList.contains('is-ok')
            && statusEl.textContent === 'API key copied to clipboard.';

        copiedText = null;
        keyText.click();
        await new Promise((r) => setTimeout(r, 20));
        const textClickSuccess = copiedText === keyText.dataset.copy && statusEl.textContent === 'API key copied to clipboard.';

        copiedText = null;
        keyText.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        await new Promise((r) => setTimeout(r, 20));
        const keyEnterSuccess = copiedText === keyText.dataset.copy;

        return {
            width: win.innerWidth,
            topRowDesktop,
            topRowMobile,
            filteredOneVisible,
            keptWhileFiltered,
            emptyStateVisible,
            keptWhileEmpty,
            restoredAllMaps,
            notRequiredForAnnotations,
            requiredForSync,
            preservedAfterUncheck,
            noOverflow,
            iconAccessibleName,
            failHandled,
            iconSuccess,
            textClickSuccess,
            keyEnterSuccess,
        };
    };

    for (const width of [1360, 390]) {
        const res = runBrowserScript(fixtureHtml(), scenario, width);
        assert.deepEqual(res, {
            width,
            topRowDesktop: true,
            topRowMobile: true,
            filteredOneVisible: true,
            keptWhileFiltered: ['map-1', 'map-2'],
            emptyStateVisible: true,
            keptWhileEmpty: ['map-1', 'map-2'],
            restoredAllMaps: true,
            notRequiredForAnnotations: true,
            requiredForSync: true,
            preservedAfterUncheck: true,
            noOverflow: true,
            iconAccessibleName: true,
            failHandled: true,
            iconSuccess: true,
            textClickSuccess: true,
            keyEnterSuccess: true,
        });
    }
});

test('existing key rows: single Edit button, Mall ID preservation & Cancel restore, legacy all-maps scope, prefix click/icon copy, re-issued row pairing, and fixed top toast popup', { skip: !browser && 'Set CHROME_BIN' }, () => {
    const savedMallId = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
    const html = `<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${indoorCss}\n${scopedCss}</style></head>
<body class="indoor"><main>
<div class="flash" role="status" id="top-toast" data-flash-toast>
    <div class="flash-body">Key “The Variant” revoked. Apps using it are refused from now on.</div>
    <button type="button" class="flash-dismiss" id="dismiss-toast" aria-label="Dismiss message" data-dismiss-toast>&times;</button>
</div>
<div style="height:950px"></div>
<div class="card">
    <input type="search" id="key-search" data-filter="#key-rows">
    <table class="ak-keys-table"><tbody id="key-rows">
        <tr class="ak-summary-row" data-key-row="10" data-search="The Variant ${savedMallId} ism_abc12345">
            <td>
                <div class="ak-key-meta">
                    <div class="ak-key-name">The Variant</div>
                    <div class="ak-key-sub ak-mall-id-line"><span>Mall ID:</span><code>${savedMallId}</code></div>
                    <div class="ak-key-sub ak-prefix-line">
                        <span class="ak-prefix-label">Key prefix:</span>
                        <span class="ak-copy-group">
                            <code class="copy ak-prefix-code" id="key-prefix-10" role="button" tabindex="0" data-copy="ism_abc12345" data-copied="Prefix copied" data-copy-fail="Select and copy manually" data-copy-status="#key-prefix-status-10" data-copy-target="#key-prefix-10">ism_abc12345</code>
                            <button type="button" class="ak-copy-icon-btn" id="copy-prefix-btn-10" aria-label="Copy key prefix for The Variant" data-copy="ism_abc12345" data-copied="Prefix copied" data-copy-fail="Select and copy manually" data-copy-status="#key-prefix-status-10" data-copy-target="#key-prefix-10"><svg class="icon"><use href="#copy"></use></svg></button>
                        </span>
                        <span class="ak-prefix-status" id="key-prefix-status-10" role="status" aria-live="polite"></span>
                    </div>
                </div>
            </td>
            <td><div class="ak-status-col"><span class="badge ok">active</span></div></td>
            <td><div class="ak-maps-col"><ul class="key-maps"><li><a class="ak-map-link" href="/admin/maps/map-1"><span>Lsh45</span><span class="badge ok">published</span></a></li></ul></div></td>
            <td><div class="ak-perms-col"><div class="ak-ability-chips"><code>maps:read</code><code id="ann-chip">annotations:write</code><code>shops:sync</code></div></div></td>
            <td class="actions"><button type="button" class="ak-edit-toggle" id="edit-btn-10" aria-expanded="false" aria-controls="key-editor-10" data-key-edit-toggle="10">Edit</button></td>
        </tr>
        <tr class="ak-reissued-row" id="reissued-key-row" data-key-detail="10">
            <td colspan="5"><div class="flash" role="status">Key “The Variant” re-issued. The previous API key (ism_abc12345…) is active again.</div></td>
        </tr>
        <tr class="ak-editor-row" id="key-editor-10" data-key-editor="10" hidden>
            <td colspan="5">
                <div class="ak-editor-panel">
                    <form class="ak-editor-form" data-key-settings-form="10" data-mall-id-scope>
                        <div class="ak-editor-grid">
                            <div class="ak-field"><label for="key-edit-name-10">Recipient name</label><input type="text" id="key-edit-name-10" name="name" value="The Variant" data-saved-value="The Variant"></div>
                            <div class="ak-field"><label for="key-edit-expiry-10">Expiry</label><select id="key-edit-expiry-10" name="expiry_action" data-saved-value="keep"><option value="keep" selected>Keep current</option><option value="30">Extend +30 days</option></select></div>
                        </div>
                        <div class="ak-field">
                            <div class="ak-label-row"><label for="key-edit-mall-id-10">Smart Mall mall ID</label><span class="badge warn" data-mall-id-badge>Required for shops:sync</span></div>
                            <input type="text" id="key-edit-mall-id-10" name="mall_id" data-mall-id-input value="${savedMallId}" data-saved-value="${savedMallId}" placeholder="Full mall ID">
                        </div>
                        <fieldset class="ak-section">
                            <legend>Maps this key can use</legend>
                            <input type="search" id="map-search-10" data-filter="#key-editor-maps-10" data-reset-on-cancel>
                            <div class="ak-map-picks" id="key-editor-maps-10">
                                <div class="ak-map-check-row" data-search="Lsh45"><input type="checkbox" id="map-cb-10-1" name="maps[]" value="map-1" data-map-checkbox data-saved-checked="true" checked><a class="ak-map-check-link" id="map-link-10-1" href="/admin/maps/map-1">Lsh45</a></div>
                                <div class="ak-map-check-row" data-search="Niagara 2Floor"><input type="checkbox" id="map-cb-10-2" name="maps[]" value="map-2" data-map-checkbox data-saved-checked="false"><a class="ak-map-check-link" id="map-link-10-2" href="/admin/maps/map-2">Niagara 2Floor</a></div>
                            </div>
                        </fieldset>
                        <fieldset class="ak-section">
                            <legend>Permissions</legend>
                            <div class="ak-perm-list">
                                <label class="ak-perm-row"><input type="checkbox" name="abilities[]" value="maps:read" data-ability-box="maps:read" data-saved-checked="true" checked></label>
                                <label class="ak-perm-row"><input type="checkbox" id="ab-shops-10" name="abilities[]" value="shops:sync" data-ability-box="shops:sync" data-requires-mall-id="true" data-saved-checked="true" checked></label>
                            </div>
                        </fieldset>
                        <div class="ak-editor-actions">
                            <button type="submit" class="primary">Save changes</button>
                            <button type="button" id="cancel-btn-10" data-key-edit-cancel="10">Cancel</button>
                        </div>
                    </form>
                    <div class="ak-editor-danger"><form><button class="danger" type="submit">Revoke</button></form></div>
                </div>
            </td>
        </tr>
        <tr class="ak-summary-row" data-key-row="11" data-search="Legacy Mall ism_xyz99999">
            <td>
                <div class="ak-key-meta">
                    <div class="ak-key-name">Legacy Mall</div>
                    <div class="ak-key-sub ak-mall-id-line"><span>Mall ID:</span><span>none</span></div>
                </div>
            </td>
            <td><div class="ak-status-col"><span class="badge ok">active</span></div></td>
            <td><span class="badge warn">all maps</span></td>
            <td><code>maps:read</code></td>
            <td class="actions"><button type="button" class="ak-edit-toggle" id="edit-btn-11" aria-expanded="false" aria-controls="key-editor-11" data-key-edit-toggle="11">Edit</button></td>
        </tr>
        <tr class="ak-editor-row" id="key-editor-11" data-key-editor="11" hidden>
            <td colspan="5">
                <div class="ak-editor-panel">
                    <form class="ak-editor-form" data-key-settings-form="11" data-mall-id-scope>
                        <div class="ak-field"><label for="key-edit-name-11">Recipient name</label><input type="text" id="key-edit-name-11" name="name" value="Legacy Mall" data-saved-value="Legacy Mall"></div>
                        <div class="ak-field"><div class="ak-label-row"><label for="key-edit-mall-id-11">Smart Mall mall ID</label><span class="badge off" data-mall-id-badge>Optional for selected permissions</span></div><input type="text" id="key-edit-mall-id-11" name="mall_id" data-mall-id-input value="" data-saved-value="" placeholder="Full mall ID"></div>
                        <fieldset class="ak-section">
                            <div class="ak-scope-radios" data-map-scope-group>
                                <label><input type="radio" id="scope-all-11" name="map_scope" value="all" data-saved-checked="true" checked> Keep access to all maps</label>
                                <label><input type="radio" id="scope-sel-11" name="map_scope" value="selected" data-saved-checked="false"> Limit to selected maps</label>
                            </div>
                            <div class="ak-map-picks" id="key-editor-maps-11">
                                <div class="ak-map-check-row" data-search="Lsh45"><input type="checkbox" id="map-cb-11-1" name="maps[]" value="map-1" data-map-checkbox data-saved-checked="false"><a class="ak-map-check-link" href="/admin/maps/map-1">Lsh45</a></div>
                            </div>
                        </fieldset>
                        <div class="ak-editor-actions"><button type="submit" class="primary">Save changes</button><button type="button" id="cancel-btn-11" data-key-edit-cancel="11">Cancel</button></div>
                    </form>
                </div>
            </td>
        </tr>
    </tbody></table>
</div>
</main><script>${adminJs}</script></body></html>`;

    const scenario = async (doc, win) => {
        const savedMallId = '01a24c63-c05f-71dd-ae7c-ea0bd70741a5';
        // 1. Top flash toast stays pinned to the top of viewport even when scrolled down 900px, and dismisses cleanly.
        win.scrollTo(0, 900);
        const toast = doc.getElementById('top-toast');
        const toastStyle = win.getComputedStyle(toast);
        const toastRect = toast.getBoundingClientRect();
        const toastPinnedAtTop = toastStyle.position === 'fixed' && toastRect.top >= 0 && toastRect.top <= 24;
        doc.getElementById('dismiss-toast').click();
        const toastDismissed = toast.hidden === true;

        // 2. Prefix copy: clicking text and icon copies exact prefix without ellipsis, announces "Prefix copied", never opens editor; failure selects text.
        let copied = null;
        const prefixEl = doc.getElementById('key-prefix-10');
        const prefixBtn = doc.getElementById('copy-prefix-btn-10');
        const prefixStatus = doc.getElementById('key-prefix-status-10');
        const editor10 = doc.getElementById('key-editor-10');

        Object.defineProperty(win.navigator, 'clipboard', {
            configurable: true,
            value: { writeText: (t) => { copied = t; return Promise.resolve(); } },
        });
        prefixEl.click();
        await new Promise((r) => setTimeout(r, 20));
        const prefixTextCopied = copied === 'ism_abc12345'
            && !copied.includes('…')
            && prefixStatus.textContent === 'Prefix copied'
            && !prefixStatus.textContent.includes('API key')
            && editor10.hidden === true;

        copied = null;
        prefixBtn.click();
        await new Promise((r) => setTimeout(r, 20));
        const prefixIconCopied = copied === 'ism_abc12345' && prefixStatus.textContent === 'Prefix copied' && editor10.hidden === true;

        Object.defineProperty(win.navigator, 'clipboard', {
            configurable: true,
            value: { writeText: () => Promise.reject(new Error('denied')) },
        });
        doc.execCommand = () => false;
        prefixBtn.click();
        await new Promise((r) => setTimeout(r, 20));
        const prefixFailHandled = prefixStatus.textContent === 'Select and copy manually'
            && win.getSelection().toString() === 'ism_abc12345';

        // 3. Single Edit toggle opens row 10 with complete saved Mall ID intact; Cancel restores unsaved edits & returns focus.
        const editBtn10 = doc.getElementById('edit-btn-10');
        const mallInput10 = doc.getElementById('key-edit-mall-id-10');
        const nameInput10 = doc.getElementById('key-edit-name-10');
        const form10 = editor10.querySelector('form');

        editBtn10.click();
        const row10OpenedWithMallId = !editor10.hidden
            && editBtn10.getAttribute('aria-expanded') === 'true'
            && mallInput10.value === savedMallId
            && doc.activeElement === nameInput10;

        // Filter maps inside editor preserves checked maps in FormData.
        const cb10_2 = doc.getElementById('map-cb-10-2');
        cb10_2.click();
        const mapSearch10 = doc.getElementById('map-search-10');
        mapSearch10.value = 'Lsh45';
        mapSearch10.dispatchEvent(new Event('input', { bubbles: true }));
        const mapsPreservedUnderFilter = new FormData(form10).getAll('maps[]').join(',') === 'map-1,map-2';

        // Unsaved edits to mall ID and name are discarded on Cancel and focus returns to Edit button.
        nameInput10.value = 'Temporary Name';
        mallInput10.value = '';
        doc.getElementById('cancel-btn-10').click();
        const cancelRestored = editor10.hidden
            && editBtn10.getAttribute('aria-expanded') === 'false'
            && doc.activeElement === editBtn10
            && nameInput10.value === 'The Variant'
            && mallInput10.value === savedMallId
            && !cb10_2.checked
            && mapSearch10.value === '';

        // 4. Opening row 11 (no mall ID, legacy all-maps) shows empty mall ID with placeholder and toggles map_scope cleanly.
        const editBtn11 = doc.getElementById('edit-btn-11');
        const editor11 = doc.getElementById('key-editor-11');
        const mallInput11 = doc.getElementById('key-edit-mall-id-11');
        editBtn11.click();
        const row11EmptyMallId = !editor11.hidden && mallInput11.value === '' && mallInput11.placeholder === 'Full mall ID';
        doc.getElementById('map-cb-11-1').click();
        const legacySwitchedToSelected = doc.getElementById('scope-sel-11').checked === true;
        doc.getElementById('scope-all-11').click();
        const legacyBackToAllUncheckedMaps = doc.getElementById('scope-all-11').checked === true && !doc.getElementById('map-cb-11-1').checked;
        doc.getElementById('cancel-btn-11').click();

        // 5. Key search hides summary row, re-issued row, and editor row together.
        const search = doc.getElementById('key-search');
        const keyRow10 = doc.querySelector('tr[data-key-row="10"]');
        const msgRow10 = doc.getElementById('reissued-key-row');
        const keyRow11 = doc.querySelector('tr[data-key-row="11"]');
        search.value = 'Legacy';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const filteredTogether = keyRow10.hidden && msgRow10.hidden && editor10.hidden && !keyRow11.hidden;

        const annChip = doc.getElementById('ann-chip');
        search.value = '';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        const abilitySingleLine = annChip.getClientRects().length === 1;

        return {
            width: win.innerWidth,
            toastPinnedAtTop,
            toastDismissed,
            prefixTextCopied,
            prefixIconCopied,
            prefixFailHandled,
            row10OpenedWithMallId,
            mapsPreservedUnderFilter,
            cancelRestored,
            row11EmptyMallId,
            legacySwitchedToSelected,
            legacyBackToAllUncheckedMaps,
            filteredTogether,
            abilitySingleLine,
        };
    };

    for (const width of [1360, 390]) {
        const res = runBrowserScript(html, scenario, width);
        assert.deepEqual(res, {
            width,
            toastPinnedAtTop: true,
            toastDismissed: true,
            prefixTextCopied: true,
            prefixIconCopied: true,
            prefixFailHandled: true,
            row10OpenedWithMallId: true,
            mapsPreservedUnderFilter: true,
            cancelRestored: true,
            row11EmptyMallId: true,
            legacySwitchedToSelected: true,
            legacyBackToAllUncheckedMaps: true,
            filteredTogether: true,
            abilitySingleLine: true,
        });
    }
});

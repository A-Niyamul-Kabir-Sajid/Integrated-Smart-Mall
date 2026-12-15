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
 * The assistant page's markup with the hooks the Blade views render (the
 * PHP feature test checks the views have them): an older answer and the
 * latest one, each waiting for a location, the location card's scan button
 * and the question form. The page's own submit guard is copied in, and
 * submitting is recorded instead of leaving the page.
 */
async function visit(exercise) {
    const root = new URL('../../', import.meta.url);
    const module = (await readFile(new URL('resources/js/assistant-nearby.js', root), 'utf8'))
        .replace(/^document\.querySelectorAll\(.*$/m, '');
    const page = `<!doctype html><html><head><meta charset="utf-8"></head><body>
<div data-assistant-questions>
  <section data-my-location><button type="button" data-location-scan>Set my location</button></section>
  <ol>
    <li><section data-nearby="no_location" data-nearby-reask="An older question near me"><button type="button" data-nearby-set-location>Set my location</button></section></li>
    <li id="latest"><section data-nearby="no_location" data-nearby-reask="Where is the nearest washroom?"><button type="button" data-nearby-set-location>Set my location</button></section></li>
  </ol>
  <form data-assistant-question action="/ask" method="POST"><input id="assistant-message" name="message"><button type="submit">Ask</button></form>
</div>
<output></output>
<script type="module">
import { mountNearbyQuestions } from '/assistant-nearby.js';
const root = document.querySelector('[data-assistant-questions]');
window.sent = [];
window.scans = 0;
document.querySelector('[data-location-scan]').addEventListener('click', () => window.scans++);
let sending = false;
root.addEventListener('submit', (event) => {
    event.preventDefault();
    if (sending) return;
    sending = window.holdSending === true;
    if (sending) event.target.setAttribute('aria-busy', 'true');
    window.sent.push(new FormData(event.target).get('message'));
});
window.api = mountNearbyQuestions(root);
window.changed = (detail) => document.dispatchEvent(new CustomEvent('ism:location-changed', { detail }));
(${exercise.toString()})()
    .then((result) => { document.querySelector('output').textContent = JSON.stringify(result); })
    .catch((error) => { document.querySelector('output').textContent = JSON.stringify({ error: String(error && error.stack || error) }); });
</script></body></html>`;
    const server = createServer((req, res) => {
        const files = { '/': ['text/html', page], '/assistant-nearby.js': ['text/javascript', module] };
        const file = files[new URL(req.url, 'http://127.0.0.1').pathname];
        res.writeHead(file ? 200 : 404, { 'Content-Type': file?.[0] || 'text/plain' });
        res.end(file?.[1]);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = await mkdtemp(join(tmpdir(), 'ism-nearby-'));
    try {
        const { stdout } = await promisify(execFile)(browser, ['--headless', '--disable-gpu', '--no-first-run', '--disable-extensions',
            '--user-data-dir=' + profile, '--virtual-time-budget=5000', '--dump-dom', 'http://127.0.0.1:' + server.address().port],
        { timeout: 60000, windowsHide: true });
        return JSON.parse(stdout.match(/<output>([^<]+)<\/output>/)?.[1] ?? '{}');
    } finally {
        server.close();
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
}

const skip = !browser && 'no Chrome or Edge found';

test('Set my location opens the scanner, and a new place asks the latest question again once', { skip }, async () => {
    const result = await visit(async () => {
        document.querySelector('#latest [data-nearby-set-location]').click();
        const scansAfterClick = window.scans;
        window.changed(null);
        const sentAfterClear = [...window.sent];
        window.changed({ start: 'checkpoint:k3j9x2m1q8wa' });
        window.changed({ start: 'checkpoint:other' });

        return {
            scansAfterClick,
            sentAfterClear,
            sent: window.sent,
            input: document.getElementById('assistant-message').value,
            latestWaits: document.querySelector('#latest [data-nearby-reask]') !== null,
            olderWaits: document.querySelector('li:not(#latest) [data-nearby-reask]') !== null,
        };
    });

    assert.equal(result.error, undefined, result.error);
    assert.equal(result.scansAfterClick, 1, 'the button opens the page\'s scanner');
    assert.deepEqual(result.sentAfterClear, [], 'a cleared place asks nothing');
    assert.deepEqual(result.sent, ['Where is the nearest washroom?'], 'asked once, the latest question only');
    assert.equal(result.input, 'Where is the nearest washroom?');
    assert.equal(result.latestWaits, false);
    assert.equal(result.olderWaits, true, 'an older answer never asks again');
});

test('nothing is asked again while a question is already on its way', { skip }, async () => {
    const result = await visit(async () => {
        window.holdSending = true;
        document.getElementById('assistant-message').value = 'Something typed';
        document.querySelector('form').requestSubmit();
        window.changed({ start: 'checkpoint:k3j9x2m1q8wa' });
        window.api.stop();

        return { sent: window.sent, latestWaits: document.querySelector('#latest [data-nearby-reask]') !== null };
    });

    assert.equal(result.error, undefined, result.error);
    assert.deepEqual(result.sent, ['Something typed']);
    assert.equal(result.latestWaits, true, 'the question still waits for the page that answers the first one');
});

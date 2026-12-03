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
        return {
            width: frame.contentWindow.innerWidth,
            visible: point.getBoundingClientRect().bottom <= frame.contentWindow.innerHeight,
            clear: h.bottom <= v.top || v.bottom <= h.top || h.right <= v.left || v.right <= h.left,
        };
    });
    document.querySelector('output').textContent = JSON.stringify(rectangles);
}

test('tool instructions clear the camera controls and Add point is reachable on phones', { skip: !browser && 'Set CHROME_BIN to run the browser layout test' }, () => {
    const viewer = new URL('../../public/viewer/index.html', import.meta.url);
    // Exercise the real markup and styles without fetching the 3D engine or needing a map.
    const markup = readFileSync(viewer, 'utf8').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '')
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
        assert.deepEqual(measured, widths.map((width) => ({ width, visible: true, clear: true })));
    } finally {
        if (dirname(work) === tmpdir()) rmSync(work, { recursive: true, force: true, maxRetries: 5, retryDelay: 150 });
    }
});


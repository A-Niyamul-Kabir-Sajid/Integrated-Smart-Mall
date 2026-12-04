// Run with: node --test tests/js/qr.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as Q from '../../public/theme/qr.js';

/** A 3 × 3 code: dark top row, dark centre, dark bottom-left corner. */
function fakeCode(rows = ['###', '.#.', '#..']) {
    return { getModuleCount: () => rows.length, isDark: (row, column) => rows[row][column] === '#' };
}

test('a background is readable when its contrast with the black squares is at least 10:1, as the server checks', () => {
    assert.equal(Q.contrastWithBlack('#ffffff'), 21);
    assert.equal(Q.contrastWithBlack('#000000'), 1);
    assert.equal(Math.floor(Q.contrastWithBlack('#ff0000') * 10) / 10, 5.2);
    assert.ok(Q.isReadableBackground('#fff4d6'));
    assert.ok(Q.isReadableBackground('#FFA500'), 'orange just so');
    assert.ok(!Q.isReadableBackground('#808080'));
    assert.ok(!Q.isReadableBackground('#ff0000'));
    assert.ok(!Q.isReadableBackground('yellow'));
    assert.ok(!Q.isReadableBackground('#fff'));
    assert.deepEqual(Q.backgroundVerdict('#ff0000'), { ok: false, text: 'Too dark: contrast 5.2:1, phones need at least 10:1. Choose a lighter colour.' });
    assert.deepEqual(Q.backgroundVerdict('#ffffff'), { ok: true, text: 'Contrast 21.0:1 with the black squares: phones read it.' });
    assert.equal(Q.backgroundVerdict('red').ok, false);
});

test('the dark squares become one path, runs of a row merged, moved in by the margin', () => {
    assert.equal(Q.modulePath(fakeCode()), 'M0 0h3v1h-3zM1 1h1v1h-1zM0 2h1v1h-1z');
    assert.equal(Q.modulePath(fakeCode(), 2), 'M2 2h3v1h-3zM3 3h1v1h-1zM2 4h1v1h-1z');
    assert.equal(Q.modulePath(fakeCode(['...', '...', '...'])), '');
});

test('an SVG holds the code on its colour; with a width the dark squares measure exactly that when printed', () => {
    const plain = Q.svgMarkup(fakeCode(), { background: '#fff4d6', margin: 1 });
    assert.match(plain, /^<svg xmlns="http:\/\/www.w3.org\/2000\/svg" viewBox="0 0 5 5" shape-rendering="crispEdges">/);
    assert.match(plain, /<rect width="5" height="5" fill="#fff4d6"\/>/);
    assert.match(plain, /<path fill="#000000" d="M1 1h3v1h-3z/);
    assert.doesNotMatch(plain, /cm"/, 'without a width it fills its box');

    // 3 modules of code span 18 cm, so 3 + 2 × 4 modules span 66 cm.
    const real = Q.svgMarkup(fakeCode(), { margin: 4, widthCm: 18, title: 'QR code <G-C01> & "more"' });
    assert.match(real, /viewBox="0 0 11 11" width="66.000cm" height="66.000cm"/);
    assert.match(real, /<title>QR code &lt;G-C01&gt; &amp; &quot;more&quot;<\/title>/);
    assert.match(real, /fill="#ffffff"/, 'white without a colour');
});

test('a PNG is about 2000 pixels wide in whole pixels per module, drawn on its colour', () => {
    assert.equal(Q.pngScale(25), 61);
    assert.equal(Q.pngScale(3000), 1, 'at least one pixel per module');
    const calls = [];
    const context = { set fillStyle(value) { calls.push(['fill', value]); }, fillRect: (...args) => calls.push(['rect', ...args]) };
    assert.equal(Q.drawOnCanvas(context, fakeCode(), { background: '#e0f7ff', margin: 1, scale: 10 }), 50);
    assert.deepEqual(calls.slice(0, 3), [['fill', '#e0f7ff'], ['rect', 0, 0, 50, 50], ['fill', '#000000']]);
    assert.deepEqual(calls.slice(3).map((call) => call.slice(1)), [[10, 10, 10, 10], [20, 10, 10, 10], [30, 10, 10, 10], [20, 20, 10, 10], [10, 30, 10, 10]]);
});

test('a download is named after its mall and code, safe for any file system', () => {
    assert.equal(Q.fileName('niagara-city-mall', 'G-C01', 'svg'), 'qr-niagara-city-mall-G-C01.svg');
    assert.equal(Q.fileName('demo mall/2', 'G C/01', 'png'), 'qr-demo-mall-2-G-C-01.png');
    assert.equal(Q.fileName(null, 'G-C01', 'png'), 'qr-G-C01.png');
});

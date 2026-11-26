// Run with: node --test tests/js/embed-labels.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

// The page loads labels.js as a plain script; run it the same way.
const page = { window: {} };
vm.runInNewContext(readFileSync(new URL('../../public/embed/labels.js', import.meta.url), 'utf8'), page);
const { placeLabels } = page.window.IsmMapLabels;

const overlap = (a, b) => {
    const box = (l) => [l.x, l.y - 0.85 * l.size, l.x + l.text.length * 0.58 * l.size, l.y + 0.25 * l.size];
    const [p, q] = [box(a), box(b)];
    return p[0] < q[2] && p[2] > q[0] && p[1] < q[3] && p[3] > q[1];
};

test('labels keep the same size on screen at every zoom', () => {
    const far = placeLabels([{ x: 0, y: 0, text: 'Shoilo', priority: 3 }], 0.1);
    const near = placeLabels([{ x: 0, y: 0, text: 'Shoilo', priority: 3 }], 0.01);
    assert.ok(Math.abs(far[0].size - 1.1) < 1e-9);
    assert.ok(Math.abs(near[0].size - 0.11) < 1e-9);
    assert.ok(far[0].x > 0, 'the text starts right of its dot');
});

test('crowded labels do not overlap, the important ones win, and zooming in shows more', () => {
    // 29 shop doors 0.32 m apart along a corridor, like the demo scan's ground floor.
    const shops = Array.from({ length: 29 }, (_, i) => ({ x: 2, y: -i * 0.32, text: `Shop G-${String(i + 1).padStart(2, '0')}`, priority: 3 }));
    const here = { x: 2, y: -4, text: 'You are here', priority: 0 };
    const hop = { x: 2, y: -9, text: '↑ First Floor', priority: 1, fixed: true };

    const atFit = placeLabels([...shops, here, hop], 0.05);
    for (let i = 0; i < atFit.length; i++) {
        for (let j = i + 1; j < atFit.length; j++) {
            assert.ok(!overlap(atFit[i], atFit[j]), `${atFit[i].text} overlaps ${atFit[j].text}`);
        }
    }
    assert.ok(atFit.some((label) => label.text === 'You are here'));
    assert.ok(atFit.some((label) => label.text === '↑ First Floor'), 'a floor button is always shown');
    assert.ok(atFit.length < 31, 'some shop labels wait for a closer zoom');

    const zoomedIn = placeLabels([...shops, here, hop], 0.008);
    assert.equal(zoomedIn.length, 31, 'close up every label fits');
});

test('a label that does not fit on the right goes to the left of its dot', () => {
    const placed = placeLabels([
        { x: 0, y: 0, text: 'Information Desk', priority: 2 },
        { x: 0.2, y: 0, text: 'ATM', priority: 3 },
    ], 0.05);
    assert.equal(placed.length, 2);
    assert.ok(placed[1].x < 0.2, 'ATM moved left');
});

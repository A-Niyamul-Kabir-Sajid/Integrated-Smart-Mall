// Run with: node --test tests/js/edit-list.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as E from '../../public/viewer/edit-list.js';

const now = Date.parse('2026-12-03T12:00:00Z');
const items = [
    { key: 'G-NXXA', name: 'Atrium junction', floor_code: 'G' },
    { key: 'oldx', name: 'Prayer room', floor_code: 'G', created_at: '2026-11-01T08:00:00Z', edited_at: '2026-11-20T08:00:00Z' },
    { key: 'newx', name: 'Kiosk', floor_code: '1', created_at: '2026-11-01T08:00:00Z', edited_at: '2026-12-03T11:00:00Z' },
    { key: 'newy', name: 'Prayer corner', floor_code: '1', edited_at: '2026-12-03T06:00:00Z' },
    { key: 'made', name: 'Made only', floor_code: 'G', created_at: '2026-12-03T10:00:00Z' },
];
const text = (item) => `${item.key} ${item.name} floor ${item.floor_code}`;
const keys = (list) => list.map((item) => item.key);

test('an item is recent when edited within 24 hours, previous when earlier, never when nobody edited it', () => {
    assert.equal(E.editCategory(items[2], now), 'recent');
    assert.equal(E.editCategory(items[1], now), 'previous', 'the edit time counts, not the creation time');
    assert.equal(E.editCategory({ edited_at: '2026-12-02T12:00:00Z' }, now), 'recent');
    assert.equal(E.editCategory({ edited_at: '2026-12-02T11:59:59Z' }, now), 'previous');
    assert.equal(E.editCategory(items[0], now), 'never');
    assert.equal(E.editCategory(items[4], now), 'recent', 'without an edit time the creation time counts');
    assert.equal(E.editCategory({ edited_at: 'nonsense' }, now), 'never');
});

test('All keeps every item in order; the edited lists keep their category, newest edit first', () => {
    assert.deepEqual(keys(E.filterEdits(items, { now, text })), ['G-NXXA', 'oldx', 'newx', 'newy', 'made']);
    assert.deepEqual(keys(E.filterEdits(items, { category: 'recent', now, text })), ['newx', 'made', 'newy']);
    assert.deepEqual(keys(E.filterEdits(items, { category: 'previous', now, text })), ['oldx']);
});

test('search needs every word, ignores case and works with a category', () => {
    assert.deepEqual(keys(E.filterEdits(items, { query: 'PRAYER', now, text })), ['oldx', 'newy']);
    assert.deepEqual(keys(E.filterEdits(items, { query: 'prayer floor 1', now, text })), ['newy']);
    assert.deepEqual(keys(E.filterEdits(items, { query: 'prayer', category: 'previous', now, text })), ['oldx']);
    assert.deepEqual(keys(E.filterEdits(items, { query: 'g-nxxa', now, text })), ['G-NXXA']);
    assert.equal(E.filterEdits(items, { query: '   ', now, text }).length, 5);
    assert.deepEqual(E.filterEdits(items, { query: 'escalator', now, text }), []);
});

test('counts, empty messages and button labels', () => {
    assert.equal(E.countLabel(0, 0), '');
    assert.equal(E.countLabel(3, 3), '(3)');
    assert.equal(E.countLabel(1, 3), '(1 of 3)');
    assert.equal(E.noMatchText('all', 'lift'), 'Nothing matches “lift”.');
    assert.equal(E.noMatchText('recent', ''), 'Nothing edited in the last 24 hours.');
    assert.equal(E.noMatchText('previous', ' kiosk '), 'Nothing edited before the last 24 hours matches “kiosk”.');
    assert.deepEqual(E.CATEGORIES.map((category) => category.label), ['All', 'Recently edited', 'Previously edited']);
});

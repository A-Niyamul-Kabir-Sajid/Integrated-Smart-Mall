// Run with: node --test tests/js/hidden.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as H from '../../public/viewer/hidden.js';

// Monday 2026-12-07, 12:00 in Dhaka (UTC+6).
const moment = new Date('2026-12-07T06:00:00Z');
const timeZone = 'Asia/Dhaka';
const evening = { type: 'daily', opens: '18:00', closes: '23:00' };

const annotations = [
    { id: 'ann-0001', kind: 'shop_sign', text: 'Bata', floor_code: 'G', unit_code: 'G-101' },
    { id: 'ann-0002', kind: 'advertisement', text: 'Winter sale', floor_code: 'G', hidden: true },
    { id: 'ann-0003', kind: 'shop_sign', text: 'Night market', floor_code: '1', schedule: evening },
    { id: 'ann-0004', kind: 'advertisement', text: 'Late show', floor_code: '1', schedule: evening, when_closed: 'show_closed' },
];
const nodes = [
    { code: 'G-N0001', type: 'junction', floor: 'G', label: null, visibility: null },
    { code: 'E-G-101', type: 'entrance', floor: 'G', label: 'Bata main door', visibility: { hidden: true, when_closed: 'hide', schedule: null } },
    { code: '1-F-Prayer-Room', type: 'facility', floor: '1', label: 'Prayer room', visibility: { hidden: false, when_closed: 'hide', schedule: evening } },
    { code: 'G-P0001', type: 'endpoint', floor: 'G', label: 'Kiosk', point_key: 'kios', visibility: { hidden: true, when_closed: 'hide', schedule: null } },
    { code: 'G-F-Toilet', type: 'facility', floor: 'G', label: 'Toilets', visibility: { hidden: false, when_closed: 'show_closed', schedule: evening } },
];

test('an item is hidden when an administrator hid it or it is closed and hidden then', () => {
    assert.equal(H.isHidden(null, moment, timeZone), false, 'no settings: always shown');
    assert.equal(H.isHidden({ hidden: true }, moment, timeZone), true);
    assert.equal(H.isHidden({ schedule: evening }, moment, timeZone), true, 'closed, hidden when closed by default');
    assert.equal(H.isHidden({ schedule: evening, when_closed: 'show_closed' }, moment, timeZone), false, 'shown as closed is still seen');
    assert.equal(H.isHidden({ schedule: evening }, new Date('2026-12-07T13:00:00Z'), timeZone), false, 'open at 19:00');
});

test('the catalogue lists hidden signs, advertisements, doors, facilities and points with why', () => {
    const items = H.hiddenCatalogue({ annotations, nodes, moment, timeZone });
    assert.deepEqual(items.map((item) => [item.type, item.kind, item.id, item.reason]), [
        ['annotation', 'advertisement', 'ann-0002', 'hidden'],
        ['annotation', 'sign', 'ann-0003', 'closed'],
        ['node', 'door', 'E-G-101', 'hidden'],
        ['node', 'facility', '1-F-Prayer-Room', 'closed'],
        ['node', 'point', 'G-P0001', 'hidden'],
    ]);
    assert.equal(items[1].hours, 'Every day 18:00–23:00');
    assert.equal(items[4].detail, 'kios', 'a point is found by its key');
    assert.deepEqual(H.hiddenCatalogue({ annotations, nodes, moment: new Date('2026-12-07T13:00:00Z'), timeZone }).map((item) => item.id),
        ['ann-0002', 'E-G-101', 'G-P0001'], 'opening hours bring the others back');
    assert.deepEqual(H.hiddenCatalogue(), [], 'nothing loaded yet');
});

test('the catalogue search finds items by name, kind, code, floor and reason', () => {
    const items = H.hiddenCatalogue({ annotations, nodes, moment, timeZone });
    const ids = (query) => H.filterCatalogue(items, query).map((item) => item.id);
    assert.deepEqual(ids(''), items.map((item) => item.id));
    assert.deepEqual(ids('WINTER'), ['ann-0002']);
    assert.deepEqual(ids('door'), ['E-G-101']);
    assert.deepEqual(ids('night floor 1'), ['ann-0003'], 'every word must match, as in the other lists');
    assert.deepEqual(ids('kios'), ['G-P0001']);
    assert.deepEqual(ids('outside hours'), ['ann-0003', '1-F-Prayer-Room']);
    assert.deepEqual(ids('administrator point'), ['G-P0001']);
    assert.deepEqual(ids('nothing like it'), []);
});

test('each item reads as what it is, where and why', () => {
    const items = H.hiddenCatalogue({ annotations, nodes, moment, timeZone });
    assert.equal(H.describe(items[0]), 'Advertisement · floor G · hidden by an administrator');
    assert.equal(H.describe(items[1]), 'Shop sign · floor 1 · outside its hours, hidden then (Every day 18:00–23:00)');
    assert.equal(H.describe(items[2]), 'Shop door · E-G-101 · floor G · hidden by an administrator');
    assert.equal(H.nodeKind({ type: 'connector' }), 'place');
});

test('the view shows hidden items too by default, can leave them out, or show only them', () => {
    assert.equal(H.shownInView(true), true);
    assert.equal(H.shownInView(false), true);
    assert.equal(H.shownInView(true, { withHidden: false }), false, 'what visitors see');
    assert.equal(H.shownInView(false, { withHidden: false }), true);
    assert.equal(H.shownInView(true, { onlyHidden: true }), true);
    assert.equal(H.shownInView(false, { onlyHidden: true }), false);
    assert.equal(H.shownInView(true, { withHidden: false, onlyHidden: true }), true, 'only hidden wins');
});

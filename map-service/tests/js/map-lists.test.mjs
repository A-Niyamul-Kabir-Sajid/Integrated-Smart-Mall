// Run with: node --test tests/js/map-lists.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as L from '../../public/viewer/map-lists.js';

const walkways = [
    { from: 'G-N0001', to: 'G-N0002', from_label: 'Atrium', to_label: null, from_floor: 'G', to_floor: 'G', length_m: 12.345, connector: null, directions: 2, closed: false, reason: null },
    { from: 'G-N0002', to: 'G-Central-Lift', from_label: null, to_label: 'Central Lift', from_floor: 'G', to_floor: 'G', length_m: 4, connector: null, directions: 1, closed: true, reason: 'Cleaning' },
    { from: 'G-Central-Lift', to: '1-Central-Lift', from_label: 'Central Lift', to_label: 'Central Lift', from_floor: 'G', to_floor: '1', length_m: 5, connector: 'Central Lift', directions: 2, closed: true, reason: null },
];
const codes = [
    { checkpoint_code: 'G-C01', label: 'Main entrance, pillar facing the doors', floor_code: 'G', node_code: 'G-C01-N', status: 'active' },
    { checkpoint_code: '1-C01', label: null, floor_code: '1', node_code: '1-C01-N', status: 'retired' },
    { checkpoint_code: '1-C02', label: 'Food court', floor_code: '1', node_code: '1-C02-N', status: 'no_address' },
];
const pairs = (list) => list.map((walkway) => `${walkway.from}|${walkway.to}`);

test('a walkway row names both ends and says where it is, how long and whether it is closed', () => {
    assert.equal(L.walkwayName(walkways[0]), 'Atrium (G-N0001) – G-N0002');
    assert.equal(L.describeWalkway(walkways[0]), 'floor G · 12.3 m · open');
    assert.equal(L.describeWalkway(walkways[1]), 'floor G · 4.0 m · one way · closed: Cleaning');
    assert.equal(L.describeWalkway(walkways[2]), 'floors G–1 · 5.0 m · Central Lift · closed');
});

test('the closures list shows every walkway or only closed ones, narrowed by every word searched', () => {
    assert.deepEqual(pairs(L.filterWalkways(walkways)), pairs(walkways));
    assert.deepEqual(pairs(L.filterWalkways(walkways, { show: 'closed' })), ['G-N0002|G-Central-Lift', 'G-Central-Lift|1-Central-Lift']);
    assert.deepEqual(pairs(L.filterWalkways(walkways, { query: 'ATRIUM' })), ['G-N0001|G-N0002']);
    assert.deepEqual(pairs(L.filterWalkways(walkways, { query: 'central lift floor 1' })), ['G-Central-Lift|1-Central-Lift']);
    assert.deepEqual(pairs(L.filterWalkways(walkways, { query: 'cleaning' })), ['G-N0002|G-Central-Lift'], 'the closing reason is searched');
    assert.deepEqual(pairs(L.filterWalkways(walkways, { show: 'closed', query: 'atrium' })), []);
    assert.deepEqual(L.CLOSURE_FILTERS.map((filter) => filter.label), ['All', 'Closed']);
});

test('a QR code row says where it hangs and whether it works; the search finds codes by every word', () => {
    assert.equal(L.describeCode(codes[0]), 'Main entrance, pillar facing the doors · floor G · active');
    assert.equal(L.describeCode(codes[1]), 'no place name · floor 1 · retired: scanning it says so');
    assert.equal(L.describeCode(codes[2]), 'Food court · floor 1 · no address yet: give the map a mall');
    const found = (query) => L.filterCodes(codes, query).map((code) => code.checkpoint_code);
    assert.deepEqual(found(''), ['G-C01', '1-C01', '1-C02']);
    assert.deepEqual(found('g-c01'), ['G-C01']);
    assert.deepEqual(found('food floor 1'), ['1-C02']);
    assert.deepEqual(found('retired'), ['1-C01']);
    assert.deepEqual(found('1-c02-n'), ['1-C02'], 'the node code is searched');
    assert.deepEqual(found('escalator'), []);
});

test('a working code says whether its sign was checked; rows that are new, moved or not working ask for a look (ISM-196)', () => {
    const fresh = { ...codes[0], placement: 'new' };
    const moved = { ...codes[0], checkpoint_code: 'G-C02', placement: 'moved' };
    const checked = { ...codes[0], checkpoint_code: 'G-C03', placement: 'checked' };
    assert.equal(L.describeCode(fresh), 'Main entrance, pillar facing the doors · floor G · active · new: not checked yet');
    assert.equal(L.describeCode(moved), 'Main entrance, pillar facing the doors · floor G · active · moved: check its sign');
    assert.equal(L.describeCode(checked), 'Main entrance, pillar facing the doors · floor G · active · checked');
    assert.equal(L.describeCode({ ...codes[1], placement: 'new' }), 'no place name · floor 1 · retired: scanning it says so', 'a retired code is not hanging');
    assert.deepEqual([fresh, moved, checked, codes[0], codes[1], codes[2]].map(L.codeNeedsLook), [true, true, false, false, true, true]);
    assert.deepEqual(L.filterCodes([fresh, moved, checked], 'moved').map((code) => code.checkpoint_code), ['G-C02']);
    assert.deepEqual(L.filterCodes([fresh, moved, checked], 'not checked').map((code) => code.checkpoint_code), ['G-C01']);
});

test('the Shop selector offers Unassigned and the attached shops by name with their codes, narrowed by every word (ISM-197)', () => {
    const shops = [
        { shop_id: 's-2', name: 'Tech Galaxy', codes: ['G-07', 'G-08'] },
        { shop_id: 's-1', name: 'aroma cafe', codes: [] },
        { shop_id: 's-3', name: 'Book Nook' },
    ];
    assert.deepEqual(L.shopChoices(shops), [
        { value: '', label: 'Unassigned' },
        { value: 's-1', label: 'aroma cafe' },
        { value: 's-3', label: 'Book Nook' },
        { value: 's-2', label: 'Tech Galaxy (G-07, G-08)' },
    ]);
    assert.deepEqual(L.shopChoices(shops, 'g-08').map((choice) => choice.value), ['', 's-2']);
    assert.deepEqual(L.shopChoices(shops, 'tech nook').map((choice) => choice.value), ['']);
    // The chosen shop stays listed whatever is searched, and Unassigned is always there.
    assert.deepEqual(L.shopChoices(shops, 'book', 's-2').map((choice) => choice.value), ['', 's-3', 's-2']);
    assert.deepEqual(L.shopChoices([]), [{ value: '', label: 'Unassigned' }]);
});

test('an entrance says which shop it is assigned to, or that its unit code is not linked, or Unassigned (ISM-197)', () => {
    assert.equal(L.entranceAssignment({ shop: { name: 'Tech Galaxy', codes: ['G-07'] }, unitCode: 'G-07' }), 'Tech Galaxy (G-07)');
    assert.equal(L.entranceAssignment({ unitCode: 'G-07' }), 'unit G-07 (not linked)');
    assert.equal(L.entranceAssignment({}), 'Unassigned');
});

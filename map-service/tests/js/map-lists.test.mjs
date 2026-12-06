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

const facilities = [
    { facility_id: 'f-1', name: 'Toilets', facility_type: 'toilet', floor_code: 'G', is_accessible: true, status: 'open', placement: 'placed', node_code: 'G-N0002' },
    { facility_id: 'f-2', name: 'Toilets', facility_type: 'toilet', floor_code: 'G', is_accessible: false, status: 'open', placement: 'not_placed', node_code: null },
    { facility_id: 'f-3', name: 'Prayer room', facility_type: 'prayer_room', floor_code: '1', is_accessible: true, status: 'temporarily_closed', placement: 'moved', node_code: 'G-N0001' },
    { facility_id: 'f-4', name: 'ATM', facility_type: 'atm', floor_code: 'G', is_accessible: true, status: 'archived', placement: 'not_placed', node_code: null },
];

test('a facility row says its type, floor, status and whether it is placed, not placed or moved (ISM-94)', () => {
    assert.equal(L.describeFacility(facilities[0]), 'toilet · floor G · step-free · open · placed at G-N0002');
    assert.equal(L.describeFacility(facilities[1]), 'toilet · floor G · open · not placed: link it to a node on floor G');
    assert.equal(L.describeFacility(facilities[2]), 'prayer room · floor 1 · step-free · temporarily closed · moved to floor 1: place it again');
    assert.deepEqual(facilities.map(L.facilityNeedsLook), [false, true, true, false]);
    assert.deepEqual(L.filterFacilities(facilities, 'not placed').map((facility) => facility.facility_id), ['f-2', 'f-4']);
    assert.deepEqual(L.filterFacilities(facilities, 'moved prayer').map((facility) => facility.facility_id), ['f-3']);
    assert.deepEqual(L.filterFacilities(facilities, 'G-N0002').map((facility) => facility.facility_id), ['f-1']);
});

test("a node's Facility selector offers None and the facilities of its floor, and keeps the one linked to it (ISM-94)", () => {
    // Floor G, another node: both toilets and the ATM; the placed one says where it is now.
    assert.deepEqual(L.facilityChoices(facilities, 'G', 'G-N0005'), [
        { value: '', label: 'None' },
        { value: 'f-4', label: 'ATM, atm' },
        { value: 'f-1', label: 'Toilets, toilet (now at G-N0002)' },
        { value: 'f-2', label: 'Toilets, toilet' },
    ]);
    // The moved prayer room is linked to G-N0001: listed there even though the app now says floor 1.
    assert.deepEqual(L.facilityChoices(facilities, 'G', 'G-N0001').map((choice) => choice.value), ['', 'f-4', 'f-3', 'f-1', 'f-2']);
    assert.deepEqual(L.facilityChoices(facilities, '1', '1-C01').map((choice) => choice.value), ['', 'f-3']);
    assert.deepEqual(L.facilityChoices([], 'G', 'G-N0001'), [{ value: '', label: 'None' }]);
});

const displays = [
    { display_id: 'd-1', kind: 'advertisement', text: 'Winter sale', subtitle: 'Level 1, all week', picture: 'https://maps.test/files/displays/1?v=ab', schedule: { type: 'daily', opens: '10:00', closes: '21:00' }, hidden: false, placement: 'placed', annotation_id: 'ann-0003', floor_code: 'G' },
    { display_id: 'd-2', kind: 'shop_sign', text: 'Gadget Hub', subtitle: '', picture: null, schedule: null, hidden: true, placement: 'not_placed', annotation_id: null, floor_code: null },
];

test('a mall ad or sign row says its kind, hidden state, hours, picture and whether it is placed (ISM-198)', () => {
    assert.equal(L.describeDisplay(displays[0], 'Every day 10:00–21:00'), 'advertisement · Every day 10:00–21:00 · with picture · placed as ann-0003 on floor G');
    assert.equal(L.describeDisplay(displays[1]), 'shop sign · hidden in the Smart Mall app · not placed: choose it and click a wall or the floor');
    assert.deepEqual(displays.map(L.displayNeedsLook), [false, true]);
    assert.deepEqual(L.filterDisplays(displays, 'not placed').map((display) => display.display_id), ['d-2']);
    assert.deepEqual(L.filterDisplays(displays, 'level 1').map((display) => display.display_id), ['d-1']);
    assert.deepEqual(L.filterDisplays(displays, 'ann-0003').map((display) => display.display_id), ['d-1']);
});

test('placing a mall ad or sign takes its content from the Smart Mall app (ISM-198)', () => {
    assert.deepEqual(L.displayContent(displays[0]), {
        display_id: 'd-1', kind: 'advertisement', text: 'Winter sale', subtitle: 'Level 1, all week', image: 'https://maps.test/files/displays/1?v=ab',
        hidden: false, when_closed: 'hide', schedule: { type: 'daily', opens: '10:00', closes: '21:00' },
    });
    assert.deepEqual(L.displayContent(displays[1]), { display_id: 'd-2', kind: 'shop_sign', text: 'Gadget Hub', subtitle: '', image: null, hidden: true, when_closed: 'hide', schedule: null });
});

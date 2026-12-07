// Run with: node --test tests/js/floor-editor.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as F from '../../public/viewer/floor-editor.js';

const floors = [
    { floor_code: 'G', name: 'Ground floor', elevation_m: -0.02 },
    { floor_code: 'F1', name: 'First floor', elevation_m: 3.27 },
];

test('the floor selector lists a floor by code, name and height', () => {
    assert.equal(F.floorLabel(floors[1]), 'F1 · First floor (3.27 m)');
});

test('only a published map locks the code and height', () => {
    assert.equal(F.isLocked({ map: { status: 'published' } }), true);
    assert.equal(F.isLocked({ map: { status: 'draft' } }), false);
    assert.equal(F.isLocked({}), false, 'a package folder has no map service status');
});

test('a new code, name and height are sent rounded to the centimetre', () => {
    const check = F.checkFloor({ floor_code: ' L2 ', name: ' Upper level ', elevation_m: '3,456' }, floors, 'F1', false);
    assert.equal(check.error, null);
    assert.deepEqual(check.body, { floor_code: 'L2', name: 'Upper level', elevation_m: 3.46 });
    assert.equal(check.codeChanged, true);
    assert.equal(check.heightChanged, true);
    assert.equal(check.nameChanged, true);
});

test('a floor keeps its own code and the other floors keep theirs', () => {
    assert.equal(F.checkFloor({ floor_code: 'F1', name: 'Upper', elevation_m: 3.27 }, floors, 'F1', false).error, null);
    assert.equal(F.checkFloor({ floor_code: 'g', name: 'Upper', elevation_m: 3.27 }, floors, 'F1', false).error, 'This map already has a floor G.');
    assert.equal(F.checkFloor({ floor_code: 'f1', name: 'First floor', elevation_m: 3.27 }, floors, 'F1', false).error, null, 'changing the case of its own code is allowed');
});

test('bad codes, names and heights are refused', () => {
    for (const code of ['', 'F 1', '-1', 'F1/2', 'A'.repeat(21)]) {
        assert.match(F.checkFloor({ floor_code: code, name: 'First', elevation_m: 3 }, floors, 'F1', false).error, /^A floor code is/, code);
    }
    assert.match(F.checkFloor({ floor_code: 'F1', name: '  ', elevation_m: 3 }, floors, 'F1', false).error, /^Give the floor a name/);
    assert.match(F.checkFloor({ floor_code: 'F1', name: 'x'.repeat(61), elevation_m: 3 }, floors, 'F1', false).error, /^Give the floor a name/);
    for (const height of ['', 'high', '5000', '-101']) {
        assert.match(F.checkFloor({ floor_code: 'F1', name: 'First', elevation_m: height }, floors, 'F1', false).error, /^The floor height is/, height);
    }
});

test('a published map changes the name only', () => {
    assert.match(F.checkFloor({ floor_code: 'L2', name: 'First floor', elevation_m: 3.27 }, floors, 'F1', true).error, /only the floor’s name can change/);
    assert.match(F.checkFloor({ floor_code: 'F1', name: 'First floor', elevation_m: 3.5 }, floors, 'F1', true).error, /only the floor’s name can change/);
    assert.equal(F.checkFloor({ floor_code: 'F1', name: 'Level 1', elevation_m: '3.271' }, floors, 'F1', true).error, null, 'a height within half a centimetre is the same height');
});

test('nothing to save when nothing changed', () => {
    assert.match(F.checkFloor({ floor_code: 'F1', name: 'First floor', elevation_m: '3.27' }, floors, 'F1', false).error, /^Nothing to save/);
});

test('the note says what moves with a new code or height', () => {
    assert.equal(F.effectNote({ codeChanged: false, heightChanged: false }), '');
    assert.match(F.effectNote({ codeChanged: true, heightChanged: false }), /move to the new code.*show as moved in the Smart Mall app/);
    assert.match(F.effectNote({ codeChanged: false, heightChanged: true }), /new height.*3D model and the signs on its walls stay/);
});

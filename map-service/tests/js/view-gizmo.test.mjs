// Run with: node --test tests/js/view-gizmo.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as V from '../../public/viewer/view-gizmo.js';

const close = (actual, expected, tolerance = 1e-6) => assert.ok(Math.abs(actual - expected) <= tolerance, `${actual} is not close to ${expected}`);

test('heading is measured counterclockwise from +X and tilt from the floor', () => {
    const east = V.viewAngles({ x: 10, y: 0, z: 0 });
    assert.deepEqual([east.heading, east.tilt, east.distance], [0, 0, 10]);
    close(V.viewAngles({ x: 0, y: 5, z: 0 }).heading, 90);
    close(V.viewAngles({ x: -3, y: -3, z: 0 }).heading, 225);
    close(V.viewAngles({ x: 3, y: 0, z: 3 }).tilt, 45);
    close(V.viewAngles({ x: 0, y: 0, z: 7 }).tilt, 90);
    assert.equal(V.viewAngles({ x: 0, y: 0, z: 7 }).heading, 0);
    assert.deepEqual(V.viewAngles({ x: 0, y: 0, z: 0 }), { heading: 0, tilt: 90, distance: 0 });
    assert.equal(V.wrapDegrees(-15), 345);
    assert.equal(V.wrapDegrees(720), 0);
});

test('an offset for a heading and tilt gives the same angles back, with the tilt kept off the poles', () => {
    for (const [heading, tilt] of [[0, 0], [30, 45], [200, 10], [315, -20]]) {
        const angles = V.viewAngles(V.offsetFor(heading, tilt, 12));
        close(angles.heading, heading);
        close(angles.tilt, tilt);
        close(angles.distance, 12);
    }
    close(V.viewAngles(V.offsetFor(10, 95, 5)).tilt, V.MAX_TILT);
    close(V.viewAngles(V.offsetFor(10, -120, 5)).tilt, V.MIN_TILT);
});

test('roll is zero for a level camera and measured about the line of sight', () => {
    assert.equal(V.rollOf({ x: -1, y: 0, z: 0 }, { x: 0, y: 0, z: 1 }), 0);
    close(V.rollOf({ x: -1, y: 0, z: 0 }, { x: 0, y: 1, z: 0 }), 90);
    close(V.rollOf({ x: -1, y: 0, z: 0 }, { x: 0, y: -1, z: 0 }), -90);
    close(V.rollOf({ x: -1, y: 0, z: -1 }, { x: -1, y: 0, z: 1 }), 0);
    assert.equal(V.rollOf({ x: 0, y: 0, z: -1 }, { x: 0, y: 1, z: 0 }), 0, 'Top view with north up');
    close(Math.abs(V.rollOf({ x: 0, y: 0, z: -1 }, { x: 0, y: -1, z: 0 })), 180);
});

test('axes project onto the globe from the camera basis, and the bars follow the angles', () => {
    const basis = { right: { x: 0, y: 1, z: 0 }, up: { x: 0, y: 0, z: 1 }, back: { x: 1, y: 0, z: 0 } };
    assert.deepEqual(V.projectOnGlobe({ x: 0, y: 1, z: 0 }, basis), { x: 1, y: 0, depth: 0 });
    assert.deepEqual(V.projectOnGlobe({ x: 0, y: 0, z: 1 }, basis), { x: 0, y: 1, depth: 0 });
    assert.deepEqual(V.projectOnGlobe({ x: 1, y: 0, z: 0 }, basis), { x: 0, y: 0, depth: 1 });

    const bars = V.barsFor({ heading: 90, tilt: 0, roll: 0 });
    assert.deepEqual(bars.map((bar) => bar.label), ['X tilt', 'Y roll', 'Z heading']);
    close(bars[0].fill, 0.5);
    close(bars[1].fill, 0.5);
    close(bars[2].fill, 0.25);
    assert.equal(V.barsFor({ heading: 0, tilt: 89.5, roll: 0 })[0].fill, 1);
});

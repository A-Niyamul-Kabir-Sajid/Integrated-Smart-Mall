// Run with: node --test tests/js/camera-nav.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as N from '../../public/viewer/camera-nav.js';

const sub = (a, b) => ({ x: a.x - b.x, y: a.y - b.y, z: a.z - b.z });
const add = (a, b) => ({ x: a.x + b.x, y: a.y + b.y, z: a.z + b.z });
const scale = (a, k) => ({ x: a.x * k, y: a.y * k, z: a.z * k });
const dot = (a, b) => a.x * b.x + a.y * b.y + a.z * b.z;
const cross = (a, b) => ({ x: a.y * b.z - a.z * b.y, y: a.z * b.x - a.x * b.z, z: a.x * b.y - a.y * b.x });
const unit = (a) => scale(a, 1 / Math.sqrt(dot(a, a)));
const distance = (a, b) => Math.sqrt(dot(sub(a, b), sub(a, b)));

/** A perspective camera like the editor's (fov 50°, y up) looking at target, drawn on a canvas of width × height pixels. */
function view(camera, target, width, height, fov = 50) {
    const forward = unit(sub(target, camera));
    const right = unit(cross(forward, { x: 0, y: 1, z: 0 }));
    const up = cross(right, forward);
    const tan = Math.tan((fov * Math.PI) / 360);
    return {
        forward,
        /** Where a point is drawn, in canvas pixels. */
        project(point) {
            const v = sub(point, camera);
            const depth = dot(v, forward);
            return { x: ((dot(v, right) / (depth * tan * (width / height)) + 1) / 2) * width, y: ((1 - dot(v, up) / (depth * tan)) / 2) * height };
        },
        /** The ray through a canvas pixel. */
        ray(px, py) {
            const nx = (px / width) * 2 - 1;
            const ny = 1 - (py / height) * 2;
            return unit(add(forward, add(scale(right, nx * tan * (width / height)), scale(up, ny * tan))));
        },
    };
}

// The canvas of a 1360 px wide editor with both panels open (24 % and 26 %, two 10 px dividers).
const WIDTH = 1360 - Math.round(1360 * 0.24) - Math.round(1360 * 0.26) - 20;
const HEIGHT = 844;
const START = { camera: { x: 18, y: 16, z: 22 }, target: { x: 0, y: 0, z: 0 } };

/** A doorway drawn near the right edge of the canvas, 14 m from the camera (nearer than the orbit point). */
function doorwayNearRightEdge() {
    const before = view(START.camera, START.target, WIDTH, HEIGHT);
    const pixel = { x: WIDTH - 24, y: HEIGHT * 0.42 };
    return { pixel, doorway: add(START.camera, scale(before.ray(pixel.x, pixel.y), 14)) };
}

test('the wheel zooms at the pointer: a doorway near the right edge stays under it, in and out', () => {
    const { pixel, doorway } = doorwayNearRightEdge();
    let { camera, target } = START;
    const tolerance = 0.5; // pixels
    for (const pixels of [-100, -100, -100, -100, -100, -100, 100, 100, 100]) {
        ({ camera, target } = N.zoomAbout(camera, target, doorway, N.wheelScale(pixels)));
        const drawn = view(camera, target, WIDTH, HEIGHT).project(doorway);
        assert.ok(Math.abs(drawn.x - pixel.x) <= tolerance && Math.abs(drawn.y - pixel.y) <= tolerance, `doorway drawn at ${drawn.x.toFixed(2)}, ${drawn.y.toFixed(2)} instead of ${pixel.x}, ${pixel.y}`);
    }
    assert.ok(distance(camera, doorway) < 14 * 0.95 ** 3 + 1e-9, 'six steps in and three out leave the camera nearer the doorway');
    assert.ok(distance(target, doorway) < distance(START.target, doorway), 'the point the view turns around comes towards the doorway');
});

test('the same zoom at the middle of the map, as before, loses the doorway off the edge', () => {
    const { pixel, doorway } = doorwayNearRightEdge();
    let { camera, target } = START;
    for (let step = 0; step < 6; step++) {
        ({ camera, target } = N.zoomAbout(camera, target, target, N.wheelScale(-100)));
    }
    const drawn = view(camera, target, WIDTH, HEIGHT).project(doorway);
    assert.ok(Math.abs(drawn.x - pixel.x) > 20, `centre zoom keeps the doorway at ${drawn.x.toFixed(1)} px: this test would not catch the bug`);
});

test('the left edge works the same with the left panel collapsed (a wider canvas)', () => {
    const width = 1360 - Math.round(1360 * 0.26) - 10;
    const pixel = { x: 20, y: HEIGHT * 0.6 };
    const doorway = add(START.camera, scale(view(START.camera, START.target, width, HEIGHT).ray(pixel.x, pixel.y), 9));
    let { camera, target } = START;
    for (const pixels of [-240, -240, 120, -60]) {
        ({ camera, target } = N.zoomAbout(camera, target, doorway, N.wheelScale(pixels)));
        const drawn = view(camera, target, width, HEIGHT).project(doorway);
        assert.ok(Math.abs(drawn.x - pixel.x) <= 0.5 && Math.abs(drawn.y - pixel.y) <= 0.5);
    }
});

test('zooming never passes through the spot, keeps the zoom limits and never flips the view', () => {
    const anchor = { x: 1, y: 0, z: 1 };
    let pose = { camera: { x: 1, y: 3, z: 1.5 }, target: { x: 0, y: 0, z: 0 } };
    const direction = unit(sub(pose.camera, pose.target));
    for (let step = 0; step < 200; step++) {
        pose = N.zoomAbout(pose.camera, pose.target, anchor, N.wheelScale(-500));
    }
    assert.ok(distance(pose.camera, anchor) >= N.MIN_ANCHOR_DISTANCE - 1e-9, 'stops short of the spot');
    assert.ok(dot(unit(sub(pose.camera, pose.target)), direction) > 0.999, 'the view direction is unchanged');

    const limited = N.zoomAbout({ x: 0, y: 0, z: 10 }, { x: 0, y: 0, z: 0 }, { x: 0, y: 0, z: 0 }, 100, { maxDistance: 50 });
    assert.equal(Math.round(distance(limited.camera, limited.target)), 50, 'maxDistance holds');
    const near = N.zoomAbout({ x: 0, y: 0, z: 10 }, { x: 0, y: 0, z: 0 }, { x: 0, y: 0, z: 0 }, 0.01, { minDistance: 2 });
    assert.equal(Math.round(distance(near.camera, near.target)), 2, 'minDistance holds');
    for (const factor of [NaN, 0, -1, Infinity]) {
        assert.equal(N.zoomAbout({ x: 0, y: 0, z: 10 }, { x: 0, y: 0, z: 0 }, anchor, factor).factor, 1, `factor ${factor} changes nothing`);
    }
});

test('wheel steps: lines and pages count as pixels, in and out undo each other, a trackpad pinch counts more', () => {
    assert.equal(N.wheelPixels(3, 1), 48);
    assert.equal(N.wheelPixels(1, 2, 700), 700);
    assert.equal(N.wheelPixels(-120, 0), -120);
    assert.ok(N.wheelScale(-100) < 1 && N.wheelScale(100) > 1);
    assert.ok(Math.abs(N.wheelScale(-100) * N.wheelScale(100) - 1) < 1e-12);
    assert.ok(Math.abs(N.wheelScale(-100) - 0.95) < 1e-12, 'the same speed as OrbitControls');
    assert.ok(N.wheelScale(-10, { pinch: true }) < N.wheelScale(-10));
    assert.equal(N.pinchScale(100, 200), 0.5, 'fingers apart zoom in');
    assert.equal(N.pinchScale(0, 200), 1);
});

test('over empty space the zoom uses the view plane or the last spot, never the world origin', () => {
    const camera = { x: 20, y: 10, z: 20 };
    const target = { x: 30, y: 0, z: 30 };
    const forward = unit(sub(target, camera));
    const viewPoint = N.viewPlaneAnchor(camera, forward, target, forward);
    assert.ok(distance(viewPoint, target) < 1e-9, 'straight ahead meets the orbit point');
    assert.equal(N.viewPlaneAnchor(camera, scale(forward, -1), target, forward), null, 'a ray away from the plane has no spot');

    const surface = { x: 31, y: 0, z: 29 };
    const options = { camera, orbitDistance: distance(camera, target) };
    assert.deepEqual(N.chooseAnchor({ ...options, surface, floorPoint: target, viewPoint }), { point: surface, source: 'surface' });
    assert.equal(N.chooseAnchor({ ...options, floorPoint: { x: 32, y: 0, z: 31 }, viewPoint }).source, 'floor');
    assert.equal(N.chooseAnchor({ ...options, floorPoint: { x: 900, y: 0, z: 900 }, viewPoint }).source, 'view', 'a floor point far beyond the view is not used');
    const last = { x: 29, y: 0, z: 28 };
    assert.deepEqual(N.chooseAnchor({ ...options, last }), { point: last, source: 'last' });
    assert.equal(N.chooseAnchor(options), null, 'nothing to zoom at: no spot, so no jump');
});

test('a new point to turn around keeps the view direction at a useful distance', () => {
    const camera = { x: 0, y: 40, z: 40 };
    const target = { x: 0, y: 0, z: 0 };
    const pivot = { x: 12, y: 0, z: -3 };
    const pose = N.focusPose(camera, target, pivot);
    assert.deepEqual(pose.target, pivot);
    assert.ok(Math.abs(distance(pose.camera, pivot) - 12) < 1e-9, 'a far camera comes to 12 m');
    assert.ok(dot(unit(sub(pose.camera, pose.target)), unit(sub(camera, target))) > 0.999999, 'seen from the same direction');
    const close = N.focusPose({ x: 12, y: 0.5, z: -2.5 }, target, pivot);
    assert.ok(Math.abs(distance(close.camera, pivot) - 1.5) < 1e-9, 'a camera very near the spot steps back to 1.5 m');
});

test('a double tap is two still taps close in time and place, never while a tool waits for a click', () => {
    const tap = N.createTapCounter();
    assert.equal(tap(100, 100, 0), false);
    assert.equal(tap(104, 98, 200), true, 'second tap: double');
    assert.equal(tap(104, 98, 300), false, 'a third tap starts again');
    assert.equal(tap(200, 200, 1000), false);
    assert.equal(tap(260, 200, 1100), false, 'too far apart');
    assert.equal(tap(260, 200, 1600), false, 'too late');
    assert.equal(tap(260, 200, 1700, false), false, 'a tap with a tool does not count');
    assert.equal(tap(260, 200, 1800), false, 'and does not pair with the next');
});

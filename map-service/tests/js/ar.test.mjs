// Run with: node --test tests/js/ar.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as M from '../../public/ar/ar-math.js';
import { CodeScanner } from '../../public/ar/code-scanner.js';

const DEG = Math.PI / 180;
const close = (actual, expected, tolerance = 1e-9, what = '') => assert.ok(Math.abs(actual - expected) <= tolerance, `${what} ${actual} is not within ${tolerance} of ${expected}`);
const closeVec = (actual, expected, tolerance, what = '') => expected.forEach((value, i) => close(actual[i], value, tolerance, `${what}[${i}]`));
const angleBetween = (a, b) => Math.abs(M.wrapAngle(a - b));

// A phone camera: 60 degree vertical field of view, 3:4 picture, slightly off-centre like a real AR camera.
function projection(fovYDeg = 60, aspect = 0.75, near = 0.05, far = 100) {
    const f = 1 / Math.tan((fovYDeg * DEG) / 2);
    const p = new Float32Array(16);
    p[0] = f / aspect;
    p[5] = f;
    p[8] = 0.02;
    p[9] = -0.01;
    p[10] = (far + near) / (near - far);
    p[11] = -1;
    p[14] = (2 * far * near) / (near - far);
    return p;
}

// Column-major camera-to-world transform: turn by yaw about +y, then pitch about +x, at a position.
function cameraMatrix(yawDeg, pitchDeg, at) {
    const cy = Math.cos(yawDeg * DEG);
    const sy = Math.sin(yawDeg * DEG);
    const cp = Math.cos(pitchDeg * DEG);
    const sp = Math.sin(pitchDeg * DEG);
    // R = Ry(yaw) * Rx(pitch), columns are the camera's x, y and z axes in the world.
    const x = [cy, 0, -sy];
    const y = [sy * sp, cp, cy * sp];
    const z = [sy * cp, -sp, cy * cp];
    return Float64Array.from([...x, 0, ...y, 0, ...z, 0, ...at, 1]);
}

// Deterministic small noise in normalised device units.
function jitter(seed) {
    let state = seed;
    return () => {
        state = (state * 1103515245 + 12345) % 2147483648;
        return (state / 2147483648 - 0.5) * 0.003;
    };
}

test('headings and turns about +y agree in the WebXR frame', () => {
    for (const heading of [0, 0.5, 1.7, -2.4, Math.PI]) {
        close(M.wrapAngle(M.headingOf(M.rotateY([1, 0, 0], heading)) - heading), 0, 1e-12, 'heading');
    }
    // A mall yaw of 90 degrees (north, +y) is -z in three.js.
    closeVec(M.rotateY([1, 0, 0], 90 * DEG), [0, 0, -1], 1e-12, 'north');
    assert.equal(M.wrapAngle(-Math.PI), Math.PI);
});

test('aligning at a QR code recovers the frame and converts both ways', () => {
    const truth = { angle: 0.7, offset: [1.5, -1.2, 3] };
    const qr = { x: 5, y: 10.8, z: 6.4, yaw: 270 };
    const centre = M.toXr(truth, qr);
    const aligned = M.alignAt(centre, 270 * DEG + truth.angle, qr);

    close(aligned.angle, 0.7, 1e-12, 'angle');
    closeVec(aligned.offset, truth.offset, 1e-12, 'offset');
    for (const point of [{ x: 0, y: 0, z: 0 }, { x: -3.2, y: 7, z: 1.5 }, { x: 12, y: -4, z: 5 }]) {
        const back = M.toMall(aligned, M.toXr(aligned, point));
        closeVec([back.x, back.y, back.z], [point.x, point.y, point.z], 1e-9, 'round trip');
    }
    // A mall direction keeps its yaw plus the alignment angle.
    const a = M.toXr(aligned, { x: 0, y: 0, z: 0 });
    const b = M.toXr(aligned, { x: Math.cos(30 * DEG), y: Math.sin(30 * DEG), z: 0 });
    close(M.wrapAngle(M.headingOf([b[0] - a[0], 0, b[2] - a[2]]) - (30 * DEG + 0.7)), 0, 1e-12, 'direction');
});

test('the floor can be put where the phone found it', () => {
    const aligned = M.onFloor({ angle: 0.3, offset: [1, 2, 3] }, -1.32, 5);
    assert.deepEqual(aligned.offset, [1, -6.32, 3]);
    close(M.toXr(aligned, { x: 2, y: 2, z: 5 })[1], -1.32, 1e-12, 'floor height');
});

test('several sightings average across the turn from -180 to 180 degrees', () => {
    const pose = M.averagePose([
        { centre: [0, 1, 0], heading: 179 * DEG },
        { centre: [0.02, 1, 0], heading: -179 * DEG },
    ]);
    close(Math.abs(pose.heading), Math.PI, 1e-9, 'heading');
    close(pose.spreadDeg, 1, 1e-9, 'spread');
    closeVec(pose.centre, [0.01, 1, 0], 1e-12, 'centre');
    close(pose.spreadM, 0.01, 1e-12, 'spread metres');
});

test('the pose of a QR code is found from its four corners in a picture', () => {
    const p = projection();
    const camera = cameraMatrix(30, -10, [1, 1.5, 2]);
    const view = M.invertRigid(camera);
    const eye = [1, 1.5, 2];
    const forward = [-camera[8], -camera[9], -camera[10]];
    const centre = [eye[0] + 1.1 * forward[0] + 0.12, eye[1] + 1.1 * forward[1] - 0.05, eye[2] + 1.1 * forward[2]];
    const towardsEye = M.headingOf([eye[0] - centre[0], 0, eye[2] - centre[2]]);
    const width = 0.18;
    const noise = jitter(7);

    for (const turnDeg of [0, 25, -35]) {
        const heading = towardsEye + turnDeg * DEG;
        const corners = M.codeCorners(centre, heading, width).map((corner) => M.projectToNdc(p, view, corner));
        const exact = M.estimateCodePose(corners, p, camera, width);
        closeVec(exact.centre, centre, 1e-5, `exact centre at ${turnDeg}`);
        close(angleBetween(exact.heading, heading), 0, 1e-5, `exact heading at ${turnDeg}`);
        close(exact.distance, Math.hypot(...centre.map((value, i) => value - eye[i])), 1e-5, 'distance');
        assert.ok(exact.error < 1e-6, 'an exact picture fits exactly');
        assert.ok(exact.ambiguity > 10, `an exact picture is not ambiguous (${exact.ambiguity})`);

        const noisy = corners.map(([x, y]) => [x + noise(), y + noise()]);
        const estimate = M.estimateCodePose(noisy, p, camera, width);
        assert.ok(Math.hypot(...estimate.centre.map((value, i) => value - centre[i])) < 0.02, `centre within 2 cm at ${turnDeg}`);
        assert.ok(angleBetween(estimate.heading, heading) < 2 * DEG, `heading within 2 degrees at ${turnDeg}: ${(angleBetween(estimate.heading, heading) / DEG).toFixed(2)}`);

        // A detector that starts the corners elsewhere gives the same pose.
        const turned = M.estimateCodePose([...corners.slice(1), corners[0]], p, camera, width);
        closeVec(turned.centre, centre, 1e-5, 'turned order');
        assert.equal(turned.turn, 3);
    }
});

test('a code printed at another size moves the estimate in proportion, and nonsense is refused', () => {
    const p = projection();
    const camera = cameraMatrix(0, 0, [0, 1.4, 0]);
    const view = M.invertRigid(camera);
    const centre = [0, 1.4, -1];
    // The code faces the camera (+z, heading -90 degrees).
    const corners = M.codeCorners(centre, -90 * DEG, 0.18).map((corner) => M.projectToNdc(p, view, corner));
    const right = M.estimateCodePose(corners, p, camera, 0.18);
    close(right.distance, 1, 1e-4, 'distance');
    close(angleBetween(right.heading, -90 * DEG), 0, 1e-4, 'facing the camera');
    const wrong = M.estimateCodePose(corners, p, camera, 0.24);
    close(wrong.distance / right.distance, 0.24 / 0.18, 0.01, 'size ratio');

    assert.equal(M.estimateCodePose([[0, 0], [0, 0], [0, 0], [0, 0]], p, camera, 0.18), null, 'a point is not a code');
    assert.equal(M.estimateCodePose([[0, 0], [0.1, 0]], p, camera, 0.18), null, 'two corners are not enough');
    assert.equal(M.estimateCodePose(corners, p, camera, 0), null, 'a code needs a size');
    closeVec(M.pixelToNdc(0, 0, 960, 540), [-1, 1], 1e-12, 'top-left pixel');
    closeVec(M.pixelToNdc(480, 270, 960, 540), [0, 0], 1e-12, 'centre pixel');
});

test('a scanned code gives its slug', () => {
    assert.equal(M.slugFromCode('http://127.0.0.1:8000/malls/niagara-city-mall/map/qr/k3j9x2m1q8wa'), 'k3j9x2m1q8wa');
    assert.equal(M.slugFromCode('https://mall.example/malls/x/map/qr/K3J9X2M1Q8WA/'), 'k3j9x2m1q8wa');
    assert.equal(M.slugFromCode('  k3j9x2m1q8wa '), 'k3j9x2m1q8wa');
    assert.equal(M.slugFromCode('https://example.com/qr/not a slug!'), null);
    assert.equal(M.slugFromCode(42), null);
});

// Ground floor: east 10 m, north 5 m, the lift up 5 m, then north 3 m and west 6 m on the first floor.
const route = {
    path: [
        { node_code: 'G-C01', floor_code: 'G', position: { x: 0, y: 0, z: 0 } },
        { node_code: 'G-N0001', floor_code: 'G', position: { x: 10, y: 0, z: 0 } },
        { node_code: 'G-X-Lift', floor_code: 'G', position: { x: 10, y: 5, z: 0 } },
        { node_code: '1-X-Lift', floor_code: '1', position: { x: 10, y: 5, z: 5 } },
        { node_code: '1-N0001', floor_code: '1', position: { x: 10, y: 8, z: 5 } },
        { node_code: 'E-1-105', floor_code: '1', position: { x: 4, y: 8, z: 5 } },
    ],
    steps: [
        { type: 'start', instruction: 'Start at Main entrance.', node_code: 'G-C01' },
        { type: 'walk', instruction: 'Walk 10 m.', node_code: 'G-C01' },
        { type: 'walk', instruction: 'Turn left and walk 5 m.', node_code: 'G-N0001' },
        { type: 'connector', instruction: 'Take Central Lift up to First floor.', node_code: 'G-X-Lift', to_floor_code: '1' },
        { type: 'walk', instruction: 'Walk 3 m.', node_code: '1-X-Lift' },
        { type: 'walk', instruction: 'Turn left and walk 6 m.', node_code: '1-N0001' },
        { type: 'arrive', instruction: 'Arrive at Shop 1-105.', node_code: 'E-1-105' },
    ],
};

test('the route is measured and split by floor', () => {
    const lengths = M.pathLengths(route.path);
    assert.deepEqual(lengths, [0, 10, 15, 20, 23, 29]);
    assert.deepEqual(M.routeRuns(route.path), [{ floor: 'G', from: 0, to: 2 }, { floor: '1', from: 3, to: 5 }]);
    assert.deepEqual(M.pointAt(route.path, lengths, 12.5), { x: 10, y: 2.5, z: 0, floor_code: 'G' });
    assert.deepEqual(M.pointAt(route.path, lengths, 99), { x: 4, y: 8, z: 5, floor_code: '1' });
});

test('the visitor is found on the route of their floor', () => {
    const lengths = M.pathLengths(route.path);
    const ground = M.locate(route.path, lengths, 'G', { x: 5, y: 1 });
    close(ground.distance, 1, 1e-12, 'ground distance');
    close(ground.along, 5, 1e-12, 'ground along');
    const first = M.locate(route.path, lengths, '1', { x: 7, y: 9 });
    close(first.distance, 1, 1e-12, 'first-floor distance');
    close(first.along, 26, 1e-12, 'first-floor along');
    assert.equal(M.locate(route.path, lengths, 'B1', { x: 0, y: 0 }), null);
});

test('the next step and its distance follow the visitor along the route', () => {
    const starts = M.stepStarts(route, M.pathLengths(route.path));
    assert.deepEqual(starts.map((step) => step.at), [0, 0, 10, 15, 20, 23, 29]);

    const next = (along) => {
        const found = M.nextStep(starts, along);
        return [found.step.instruction, Math.round(found.distance * 10) / 10];
    };
    assert.deepEqual(next(0), ['Walk 10 m.', 0]);
    assert.deepEqual(next(5), ['Turn left and walk 5 m.', 5]);
    assert.deepEqual(next(10.5), ['Turn left and walk 5 m.', 0]);
    assert.deepEqual(next(12), ['Take Central Lift up to First floor.', 3]);
    assert.deepEqual(next(24.5), ['Arrive at Shop 1-105.', 4.5]);
    assert.deepEqual(next(29), ['Arrive at Shop 1-105.', 0]);
});

test('the step card shows the step being walked now, and the next one from 2 m before it', () => {
    const starts = M.stepStarts(route, M.pathLengths(route.path));
    const current = (along) => M.currentStep(starts, along).step.instruction;
    // At the start, past the start and half-way: still the first walk (not the step after it).
    assert.equal(current(0), 'Walk 10 m.');
    assert.equal(current(1.5), 'Walk 10 m.');
    assert.equal(current(7.9), 'Walk 10 m.');
    // 2 m before the turn it shows the turn, and keeps it while walking that stretch.
    assert.equal(current(8), 'Turn left and walk 5 m.');
    assert.equal(current(12.9), 'Turn left and walk 5 m.');
    assert.equal(current(13), 'Take Central Lift up to First floor.');
    assert.equal(current(27), 'Arrive at Shop 1-105.');
    // Back near the start (a new line-up there): the first walk again.
    assert.equal(current(0.5), 'Walk 10 m.');
    assert.equal(M.currentStep(starts, 0).number, 1, 'the opening start step gives way at once');
    assert.equal(M.currentStep([], 3), null);
    assert.equal(M.currentStep([{ type: 'walk', at: 0 }], 3).number, 0);
});

test('camera mode draws the lane only to the next turn and a little past it, not through the walls after it', () => {
    const starts = M.stepStarts(route, M.pathLengths(route.path));
    const walk = M.currentStep(starts, 3).number;
    // 3 m into the 10 m walk: the lane ends 1.5 m past the turn at 10 m.
    assert.equal(M.laneLimit(starts, walk, 3, 3), 11.5);
    // The lane starts from the floor's first point, so the same place can be further along it.
    assert.equal(M.laneLimit(starts, walk, 3, 4), 12.5);
    // Past the counted turn but the card not moved yet: only the stub ahead.
    assert.equal(M.laneLimit(starts, walk, 11, 11), 12.5);
    assert.equal(M.laneLimit(starts, walk, 3, 3, 0.5), 10.5, 'the stub length can be given');
    // The last stretch before the arrival is drawn whole: it ends at the destination.
    assert.equal(M.laneLimit(starts, starts.length - 2, 25, 25), Infinity);
    assert.equal(M.laneLimit(starts, starts.length - 1, 29, 29), Infinity);
    assert.equal(M.laneLimit([], 0, 0, 0), Infinity);
});

test('floor arrows are spaced along the route with the heading of their piece', () => {
    const arrows = M.placeAlong(route.path.slice(0, 3), 2, 1);
    assert.deepEqual(arrows.map((arrow) => [arrow.x, arrow.y]), [[1, 0], [3, 0], [5, 0], [7, 0], [9, 0], [10, 1], [10, 3], [10, 5]]);
    close(arrows[0].heading, 0, 1e-12, 'east');
    close(arrows[5].heading, Math.PI / 2, 1e-12, 'north');
});

test('steps get arrows, bearings say which way to turn, and the nearest node is found', () => {
    assert.deepEqual(route.steps.map(M.stepIcon), ['ahead', 'ahead', 'left', 'up', 'ahead', 'left', 'arrive']);
    assert.equal(M.stepIcon({ type: 'connector', instruction: 'Take East Escalator Down to Ground floor.' }), 'down');
    assert.equal(M.stepIcon({ type: 'walk', instruction: 'Bear right and walk 4 m.' }), 'bear-right');
    assert.equal(M.stepIcon({ type: 'walk', instruction: 'Turn around and walk 2 m.' }), 'back');

    close(M.bearingTo(0, [0, 0, 0], [0, 0, -1]), 90, 1e-9, 'north is to the left of east');
    close(M.bearingTo(0, [0, 0, 0], [0, 0, 1]), -90, 1e-9, 'south is to the right');
    close(Math.abs(M.bearingTo(0, [0, 0, 0], [-1, 0, 0])), 180, 1e-9, 'west is behind');

    const nodes = [{ code: 'G-N1', floor: 'G', x: 0, y: 0 }, { code: 'G-N2', floor: 'G', x: 4, y: 0 }, { code: '1-N1', floor: '1', x: 3, y: 0 }];
    assert.deepEqual(M.nearestNode(nodes, 'G', { x: 3, y: 0.5 }).code, 'G-N2');
    assert.equal(M.nearestNode(nodes, 'B1', { x: 0, y: 0 }), null);
});

test('CodeScanner.dispose releases WebGL resources cleanly and foreign QR codes do not match map checkpoints', () => {
    const deleted = [];
    const gl = {
        deleteProgram: (v) => deleted.push(['program', v]),
        deleteVertexArray: (v) => deleted.push(['vao', v]),
        deleteSampler: (v) => deleted.push(['sampler', v]),
        deleteFramebuffer: (v) => deleted.push(['fbo', v]),
        deleteTexture: (v) => deleted.push(['tex', v]),
    };
    const origWindow = globalThis.window;
    globalThis.window = {
        XRWebGLBinding: class {},
        BarcodeDetector: class {},
    };
    try {
        const scanner = new CodeScanner({ getContext: () => gl }, {}, () => false);
        scanner.program = 'p1';
        scanner.vertexArray = 'v1';
        scanner.sampler = 's1';
        // The QR picture and the small brightness read for the wall touch (ISM-203) each have their own target.
        scanner.slots = {
            main: { framebuffer: 'f1', target: 't1', buffer: new Uint8Array(4) },
            small: { framebuffer: 'f2', target: 't2', buffer: new Uint8Array(4) },
        };
        scanner.dispose();
        assert.deepEqual(deleted, [['program', 'p1'], ['vao', 'v1'], ['sampler', 's1'], ['fbo', 'f1'], ['tex', 't1'], ['fbo', 'f2'], ['tex', 't2']]);
        assert.equal(scanner.program, null);
        assert.deepEqual(scanner.slots, {});
    } finally {
        globalThis.window = origWindow;
    }

    const mapCodes = new Map([['k3j9x2m1q8wa', { checkpoint_code: 'G-C01' }]]);
    assert.equal(mapCodes.get(M.slugFromCode('https://other-mall.example/malls/other/map/qr/foreign999999')), undefined);
});

test('CodeScanner.luminance reads the camera picture small for the wall touch, and gives nothing without a camera picture', () => {
    const origWindow = globalThis.window;
    globalThis.window = {
        XRWebGLBinding: class { getCameraImage() { return 'camera-texture'; } },
        BarcodeDetector: class {},
    };
    try {
        const renderer = { getContext: () => ({}), getRenderTarget: () => 'target', resetState: () => {}, setRenderTarget: (value) => { renderer.restored = value; } };
        const scanner = new CodeScanner(renderer, {}, () => false);
        const reads = [];
        scanner.read = (texture, width, height, slot) => {
            reads.push([texture, width, height, slot]);
            return new Uint8Array(width * height * 4).fill(5); // nearly black: a covered camera
        };
        const frame = (camera) => ({ getViewerPose: () => ({ views: [{ camera }] }) });
        const luma = scanner.luminance(frame({ width: 1920, height: 1080 }), {});
        assert.deepEqual(reads, [['camera-texture', 32, 24, 'small']]);
        assert.ok(luma.mean < 0.03 && luma.darkShare === 1, JSON.stringify(luma));
        assert.equal(renderer.restored, 'target', 'the renderer gets its own render target back');
        assert.equal(scanner.luminance(frame(undefined), {}), null, 'no camera picture (tracking lost): no reading');
        assert.equal(scanner.luminance({ getViewerPose: () => null }, {}), null);
    } finally {
        globalThis.window = origWindow;
    }
});

test('3D deviceCameraBasis has zero gimbal lock upright and rotates full 360 degrees accurately', () => {
    // Upright portrait facing North (+Y): alpha=0, beta=90, gamma=0
    const north = M.deviceCameraBasis(0, 90, 0);
    closeVec(north.right, [1, 0, 0], 1e-9, 'north right=East');
    closeVec(north.up, [0, 0, 1], 1e-9, 'north up=Up');
    closeVec(north.forward, [0, 1, 0], 1e-9, 'north forward=North');
    close(north.yaw, Math.PI / 2, 1e-9, 'north yaw');

    // Turning 90 deg right (clockwise from above -> alpha=270): faces East (+X), right is South (-Y)
    const east = M.deviceCameraBasis(270, 90, 0);
    closeVec(east.forward, [1, 0, 0], 1e-9, 'east forward=East');
    closeVec(east.right, [0, -1, 0], 1e-9, 'east right=South');

    // Tilted upward past vertical (beta=100): smooth forward.z > 0 with zero jump
    const upTilt = M.deviceCameraBasis(0, 100, 0);
    assert.ok(upTilt.forward[1] > 0.95 && upTilt.forward[2] > 0.15, 'tilting past vertical looks slightly upward');

    // Pinhole mall projection: left point projects to x < w/2, right to x > w/2, behind has inFront=false
    const basis = M.headingBasis(0, -0.1);
    const eye = { x: 0, y: 0, z: 1.5 };
    const ahead = M.projectMallPoint({ x: 8, y: 0, z: 0 }, eye, basis, 400, 800, 60);
    const left = M.projectMallPoint({ x: 8, y: 3, z: 1.5 }, eye, basis, 400, 800, 60);
    const right = M.projectMallPoint({ x: 8, y: -3, z: 1.5 }, eye, basis, 400, 800, 60);
    const behind = M.projectMallPoint({ x: -5, y: 0, z: 0 }, eye, basis, 400, 800, 60);
    assert.equal(ahead.inFront, true);
    close(ahead.x, 200, 1e-6, 'ahead centered');
    assert.ok(left.inFront && left.x < 200 && left.right < 0, 'left is on left side of screen');
    assert.ok(right.inFront && right.x > 200 && right.right > 0, 'right is on right side of screen');
    assert.equal(behind.inFront, false);
});

test('alignFromPose + projectMallViaXr keeps destination static in physical space while visitor walks', () => {
    const proj = projection(60, 0.5);
    const startCam = cameraMatrix(0, 0, [0, 1.5, 0]); // facing -Z in XR (heading +90 deg)
    const mallStart = { x: 2, y: 3, z: 0 };
    const mallGoal = { x: 12, y: 3, z: 0 }; // 10 m straight ahead along mall +X (routeHeading = 0)

    const frame = M.alignFromPose(startCam, mallStart, 0, 1.5);
    const pAtStart = M.projectMallViaXr(mallGoal, frame, proj, M.invertRigid(startCam), 400, 800);
    assert.equal(pAtStart.inFront, true);
    close(pAtStart.depth, 10, 1e-6, 'goal starts 10 m ahead');

    // Visitor physically walks 4 m forward (-Z in XR) -> static goal is now 6 m ahead and larger on screen!
    const walkedCam = cameraMatrix(0, 0, [0, 1.5, -4]);
    const pAfterWalk = M.projectMallViaXr(mallGoal, frame, proj, M.invertRigid(walkedCam), 400, 800);
    assert.equal(pAfterWalk.inFront, true);
    close(pAfterWalk.depth, 6, 1e-6, 'static goal is 6 m ahead after walking 4 m');
    assert.ok(pAfterWalk.scale > pAtStart.scale, 'static goal grows naturally closer');

    // Visitor's live mall coordinate moved from x=2 to x=6
    const liveMall = M.toMall(frame, [walkedCam[12], walkedCam[13], walkedCam[14]]);
    close(liveMall.x, 6, 1e-6, 'live mall X advanced 4 m');
    close(liveMall.y, 3, 1e-6, 'live mall Y stayed on corridor');
});

test('aligning at G-L22 from opposite starting orientations lands the virtual doorway sign on the exact same physical doorway', () => {
    const gL22 = { x: 0, y: 0, z: 1.4, yaw: 90 }; // Wall QR facing North (+Y in mall)
    const doorwaySign = { x: 10, y: 2.5, z: 2.4 }; // Shop doorway 10 m down the corridor

    // Physical building frame in real world: QR hangs at real world [3, 1.4, -2] facing XR heading +40 deg
    const physicalTruth = { angle: (40 - 90) * DEG, offset: [3, 0, -2] };
    const qrPhysicalPos = M.toXr(physicalTruth, gL22);
    const qrPhysicalHeading = M.wrapAngle(gL22.yaw * DEG + physicalTruth.angle);

    // Run 1: Visitor opens AR facing along corridor (XR session frame rotated +0 deg from physical building)
    const frameRun1 = M.alignAt(qrPhysicalPos, qrPhysicalHeading, gL22);
    const signInRun1 = M.toXr(frameRun1, doorwaySign);

    // Run 2: Visitor opens AR facing the OPPOSITE wall (XR session rotated 180 deg relative to building!)
    const rot180 = (v) => M.rotateY(v, Math.PI);
    const qrPosRun2 = rot180(qrPhysicalPos);
    const qrHeadingRun2 = M.wrapAngle(qrPhysicalHeading + Math.PI);
    const frameRun2 = M.alignAt(qrPosRun2, qrHeadingRun2, gL22);
    // Rotate Run 2's virtual sign back into the shared physical building frame -> MUST match Run 1 identically!
    const signInRun2Physical = rot180(M.toXr(frameRun2, doorwaySign));

    closeVec(signInRun2Physical, signInRun1, 1e-9, 'virtual sign lands on the exact same physical doorway');
});

test('filterCorridorAnnotations filters by floor, corridor segment, behind-visitor, and gives destination top priority', () => {
    const corridor = [
        { x: 0, y: 0 },
        { x: 20, y: 0 },
    ];
    const annotations = [
        { id: 'ad-near', kind: 'advertisement', floor_code: 'G', text: 'Promo', position: { x: 6, y: 1.5 } },
        { id: 'sign-other', kind: 'shop_sign', floor_code: 'G', unit_code: 'G-02', text: 'Cafe', position: { x: 8, y: -1.5 } },
        { id: 'sign-dest', kind: 'shop_sign', floor_code: 'G', unit_code: 'G-08', text: 'Style Avenue', position: { x: 25, y: 0 } },
        { id: 'sign-behind-wall', kind: 'shop_sign', floor_code: 'G', unit_code: 'G-99', text: 'Hidden Room', position: { x: 10, y: 12 } },
        { id: 'ad-behind-user', kind: 'advertisement', floor_code: 'G', text: 'Passed Ad', position: { x: 1, y: 0.5 } },
        { id: 'sign-other-floor', kind: 'shop_sign', floor_code: 'F1', unit_code: 'F1-01', text: 'Upstairs', position: { x: 10, y: 0 } },
    ];

    const visible = M.filterCorridorAnnotations(annotations, {
        floor: 'G',
        origin: { x: 5, y: 0 },
        corridorPts: corridor,
        visitorAlong: 5,
        destinationUnit: 'G-08',
        destinationName: 'Style Avenue',
        maxLateralM: 6.5,
        maxForwardM: 30,
    });

    assert.deepEqual(
        visible.map((v) => v.ann.id),
        ['sign-dest', 'sign-other', 'ad-near'],
        'destination first, then corridor shop sign, then corridor ad; other-floor, off-corridor, and behind-user excluded'
    );
});

test('an app\'s built-in browser is told apart from Chrome, and the page can be reopened in Chrome', () => {
    const chrome = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
    const webView = 'Mozilla/5.0 (Linux; Android 14; SM-S918B; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36';

    assert.equal(M.inAppBrowser(chrome), null, 'Chrome, and Chrome Custom Tabs, are a real browser');
    assert.equal(M.inAppBrowser('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36'), null);
    assert.equal(M.inAppBrowser('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'), null);
    assert.equal(M.inAppBrowser(`${webView} Instagram 361.0.0.35.82 Android (34/14; 480dpi)`), 'Instagram');
    assert.equal(M.inAppBrowser(`${webView} [FB_IAB/FB4A;FBAV/489.0.0.62.109;]`), 'Facebook');
    assert.equal(M.inAppBrowser(`${webView} [FB_IAB/Orca-Android;FBAV/480.0.0.40.109;]`), 'Messenger');
    assert.equal(M.inAppBrowser(`${webView} WhatsApp/2.24.25.78 A`), 'WhatsApp');
    assert.equal(M.inAppBrowser(`${webView} musical_ly_2023709030 BytedanceWebview/d8a21c6`), 'TikTok');
    assert.equal(M.inAppBrowser(`${webView} Line/14.19.1`), 'LINE');
    assert.equal(M.inAppBrowser(webView), 'app', 'any other Android WebView');
    assert.equal(M.inAppBrowser('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/22B83 Instagram 361.0.0.25.84'), 'Instagram');
    assert.equal(M.inAppBrowser(''), null);
    assert.equal(M.inAppBrowser(undefined), null);

    assert.equal(
        M.chromeIntentUrl('https://maps.example.test/embed/maps/m-1/ar?t=abc.def&lang=bn#preview'),
        'intent://maps.example.test/embed/maps/m-1/ar?t=abc.def&lang=bn#Intent;scheme=https;package=com.android.chrome;S.browser_fallback_url='
            + encodeURIComponent('https://maps.example.test/embed/maps/m-1/ar?t=abc.def&lang=bn') + ';end',
    );
    assert.equal(
        M.chromeIntentUrl('http://127.0.0.1:8100/embed/maps/m-1/ar?t=x'),
        'intent://127.0.0.1:8100/embed/maps/m-1/ar?t=x#Intent;scheme=http;package=com.android.chrome;S.browser_fallback_url=' + encodeURIComponent('http://127.0.0.1:8100/embed/maps/m-1/ar?t=x') + ';end',
    );
    assert.equal(M.chromeIntentUrl('blob:https://maps.example.test/1'), 'blob:https://maps.example.test/1');
});

test('a QR code seen by the camera gives the camera\'s heading: against the code\'s facing, turned by where it sits in the picture', () => {
    const deg = (radians) => Math.round((radians / M.DEG) * 100) / 100;

    // The code faces +x (yaw 0): standing in front of it the camera looks along -x (180°).
    assert.equal(Math.abs(deg(M.headingFacingCode(0, 320, 640, 60))), 180);
    assert.equal(deg(M.headingFacingCode(90, 320, 640, 60)), -90);
    // At the right edge of a 60° picture the code is 30° right (clockwise) of where the camera looks,
    // so the camera looks 30° left of the code: heading = 270° + 30° = 300° = -60°.
    assert.equal(deg(M.headingFacingCode(90, 640, 640, 60)), -60);
    assert.equal(deg(M.headingFacingCode(90, 0, 640, 60)), -120);
    // A quarter of the way in: atan(0.5 · tan 30°) ≈ 16.1°.
    assert.equal(deg(M.headingFacingCode(90, 480, 640, 60)), -73.9);
    // No usable picture size or position: straight at the code.
    assert.equal(deg(M.headingFacingCode(90, NaN, 640)), -90);
    assert.equal(deg(M.headingFacingCode(90, 100, 0)), -90);
    assert.equal(deg(M.headingFacingCode('x', 320, 640)), 180);

    assert.equal(M.codeCentreX({ cornerPoints: [{ x: 100, y: 0 }, { x: 200, y: 0 }, { x: 200, y: 90 }, { x: 100, y: 90 }] }), 150);
    assert.equal(M.codeCentreX({ boundingBox: { x: 40, y: 0, width: 60, height: 60 } }), 70);
    assert.ok(Number.isNaN(M.codeCentreX({})));
});

// ---- live tracking measures the distance; the compass helps (ISM-204) ------

// A camera at `eye` looking straight at `target` (see cameraMatrix: yaw 0 looks along -z, heading 90°).
function lookingAt(eye, target) {
    const d = target.map((value, i) => value - eye[i]);
    const yawDeg = M.headingOf(d) / DEG - 90;
    const pitchDeg = Math.atan2(d[1], Math.hypot(d[0], d[2])) / DEG;
    return cameraMatrix(yawDeg, pitchDeg, eye);
}

// A code hung on the wall z = -2 (facing +z, heading -90°) and printed 9 cm wide, while the map says 18 cm.
const wallCode = { centre: [0, 1.4, -2], heading: -90 * DEG, printed: 0.09, onMap: 0.18 };

function sightingFrom(eye, noise = null) {
    const p = projection();
    const camera = lookingAt(eye, wallCode.centre);
    const view = M.invertRigid(camera);
    let corners = M.codeCorners(wallCode.centre, wallCode.heading, wallCode.printed).map((corner) => M.projectToNdc(p, view, corner));
    if (noise) {
        corners = corners.map(([x, y]) => [x + noise(), y + noise()]);
    }
    const fit = M.estimateCodePose(corners, p, camera, wallCode.onMap);
    return { eye, centre: fit.centre, heading: fit.heading, fit };
}

test('a code printed at half the size on the map is seen twice as far, but facing the right way', () => {
    const s = sightingFrom([0.3, 1.5, 0]);
    const trueDistance = Math.hypot(0.3, 0.1, 2);
    close(s.fit.distance, 2 * trueDistance, 1e-4, 'twice as far');
    close(angleBetween(s.heading, wallCode.heading), 0, 1e-5, 'facing');
});

test('a hit test on the wall measures how far the code really is, and other surfaces are refused', () => {
    const s = sightingFrom([0.3, 1.5, 0]);
    const wall = { point: [0.8, 1.2, -2], normal: [0, 0, 1] };
    close(M.scaleFromWall(s.eye, s, wall), 0.5, 1e-6, 'half the width on the map');
    // The normal may point into the wall as well.
    close(M.scaleFromWall(s.eye, s, { ...wall, normal: [0, 0, -1] }), 0.5, 1e-6, 'normal turned round');
    // A code printed right measures 1.
    const right = { ...s, centre: s.centre.map((value, i) => s.eye[i] + (value - s.eye[i]) / 2) };
    close(M.scaleFromWall(s.eye, right, wall), 1, 1e-6, 'right size');

    assert.equal(M.scaleFromWall(s.eye, s, { point: [0, 0, -1], normal: [0, 1, 0] }), null, 'the floor');
    assert.equal(M.scaleFromWall(s.eye, s, { point: [2, 1.4, -1], normal: [1, 0, 0] }), null, 'a wall facing another way');
    assert.equal(M.scaleFromWall(s.eye, s, { point: [6, 1.4, -2], normal: [0, 0, 1] }), null, 'the same plane far off (another wall)');
    assert.equal(M.scaleFromWall(s.eye, s, { point: [0, 1.4, -40], normal: [0, 0, 1] }), null, 'a scale beyond three times');
});

test('walking while the code is seen measures its distance, whichever way the camera moves', () => {
    const exact = [[0.3, 1.5, 0], [0.3, 1.5, -0.8], [-0.4, 1.45, -0.5]].map((eye) => sightingFrom(eye));
    const measured = M.scaleFromMotion(exact);
    close(measured.scale, 0.5, 1e-6, 'scale');
    assert.ok(measured.baseline > 0.7, `baseline ${measured.baseline}`);
    for (const s of M.rescaleSightings(exact, measured.scale)) {
        closeVec(s.centre, wallCode.centre, 1e-5, 'corrected centre');
    }
    // Only walking towards the code is enough.
    close(M.scaleFromMotion(exact.slice(0, 2)).scale, 0.5, 1e-6, 'straight towards the code');

    const noise = jitter(11);
    const noisy = [[0.3, 1.5, 0], [0.1, 1.5, -0.4], [0.3, 1.5, -0.8], [-0.4, 1.45, -0.5]].map((eye) => sightingFrom(eye, noise));
    const rough = M.scaleFromMotion(noisy);
    assert.ok(Math.abs(rough.scale - 0.5) < 0.05, `noisy scale ${rough.scale}`);

    assert.equal(M.scaleFromMotion([exact[0], exact[0]]), null, 'standing still');
    assert.equal(M.scaleFromMotion([exact[0], sightingFrom([0.35, 1.5, 0.05])]), null, 'a few centimetres');
    assert.equal(M.scaleFromMotion([exact[0]]), null, 'one sighting');
    const disagree = [exact[0], { ...exact[1], centre: [5, 1.4, -9] }];
    assert.equal(M.scaleFromMotion(disagree), null, 'sightings that do not meet');
});

test('the scale comes from the wall first, then movement, then an earlier measurement, then the map', () => {
    const still = [sightingFrom([0.3, 1.5, 0]), sightingFrom([0.3, 1.5, 0])];
    const walked = [sightingFrom([0.3, 1.5, 0]), sightingFrom([0.3, 1.5, -0.8])];
    assert.deepEqual(M.chooseScale(still.map((s, i) => ({ ...s, wallScale: [0.48, 0.52][i] }))), { scale: 0.5, source: 'wall' });
    assert.deepEqual(M.chooseScale([...still, still[0]].map((s, i) => ({ ...s, wallScale: [0.6, 0.49, 0.5][i] }))), { scale: 0.5, source: 'wall' });
    const motion = M.chooseScale(walked.map((s, i) => ({ ...s, wallScale: i === 0 ? 2 : null })));
    assert.equal(motion.source, 'motion', 'one wall reading is not enough');
    close(motion.scale, 0.5, 1e-6);
    assert.deepEqual(M.chooseScale(still, { scale: 0.5, source: 'wall' }), { scale: 0.5, source: 'known' });
    assert.deepEqual(M.chooseScale(still, { scale: 1, source: 'width' }), { scale: 1, source: 'width' });
    assert.deepEqual(M.chooseScale(still), { scale: 1, source: 'width' });
    assert.deepEqual(M.chooseScale([]), { scale: 1, source: 'width' });
});

test('with the measured scale, a code printed at the wrong size still puts a doorway sign on the doorway', () => {
    const qr = { x: 4, y: 8, z: 1.4, yaw: 270 };            // the code on the map, facing south
    const doorway = { x: 14, y: 7.5, z: 2.4 };             // a shop sign 10 m along the corridor
    const truth = M.alignAt(wallCode.centre, wallCode.heading, qr);
    const physical = M.toXr(truth, doorway);

    const sightings = [[0.3, 1.5, 0], [0.3, 1.5, -0.8], [-0.4, 1.45, -0.5]].map((eye) => sightingFrom(eye));
    const byWidth = M.averagePose(sightings);
    const widthError = Math.hypot(...M.toXr(M.alignAt(byWidth.centre, byWidth.heading, qr), doorway).map((v, i) => v - physical[i]));
    assert.ok(widthError > 1.5, `with the width on the map the sign is ${widthError.toFixed(2)} m off`);

    const chosen = M.chooseScale(sightings);
    const measured = M.averagePose(M.rescaleSightings(sightings, chosen.scale));
    const error = Math.hypot(...M.toXr(M.alignAt(measured.centre, measured.heading, qr), doorway).map((v, i) => v - physical[i]));
    assert.ok(error < 0.01, `with the measured scale the sign is ${error.toFixed(3)} m off`);
});

test('the compass turn of a map is learned at QR codes and refused when the readings disagree', () => {
    const day = 86400000;
    let saved = [];
    for (const [i, deg] of [[0, 178], [1, -179], [2, 176]].entries()) {
        saved = M.learnCompassTurn(saved, deg[1] * DEG, i * 1000);
    }
    const turn = M.compassTurn(saved, 5000);
    close(angleBetween(turn.turn, 178.33 * DEG), 0, 0.01 * DEG, 'mean across ±180°');
    assert.equal(turn.count, 3);
    assert.ok(turn.spreadDeg < 3);

    assert.equal(M.compassTurn([], 0), null, 'nothing learned yet');
    assert.equal(M.compassTurn(saved, 61 * day), null, 'too old');
    assert.equal(M.compassTurn(M.learnCompassTurn(saved, 120 * DEG, 6000), 7000), null, 'one reading far off');
    assert.equal(M.learnCompassTurn(saved, NaN, 1).length, 3, 'no reading, nothing kept');

    let many = [];
    for (let i = 0; i < 12; i++) many = M.learnCompassTurn(many, 0.1 * i, i);
    assert.equal(many.length, 8, 'the newest eight stay');
    assert.equal(many[0].at, 4);
    const cleaned = M.learnCompassTurn([{ turn: 'x' }, null], 0.2, 9);
    assert.equal(cleaned.length, 1, 'broken entries dropped');
    close(cleaned[0].turn, 0.2, 1e-12, 'kept turn');

    close(M.meanAngle([170 * DEG, -170 * DEG]).mean, Math.PI, 1e-9, 'mean');
    assert.equal(M.meanAngle([]), null);
});

test('the compass warns once when tracking turns away from it, and not for a short wobble', () => {
    let watch = null;
    const run = (from, to, trackedDeg, compassDeg) => {
        const fired = [];
        for (let now = from; now <= to; now += 100) {
            watch = M.watchDrift(watch, trackedDeg * DEG, compassDeg * DEG, now);
            if (watch.drifted) fired.push(now);
        }
        return fired;
    };
    // The gap tracked − compass is 70° when lined up; it settles in the first 1.5 s.
    assert.deepEqual(run(0, 2000, 100, 30), []);
    close(watch.settled, 70 * DEG, 1e-9, 'settled gap');
    // Both turn together: no drift.
    assert.deepEqual(run(2100, 6000, 250, 180), []);
    // A two-second wobble of the compass near a steel pillar: no warning.
    assert.deepEqual(run(6100, 8000, 250, 140), []);
    assert.deepEqual(run(8100, 9000, 250, 180), []);
    // Tracking 35° off for good: one warning after it has held for 4 s (plus smoothing).
    const fired = run(9100, 20000, 285, 180);
    assert.equal(fired.length, 1, `warned at ${fired}`);
    assert.ok(fired[0] >= 13100 && fired[0] < 15000, `warned at ${fired[0]}`);
    assert.ok(watch.offDeg > 30);
    // Back in line: the watch can warn again later.
    run(20100, 25000, 250, 180);
    assert.equal(watch.fired, false);
});

test('every maths function the AR page, the scanner and the renderer call exists', async () => {
    const { readFile } = await import('node:fs/promises');
    for (const file of ['ar.js', 'code-scanner.js', 'xr-renderer.js']) {
        const source = await readFile(new URL(`../../public/ar/${file}`, import.meta.url), 'utf8');
        const used = new Set([...source.matchAll(/\bM\.([A-Za-z_$][\w$]*)/g)].map((match) => match[1]));
        assert.ok(used.size > 0, `${file} uses the maths`);
        for (const name of used) {
            assert.ok(name in M, `${file} calls M.${name}, which ar-math.js does not export`);
        }
    }
});

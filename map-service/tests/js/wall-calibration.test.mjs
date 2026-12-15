// Run with: node --test tests/js/wall-calibration.test.mjs   (from map-service; Node 20+, no packages)
// Connecting the phone to the wall at a QR code (ISM-203): the maths and the calibration, on a simulated phone.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as M from '../../public/ar/ar-math.js';
import { WallCalibration, WALL_DEFAULTS } from '../../public/ar/wall-calibration.js';

const DEG = Math.PI / 180;
const close = (actual, expected, tolerance, what = '') => assert.ok(Math.abs(actual - expected) <= tolerance, `${what} ${actual} is not within ${tolerance} of ${expected}`);
const angleOff = (a, b) => Math.abs(M.wrapAngle(a - b)) / DEG;
const distance = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1], a[2] - b[2]);
const add = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const scale = (a, s) => [a[0] * s, a[1] * s, a[2] * s];

/** A WebXR camera transform looking level along `heading` from `at` (column-major, -z is the view direction). */
function camera(heading, at) {
    const x = [Math.sin(heading), 0, Math.cos(heading)];
    const z = [-Math.cos(heading), 0, Math.sin(heading)];
    return Float64Array.from([...x, 0, 0, 1, 0, 0, ...z, 0, ...at, 1]);
}

/**
 * The truth of one scene: the map sits in the WebXR frame turned by 0.6 rad; the code hangs on a wall
 * facing mall yaw 90°. The QR code's own line-up is 8° off in facing and puts the code 15 cm too deep.
 */
function scene({ headingErrorDeg = 8, depthErrorM = 0.15 } = {}) {
    const truth = { angle: 0.6, offset: [1, 0, -2] };
    const qr = { x: 5, y: 3, z: 1.4, yaw: 90, width: 0.18 };
    const centre = M.toXr(truth, qr);
    const facing = M.wrapAngle(qr.yaw * DEG + truth.angle);
    const normal = M.headingVector(facing);
    // The QR code was seen from 1.2 m in front and 0.3 m to the side.
    const eye = add(add(centre, scale(normal, 1.2)), scale([-normal[2], 0, normal[0]], 0.3));
    const sight = scale(add(centre, scale(eye, -1)), 1 / distance(centre, eye));
    const fixCentre = add(centre, scale(sight, depthErrorM));
    const fixHeading = M.wrapAngle(facing + headingErrorDeg * DEG);
    const fix = { slug: 'gl22', label: 'Entrance A', floor: 'G', qr, heading: fixHeading, centre: fixCentre, eye, frame: M.alignAt(fixCentre, fixHeading, qr) };
    return { truth, qr, centre, facing, normal, fix };
}

/** A point on the code's wall, `along` metres to the side of the code and `up` metres above it. */
function onWall(world, along, up) {
    const side = [-world.normal[2], 0, world.normal[0]];
    return add(add(world.centre, scale(side, along)), [0, up, 0]);
}

const LINK = 1.1; // tracked heading − gyroscope heading
const UPRIGHT = [0, 9.81, 0];
const STILL = { alpha: 0.2, beta: 0.3, gamma: 0.1 };
const BRIGHT = { mean: 0.45, darkShare: 0.05 };
const DARK = { mean: 0.03, darkShare: 0.98 };

/**
 * Runs a calibration through a walk to the wall, a touch and a lift. Each phase can change the sample.
 * The gyroscope basis follows the true camera heading minus LINK (plus `gyroError` while touching).
 */
function run(world, { approach = {}, touch = {}, lift = {}, touchMs = 2200, liftMs = 1200, options = {}, mode = 'xr', fix = world.fix } = {}) {
    const calibration = new WallCalibration({ fix, mode, options, now: 0 });
    const intoWall = M.wrapAngle(world.facing + Math.PI);
    let t = 0;
    let yawTotal = 0.3;
    const statuses = [];
    const step = (sample) => {
        t += 16;
        const status = calibration.update({ time: t, ...sample(t) });
        statuses.push(status);
        return status;
    };
    // Walk to the wall: tracked, bright, turning slightly.
    for (let i = 0; i < 60; i++) {
        const heading = intoWall + Math.sin(i / 6) * 2 * DEG;
        const at = add(world.centre, add(scale(world.normal, 0.6 - i * 0.0075), [0.05, 0, 0]));
        step(() => ({
            pose: camera(heading, at),
            luma: BRIGHT,
            gravity: UPRIGHT,
            rotation: STILL,
            accel: [0, 0, 0.1],
            basis: M.headingBasis(heading - LINK, 0),
            yawTotal: yawTotal + (heading - intoWall),
            wallHit: { point: onWall(world, 0.2, -0.3), normal: world.normal },
            ...(typeof approach === 'function' ? approach(i) : approach),
        }));
    }
    // Touching: no pose, no picture, upright and still; the gyroscope keeps turning with the phone.
    const touchStart = t;
    while (t - touchStart < touchMs) {
        step(() => ({
            pose: null,
            luma: null,
            gravity: UPRIGHT,
            rotation: STILL,
            accel: [0, 0, 0.05],
            basis: M.headingBasis(intoWall - LINK + (touch.gyroErrorDeg ?? 0) * DEG, 0),
            yawTotal,
            ...touch,
        }));
    }
    // Lifted: tracked again, half a metre in front of the wall, looking along it.
    const liftStart = t;
    while (t - liftStart < liftMs) {
        const heading = M.wrapAngle(world.facing + 70 * DEG);
        const trackedTurn = (lift.trackedTurnDeg ?? 0) * DEG;
        step(() => ({
            pose: camera(heading + trackedTurn, add(world.centre, scale(world.normal, 0.5))),
            luma: BRIGHT,
            gravity: UPRIGHT,
            rotation: STILL,
            basis: M.headingBasis(heading - LINK, 0),
            yawTotal: yawTotal + (heading - intoWall),
            ...lift,
        }));
    }
    return { calibration, statuses, last: statuses[statuses.length - 1] };
}

test('the brightness of a picture: dark share, mean and 90th percentile', () => {
    const black = new Uint8Array(32 * 24 * 4);
    const stats = M.lumaStats(black, 32, 24);
    assert.deepEqual(stats, { mean: 0, darkShare: 1, p90: 0 });

    const mixed = new Uint8Array(10 * 10 * 4);
    for (let i = 0; i < 100; i++) {
        const v = i < 80 ? 10 : 250;
        mixed.set([v, v, v, 255], i * 4);
    }
    const seen = M.lumaStats(mixed, 10, 10);
    close(seen.darkShare, 0.8, 1e-12, 'dark share');
    close(seen.mean, (80 * 10 + 20 * 250) / 100 / 255, 1e-9, 'mean');
    close(seen.p90, 250 / 255, 1e-9, 'p90');
    assert.equal(M.lumaStats(new Uint8Array(3), 10, 10), null);
});

test('the back tilt, turning speed and tilt angles from the accelerometer and gyroscope', () => {
    close(M.backTiltDeg([0, 9.81, 0]), 0, 1e-9, 'upright portrait');
    close(M.backTiltDeg([9.81, 0, 0]), 0, 1e-9, 'upright landscape');
    close(M.backTiltDeg([0, 0, 9.81]), 90, 1e-9, 'on a table');
    close(M.backTiltDeg([0, 9.81 * Math.cos(10 * DEG), 9.81 * Math.sin(10 * DEG)]), 10, 1e-9, 'leaning 10°');
    assert.equal(M.backTiltDeg(null), null);
    assert.equal(M.backTiltDeg([0, 0, 0.5]), null);

    // Upright, turning about the screen's up axis (gamma) at 10°/s: the camera turns 10°/s about the vertical.
    close(M.yawRate({ alpha: 0, beta: 0, gamma: 10 }, [0, 9.81, 0]), 10 * DEG, 1e-12, 'yaw rate');
    // Pitching (beta) does not turn the heading of a level camera.
    close(M.yawRate({ alpha: 0, beta: 25, gamma: 0 }, [0, 9.81, 0]), 0, 1e-12, 'pitching');

    const tilt = M.tiltFromGravity([0, 9.81 * Math.cos(20 * DEG), -9.81 * Math.sin(20 * DEG)]);
    close(tilt.pitchDeg, 20, 1e-9, 'camera tilted up');
    close(tilt.rollDeg, 0, 1e-9, 'no roll');
});

test('camera and gyroscope headings, planes and lines of sight', () => {
    for (const heading of [0, 1, -2.5, Math.PI]) {
        close(angleOff(M.cameraHeading(camera(heading, [0, 1.5, 0])), heading), 0, 1e-9, 'camera heading');
        close(angleOff(M.basisHeading(M.headingBasis(heading, 0.1)), heading), 0, 1e-9, 'basis heading');
    }
    // A camera looking at the floor has no heading.
    const down = Float64Array.from([1, 0, 0, 0, 0, 0, -1, 0, 0, 1, 0, 0, 0, 1.5, 0, 1]);
    assert.equal(M.cameraHeading(down), null);

    const plane = { point: [0, 0, -2], normal: [0, 0, 1] };
    close(M.planeDistance(plane, [3, 1, 0]), 2, 1e-12, 'in front');
    assert.deepEqual(M.meetPlane([0, 1, 0], [0, 1, -1], plane), [0, 1, -2]);
    assert.equal(M.meetPlane([0, 1, 0], [1, 1, 0], plane), null, 'along the wall');
    assert.equal(M.meetPlane([0, 1, 0], [0, 1, 1], plane), null, 'behind the eye');
});

test('the wall line-up keeps the code where its line of sight meets the wall and takes the wall\'s facing', () => {
    const world = scene();
    // With a hit test on the wall: the facing and the place come out right although the QR code was 8° and 15 cm off.
    const hit = { point: onWall(world, 0.4, -0.5), normal: world.normal };
    const byHit = M.alignByWall({ wallHeading: world.facing, fix: world.fix, qr: world.qr, wallHit: hit });
    assert.equal(byHit.planeSource, 'hit');
    close(angleOff(byHit.alignment.angle, world.truth.angle), 0, 1e-9, 'angle');
    assert.ok(distance(byHit.centre, world.centre) < 1e-6, `centre off by ${distance(byHit.centre, world.centre)}`);
    // Every map point now lands where it really is.
    const shop = { x: 15, y: -4, z: 0 };
    assert.ok(distance(M.toXr(byHit.alignment, shop), M.toXr(world.truth, shop)) < 1e-6);
    // The QR code's own line-up put that shop over a metre away.
    assert.ok(distance(M.toXr(world.fix.frame, shop), M.toXr(world.truth, shop)) > 1);

    // With the camera's place while it touched (less the camera's inset).
    const touching = add(onWall(world, 0.03, 0.05), scale(world.normal, 0.006));
    const byContact = M.alignByWall({ wallHeading: world.facing, fix: world.fix, qr: world.qr, contactEye: touching });
    assert.equal(byContact.planeSource, 'contact');
    assert.ok(distance(byContact.centre, world.centre) < 1e-6);

    // Without either, the facing is fixed and the code stays at the QR code's distance.
    const byQr = M.alignByWall({ wallHeading: world.facing, fix: world.fix, qr: world.qr });
    assert.equal(byQr.planeSource, 'qr');
    close(angleOff(byQr.alignment.angle, world.truth.angle), 0, 1e-9, 'angle');
    assert.ok(distance(byQr.centre, world.centre) < 0.2);

    // A plane behind the camera's last tracked place is moved in front of the wall it was at.
    const lastEye = add(world.fix.centre, scale(world.normal, -0.05));
    const clamped = M.alignByWall({ wallHeading: world.facing, fix: world.fix, qr: world.qr, lastEye });
    assert.equal(clamped.planeSource, 'qr+clamped');
    close(M.planeDistance(clamped.plane, lastEye), 0.01, 1e-9, 'clamped plane');
});

test('a touch at the wall corrects the QR code\'s facing through the gyroscope while tracking is lost', () => {
    const world = scene();
    const { last, statuses, calibration } = run(world);
    assert.equal(last.stage, 'success', JSON.stringify(last));
    assert.ok(statuses.some((s) => s.stage === 'touching' && s.progress > 0 && s.progress < 1), 'shows progress while touching');
    assert.ok(statuses.some((s) => s.message === 'lift'), 'asks to take the phone away');
    const result = calibration.result;
    assert.equal(result.headingSource, 'orientation');
    assert.equal(result.planeSource, 'hit');
    assert.ok(angleOff(result.wallHeading, world.facing) < 0.05, `wall heading off by ${angleOff(result.wallHeading, world.facing)}°`);
    assert.ok(angleOff(result.alignment.angle, world.truth.angle) < 0.05);
    close(result.headingCorrectionDeg, -8, 0.05, 'correction');
    assert.ok(distance(result.centre, world.centre) < 0.01, `centre off by ${distance(result.centre, world.centre)} m`);
    assert.ok(result.linkChangeDeg < 0.5);
});

test('phones without the orientation sensor bridge the touch by adding up the gyroscope', () => {
    const world = scene();
    const { last, calibration } = run(world, { approach: { basis: null }, touch: { basis: null }, lift: { basis: null } });
    assert.equal(last.stage, 'success', JSON.stringify(last));
    assert.equal(calibration.result.headingSource, 'rate');
    assert.ok(angleOff(calibration.result.wallHeading, world.facing) < 0.05);
});

test('darkness alone never calibrates: a phone lying flat, a dark room, a covered camera that moves', () => {
    const world = scene();

    // Camera covered on a table: dark and still, but not upright.
    const flat = run(world, { touch: { gravity: [0, 0, 9.81] } });
    assert.ok(!flat.statuses.some((s) => s.stage === 'touching'));
    assert.ok(flat.statuses.some((s) => s.reasons.includes('keepUpright')));
    assert.notEqual(flat.last.stage, 'success');

    // A dark corridor from the start: the picture never got darker, and tracking never stopped.
    const room = new WallCalibration({ fix: world.fix, now: 0 });
    let status;
    for (let t = 16; t < 3000; t += 16) {
        status = room.update({ time: t, pose: camera(world.facing + Math.PI, add(world.centre, scale(world.normal, 0.4))), luma: DARK, gravity: UPRIGHT, rotation: STILL, basis: M.headingBasis(world.facing + Math.PI - LINK, 0) });
    }
    assert.equal(status.stage, 'approach');
    assert.ok(status.reasons.includes('waiting'));

    // Covered but the hand keeps turning the phone.
    const shaky = run(world, { touch: { rotation: { alpha: 30, beta: 5, gamma: 12 } } });
    assert.ok(!shaky.statuses.some((s) => s.stage === 'touching'));
    assert.ok(shaky.statuses.some((s) => s.reasons.includes('holdStill')));
});

test('a dark picture after a bright one counts as the touch while tracking still has a pose', () => {
    const world = scene();
    const { last } = run(world, { touch: { pose: camera(world.facing + Math.PI, add(world.centre, scale(world.normal, 0.006))), luma: DARK } });
    assert.equal(last.stage, 'success', JSON.stringify(last));
});

test('the wrong wall, far from the code, or headings that spread are refused', () => {
    const world = scene();
    const wrong = run(world, { touch: { gyroErrorDeg: 90 } });
    assert.ok(wrong.statuses.some((s) => s.reasons.includes('wrongWall')));
    assert.notEqual(wrong.last.stage, 'success');

    const far = run(world, { approach: (i) => ({ pose: camera(world.facing + Math.PI, add(world.centre, scale(world.normal, 3 + i * 0.001))) }) });
    assert.ok(far.statuses.some((s) => s.reasons.includes('moveCloser')));
    assert.notEqual(far.last.stage, 'success');

    // The gyroscope drifting 3° during the touch: the readings spread too far.
    let drift = 0;
    const spread = run(world, { touch: { get basis() { drift += 0.08; return M.headingBasis(world.facing + Math.PI - LINK + drift * DEG, 0); } }, touchMs: 1900 });
    assert.ok(spread.statuses.some((s) => s.message === 'unsteady'));
});

test('a reset or turned tracking frame, tracking that does not come back, and no touch at all fail safely', () => {
    const world = scene();
    const reset = run(world, { lift: { reset: true } });
    assert.equal(reset.last.stage, 'failed');
    assert.equal(reset.calibration.failure.reason, 'reset');

    const turned = run(world, { lift: { trackedTurnDeg: 12 } });
    assert.equal(turned.last.stage, 'failed');
    assert.equal(turned.calibration.failure.reason, 'trackingMoved');
    assert.ok(turned.calibration.failure.linkChangeDeg > 10);

    const gone = run(world, { lift: { pose: null }, liftMs: WALL_DEFAULTS.liftTimeoutMs + 500 });
    assert.equal(gone.last.stage, 'failed');
    assert.equal(gone.calibration.failure.reason, 'trackingNotBack');

    const idle = new WallCalibration({ fix: world.fix, now: 0 });
    let status;
    for (let t = 0; t <= WALL_DEFAULTS.contactTimeoutMs + 100; t += 100) {
        status = idle.update({ time: t, pose: camera(world.facing, add(world.centre, scale(world.normal, 2))), luma: BRIGHT, gravity: UPRIGHT, rotation: STILL });
    }
    assert.equal(status.stage, 'failed');
    assert.equal(idle.failure.reason, 'contactTimeout');

    // A cancelled calibration stays cancelled.
    const cancelled = new WallCalibration({ fix: world.fix, now: 0 });
    cancelled.cancel();
    assert.equal(cancelled.update({ time: 16, pose: null }).stage, 'cancelled');
});

test('camera mode (no tracking): the wall\'s facing in the gyroscope frame from a dark, upright, still touch', () => {
    const world = scene();
    const gyroFacing = M.wrapAngle(world.facing - LINK);
    const fix = { heading: M.wrapAngle(gyroFacing + 12 * DEG) };
    const { last, calibration } = run(world, {
        mode: 'camera',
        fix,
        approach: { pose: null },
        touch: { luma: DARK },
        lift: { pose: null },
    });
    assert.equal(last.stage, 'success', JSON.stringify(last));
    assert.ok(angleOff(calibration.result.wallHeading, gyroFacing) < 0.05);
});

test('the default thresholds are documented numbers, and options override them', () => {
    assert.equal(WALL_DEFAULTS.holdMs, 1500);
    const calibration = new WallCalibration({ fix: scene().fix, options: { holdMs: 500 } });
    assert.equal(calibration.options.holdMs, 500);
    assert.equal(calibration.options.maxBackTiltDeg, WALL_DEFAULTS.maxBackTiltDeg);
    assert.ok(Object.isFrozen(WALL_DEFAULTS));
});

/**
 * Connecting the phone to the wall at a QR code (ISM-203). No DOM, so it runs under node --test.
 *
 * After a QR code of the map lined the view up, the visitor presses the back of the phone flat on
 * the wall at the code and holds still, then takes it away. That gives the wall's facing far more
 * exactly than a small code seen nearly straight on.
 *
 * Covering the camera stops live tracking on most phones within a second: WebXR then gives neither a
 * pose nor the camera picture. So the touch is told from several readings together, never from a
 * black picture alone:
 *
 *  - covered: the picture turned dark (mostly dark pixels, after being bright a moment earlier), or
 *    tracking stopped after being good during this calibration, or the tracked camera reached the
 *    wall plane a hit test found;
 *  - upright: the accelerometer shows the phone's back is vertical (within `maxBackTiltDeg`);
 *  - still: the gyroscope turns slower than `maxRotationDegS` and the phone hardly accelerates;
 *  - the right wall: the heading faces the way the QR code's wall faces (within `maxWallDisagreeDeg`);
 *  - near the code: the camera's last tracked place was within `maxDistanceFromCodeM` of the code.
 *
 * The heading while touching comes from the gyroscope, linked to the tracked heading just before
 * the touch ("bridge"): by the orientation sensor (deviceorientation, gyroscope and accelerometer,
 * no compass) when the phone sends it, else by adding up the gyroscope's turning about the vertical.
 * Only when neither is available is the tracked heading itself used. After the phone leaves the wall
 * the result is used only once tracking is back for `liftGoodMs`, the gyroscope link still agrees
 * (a reset or turned tracking frame would show here), and the camera is in front of the wall near the
 * code. Everything that fails is reported, with the reason, so the visitor can try again or carry on
 * with the QR code's own line-up.
 */
import * as M from './ar-math.js?v=6';

/** Thresholds of the calibration; each can be changed per calibration (see the manual check). */
export const WALL_DEFAULTS = Object.freeze({
    /** A picture counts as dark when its mean luma is at most this (0 to 1)… */
    darkMean: 0.12,
    /** …and at least this share of its pixels are darker than darkLevel. */
    darkShare: 0.85,
    darkLevel: 0.1,
    /** …and it was at least this much brighter in the last brightWindowMs (a dark room is not a wall). */
    brightDrop: 0.12,
    brightWindowMs: 5000,
    /** The phone's back within this many degrees of vertical. */
    maxBackTiltDeg: 10,
    /** Turning slower than this (degrees per second) counts as still. */
    maxRotationDegS: 5,
    /** Accelerating less than this (m/s², without gravity) counts as still. */
    maxAccel: 0.9,
    /** Touching, upright and still for this long completes the touch. */
    holdMs: 1500,
    minSamples: 6,
    /** The headings measured while touching may spread this much at most. */
    maxHeadingSpreadDeg: 1.5,
    /** The touched wall must face within this of the way the QR code's wall faces. */
    maxWallDisagreeDeg: 30,
    /** The camera's last tracked place must be this close to the code (horizontally). */
    maxDistanceFromCodeM: 0.8,
    /** A tracked camera this close to a known wall plane counts as touching it. */
    contactPlaneM: 0.06,
    /** After the touch, tracking must be back this long before the result is checked. */
    liftGoodMs: 600,
    liftTimeoutMs: 15000,
    /** Without a touch for this long the calibration stops. */
    contactTimeoutMs: 45000,
    /** The gyroscope link may change this much between before and after the touch. */
    maxLinkChangeDeg: 4,
    /** After the touch the camera must be in front of the wall, at most this far. */
    maxFrontM: 2,
    /** …and at most this far from the code along the floor. */
    maxLateralM: 2,
    /** The gyroscope link is learned over this long before the touch… */
    linkWindowMs: 1500,
    /** …from at least this many readings that spread at most linkMaxSpreadDeg. */
    linkMinSamples: 5,
    linkMaxSpreadDeg: 2.5,
    /** How far the camera's centre is in front of the phone's back. */
    cameraInsetM: 0.006,
    /** A hit test on the wall is used when it faces within this of the touched wall and is near the code. */
    hitMaxDisagreeDeg: 10,
    hitMaxDistanceM: 1.5,
});

const deg = (radians) => radians / M.DEG;
const horizontal = (a, b) => Math.hypot(a[0] - b[0], a[2] - b[2]);

/**
 * One calibration at one QR code.
 *
 * mode 'xr': live tracking. `fix` is the QR code's line-up in the WebXR frame:
 *   { slug, label, floor, qr, frame, heading (the code's facing), centre, eye }.
 * mode 'camera': camera and compass mode, without tracking. `fix` gives `heading`, the wall's facing
 *   in the gyroscope's frame as the QR code put it; the result is the gyroscope heading of the wall.
 *
 * Feed it with update(sample) on every frame; it returns the status to show.
 */
export class WallCalibration {
    constructor({ fix, mode = 'xr', options = {}, now = 0 }) {
        this.fix = fix;
        this.mode = mode;
        this.options = { ...WALL_DEFAULTS, ...options };
        this.stage = 'approach';
        this.startedAt = now;
        this.lastGood = null;
        this.links = [];
        this.rateRef = null;
        this.lumaHistory = [];
        this.wallHit = null;
        this.holdStart = null;
        this.samples = [];
        this.capture = null;
        this.liftGoodSince = null;
        this.lastHeading = null;
        this.result = null;
        this.failure = null;
        this.status = { stage: 'approach', message: 'waiting', progress: 0, reasons: ['waiting'] };
    }

    cancel() {
        if (this.stage !== 'success' && this.stage !== 'failed') {
            this.stage = 'cancelled';
        }

        return this.report('cancelled', 0, []);
    }

    /**
     * @param {object} s  one sample
     * @param {number} s.time  milliseconds
     * @param {ArrayLike<number>|null} [s.pose]  the tracked camera transform, or null without a pose
     * @param {{mean: number, darkShare: number}|null} [s.luma]  brightness of the camera picture, when one was read
     * @param {number[]|null} [s.gravity]  accelerometer with gravity, device frame
     * @param {{alpha: number, beta: number, gamma: number}|null} [s.rotation]  gyroscope, degrees per second
     * @param {number[]|null} [s.accel]  acceleration without gravity, m/s²
     * @param {object|null} [s.basis]  orientation sensor basis (deviceCameraBasis) without the compass
     * @param {number|null} [s.yawTotal]  gyroscope turning about the vertical added up, radians
     * @param {{point: number[], normal: number[]}|null} [s.wallHit]  a recent hit test on a wall
     * @param {boolean} [s.reset]  the tracking frame was reset since the last sample
     */
    update(s) {
        if (this.stage === 'success' || this.stage === 'failed' || this.stage === 'cancelled') {
            return this.status;
        }
        const o = this.options;
        const t = s.time;
        if (s.reset) {
            return this.fail('reset');
        }

        const poseGood = Boolean(s.pose);
        const trackedHeading = poseGood ? M.cameraHeading(s.pose) : null;
        const eye = poseGood ? [s.pose[12], s.pose[13], s.pose[14]] : null;
        const gyroHeading = M.basisHeading(s.basis);

        if (s.luma && Number.isFinite(s.luma.mean)) {
            this.lumaHistory.push({ t, mean: s.luma.mean });
            this.lumaHistory = this.lumaHistory.filter((entry) => t - entry.t <= o.brightWindowMs);
        }
        const dark = this.isDark(s.luma, t);

        if (this.stage === 'lift') {
            return this.lift(s, t, poseGood, dark, trackedHeading, gyroHeading, eye);
        }

        // Before the touch: learn the gyroscope link, the last good pose and the wall.
        const lookingAtWall = this.mode === 'xr' && poseGood && this.knownPlane() && Math.abs(M.planeDistance(this.knownPlane(), eye)) < o.contactPlaneM;
        const covered = dark || (this.mode === 'xr' && !poseGood && this.lastGood !== null) || lookingAtWall;
        if (poseGood && !covered) {
            this.lastGood = { t, eye, heading: trackedHeading };
            if (trackedHeading !== null && gyroHeading !== null) {
                // Only learning prunes old readings: while the camera is covered the link learned just before stays.
                this.links.push({ t, link: M.wrapAngle(trackedHeading - gyroHeading) });
                this.links = this.links.filter((entry) => t - entry.t <= o.linkWindowMs);
            }
            if (trackedHeading !== null && Number.isFinite(s.yawTotal)) {
                this.rateRef = { heading: trackedHeading, yawTotal: s.yawTotal };
            }
        }
        if (s.wallHit && !covered) {
            this.wallHit = { point: [...s.wallHit.point], normal: [...s.wallHit.normal] };
        }

        if (t - this.startedAt > o.contactTimeoutMs) {
            return this.fail('contactTimeout');
        }

        const estimate = this.estimateHeading(s, poseGood, trackedHeading, gyroHeading);
        const tilt = this.backTilt(s);
        const upright = tilt !== null && tilt <= o.maxBackTiltDeg;
        const still = this.isStill(s, estimate);
        const facing = estimate ? M.wrapAngle(estimate.heading + Math.PI) : null;
        const rightWall = facing !== null && Math.abs(M.wrapAngle(facing - this.fix.heading)) <= o.maxWallDisagreeDeg * M.DEG;
        const near = this.mode !== 'xr' || (this.lastGood !== null && horizontal(this.lastGood.eye, this.fix.centre) <= o.maxDistanceFromCodeM);

        const reasons = [];
        if (!near) reasons.push('moveCloser');
        if (!covered) reasons.push('waiting');
        if (tilt === null) reasons.push('noGravity');
        else if (!upright) reasons.push('keepUpright');
        if (!estimate) reasons.push('noHeading');
        else if (!rightWall) reasons.push('wrongWall');
        if (!still) reasons.push('holdStill');
        this.lastHeading = estimate?.heading ?? null;

        if (reasons.length) {
            this.stage = 'approach';
            this.holdStart = null;
            this.samples = [];
            return this.report(reasons[0], 0, reasons, { tilt, estimate, dark, covered });
        }

        if (this.holdStart === null) {
            this.stage = 'touching';
            this.holdStart = t;
            this.samples = [];
        }
        this.samples.push({ t, heading: estimate.heading, source: estimate.source, eye: poseGood ? eye : null });
        const held = t - this.holdStart;
        if (held < o.holdMs || this.samples.length < o.minSamples) {
            return this.report('holdStill', Math.min(0.99, held / o.holdMs), [], { tilt, estimate, dark, covered });
        }

        const mean = M.meanAngle(this.samples.map((sample) => sample.heading));
        if (mean.spreadDeg > o.maxHeadingSpreadDeg) {
            this.holdStart = null;
            this.samples = [];
            return this.report('unsteady', 0, ['unsteady'], { tilt, estimate, dark, covered, spreadDeg: mean.spreadDeg });
        }
        const sources = this.samples.map((sample) => sample.source);
        const source = ['orientation', 'rate', 'xr'].find((name) => sources.filter((value) => value === name).length * 2 >= sources.length) ?? sources[sources.length - 1];
        const contactEyes = this.samples.map((sample) => sample.eye).filter(Boolean);
        this.capture = {
            t,
            heading: mean.mean,
            spreadDeg: mean.spreadDeg,
            source,
            contactEye: contactEyes.length >= 3 ? contactEyes.reduce((sum, e) => [sum[0] + e[0] / contactEyes.length, sum[1] + e[1] / contactEyes.length, sum[2] + e[2] / contactEyes.length], [0, 0, 0]) : null,
            link: this.linkMean()?.mean ?? null,
            rateRef: this.rateRef,
        };
        this.stage = 'lift';
        this.liftGoodSince = null;

        return this.report('lift', 1, [], { tilt, estimate, spreadDeg: mean.spreadDeg });
    }

    /** After the touch: wait for tracking to come back, then check the result and work it out. */
    lift(s, t, poseGood, dark, trackedHeading, gyroHeading, eye) {
        const o = this.options;
        if (t - this.capture.t > o.liftTimeoutMs) {
            return this.fail(this.mode === 'xr' ? 'trackingNotBack' : 'stillCovered');
        }
        const back = !dark && (this.mode !== 'xr' || poseGood);
        if (!back) {
            this.liftGoodSince = null;
            return this.report('lift', 1, ['lift']);
        }
        this.liftGoodSince ??= t;
        if (t - this.liftGoodSince < o.liftGoodMs) {
            return this.report('checking', 1, []);
        }

        if (this.mode === 'camera') {
            return this.succeed({ wallHeading: M.wrapAngle(this.capture.heading + Math.PI), headingSource: this.capture.source, spreadDeg: this.capture.spreadDeg });
        }

        // The gyroscope link must be the same as before the touch: otherwise tracking was reset or turned.
        let linkChangeDeg = null;
        if (this.capture.source === 'orientation') {
            if (trackedHeading === null || gyroHeading === null) {
                return this.report('checking', 1, ['levelCamera']);
            }
            linkChangeDeg = deg(Math.abs(M.wrapAngle(M.wrapAngle(trackedHeading - gyroHeading) - this.capture.link)));
        } else if (this.capture.source === 'rate') {
            if (trackedHeading === null || !Number.isFinite(s.yawTotal)) {
                return this.report('checking', 1, ['levelCamera']);
            }
            const expected = this.capture.rateRef.heading + (s.yawTotal - this.capture.rateRef.yawTotal);
            linkChangeDeg = deg(Math.abs(M.wrapAngle(trackedHeading - expected)));
        }
        if (linkChangeDeg !== null && linkChangeDeg > o.maxLinkChangeDeg) {
            return this.fail('trackingMoved', { linkChangeDeg });
        }

        const wallHeading = M.wrapAngle(this.capture.heading + Math.PI);
        const solved = M.alignByWall({
            wallHeading,
            fix: this.fix,
            qr: this.fix.qr,
            contactEye: this.capture.contactEye,
            wallHit: this.usableWallHit(wallHeading),
            lastEye: this.lastGood?.eye ?? null,
            cameraInsetM: o.cameraInsetM,
        });
        const front = M.planeDistance(solved.plane, eye);
        if (!(front > 0) || front > o.maxFrontM || horizontal(eye, solved.centre) > o.maxLateralM) {
            return this.fail('notInFront', { frontM: front });
        }
        const before = M.toXr(this.fix.frame, this.fix.qr);

        return this.succeed({
            ...solved,
            wallHeading,
            headingSource: this.capture.source,
            spreadDeg: this.capture.spreadDeg,
            linkChangeDeg,
            headingCorrectionDeg: deg(M.wrapAngle(solved.alignment.angle - this.fix.frame.angle)),
            shiftM: Math.hypot(...[0, 1, 2].map((i) => solved.centre[i] - before[i])),
        });
    }

    estimateHeading(s, poseGood, trackedHeading, gyroHeading) {
        const link = this.linkMean();
        if (this.mode === 'camera') {
            return gyroHeading === null ? null : { heading: gyroHeading, source: 'orientation' };
        }
        if (gyroHeading !== null && link) {
            return { heading: M.wrapAngle(gyroHeading + link.mean), source: 'orientation' };
        }
        if (this.rateRef && Number.isFinite(s.yawTotal)) {
            return { heading: M.wrapAngle(this.rateRef.heading + (s.yawTotal - this.rateRef.yawTotal)), source: 'rate' };
        }
        if (poseGood && trackedHeading !== null) {
            return { heading: trackedHeading, source: 'xr' };
        }

        return null;
    }

    linkMean() {
        const o = this.options;
        if (this.links.length < o.linkMinSamples) {
            return null;
        }
        const mean = M.meanAngle(this.links.map((entry) => entry.link));

        return mean.spreadDeg <= o.linkMaxSpreadDeg ? mean : null;
    }

    isDark(luma, t) {
        const o = this.options;
        if (!luma || !(luma.mean <= o.darkMean) || !(luma.darkShare >= o.darkShare)) {
            return false;
        }
        const brightest = Math.max(-Infinity, ...this.lumaHistory.filter((entry) => entry.t < t - 200).map((entry) => entry.mean));

        return brightest >= luma.mean + o.brightDrop;
    }

    backTilt(s) {
        const fromGravity = M.backTiltDeg(s.gravity);
        if (fromGravity !== null) {
            return fromGravity;
        }
        if (s.basis?.forward) {
            return Math.asin(Math.min(1, Math.abs(s.basis.forward[2]))) / M.DEG;
        }
        if (s.pose) {
            return Math.asin(Math.min(1, Math.abs(s.pose[9]))) / M.DEG;
        }

        return null;
    }

    isStill(s, estimate) {
        const o = this.options;
        if (s.rotation) {
            const speed = Math.hypot(Number(s.rotation.alpha) || 0, Number(s.rotation.beta) || 0, Number(s.rotation.gamma) || 0);
            const accel = s.accel ? Math.hypot(...s.accel) : 0;
            return speed <= o.maxRotationDegS && accel <= o.maxAccel;
        }
        // Without the gyroscope: the heading must not move between two samples (about 1° a frame at most).
        return estimate !== null && this.lastHeading !== null && Math.abs(M.wrapAngle(estimate.heading - this.lastHeading)) <= 1 * M.DEG;
    }

    knownPlane() {
        return this.wallHit ? { point: this.wallHit.point, normal: this.wallHit.normal } : null;
    }

    usableWallHit(wallHeading) {
        const o = this.options;
        if (!this.wallHit) {
            return null;
        }
        const normal = this.wallHit.normal;
        const flat = Math.hypot(normal[0], normal[2]);
        if (!(flat > 0.9)) {
            return null;
        }
        const hitHeading = M.headingOf([normal[0], 0, normal[2]]);
        if (Math.abs(M.wrapAngle(hitHeading - wallHeading)) > o.hitMaxDisagreeDeg * M.DEG || horizontal(this.wallHit.point, this.fix.centre) > o.hitMaxDistanceM) {
            return null;
        }

        return this.wallHit;
    }

    succeed(result) {
        this.stage = 'success';
        this.result = result;

        return this.report('success', 1, [], result);
    }

    fail(reason, details = {}) {
        this.stage = 'failed';
        this.failure = { reason, ...details };

        return this.report(reason, 0, [reason], details);
    }

    report(message, progress, reasons, details = {}) {
        this.status = { stage: this.stage, message, progress, reasons, details };

        return this.status;
    }
}

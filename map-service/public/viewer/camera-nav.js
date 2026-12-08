/**
 * Camera navigation of the 3D editor that follows the pointer (plain maths on
 * {x, y, z} points, so Node can test it without three.js).
 *
 * Zooming moves the camera and the point it orbits together, scaled about the
 * spot under the pointer (the anchor). The direction from the camera to the
 * anchor does not change, so the anchor stays where it is on the screen, and
 * the orbit point comes along: after zooming towards a doorway the view turns
 * around a point near that doorway.
 */

/** OrbitControls' own wheel speed: the distance shrinks to 0.95 of itself per 100 px of wheel (zoomSpeed 1). */
export const ZOOM_STEP = 0.95;
/** The camera never comes closer than this to the spot it zooms at (metres), so it does not pass through a wall. */
export const MIN_ANCHOR_DISTANCE = 0.25;

const sub = (a, b) => ({ x: a.x - b.x, y: a.y - b.y, z: a.z - b.z });
const add = (a, b) => ({ x: a.x + b.x, y: a.y + b.y, z: a.z + b.z });
const scale = (a, k) => ({ x: a.x * k, y: a.y * k, z: a.z * k });
const dot = (a, b) => a.x * b.x + a.y * b.y + a.z * b.z;
const length = (a) => Math.sqrt(dot(a, a));

/** A wheel event's vertical movement in pixels (lines and pages converted, as browsers report them). */
export function wheelPixels(deltaY, deltaMode = 0, pageHeight = 800) {
    if (deltaMode === 1) {
        return deltaY * 16;
    }
    if (deltaMode === 2) {
        return deltaY * pageHeight;
    }
    return deltaY;
}

/**
 * How much one wheel or trackpad movement scales the distance: below 1 zooms in
 * (wheel forward, negative pixels), above 1 zooms out. A trackpad pinch arrives
 * as small wheel steps with the Ctrl key, so it counts more.
 */
export function wheelScale(pixels, { pinch = false, zoomSpeed = 1 } = {}) {
    return ZOOM_STEP ** (-zoomSpeed * pixels * (pinch ? 0.08 : 0.01));
}

/** How much a two-finger pinch scales the distance: fingers apart zoom in. */
export function pinchScale(previousSpread, spread) {
    if (!(previousSpread > 0) || !(spread > 0)) {
        return 1;
    }
    return previousSpread / spread;
}

/**
 * The camera and orbit point after zooming by `factor` about `anchor`.
 * The factor is limited so that the camera stays at least MIN_ANCHOR_DISTANCE
 * from the anchor and the orbit distance stays within minDistance and
 * maxDistance (the controls' zoom limits).
 *
 * @returns {{ camera: {x:number,y:number,z:number}, target: {x:number,y:number,z:number}, factor: number }}
 */
export function zoomAbout(camera, target, anchor, factor, { minDistance = 0, maxDistance = Infinity, minAnchorDistance = MIN_ANCHOR_DISTANCE } = {}) {
    let k = Number.isFinite(factor) && factor > 0 ? factor : 1;
    const toAnchor = length(sub(camera, anchor));
    const orbit = length(sub(camera, target));
    if (k < 1 && toAnchor > 0) {
        k = Math.max(k, Math.min(1, minAnchorDistance / toAnchor));
    }
    if (orbit > 0) {
        k = Math.min(Math.max(k, minDistance / orbit), maxDistance / orbit);
    }
    if (!Number.isFinite(k) || k <= 0) {
        k = 1;
    }
    return {
        camera: add(anchor, scale(sub(camera, anchor), k)),
        target: add(anchor, scale(sub(target, anchor), k)),
        factor: k,
    };
}

/**
 * Where a ray from the camera meets the plane through the orbit point that
 * faces the camera: the spot to zoom at when the pointer is over empty space.
 * Null when the ray runs along or away from that plane.
 */
export function viewPlaneAnchor(origin, direction, target, forward) {
    const denominator = dot(direction, forward);
    if (Math.abs(denominator) < 1e-6) {
        return null;
    }
    const distance = dot(sub(target, origin), forward) / denominator;
    if (!(distance > 0) || !Number.isFinite(distance)) {
        return null;
    }
    return add(origin, scale(direction, distance));
}

/**
 * The spot to zoom at: the visible scan under the pointer, else the shown
 * floor's level when one floor is shown and it is not far beyond the view, else
 * the plane through the orbit point, else the last spot used. Never the world
 * origin.
 *
 * @param {{ surface?: object|null, floorPoint?: object|null, viewPoint?: object|null, last?: object|null, camera: object, orbitDistance: number }} options
 * @returns {{ point: object, source: 'surface'|'floor'|'view'|'last' } | null}
 */
export function chooseAnchor({ surface = null, floorPoint = null, viewPoint = null, last = null, camera, orbitDistance }) {
    if (surface) {
        return { point: surface, source: 'surface' };
    }
    if (floorPoint && length(sub(floorPoint, camera)) <= Math.max(orbitDistance, 1) * 4) {
        return { point: floorPoint, source: 'floor' };
    }
    if (viewPoint) {
        return { point: viewPoint, source: 'view' };
    }
    return last ? { point: last, source: 'last' } : null;
}

/**
 * The camera after choosing a new point to turn around: the camera looks at it
 * from the same direction as before, at the distance it had from that point,
 * kept between near and far so the spot fills a useful part of the view.
 */
export function focusPose(camera, target, pivot, { near = 1.5, far = 12 } = {}) {
    let back = sub(camera, target);
    if (length(back) < 1e-9) {
        back = sub(camera, pivot);
    }
    const unit = length(back) > 1e-9 ? scale(back, 1 / length(back)) : { x: 0, y: 1, z: 0 };
    const distance = Math.min(Math.max(length(sub(camera, pivot)), near), far);
    return { camera: add(pivot, scale(unit, distance)), target: { ...pivot } };
}

/**
 * Counts taps: a second tap within maxDelay ms and maxDistance px of the first
 * is a double tap. Taps made while a tool waits for a click never count.
 */
export function createTapCounter({ maxDelay = 320, maxDistance = 24 } = {}) {
    let last = null;
    return function tap(x, y, time, counts = true) {
        if (!counts) {
            last = null;
            return false;
        }
        const double = last !== null && time - last.time <= maxDelay && Math.hypot(x - last.x, y - last.y) <= maxDistance;
        last = double ? null : { x, y, time };
        return double;
    };
}

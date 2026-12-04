/**
 * The navigation globe of the 3D editor (bottom right): a small globe with
 * the mall's X, Y and Z axes that turns with the camera, and three bars that
 * show the view's rotation about each axis.
 *
 * - Z (heading): where the camera stands around the vertical axis, 0–360°,
 *   counterclockwise from +X, as the mall frame measures angles.
 * - X (tilt): how high the camera looks down from, 0° level with the floor,
 *   90° straight down (Top).
 * - Y (roll): how far the picture is turned about the line of sight; the
 *   editor never rolls the camera, so it stays at 0° except in the Top view,
 *   where north (+Y) is kept up.
 *
 * The maths below has no three.js and no DOM, so Node can test it
 * (tests/js/view-gizmo.test.mjs). Vectors are in the mall frame (x, y
 * horizontal, z up).
 */

const DEG = 180 / Math.PI;

/** Highest and lowest tilt the globe and the bars set (a little off 90° keeps the orbit stable). */
export const MAX_TILT = 89.5;
export const MIN_TILT = -89.5;

/** Degrees in [0, 360). */
export function wrapDegrees(degrees) {
    return ((degrees % 360) + 360) % 360;
}

/**
 * Heading and tilt of a camera from its offset to the point it orbits
 * (camera position minus target).
 *
 * @param {{x: number, y: number, z: number}} offset
 * @returns {{heading: number, tilt: number, distance: number}}
 */
export function viewAngles(offset) {
    const distance = Math.hypot(offset.x, offset.y, offset.z);
    if (distance === 0) {
        return { heading: 0, tilt: 90, distance: 0 };
    }
    const flat = Math.hypot(offset.x, offset.y);
    return {
        heading: flat < 1e-9 ? 0 : wrapDegrees(Math.atan2(offset.y, offset.x) * DEG),
        tilt: Math.atan2(offset.z, flat) * DEG,
        distance,
    };
}

/** The camera offset for a heading, a tilt (both in degrees) and a distance. */
export function offsetFor(heading, tilt, distance) {
    const t = Math.max(MIN_TILT, Math.min(MAX_TILT, tilt)) / DEG;
    const h = heading / DEG;
    return { x: distance * Math.cos(t) * Math.cos(h), y: distance * Math.cos(t) * Math.sin(h), z: distance * Math.sin(t) };
}

/**
 * Roll of the picture: the angle between the camera's up direction on the
 * screen and the up the camera would have with no roll, in degrees
 * (-180, 180]. Looking straight down there is no natural up; then north
 * (+Y) counts as unrolled.
 *
 * @param {{x: number, y: number, z: number}} forward  where the camera looks
 * @param {{x: number, y: number, z: number}} up  the camera's up on the screen
 */
export function rollOf(forward, up) {
    const f = normalise(forward);
    let reference = sub({ x: 0, y: 0, z: 1 }, scale(f, f.z));
    if (length(reference) < 1e-6) {
        reference = sub({ x: 0, y: 1, z: 0 }, scale(f, f.y));
    }
    reference = normalise(reference);
    const u = normalise(sub(up, scale(f, dot(up, f))));
    const angle = Math.atan2(dot(cross(reference, u), f), dot(reference, u)) * DEG;
    return Math.abs(angle) < 1e-9 ? 0 : angle;
}

/**
 * Where a mall direction is drawn on the globe: x right, y up, in units of
 * the globe's radius, and depth (positive towards the viewer, so in front).
 *
 * @param {{x: number, y: number, z: number}} direction
 * @param {{right: object, up: object, back: object}} basis  the camera's axes in the mall frame
 */
export function projectOnGlobe(direction, basis) {
    return { x: dot(direction, basis.right), y: dot(direction, basis.up), depth: dot(direction, basis.back) };
}

/** The three bars: label, value in degrees and how full the bar is (0–1). */
export function barsFor({ heading, tilt, roll }) {
    return [
        { axis: 'x', label: 'X tilt', value: tilt, fill: Math.max(0, Math.min(1, (tilt - MIN_TILT) / (MAX_TILT - MIN_TILT))) },
        { axis: 'y', label: 'Y roll', value: roll, fill: (roll + 180) / 360 },
        { axis: 'z', label: 'Z heading', value: heading, fill: heading / 360 },
    ];
}

function dot(a, b) {
    return a.x * b.x + a.y * b.y + a.z * b.z;
}

function cross(a, b) {
    return { x: a.y * b.z - a.z * b.y, y: a.z * b.x - a.x * b.z, z: a.x * b.y - a.y * b.x };
}

function sub(a, b) {
    return { x: a.x - b.x, y: a.y - b.y, z: a.z - b.z };
}

function scale(a, k) {
    return { x: a.x * k, y: a.y * k, z: a.z * k };
}

function length(a) {
    return Math.hypot(a.x, a.y, a.z);
}

function normalise(a) {
    const l = length(a) || 1;
    return scale(a, 1 / l);
}

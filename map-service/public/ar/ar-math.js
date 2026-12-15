/**
 * Maths of the AR directions page (ISM-65): the mall frame and the WebXR
 * frame, lining the two up at a QR code, the pose of a QR code the camera
 * sees, and where the visitor is along the route. No DOM and no three.js,
 * so it runs under node --test.
 *
 * Frames: the mall frame ism-mall-local-v1 (metres, x and y horizontal, z up,
 * yaw counterclockwise from +x) and the WebXR / three.js frame (y up), with
 * three = (x, z, -y). A heading in the WebXR frame is an angle about +y
 * measured the same way, so heading h points along (cos h, 0, -sin h) and a
 * mall yaw is the same angle in both frames.
 */
import { mallToThree, threeToMall } from '../viewer/annotations.js';

export const DEG = Math.PI / 180;

const vec = (value) => (Array.isArray(value) || ArrayBuffer.isView(value) ? [value[0], value[1], value[2]] : [value.x, value.y, value.z]);
const sub = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const add = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const scale = (a, s) => [a[0] * s, a[1] * s, a[2] * s];
const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
const length = (a) => Math.hypot(a[0], a[1], a[2]);
const normalise = (a) => scale(a, 1 / (length(a) || 1));

/** An angle in radians wrapped to (-pi, pi]. */
export function wrapAngle(angle) {
    const wrapped = Math.atan2(Math.sin(angle), Math.cos(angle));
    return wrapped === -Math.PI ? Math.PI : wrapped;
}

/** Heading (radians) of a WebXR direction laid flat on the floor. */
export function headingOf(direction) {
    const [x, , z] = vec(direction);
    return Math.atan2(-z, x);
}

/** A WebXR vector turned by an angle (radians) about +y. */
export function rotateY(value, angle) {
    const [x, y, z] = vec(value);
    const c = Math.cos(angle);
    const s = Math.sin(angle);
    return [x * c + z * s, y, -x * s + z * c];
}

// ---- lining up the two frames ---------------------------------------------

/**
 * The alignment that puts a QR code of the map where the phone found it:
 * webxr = rotateY(three(mall), angle) + offset.
 *
 * @param {number[]} codeCentre  where the code's centre is, in WebXR metres
 * @param {number} codeHeading  WebXR heading (radians) the code's face points to
 * @param {{x: number, y: number, z: number, yaw: number}} qr  the code in the map (yaw in degrees)
 */
export function alignAt(codeCentre, codeHeading, qr) {
    const angle = wrapAngle(codeHeading - qr.yaw * DEG);
    const turned = rotateY(mallToThree(qr), angle);
    return { angle, offset: sub(vec(codeCentre), turned) };
}

/** A mall point {x, y, z} in WebXR coordinates. */
export function toXr(alignment, point) {
    return add(rotateY(mallToThree(point), alignment.angle), alignment.offset);
}

/** A WebXR point in mall coordinates {x, y, z}. */
export function toMall(alignment, position) {
    return threeToMall(rotateY(sub(vec(position), alignment.offset), -alignment.angle));
}

/** The same alignment with the floor at elevation `elevation` put at WebXR height `floorY`. */
export function onFloor(alignment, floorY, elevation) {
    return { ...alignment, offset: [alignment.offset[0], floorY - elevation, alignment.offset[2]] };
}

/**
 * One pose from several sightings of the same code: the mean centre, the
 * circular mean heading, and how far the sightings spread around them.
 *
 * @param {{centre: number[], heading: number}[]} poses
 */
export function averagePose(poses) {
    const centre = scale(poses.reduce((sum, pose) => add(sum, pose.centre), [0, 0, 0]), 1 / poses.length);
    const heading = Math.atan2(poses.reduce((sum, pose) => sum + Math.sin(pose.heading), 0), poses.reduce((sum, pose) => sum + Math.cos(pose.heading), 0));
    return {
        centre,
        heading,
        spreadDeg: Math.max(...poses.map((pose) => Math.abs(wrapAngle(pose.heading - heading)) / DEG)),
        spreadM: Math.max(...poses.map((pose) => length(sub(pose.centre, centre)))),
    };
}

// ---- the pose of a QR code in a camera picture ----------------------------

/** Normalised device coordinates (x right, y up, -1 to 1) of a picture pixel (y down). */
export function pixelToNdc(x, y, width, height) {
    return [(2 * x) / width - 1, 1 - (2 * y) / height];
}

function transformPoint(m, p) {
    return [m[0] * p[0] + m[4] * p[1] + m[8] * p[2] + m[12], m[1] * p[0] + m[5] * p[1] + m[9] * p[2] + m[13], m[2] * p[0] + m[6] * p[1] + m[10] * p[2] + m[14]];
}

function transformDirection(m, d) {
    return [m[0] * d[0] + m[4] * d[1] + m[8] * d[2], m[1] * d[0] + m[5] * d[1] + m[9] * d[2], m[2] * d[0] + m[6] * d[1] + m[10] * d[2]];
}

/** The inverse of a rigid column-major 4x4 transform. */
export function invertRigid(m) {
    const t = [m[12], m[13], m[14]];
    const r = [m[0], m[4], m[8], 0, m[1], m[5], m[9], 0, m[2], m[6], m[10], 0, 0, 0, 0, 1];
    const moved = transformDirection(r, t);
    r[12] = -moved[0];
    r[13] = -moved[1];
    r[14] = -moved[2];
    return r;
}

/** Where a world point appears in the view, in normalised device coordinates; null when behind the camera. */
export function projectToNdc(projection, worldToCamera, point) {
    const c = transformPoint(worldToCamera, point);
    const w = -c[2];
    if (w <= 1e-6) {
        return null;
    }
    return [(projection[0] * c[0] + projection[8] * c[2]) / w, (projection[5] * c[1] + projection[9] * c[2]) / w];
}

/** The world direction of the ray through a point of the view. */
export function viewRay(projection, cameraToWorld, ndc) {
    return normalise(transformDirection(cameraToWorld, [(ndc[0] + projection[8]) / projection[0], (ndc[1] + projection[9]) / projection[5], -1]));
}

/** Corners (top-left, top-right, bottom-right, bottom-left) of an upright code centred at c facing heading h. */
export function codeCorners(centre, heading, width) {
    const half = width / 2;
    const right = [-Math.sin(heading), 0, -Math.cos(heading)];
    return [[-half, half], [half, half], [half, -half], [-half, -half]].map(([across, up]) => [centre[0] + across * right[0], centre[1] + up, centre[2] + across * right[2]]);
}

function solve4(a, b) {
    const m = a.map((row, i) => [...row, b[i]]);
    for (let col = 0; col < 4; col++) {
        let pivot = col;
        for (let row = col + 1; row < 4; row++) {
            if (Math.abs(m[row][col]) > Math.abs(m[pivot][col])) pivot = row;
        }
        if (Math.abs(m[pivot][col]) < 1e-15) return null;
        [m[col], m[pivot]] = [m[pivot], m[col]];
        for (let row = 0; row < 4; row++) {
            if (row === col) continue;
            const factor = m[row][col] / m[col][col];
            for (let k = col; k < 5; k++) m[row][k] -= factor * m[col][k];
        }
    }
    return m.map((row, i) => row[4] / m[i][i]);
}

/**
 * The pose of a square QR code of known width seen in one camera picture,
 * for a code that hangs upright (top edge level, as on a wall or pillar):
 * its centre and the heading its face points to, in the frame of the camera
 * matrix. The corners come in the code's own order (top-left, top-right,
 * bottom-right, bottom-left, as a barcode detector gives them); a turned
 * order is tried too. A small least-squares fit over the centre and heading,
 * started facing the camera and 35 degrees to either side.
 *
 * Seen straight on, a small code says little about which way it faces: the
 * fit then has a second answer turned the other way. `ambiguity` is the
 * error of the best answer that faces at least 8 degrees differently,
 * divided by the error of the best one (Infinity when there is none); near 1
 * means the picture cannot tell them apart.
 *
 * @param {number[][]} corners  four [x, y] points in normalised device coordinates
 * @param {ArrayLike<number>} projection  the view's column-major projection matrix
 * @param {ArrayLike<number>} cameraToWorld  the view's column-major camera transform
 * @param {number} width  the printed code's width in metres
 * @returns {{centre: number[], heading: number, error: number, distance: number, turn: number, ambiguity: number}|null}
 *   error is the root-mean-square corner error in normalised device units
 */
export function estimateCodePose(corners, projection, cameraToWorld, width) {
    if (!Array.isArray(corners) || corners.length !== 4 || !(width > 0)) {
        return null;
    }
    const worldToCamera = invertRigid(cameraToWorld);
    const eye = [cameraToWorld[12], cameraToWorld[13], cameraToWorld[14]];
    const rays = corners.map((corner) => viewRay(projection, cameraToWorld, corner));
    const edgeAngles = [0, 1, 2, 3].map((i) => Math.acos(Math.min(1, Math.max(-1, dot(rays[i], rays[(i + 1) % 4])))));
    const meanAngle = edgeAngles.reduce((sum, angle) => sum + angle, 0) / 4;
    if (!(meanAngle > 1e-4)) {
        return null;
    }
    const startDistance = width / (2 * Math.tan(meanAngle / 2));
    const startCentre = add(eye, scale(normalise(rays.reduce(add, [0, 0, 0])), startDistance));
    const startHeading = headingOf(sub(eye, startCentre));

    const fits = [];
    for (let turn = 0; turn < 4; turn++) {
        const observed = [0, 1, 2, 3].map((i) => corners[(i + turn) % 4]);
        for (const side of [0, 35 * DEG, -35 * DEG]) {
            const fit = fitPose(observed, projection, worldToCamera, width, [...startCentre, startHeading + side]);
            if (fit && facesEye(fit, eye)) {
                fits.push({ ...fit, heading: wrapAngle(fit.heading), turn });
            }
        }
    }
    if (fits.length === 0) {
        return null;
    }
    fits.sort((a, b) => a.error - b.error);
    const best = fits[0];
    const other = fits.find((fit) => fit.turn === best.turn && Math.abs(wrapAngle(fit.heading - best.heading)) > 8 * DEG);
    return {
        ...best,
        distance: length(sub(eye, best.centre)),
        ambiguity: other === undefined ? Infinity : other.error / Math.max(best.error, 1e-12),
    };
}

function facesEye(fit, eye) {
    const toEye = sub(eye, fit.centre);
    return Math.cos(fit.heading) * toEye[0] - Math.sin(fit.heading) * toEye[2] > 0;
}

function fitPose(observed, projection, worldToCamera, width, start) {
    const residuals = (params) => {
        const out = [];
        for (const [i, corner] of codeCorners(params, params[3], width).entries()) {
            const seen = projectToNdc(projection, worldToCamera, corner);
            if (seen === null) return null;
            out.push(seen[0] - observed[i][0], seen[1] - observed[i][1]);
        }
        return out;
    };
    const cost = (r) => r.reduce((sum, value) => sum + value * value, 0);

    let params = start;
    let r = residuals(params);
    if (r === null) return null;
    let current = cost(r);
    let damping = 1e-3;
    for (let iteration = 0; iteration < 40; iteration++) {
        const jacobian = [0, 1, 2, 3].map((k) => {
            const step = 1e-5;
            const plus = [...params];
            const minus = [...params];
            plus[k] += step;
            minus[k] -= step;
            const rp = residuals(plus);
            const rm = residuals(minus);
            return rp === null || rm === null ? null : rp.map((value, i) => (value - rm[i]) / (2 * step));
        });
        if (jacobian.includes(null)) return null;
        const normal = [0, 1, 2, 3].map((a) => [0, 1, 2, 3].map((b) => jacobian[a].reduce((sum, value, i) => sum + value * jacobian[b][i], 0)));
        const gradient = [0, 1, 2, 3].map((a) => -jacobian[a].reduce((sum, value, i) => sum + value * r[i], 0));
        let improved = false;
        for (let attempt = 0; attempt < 8 && !improved; attempt++) {
            const damped = normal.map((row, a) => row.map((value, b) => (a === b ? value * (1 + damping) + 1e-12 : value)));
            const delta = solve4(damped, gradient);
            if (delta === null) break;
            const next = params.map((value, k) => value + delta[k]);
            const nr = residuals(next);
            if (nr !== null && cost(nr) < current) {
                const gain = current - cost(nr);
                params = next;
                r = nr;
                current = cost(nr);
                damping = Math.max(1e-9, damping / 4);
                improved = true;
                if (gain < 1e-18 || Math.hypot(...delta) < 1e-9) {
                    return { centre: params.slice(0, 3), heading: params[3], error: Math.sqrt(current / r.length) };
                }
            } else {
                damping *= 8;
            }
        }
        if (!improved) break;
    }
    return { centre: params.slice(0, 3), heading: params[3], error: Math.sqrt(current / r.length) };
}

/** The horizontal middle of a code BarcodeDetector found: its corners' average, else its box's middle. */
export function codeCentreX(detected) {
    const corners = detected?.cornerPoints || [];
    if (corners.length) {
        return corners.reduce((sum, point) => sum + point.x, 0) / corners.length;
    }
    const box = detected?.boundingBox;

    return box ? box.x + box.width / 2 : NaN;
}

/**
 * Mall heading (radians) of a phone camera that sees a QR code, for the camera and compass mode. The
 * visitor stands in front of the code, so the camera looks against the code's facing (yaw + 180°),
 * turned by how far the code sits from the middle of the picture: a code right of the middle means the
 * camera looks left of it. hFovDeg is the picture's horizontal field of view.
 */
export function headingFacingCode(codeYawDeg, centreX, frameWidth, hFovDeg = 60) {
    const towardWall = (Number(codeYawDeg) || 0) * DEG + Math.PI;
    if (!(frameWidth > 0) || !Number.isFinite(centreX) || !(hFovDeg > 0 && hFovDeg < 180)) {
        return wrapAngle(towardWall);
    }
    const focal = frameWidth / 2 / Math.tan((hFovDeg * DEG) / 2);

    return wrapAngle(towardWall + Math.atan((centreX - frameWidth / 2) / focal));
}

/** The slug of a scanned QR code: the last part of its address (…/map/qr/<slug>), or the text itself. */
export function slugFromCode(text) {
    if (typeof text !== 'string') {
        return null;
    }
    let path = text.trim();
    try {
        path = new URL(path).pathname;
    } catch {
        // not an address: the text itself may be the slug
    }
    const parts = path.split('/').filter(Boolean);
    const last = (parts[parts.length - 1] || '').toLowerCase();
    return /^[a-z0-9]{1,24}$/.test(last) ? last : null;
}

// ---- the route --------------------------------------------------------------

const position = (point) => point.position ?? point;

/** Route length (metres) at each path point. */
export function pathLengths(path) {
    const lengths = [0];
    for (let i = 1; i < path.length; i++) {
        const a = position(path[i - 1]);
        const b = position(path[i]);
        lengths.push(lengths[i - 1] + Math.hypot(b.x - a.x, b.y - a.y, b.z - a.z));
    }
    return lengths;
}

/** Stretches of the route on one floor: consecutive path points, as {floor, from, to} path indices. */
export function routeRuns(path) {
    const runs = [];
    path.forEach((point, index) => {
        const last = runs[runs.length - 1];
        if (last && last.floor === point.floor_code) last.to = index;
        else runs.push({ floor: point.floor_code, from: index, to: index });
    });
    return runs;
}

/**
 * The closest point of the route on a floor to a mall point (x, y): how far
 * away it is (across the floor) and the route length there. Null when the
 * route has no stretch on that floor.
 */
export function locate(path, lengths, floor, point) {
    let best = null;
    for (const run of routeRuns(path)) {
        if (run.floor !== floor) continue;
        const consider = (index, t, x, y) => {
            const distance = Math.hypot(point.x - x, point.y - y);
            if (best === null || distance < best.distance - 1e-9) {
                best = { distance, along: lengths[index] + t * ((lengths[index + 1] ?? lengths[index]) - lengths[index]), index, t, run };
            }
        };
        if (run.from === run.to) {
            const p = position(path[run.from]);
            consider(run.from, 0, p.x, p.y);
            continue;
        }
        for (let i = run.from; i < run.to; i++) {
            const a = position(path[i]);
            const b = position(path[i + 1]);
            const dx = b.x - a.x;
            const dy = b.y - a.y;
            const squared = dx * dx + dy * dy;
            const t = squared < 1e-12 ? 0 : Math.min(1, Math.max(0, ((point.x - a.x) * dx + (point.y - a.y) * dy) / squared));
            consider(i, t, a.x + t * dx, a.y + t * dy);
        }
    }
    return best;
}

/** The mall point at a route length (clamped to the route). */
export function pointAt(path, lengths, along) {
    const total = lengths[lengths.length - 1];
    const s = Math.min(total, Math.max(0, along));
    let i = 0;
    while (i < lengths.length - 2 && lengths[i + 1] < s) i++;
    const a = position(path[i]);
    const b = position(path[Math.min(i + 1, path.length - 1)]);
    const span = (lengths[i + 1] ?? lengths[i]) - lengths[i];
    const t = span > 1e-9 ? (s - lengths[i]) / span : 0;
    return { x: a.x + t * (b.x - a.x), y: a.y + t * (b.y - a.y), z: a.z + t * (b.z - a.z), floor_code: path[t < 1 ? i : Math.min(i + 1, path.length - 1)].floor_code };
}

/** Each route step with the route length where it starts. */
export function stepStarts(route, lengths) {
    let from = 0;
    return route.steps.map((step, number) => {
        let index = number === 0 ? 0 : route.path.findIndex((point, i) => i >= from && point.node_code === step.node_code);
        if (step.type === 'arrive' && number === route.steps.length - 1) index = route.path.length - 1;
        if (index < 0) index = from;
        from = index;
        return { ...step, index, at: lengths[index] };
    });
}

/**
 * How far along the drawn lane camera mode may draw it: to the next turn and
 * `stubM` metres past it. Camera mode knows the visitor's place only from
 * counted strides, so a whole route drawn from a guess turns into walls; the
 * leg after the turn follows once the step card reaches it. `walkedAlong` is
 * the counted place on the route, `laneAlong` the same place on the lane.
 * Infinity when the next step is the arrival (the lane already ends there).
 */
export function laneLimit(starts, stepIndex, walkedAlong, laneAlong, stubM = 1.5) {
    const next = starts?.[stepIndex + 1];
    if (!next || next.type === 'arrive' || next.type === 'stop') { return Infinity; }
    return laneAlong + Math.max(0, next.at - walkedAlong) + stubM;
}

/**
 * The step the visitor is doing now, for the step card: the last step that
 * starts no more than `leadM` metres ahead, so a turn shows a little before
 * it. The opening "start" step gives way to the first real step at once.
 */
export function currentStep(starts, along, leadM = 2) {
    if (!starts?.length) {
        return null;
    }
    let number = starts.length > 1 && starts[0].type === 'start' ? 1 : 0;
    for (let k = number + 1; k < starts.length; k++) {
        if (starts[k].at - along <= leadM) {
            number = k;
        }
    }

    return { step: starts[number], number };
}

/**
 * The step to do next and how far ahead it starts. A step stays "next"
 * until the visitor is a metre past its start.
 */
export function nextStep(starts, along) {
    for (let k = 1; k < starts.length; k++) {
        if (starts[k].at - along > -1) {
            return { step: starts[k], number: k, distance: Math.max(0, starts[k].at - along) };
        }
    }
    const last = starts[starts.length - 1];
    return { step: last, number: starts.length - 1, distance: 0 };
}

/** Points every `spacing` metres along a run of the path, each with the heading (radians) of its piece. */
export function placeAlong(points, spacing, startAt = spacing / 2) {
    const placed = [];
    let carried = startAt;
    for (let i = 0; i + 1 < points.length; i++) {
        const a = position(points[i]);
        const b = position(points[i + 1]);
        const piece = Math.hypot(b.x - a.x, b.y - a.y);
        if (piece < 1e-6) continue;
        const heading = Math.atan2(b.y - a.y, b.x - a.x);
        let s = carried;
        while (s <= piece + 1e-9) {
            const t = s / piece;
            placed.push({ x: a.x + t * (b.x - a.x), y: a.y + t * (b.y - a.y), z: a.z + t * (b.z - a.z), heading });
            s += spacing;
        }
        carried = s - piece;
    }
    return placed;
}

/** The kind of arrow for a step: ahead, left, right, bear-left, bear-right, back, up, down or arrive. */
export function stepIcon(step) {
    if (!step) return 'ahead';
    if (step.type === 'arrive' || step.type === 'stop') return 'arrive';
    const words = String(step.instruction || '');
    if (step.type === 'connector') return /\bdown\b/i.test(words) ? 'down' : 'up';
    if (/^Turn around/i.test(words)) return 'back';
    if (/^Turn left/i.test(words)) return 'left';
    if (/^Turn right/i.test(words)) return 'right';
    if (/^Bear left/i.test(words)) return 'bear-left';
    if (/^Bear right/i.test(words)) return 'bear-right';
    return 'ahead';
}

/**
 * Which way to turn to face a point: degrees in (-180, 180], positive to the
 * left (counterclockwise), from a WebXR heading at one point to another point.
 */
export function bearingTo(heading, from, to) {
    const a = vec(from);
    const b = vec(to);
    return wrapAngle(headingOf([b[0] - a[0], 0, b[2] - a[2]]) - heading) / DEG;
}

/** The node of a floor nearest to a mall point, for a new route from where the visitor stands. */
export function nearestNode(nodes, floor, point) {
    let best = null;
    for (const node of nodes) {
        if (node.floor !== floor) continue;
        const distance = Math.hypot(node.x - point.x, node.y - point.y);
        if (best === null || distance < best.distance) best = { code: node.code, distance };
    }
    return best;
}

/**
 * Exact 3D rear-camera basis { right, up, forward, yaw } in world ENU (+X East,
 * +Y North, +Z Up) from W3C DeviceOrientationEvent (alpha, beta, gamma in degrees),
 * with zero gimbal-lock when held upright in portrait or tilted up/down.
 */
export function deviceCameraBasis(alphaDeg, betaDeg, gammaDeg, screenAngleDeg = 0) {
    const a = (Number(alphaDeg) || 0) * DEG;
    const b = (Number(betaDeg) || 0) * DEG;
    const g = (Number(gammaDeg) || 0) * DEG;
    const ca = Math.cos(a), sa = Math.sin(a);
    const cb = Math.cos(b), sb = Math.sin(b);
    const cg = Math.cos(g), sg = Math.sin(g);

    // W3C Z-X'-Y'' rotation matrix R = Rz(a) * Rx(b) * Ry(g):
    // Col 1 = device +X (right), Col 2 = device +Y (up), -Col 3 = rear camera (-Z)
    let right = [ca * cg - sa * sb * sg, sa * cg + ca * sb * sg, -cb * sg];
    let up = [-sa * cb, ca * cb, sb];
    const forward = [
        -(ca * sg + sa * sb * cg),
        -(sa * sg - ca * sb * cg),
        -(cb * cg),
    ];

    // Compensate landscape/rotated screen orientation around camera forward axis
    const scr = ((Number(screenAngleDeg) || 0) % 360) * DEG;
    if (Math.abs(scr) > 1e-6) {
        const cs = Math.cos(scr), ss = Math.sin(scr);
        const r2 = [
            right[0] * cs - up[0] * ss,
            right[1] * cs - up[1] * ss,
            right[2] * cs - up[2] * ss,
        ];
        const u2 = [
            right[0] * ss + up[0] * cs,
            right[1] * ss + up[1] * cs,
            right[2] * ss + up[2] * cs,
        ];
        right = r2;
        up = u2;
    }

    const horizLen = Math.hypot(forward[0], forward[1]);
    const yaw = horizLen > 1e-4 ? Math.atan2(forward[1], forward[0]) : Math.atan2(up[1], up[0]);
    return { right, up, forward, yaw };
}

/** Rotate a 3D camera basis around world +Z (aligns phone ENU frame to mall X/Y frame). */
export function rotateBasisZ(basis, angleRad) {
    const c = Math.cos(angleRad);
    const s = Math.sin(angleRad);
    const rot = (v) => [v[0] * c - v[1] * s, v[0] * s + v[1] * c, v[2]];
    const right = rot(basis.right);
    const up = rot(basis.up);
    const forward = rot(basis.forward);
    const yaw = Math.atan2(forward[1], forward[0]);
    return { right, up, forward, yaw };
}

/** Upright camera basis in mall coordinates looking along headingRad (CCW from +X) pitched by pitchRad. */
export function headingBasis(headingRad, pitchRad = -0.10) {
    const c = Math.cos(headingRad), s = Math.sin(headingRad);
    const cp = Math.cos(pitchRad), sp = Math.sin(pitchRad);
    return {
        right: [s, -c, 0],
        up: [-c * sp, -s * sp, cp],
        forward: [c * cp, s * cp, sp],
        yaw: headingRad,
    };
}

/**
 * Project a 3D mall point { x, y, z } through a real pinhole camera at `eye`
 * with orthonormal basis { right, up, forward } and vertical FOV `vFovDeg`.
 */
export function projectMallPoint(point, eye, basis, width, height, vFovDeg = 60) {
    const dx = point.x - eye.x;
    const dy = point.y - eye.y;
    const dz = (point.z ?? 0) - eye.z;
    const right = dx * basis.right[0] + dy * basis.right[1] + dz * basis.right[2];
    const up = dx * basis.up[0] + dy * basis.up[1] + dz * basis.up[2];
    const depth = dx * basis.forward[0] + dy * basis.forward[1] + dz * basis.forward[2];
    if (depth <= 0.25) {
        return { inFront: false, right, up, depth, x: 0, y: 0, scale: 0 };
    }
    const focal = height / (2 * Math.tan((vFovDeg * DEG) / 2));
    return {
        inFront: true,
        right,
        up,
        depth,
        x: width * 0.5 + (right / depth) * focal,
        y: height * 0.5 - (up / depth) * focal,
        scale: focal / depth,
    };
}

/**
 * Align the static mall coordinate frame to a live WebXR 6-DoF camera pose
 * with zero QR code: puts `mallOrigin` directly on the floor under the visitor
 * and maps `routeHeading` (mall CCW from +X) to the camera's current horizontal gaze.
 */
export function alignFromPose(cameraToWorld, mallOrigin, routeHeading, eyeHeightM = 1.50) {
    const eye = [cameraToWorld[12], cameraToWorld[13], cameraToWorld[14]];
    const fwd = [-cameraToWorld[8], 0, -cameraToWorld[10]];
    const xrHeading = Math.hypot(fwd[0], fwd[2]) > 1e-4 ? headingOf(fwd) : 0;
    const angle = wrapAngle(xrHeading - routeHeading);
    const floorY = eye[1] - eyeHeightM;
    const rotated = rotateY([mallOrigin.x, mallOrigin.z ?? 0, -mallOrigin.y], angle);
    return {
        angle,
        offset: [eye[0] - rotated[0], floorY - rotated[1], eye[2] - rotated[2]],
    };
}

/**
 * Project a static 3D mall point { x, y, z } through a real WebXR 6-DoF view
 * (`projection`, `worldToCamera`) into screen pixels matching `projectMallPoint`.
 */
export function projectMallViaXr(point, frame, projection, worldToCamera, width, height) {
    const xrPt = toXr(frame, point);
    const c = transformPoint(worldToCamera, xrPt);
    const depth = -c[2];
    if (depth <= 0.25) {
        return { inFront: false, right: c[0], up: c[1], depth, x: 0, y: 0, scale: 0 };
    }
    const ndcX = (projection[0] * c[0] + projection[8] * c[2]) / depth;
    const ndcY = (projection[5] * c[1] + projection[9] * c[2]) / depth;
    return {
        inFront: true,
        right: c[0],
        up: c[1],
        depth,
        x: (ndcX * 0.5 + 0.5) * width,
        y: (0.5 - ndcY * 0.5) * height,
        scale: (projection[5] * height * 0.5) / depth,
    };
}

/**
 * Shortest distance from a 2D mall point to a floor corridor polyline, plus
 * distance along the polyline where the nearest point lies. Used to restrict
 * AR signs/ads to the visitor's active corridor segment (prevents bleeding through walls).
 */
export function distanceToCorridor(corridorPts, point) {
    if (!corridorPts?.length) return { lateral: Infinity, along: 0 };
    if (corridorPts.length === 1) {
        return { lateral: Math.hypot(point.x - corridorPts[0].x, point.y - corridorPts[0].y), along: 0 };
    }
    let bestLateral = Infinity;
    let bestAlong = 0;
    let accum = 0;
    for (let i = 0; i + 1 < corridorPts.length; i++) {
        const a = corridorPts[i];
        const b = corridorPts[i + 1];
        const dx = b.x - a.x;
        const dy = b.y - a.y;
        const lenSq = dx * dx + dy * dy;
        const segLen = Math.sqrt(lenSq);
        const t = lenSq < 1e-12 ? 0 : Math.max(0, Math.min(1, ((point.x - a.x) * dx + (point.y - a.y) * dy) / lenSq));
        const px = a.x + t * dx;
        const py = a.y + t * dy;
        const lateral = Math.hypot(point.x - px, point.y - py);
        if (lateral < bestLateral) {
            bestLateral = lateral;
            bestAlong = accum + t * segLen;
        }
        accum += segLen;
    }
    return { lateral: bestLateral, along: bestAlong };
}

/**
 * Filter annotations (shop signs & ads) for AR display:
 * - Must be on the active confirmed floor
 * - Must not be behind the visitor (uses projected right/depth)
 * - Restricted to the active corridor segment (within maxLateralM of corridor and
 *   ahead within maxForwardM, so signs behind corner walls don't bleed through)
 * - Priority: destination-matching signs first, then shop signs, then ads (nearest first).
 */
export function filterCorridorAnnotations(annotations, {
    floor,
    origin,
    corridorPts,
    visitorAlong = 0,
    destinationUnit = null,
    destinationName = '',
    maxLateralM = 6.5,
    maxForwardM = 30,
} = {}) {
    const destNorm = String(destinationName || '').trim().toLowerCase();
    const out = [];
    for (const ann of annotations || []) {
        if (ann.floor_code !== floor || !ann.position) continue;
        const dist = Math.hypot(ann.position.x - origin.x, ann.position.y - origin.y);
        const isDest = Boolean(
            (destinationUnit && ann.unit_code && ann.unit_code === destinationUnit)
            || (destNorm && ann.kind === 'shop_sign' && String(ann.text || '').trim().toLowerCase() === destNorm)
        );
        const corr = corridorPts?.length ? distanceToCorridor(corridorPts, ann.position) : { lateral: 0, along: dist };
        if (!isDest) {
            if (dist > maxForwardM) continue;
            if (corr.lateral > maxLateralM) continue;
            // Exclude annotations far behind the visitor along the corridor
            if (corridorPts?.length >= 2 && corr.along < visitorAlong - 2.5) continue;
        }
        out.push({
            ann,
            dist,
            lateral: corr.lateral,
            along: corr.along,
            isDest,
            priority: isDest ? 0 : ann.kind === 'shop_sign' ? 1 : 2,
        });
    }
    out.sort((a, b) => a.priority - b.priority || a.dist - b.dist);
    return out;
}

// ---- the code's real distance, and the compass beside live tracking ------

/**
 * A code's pose found with the wrong printed width lies on the right line of sight at the wrong
 * distance: a picture of a code twice as wide twice as far away is the same picture. Its facing is
 * right whatever the width. So the true centre is eye + scale × (fitted centre − eye), with
 * scale = printed width ÷ width on the map, the same for every sighting of that code. The functions
 * below measure that scale without the printed width; live tracking measures the metres.
 */

/** The smallest and largest scale believed: a code printed a third or three times the size on the map. */
export const SCALE_LIMITS = [0.33, 3];

/**
 * The scale from a hit test on the wall the code hangs on (WebXR hit test: the hit's position and
 * its pose's +y axis, the surface normal). The code's line of sight is followed to that wall's plane.
 * Null when the hit is not on a wall facing the way the code faces, when the line of sight runs
 * along the wall, or when it meets the plane far from where the hit was (another wall).
 *
 * @param {number[]} eye  the camera position when the code was seen, WebXR metres
 * @param {{centre: number[], heading: number}} fit  the code's pose found with the width on the map
 * @param {{point: number[], normal: number[]}} hit
 * @returns {number|null}
 */
export function scaleFromWall(eye, fit, hit) {
    const normal = normalise(vec(hit.normal));
    if (!(Math.abs(normal[1]) < 0.35)) {
        return null;
    }
    const facing = [Math.cos(fit.heading), 0, -Math.sin(fit.heading)];
    const flat = normalise([normal[0], 0, normal[2]]);
    if (Math.abs(dot(flat, facing)) < Math.cos(20 * DEG)) {
        return null;
    }
    const sight = sub(vec(fit.centre), vec(eye));
    const fitted = length(sight);
    const along = normalise(sight);
    const slant = dot(along, normal);
    if (!(fitted > 0) || Math.abs(slant) < 0.25) {
        return null;
    }
    const reach = dot(sub(vec(hit.point), vec(eye)), normal) / slant;
    if (!(reach > 0.1) || length(sub(add(vec(eye), scale(along, reach)), vec(hit.point))) > 2.5) {
        return null;
    }
    const measured = reach / fitted;

    return measured >= SCALE_LIMITS[0] && measured <= SCALE_LIMITS[1] ? measured : null;
}

/**
 * The scale from sightings of one code taken from places at least `minBaseline` metres apart:
 * live tracking knows exactly how far the camera moved between them, so the one scale that brings
 * every corrected centre to the same point is found by least squares. Moving towards the code works
 * as well as moving sideways. Null when the camera hardly moved, the sightings disagree (more than
 * `maxMiss` metres root-mean-square), or the scale is out of SCALE_LIMITS.
 *
 * @param {{eye: number[], centre: number[]}[]} sightings
 * @returns {{scale: number, baseline: number}|null}
 */
export function scaleFromMotion(sightings, { minBaseline = 0.3, maxMiss = 0.12 } = {}) {
    const usable = (sightings || []).filter((s) => s?.eye && s?.centre);
    if (usable.length < 2) {
        return null;
    }
    let baseline = 0;
    for (const a of usable) {
        for (const b of usable) {
            baseline = Math.max(baseline, length(sub(vec(a.eye), vec(b.eye))));
        }
    }
    if (baseline < minBaseline) {
        return null;
    }
    const sights = usable.map((s) => sub(vec(s.centre), vec(s.eye)));
    const meanEye = scale(usable.reduce((sum, s) => add(sum, vec(s.eye)), [0, 0, 0]), 1 / usable.length);
    const meanSight = scale(sights.reduce(add, [0, 0, 0]), 1 / usable.length);
    const a = usable.map((s) => sub(vec(s.eye), meanEye));
    const b = sights.map((s) => sub(s, meanSight));
    const spread = b.reduce((sum, v) => sum + dot(v, v), 0);
    if (!(spread > 1e-8)) {
        return null;
    }
    const measured = -a.reduce((sum, v, i) => sum + dot(v, b[i]), 0) / spread;
    const miss = Math.sqrt(a.reduce((sum, v, i) => sum + dot(add(v, scale(b[i], measured)), add(v, scale(b[i], measured))), 0) / usable.length);
    if (!(measured >= SCALE_LIMITS[0] && measured <= SCALE_LIMITS[1]) || miss > maxMiss) {
        return null;
    }

    return { scale: measured, baseline };
}

/**
 * The scale to use for a code's sightings, best source first: the wall (two or more hit tests,
 * their median), then the camera's own movement, then a scale measured earlier for the same code
 * (`known`), then 1 (the width on the map).
 *
 * @param {{eye: number[], centre: number[], wallScale?: number|null}[]} sightings
 * @param {{scale: number, source: string}|null} known
 * @returns {{scale: number, source: 'wall'|'motion'|'known'|'width'}}
 */
export function chooseScale(sightings, known = null) {
    const walls = (sightings || []).map((s) => s?.wallScale).filter((value) => Number.isFinite(value)).sort((x, y) => x - y);
    if (walls.length >= 2) {
        const middle = walls.length / 2;
        const median = walls.length % 2 ? walls[Math.floor(middle)] : (walls[middle - 1] + walls[middle]) / 2;
        return { scale: median, source: 'wall' };
    }
    const motion = scaleFromMotion(sightings);
    if (motion) {
        return { scale: motion.scale, source: 'motion' };
    }
    if (known && Number.isFinite(known.scale) && known.source !== 'width') {
        return { scale: known.scale, source: 'known' };
    }

    return { scale: 1, source: 'width' };
}

/** Sightings with each centre moved along its line of sight by `factor` (see chooseScale); facings stay. */
export function rescaleSightings(sightings, factor) {
    return sightings.map((s) => ({
        ...s,
        centre: s.eye ? add(vec(s.eye), scale(sub(vec(s.centre), vec(s.eye)), factor)) : s.centre,
    }));
}

/**
 * The mean of angles (radians) and the largest distance of one from it, in degrees.
 * Null for no angles.
 */
export function meanAngle(angles) {
    const list = (angles || []).filter((value) => Number.isFinite(value));
    if (!list.length) {
        return null;
    }
    const mean = Math.atan2(list.reduce((sum, a) => sum + Math.sin(a), 0), list.reduce((sum, a) => sum + Math.cos(a), 0));

    return { mean, spreadDeg: Math.max(...list.map((a) => Math.abs(wrapAngle(a - mean)) / DEG)) };
}

/**
 * The compass turn of a map: mall heading = compass heading + turn. The map does not say where
 * north is, so the page learns the turn on the phone each time a QR code lines the view up while
 * the compass reads. `saved` is the list kept so far ({turn, at} in radians and milliseconds);
 * the newest `keep` readings stay.
 */
export function learnCompassTurn(saved, turn, at, keep = 8) {
    const list = Array.isArray(saved) ? saved.filter((entry) => Number.isFinite(entry?.turn) && Number.isFinite(entry?.at)) : [];
    if (!Number.isFinite(turn)) {
        return list.slice(-keep);
    }

    return [...list, { turn: wrapAngle(turn), at }].slice(-keep);
}

/**
 * The learned compass turn to start from, or null: no reading younger than `maxAgeDays`, or the
 * readings spread more than `maxSpreadDeg` (a compass pulled off by steel, a moved phone case).
 *
 * @returns {{turn: number, count: number, spreadDeg: number}|null}
 */
export function compassTurn(saved, now, { maxAgeDays = 60, maxSpreadDeg = 30 } = {}) {
    const fresh = (Array.isArray(saved) ? saved : []).filter((entry) => Number.isFinite(entry?.turn) && Number.isFinite(entry?.at) && now - entry.at <= maxAgeDays * 86400000);
    const mean = meanAngle(fresh.map((entry) => entry.turn));
    if (!mean || mean.spreadDeg > maxSpreadDeg) {
        return null;
    }

    return { turn: mean.mean, count: fresh.length, spreadDeg: mean.spreadDeg };
}

/**
 * The compass watching live tracking for drift. After a QR code lines the view up, the gap between
 * the tracked heading and the compass heading should stay the same; the first `settleMs` set it.
 * The gap is smoothed, and when it stays more than `limitDeg` from where it settled for `holdMs`,
 * `drifted` is true once (then the watch waits for the gap to come back before it can fire again).
 * Start with `watchDrift(null, …)`; start again after each line-up.
 *
 * @param {object|null} watch  the previous result
 * @param {number} trackedHeading  WebXR heading of the camera (radians)
 * @param {number} compassHeading  compass heading of the camera (radians, counterclockwise from east)
 * @param {number} now  milliseconds
 * @returns {{start: number, settled: number|null, smooth: number[], since: number|null, fired: boolean, drifted: boolean, offDeg: number}}
 */
export function watchDrift(watch, trackedHeading, compassHeading, now, { limitDeg = 20, holdMs = 4000, settleMs = 1500 } = {}) {
    const gap = wrapAngle(trackedHeading - compassHeading);
    const unit = [Math.cos(gap), Math.sin(gap)];
    const state = watch ?? { start: now, settled: null, smooth: unit, since: null, fired: false };
    const smooth = watch ? [state.smooth[0] * 0.9 + unit[0] * 0.1, state.smooth[1] * 0.9 + unit[1] * 0.1] : unit;
    const smoothGap = Math.atan2(smooth[1], smooth[0]);
    let settled = state.settled;
    if (settled === null) {
        if (now - state.start >= settleMs) {
            settled = smoothGap;
        }
        return { ...state, smooth, settled, drifted: false, offDeg: 0 };
    }
    const offDeg = Math.abs(wrapAngle(smoothGap - settled)) / DEG;
    if (offDeg <= limitDeg) {
        return { ...state, smooth, since: null, fired: false, drifted: false, offDeg };
    }
    const since = state.since ?? now;
    const drifted = !state.fired && now - since >= holdMs;

    return { ...state, smooth, since, fired: state.fired || drifted, drifted, offDeg };
}

// ---- connecting the phone to the wall at a QR code (ISM-203) ---------------

/**
 * Brightness of a camera picture (RGBA bytes): the mean luma (0 to 1, Rec. 601 weights), the share
 * of pixels darker than `darkLevel`, and the 90th percentile. A phone pressed against a wall sees an
 * almost black picture: a low mean, nearly every pixel dark, and no bright tail.
 *
 * @param {ArrayLike<number>} pixels  RGBA bytes, width × height × 4 of them
 * @returns {{mean: number, darkShare: number, p90: number}|null}
 */
export function lumaStats(pixels, width, height, darkLevel = 0.1) {
    const count = Math.floor(width) * Math.floor(height);
    if (!(count > 0) || !pixels || pixels.length < count * 4) {
        return null;
    }
    const histogram = new Uint32Array(256);
    let sum = 0;
    let dark = 0;
    const darkByte = darkLevel * 255;
    for (let i = 0; i < count; i++) {
        const y = 0.299 * pixels[i * 4] + 0.587 * pixels[i * 4 + 1] + 0.114 * pixels[i * 4 + 2];
        sum += y;
        if (y < darkByte) dark++;
        histogram[Math.min(255, Math.round(y))]++;
    }
    let seen = 0;
    let p90 = 255;
    for (let level = 0; level < 256; level++) {
        seen += histogram[level];
        if (seen >= 0.9 * count) {
            p90 = level;
            break;
        }
    }

    return { mean: sum / count / 255, darkShare: dark / count, p90: p90 / 255 };
}

/**
 * How far (degrees) the phone's back is tilted away from vertical, from the accelerometer reading with
 * gravity (DeviceMotionEvent.accelerationIncludingGravity, in the device frame: x right, y up the
 * screen, z out of the screen). 0 when the phone lies flat on a vertical wall, upright or sideways;
 * 90 when it lies on a table. Null without a usable reading.
 */
export function backTiltDeg(gravity) {
    const g = gravity ? vec(gravity) : null;
    const size = g ? length(g) : 0;
    if (!(size > 3) || g.some((value) => !Number.isFinite(value))) {
        return null;
    }

    return Math.asin(Math.min(1, Math.abs(g[2]) / size)) / DEG;
}

/**
 * Turning speed about the vertical (radians per second, counterclockwise seen from above) from the
 * gyroscope (DeviceMotionEvent.rotationRate in degrees per second: alpha about z, beta about x, gamma
 * about y) and the gravity reading, which points up in the device frame. Exact for a camera pointing
 * level, which is how a phone is held against a wall.
 */
export function yawRate(rotationRate, gravity) {
    const g = gravity ? vec(gravity) : null;
    if (!rotationRate || !g || !(length(g) > 3)) {
        return null;
    }
    const omega = [Number(rotationRate.beta) || 0, Number(rotationRate.gamma) || 0, Number(rotationRate.alpha) || 0];

    return dot(omega, normalise(g)) * DEG;
}

/** WebXR heading (radians) of a camera's view direction, or null when it points at the floor or ceiling. */
export function cameraHeading(cameraToWorld, minLevel = 0.6) {
    const forward = [-cameraToWorld[8], 0, -cameraToWorld[10]];

    return Math.hypot(forward[0], forward[2]) > minLevel ? headingOf(forward) : null;
}

/** Heading (radians, counterclockwise from the sensor's own x) of a basis from deviceCameraBasis, or null when it points at the floor or ceiling. */
export function basisHeading(basis, minLevel = 0.6) {
    if (!basis?.forward) {
        return null;
    }
    const [x, y] = basis.forward;

    return Math.hypot(x, y) > minLevel ? Math.atan2(y, x) : null;
}

/** The unit vector, in WebXR, of a horizontal heading. */
export function headingVector(heading) {
    return [Math.cos(heading), 0, -Math.sin(heading)];
}

/** Signed distance (metres) of a point in front of a plane {point, normal}: positive on the side the normal points to. */
export function planeDistance(plane, position) {
    return dot(sub(vec(position), vec(plane.point)), normalise(vec(plane.normal)));
}

/**
 * Where the line from `eye` through `target` meets a plane, or null when it runs nearly along the
 * plane (|cos| under `minSlant`) or meets it behind the eye.
 */
export function meetPlane(eye, target, plane, minSlant = 0.2) {
    const along = normalise(sub(vec(target), vec(eye)));
    const normal = normalise(vec(plane.normal));
    const slant = dot(along, normal);
    if (Math.abs(slant) < minSlant) {
        return null;
    }
    const reach = dot(sub(vec(plane.point), vec(eye)), normal) / slant;

    return reach > 0 ? add(vec(eye), scale(along, reach)) : null;
}

/**
 * The alignment from a wall touch at a QR code (ISM-203). The touch measures the wall's facing: a
 * phone flat on a vertical wall looks straight into it, so the wall faces the opposite way. That
 * facing replaces the QR code's own facing, which a small code seen nearly straight on gives only
 * roughly. Which way the code sits along the wall and how high is still the QR code's line of sight
 * (the camera measured those well); only the distance along that line moves, to where it meets the
 * wall plane. The wall plane is placed, best first: through the camera while it touched (when live
 * tracking still had a pose then), through a hit test on that wall, or through the code's centre as
 * the QR code put it. It is never put behind `lastEye`, the camera's last tracked place before the
 * touch, which was in front of the wall.
 *
 * @param {object} input
 * @param {number} input.wallHeading  WebXR heading the wall faces (into the room)
 * @param {{eye: number[], centre: number[]}} input.fix  the QR code's line of sight: the camera then, and the code's centre
 * @param {{x: number, y: number, z: number, yaw: number}} input.qr  the code on the map (yaw in degrees)
 * @param {number[]|null} [input.contactEye]  the camera's tracked place while it touched the wall
 * @param {{point: number[], normal: number[]}|null} [input.wallHit]  a hit test on the wall
 * @param {number[]|null} [input.lastEye]  the camera's last tracked place before the touch
 * @param {number} [input.cameraInsetM]  how far the camera's centre is in front of the phone's back
 * @returns {{alignment: {angle: number, offset: number[]}, centre: number[], plane: {point: number[], normal: number[]}, planeSource: string}}
 */
export function alignByWall({ wallHeading, fix, qr, contactEye = null, wallHit = null, lastEye = null, cameraInsetM = 0.006 }) {
    const normal = headingVector(wallHeading);
    let plane;
    let planeSource;
    if (contactEye) {
        plane = { point: sub(vec(contactEye), scale(normal, cameraInsetM)), normal };
        planeSource = 'contact';
    } else if (wallHit) {
        plane = { point: vec(wallHit.point), normal };
        planeSource = 'hit';
    } else {
        plane = { point: vec(fix.centre), normal };
        planeSource = 'qr';
    }
    if (lastEye && planeDistance(plane, lastEye) < 0.01) {
        plane = { point: sub(vec(lastEye), scale(normal, 0.01)), normal };
        planeSource += '+clamped';
    }
    const met = meetPlane(fix.eye, fix.centre, plane);
    const centre = met ?? sub(vec(fix.centre), scale(normal, planeDistance(plane, fix.centre)));

    return { alignment: alignAt(centre, wallHeading, qr), centre, plane, planeSource };
}

/**
 * Which way a phone is tilted, from the gravity reading: pitch (camera up positive) and roll (degrees),
 * for the diagnostics panel. Null without a reading.
 */
export function tiltFromGravity(gravity) {
    const g = gravity ? vec(gravity) : null;
    const size = g ? length(g) : 0;
    if (!(size > 3)) {
        return null;
    }
    const [x, y, z] = scale(g, 1 / size);

    return { pitchDeg: Math.atan2(-z, Math.hypot(x, y)) / DEG, rollDeg: Math.atan2(-x, y) / DEG };
}

/** Built-in browsers of apps, matched on the user agent, most specific first. */
const IN_APP_BROWSERS = [
    ['Messenger', /Orca-Android|MessengerForiOS|MessengerLite/i],
    ['Instagram', /Instagram/i],
    ['Facebook', /FBAN|FBAV|FB_IAB|FB4A|FBIOS/],
    ['WhatsApp', /WhatsApp/i],
    ['TikTok', /musical_ly|TikTok|BytedanceWebview|trill_/i],
    ['Snapchat', /Snapchat/i],
    ['LINE', /\bLine\/\d/],
];

/**
 * The app whose built-in browser opened the page ("Instagram", "Facebook", …), "app" for any other
 * Android WebView, or null for a real browser such as Chrome (Chrome Custom Tabs count as Chrome).
 * Built-in browsers often refuse the camera and WebXR, so the AR page sends the visitor to Chrome.
 */
export function inAppBrowser(userAgent) {
    const agent = String(userAgent || '');
    const found = IN_APP_BROWSERS.find(([, pattern]) => pattern.test(agent));
    if (found) {
        return found[0];
    }

    return /Android/i.test(agent) && /; wv\)/.test(agent) ? 'app' : null;
}

/**
 * An Android link that opens the same address in Chrome, falling back to the address itself
 * when Chrome is not installed. The address's #fragment is dropped (an intent link uses it).
 */
export function chromeIntentUrl(href) {
    const url = new URL(href);
    const scheme = url.protocol.replace(':', '');
    if (scheme !== 'https' && scheme !== 'http') {
        return href;
    }
    url.hash = '';

    return `intent://${url.host}${url.pathname}${url.search}#Intent;scheme=${scheme};package=com.android.chrome;S.browser_fallback_url=${encodeURIComponent(url.href)};end`;
}

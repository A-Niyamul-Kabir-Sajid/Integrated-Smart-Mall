/**
 * Annotation model for the ISM map viewer: shop signs and advertisements
 * placed in 3D on a map package.
 *
 * Pure functions only (no three.js, no DOM) so they run in the browser and in
 * `node --test tests/Viewer/`.
 *
 * Positions are stored in the mall frame of the map package
 * (`ism-mall-local-v1`: metres, x and y horizontal, z up). three.js and the
 * exported glTF are Y-up: three = (x, z, -y).
 */

import * as S from './schedule.js';

export const FORMAT = 'ism-map-annotations';
export const FORMAT_VERSION = 1;

export const KINDS = {
    shop_sign: { label: 'Shop sign', aspect: 4, width: 2.4, background: '#1f2a44', color: '#ffffff', floorLift: 2.2 },
    advertisement: { label: 'Advertisement', aspect: 2 / 3, width: 0.8, background: '#ffffff', color: '#1b1b1b', floorLift: 0.1 },
};

export const MOUNTS = ['wall', 'floor'];

const HEX = /^#[0-9a-fA-F]{6}$/;
const MAX_TEXT = 60;
const MAX_SUBTITLE = 80;
const MAX_IMAGE_CHARS = 1_500_000;

/** Mall point {x, y, z} to a three.js position array. */
export function mallToThree(point) {
    return [point.x, point.z, -point.y];
}

/** three.js position (array or {x, y, z}) to a mall point. */
export function threeToMall(position) {
    const [x, y, z] = Array.isArray(position) ? position : [position.x, position.y, position.z];
    return { x, y: -z, z: y };
}

/** Normalise an angle in degrees to [0, 360). */
export function normaliseDegrees(degrees) {
    const value = ((degrees % 360) + 360) % 360;
    return value > 360 - 1e-9 ? 0 : value;
}

/** Whole degrees in [0, 360), for the facing slider and storage. */
export function roundYaw(degrees) {
    return Math.round(normaliseDegrees(degrees)) % 360;
}

/**
 * Mall yaw (degrees counterclockwise from +x, the direction a panel faces) to
 * the three.js rotation.y that turns a plane's +Z normal that way.
 */
export function yawToRotationY(yawDeg) {
    const radians = (yawDeg * Math.PI) / 180;
    return Math.atan2(Math.cos(radians), -Math.sin(radians));
}

/** Facing direction as a three.js vector (array) to a mall yaw in degrees. */
export function threeDirectionToYaw(direction) {
    const [x, , z] = Array.isArray(direction) ? direction : [direction.x, direction.y, direction.z];
    return normaliseDegrees((Math.atan2(-z, x) * 180) / Math.PI);
}

/** Height in metres of a panel of the given kind and width. */
export function panelHeight(annotation) {
    return annotation.width_m / KINDS[annotation.kind].aspect;
}

/**
 * The centre of the panel in the mall frame: on a wall it is lifted from the
 * clicked point, on the floor it stands on its pole above the foot.
 */
export function panelCentre(annotation) {
    const p = annotation.position;
    const z = annotation.mount === 'wall' ? p.z + annotation.lift_m : p.z + annotation.lift_m + panelHeight(annotation) / 2;
    return { x: p.x, y: p.y, z };
}

/** The kinds the sign list can show, in the order of its buttons. */
export const SIGN_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'shop_sign', label: 'Shop signs' },
    { value: 'advertisement', label: 'Advertisements' },
    { value: 'hidden', label: 'Hidden' },
];

/**
 * The signs and advertisements of a kind ('all' for every one, hidden ones
 * included; 'hidden' for those visitors do not see now) on a floor ('' for
 * every floor) whose text, second line, unit code, tied node, id, floor or
 * kind holds every word of the query, case ignored ("hidden" finds the
 * hidden ones). Order is kept. isHidden says whether visitors do not see one
 * now; by default only an annotation hidden by an administrator counts.
 */
export function filterSigns(annotations, { kind = 'all', floor = '', query = '', isHidden = (annotation) => Boolean(annotation.hidden) } = {}) {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    return annotations.filter((annotation) => {
        const hidden = isHidden(annotation);
        if (kind === 'hidden' ? !hidden : (kind !== 'all' && annotation.kind !== kind)) {
            return false;
        }
        if (floor && annotation.floor_code !== floor) {
            return false;
        }
        const text = [annotation.text, annotation.subtitle, annotation.shop_name, annotation.unit_code, annotation.node_code, annotation.id,
            `floor ${annotation.floor_code ?? ''}`, KINDS[annotation.kind]?.label, hidden ? 'hidden' : null].filter(Boolean).join(' ').toLowerCase();
        return words.every((word) => text.includes(word));
    });
}

/**
 * Default height for a mount: on a wall the panel centre sits on the clicked
 * point (0); on the floor a shop sign hangs on a 2.2 m pole and an
 * advertisement stands 0.1 m above the floor.
 */
export function defaultLift(kind, mount) {
    return mount === 'floor' ? KINDS[kind].floorLift : 0;
}

/** A surface counts as a wall when its normal is mostly horizontal. */
export function mountForNormal(normal) {
    const y = Array.isArray(normal) ? normal[1] : normal.y;
    return Math.abs(y) < 0.6 ? 'wall' : 'floor';
}

/** Next free id such as ann-0007. */
export function nextId(annotations) {
    const highest = annotations.reduce((max, item) => {
        const match = /^ann-(\d+)$/.exec(item.id ?? '');
        return match ? Math.max(max, Number(match[1])) : max;
    }, 0);
    return `ann-${String(highest + 1).padStart(4, '0')}`;
}

/**
 * Create an annotation at a mall position.
 *
 * @param {'shop_sign'|'advertisement'} kind
 * @param {{x:number,y:number,z:number}} position clicked point in the mall frame (wall: panel centre before lift_m; floor: foot of the stand)
 * @param {{yaw_deg?:number, mount?:string, floor_code?:string, text?:string, now?:string, existing?:object[]}} options
 */
export function createAnnotation(kind, position, options = {}) {
    if (!KINDS[kind]) {
        throw new Error(`Unknown annotation kind: ${kind}`);
    }
    const defaults = KINDS[kind];
    const now = options.now ?? new Date().toISOString();

    return {
        id: nextId(options.existing ?? []),
        kind,
        floor_code: options.floor_code ?? null,
        shop_id: null,
        shop_name: null,
        unit_code: null,
        node_code: null,
        text: options.text ?? (kind === 'shop_sign' ? 'Shop name' : 'Advertisement'),
        subtitle: kind === 'advertisement' ? 'Your offer here' : '',
        background: defaults.background,
        color: defaults.color,
        image: null,
        width_m: defaults.width,
        mount: MOUNTS.includes(options.mount) ? options.mount : 'wall',
        lift_m: defaultLift(kind, MOUNTS.includes(options.mount) ? options.mount : 'wall'),
        position: { x: round(position.x), y: round(position.y), z: round(position.z) },
        yaw_deg: round(normaliseDegrees(options.yaw_deg ?? 0), 2) % 360,
        hidden: false,
        when_closed: 'hide',
        schedule: null,
        created_at: now,
        updated_at: now,
    };
}

/** Default and limits of a door's shop sign height above the floor, in metres. */
export const DOOR_SIGN_LIFT = { default: 2.4, min: 0.5, max: 5 };

/**
 * The shop sign the editor adds over a new shop entrance when "Also create a shop sign" is ticked: a wall sign
 * at the door, named after the shop (or the entrance's own name), tied to the shop and its unit. It is an
 * ordinary sign afterwards: moving or raising it never moves the door.
 */
export function doorShopSign(position, { shop = null, name = '', unitCode = null, liftM = DOOR_SIGN_LIFT.default, floorCode = null, existing = [], now } = {}) {
    const sign = createAnnotation('shop_sign', position, { mount: 'wall', floor_code: floorCode, existing, now });
    const lift = Number(liftM);

    return {
        ...sign,
        text: (shop?.name || String(name).trim() || 'Shop').slice(0, MAX_TEXT),
        shop_id: shop?.shop_id ?? null,
        shop_name: shop?.name ?? null,
        unit_code: unitCode ?? shop?.codes?.[0] ?? null,
        lift_m: Number.isFinite(lift) && lift > 0 ? Math.min(DOOR_SIGN_LIFT.max, Math.max(DOOR_SIGN_LIFT.min, lift)) : DOOR_SIGN_LIFT.default,
    };
}

/**
 * Shop signs already hanging at a door: shop signs on its floor standing within radiusM across the floor.
 * The shop entrance form names them next to "Also create a shop sign", so a second sign is not added by mistake.
 *
 * @param {object[]} annotations the map's signs and advertisements
 * @param {{x:number, y:number, floor_code?:string|null}} door the door's place in the mall frame
 * @param {number} radiusM how far from the door a sign still counts, in metres
 */
export function signsAtDoor(annotations, door, radiusM = 1.5) {
    return (annotations ?? []).filter((annotation) => annotation?.kind === 'shop_sign'
        && (annotation.floor_code ?? null) === (door.floor_code ?? null)
        && Math.hypot(Number(annotation.position?.x) - door.x, Number(annotation.position?.y) - door.y) <= radiusM);
}

/** Problems with one annotation; an empty list means it is valid. */
export function validateAnnotation(annotation) {
    const errors = [];
    const label = annotation?.id ?? 'annotation';

    if (!annotation || typeof annotation !== 'object') {
        return ['not an object'];
    }
    if (typeof annotation.id !== 'string' || annotation.id === '') {
        errors.push(`${label}: id is missing`);
    }
    if (!KINDS[annotation.kind]) {
        errors.push(`${label}: kind must be one of ${Object.keys(KINDS).join(', ')}`);
    }
    if (!MOUNTS.includes(annotation.mount)) {
        errors.push(`${label}: mount must be wall or floor`);
    }
    if (typeof annotation.text !== 'string' || annotation.text.trim() === '' || annotation.text.length > MAX_TEXT) {
        errors.push(`${label}: text must be 1 to ${MAX_TEXT} characters`);
    }
    if (typeof annotation.subtitle !== 'string' || annotation.subtitle.length > MAX_SUBTITLE) {
        errors.push(`${label}: subtitle must be at most ${MAX_SUBTITLE} characters`);
    }
    if (!HEX.test(annotation.background ?? '') || !HEX.test(annotation.color ?? '')) {
        errors.push(`${label}: colours must look like #1f2a44`);
    }
    if (!(annotation.width_m >= 0.2 && annotation.width_m <= 10)) {
        errors.push(`${label}: width must be between 0.2 and 10 m`);
    }
    if (!(annotation.lift_m >= -5 && annotation.lift_m <= 10)) {
        errors.push(`${label}: height must be between -5 and 10 m`);
    }
    const p = annotation.position;
    if (!p || ![p.x, p.y, p.z].every(Number.isFinite)) {
        errors.push(`${label}: position needs finite x, y and z`);
    }
    if (!Number.isFinite(annotation.yaw_deg) || annotation.yaw_deg < 0 || annotation.yaw_deg >= 360) {
        errors.push(`${label}: yaw must be in [0, 360)`);
    }
    if (annotation.shop_id != null && (typeof annotation.shop_id !== 'string' || !/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/.test(annotation.shop_id))) {
        errors.push(`${label}: shop_id must be empty or a valid shop identifier`);
    }
    if (annotation.unit_code !== null && (typeof annotation.unit_code !== 'string' || annotation.unit_code.length > 40)) {
        errors.push(`${label}: unit code must be empty or up to 40 characters`);
    }
    if (annotation.node_code != null && (typeof annotation.node_code !== 'string' || annotation.node_code.length > 80)) {
        errors.push(`${label}: node code must be empty or up to 80 characters`);
    }
    if (annotation.hidden != null && typeof annotation.hidden !== 'boolean') {
        errors.push(`${label}: hidden must be true or false`);
    }
    if (annotation.when_closed != null && !S.WHEN_CLOSED.some((option) => option.value === annotation.when_closed)) {
        errors.push(`${label}: when closed must be hide or show_closed`);
    }
    const scheduleProblem = S.problem(annotation.schedule ?? null);
    if (scheduleProblem) {
        errors.push(`${label}: ${scheduleProblem}`);
    }
    if (annotation.image !== null && !isImageReference(annotation.image)) {
        errors.push(`${label}: image must be a PNG, JPEG or WebP data URL under about 1 MB, or a link from the map service`);
    }

    return errors;
}

/**
 * An image is either a new picture (data URL, under about 1 MB) or the link
 * the map service gave for a stored picture (http(s) or same-site path).
 */
export function isImageReference(value) {
    if (typeof value !== 'string') {
        return false;
    }
    if (value.startsWith('data:')) {
        return /^data:image\/(png|jpeg|webp);base64,/.test(value) && value.length <= MAX_IMAGE_CHARS;
    }
    return /^(https?:\/\/|\/)[^\s"'<>]+$/.test(value);
}

/** Document written to annotations.json. */
export function serialise(annotations, packageInfo = {}) {
    return {
        format: FORMAT,
        format_version: FORMAT_VERSION,
        coordinate_frame: 'ism-mall-local-v1 (same as map_package.json)',
        package_generated_at: packageInfo.generated_at ?? null,
        saved_at: new Date().toISOString(),
        annotations: annotations.map((item) => ({ ...item })),
    };
}

/**
 * Read an annotations document. Invalid entries are left out and reported;
 * duplicate ids are renumbered.
 *
 * @returns {{annotations: object[], errors: string[]}}
 */
export function parse(document) {
    const data = typeof document === 'string' ? JSON.parse(document) : document;
    if (!data || data.format !== FORMAT) {
        return { annotations: [], errors: [`not an ${FORMAT} file`] };
    }
    if (data.format_version !== FORMAT_VERSION) {
        return { annotations: [], errors: [`unsupported format_version ${data.format_version}`] };
    }

    const annotations = [];
    const errors = [];
    const seen = new Set();
    for (const item of Array.isArray(data.annotations) ? data.annotations : []) {
        const problems = validateAnnotation(item);
        if (problems.length) {
            errors.push(...problems);
            continue;
        }
        const copy = { ...item, position: { ...item.position } };
        if (seen.has(copy.id)) {
            copy.id = nextId([...annotations, { id: copy.id }]);
        }
        seen.add(copy.id);
        annotations.push(copy);
    }

    return { annotations, errors };
}

/**
 * Split text into at most maxLines lines that each fit maxWidth, using a
 * measure(text) function (canvas measureText in the browser).
 */
export function wrapText(text, maxWidth, measure, maxLines = 2) {
    const words = String(text).trim().split(/\s+/).filter(Boolean);
    const lines = [];
    let current = '';
    for (const word of words) {
        const candidate = current ? `${current} ${word}` : word;
        if (measure(candidate) <= maxWidth || current === '') {
            current = candidate;
        } else {
            lines.push(current);
            current = word;
        }
    }
    if (current) {
        lines.push(current);
    }
    if (lines.length > maxLines) {
        const kept = lines.slice(0, maxLines);
        kept[maxLines - 1] = `${kept[maxLines - 1]}…`;
        return kept;
    }
    return lines;
}

/**
 * The largest font size, from maxSize down to 12 px, at which the whole text fits in maxLines lines
 * of maxWidth, each line 1.15 × the size tall and together no taller than maxSize × maxLines.
 * Only text too long even at 12 px is cut with an ellipsis.
 * measureAt(text, size) gives the width of the text at that font size.
 */
export function fitText(text, maxWidth, maxSize, maxLines, measureAt) {
    let size = maxSize;
    let lines = [];
    while (size > 12) {
        const measure = (t) => measureAt(t, size);
        const whole = wrapText(text, maxWidth, measure, Infinity);
        lines = wrapText(text, maxWidth, measure, maxLines);
        const widest = Math.max(...lines.map(measure));
        if (whole.length <= maxLines && widest <= maxWidth && lines.length * size * 1.15 <= maxSize * maxLines) {
            break;
        }
        size *= 0.92;
    }
    return { lines, size };
}

function round(value, digits = 4) {
    const factor = 10 ** digits;
    return Math.round(value * factor) / factor;
}

/** Compare persisted content. Image signatures expire and timestamps also change on save. */
function content(item) {
    if (!item) return null;
    const image = item.image && !item.image.startsWith('data:') ? item.image.split('?')[0] : item.image;
    return JSON.stringify([item.kind, item.floor_code, item.shop_id || null, item.unit_code || null, item.node_code || null, item.text, item.subtitle || '',
        item.background.toLowerCase(), item.color.toLowerCase(), image, item.width_m, item.lift_m, item.mount,
        item.position.x, item.position.y, item.position.z, item.yaw_deg]);
}

/** Reconcile separate edits, and require an explicit choice for the same changed sign. */
export function mergeAnnotations(base, local, remote, choice = null) {
    const index = (items) => new Map(items.map((item) => [item.id, item]));
    const before = index(base), mine = index(local), theirs = index(remote);
    const annotations = [], conflicts = [];
    for (const id of new Set([...theirs.keys(), ...mine.keys()])) {
        const original = content(before.get(id)), left = content(mine.get(id)), right = content(theirs.get(id));
        let selected = theirs.get(id);
        if (left !== original && left !== right) {
            if (right !== original) conflicts.push(id);
            if (right === original || choice !== 'remote') selected = mine.get(id);
        }
        if (selected) annotations.push(structuredClone(selected));
    }
    return { annotations, conflicts };
}

/** Each editor can retain a separate unsaved draft for this map on the device. */
export class AnnotationDrafts {
    constructor(storage, mapId, tabId) {
        this.storage = storage;
        this.prefix = 'ism-annotation-draft:' + mapId + ':';
        this.key = this.prefix + tabId;
    }

    keep(baseline, annotations) {
        this.storage.setItem(this.key, JSON.stringify({ baseline, annotations, at: Date.now() }));
    }

    otherKeys() {
        return Object.keys(this.storage).filter((key) => key.startsWith(this.prefix) && key !== this.key);
    }

    latest() {
        const drafts = this.otherKeys().map((key) => ({ key, raw: this.storage.getItem(key) }))
            .filter((entry) => entry.raw).map((entry) => ({ ...entry, draft: JSON.parse(entry.raw) }));
        return drafts.sort((a, b) => b.draft.at - a.draft.at)[0];
    }

    saved(recovered) {
        this.storage.removeItem(this.key);
        if (recovered && this.storage.getItem(recovered.key) === recovered.raw) {
            this.storage.removeItem(recovered.key);
        }
    }
}

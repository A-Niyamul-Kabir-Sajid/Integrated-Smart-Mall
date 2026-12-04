/**
 * Plain helpers of the 3D editor's QR codes and Closures lists (ISM-195,
 * ISM-196) and its Shop selector (ISM-197):
 * their search boxes and how each row reads. No three.js and no DOM, so Node
 * can test them (tests/js/map-lists.test.mjs).
 */

/** The Closures list's filter buttons, in the order the editor shows them. */
export const CLOSURE_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'closed', label: 'Closed' },
];

/** A QR code's state, as its row says it. */
export const CODE_STATUS = {
    active: 'active',
    retired: 'retired: scanning it says so',
    no_address: 'no address yet: give the map a mall',
};

/** Whether a working code's printed sign was checked where the map places it (ISM-196). */
export const CODE_PLACEMENT = {
    new: 'new: not checked yet',
    moved: 'moved: check its sign',
    checked: 'checked',
};

/** Whether the text holds every word of the query, case ignored. */
export function holdsEvery(text, query = '') {
    const haystack = String(text).toLowerCase();
    return query.toLowerCase().split(/\s+/).filter(Boolean).every((word) => haystack.includes(word));
}

/** A node as a row names it: its name and code, or its code alone. */
function nodeName(code, label) {
    return label ? `${label} (${code})` : code;
}

/** The two ends of a walkway: "Atrium (G-N0001) – Central Lift (G-Central-Lift)". */
export function walkwayName(walkway) {
    return `${nodeName(walkway.from, walkway.from_label)} – ${nodeName(walkway.to, walkway.to_label)}`;
}

/** Its floors, length, lift or escalator, one way, and whether it is closed and why. */
export function describeWalkway(walkway) {
    const floors = walkway.from_floor === walkway.to_floor ? `floor ${walkway.from_floor}` : `floors ${walkway.from_floor}–${walkway.to_floor}`;
    const parts = [floors, `${Number(walkway.length_m).toFixed(1)} m`];
    if (walkway.connector) {
        parts.push(walkway.connector);
    }
    if (walkway.directions === 1) {
        parts.push('one way');
    }
    parts.push(walkway.closed ? `closed${walkway.reason ? `: ${walkway.reason}` : ''}` : 'open');
    return parts.join(' · ');
}

/**
 * The walkways to list: every one, or only the closed ones, whose ends,
 * their names, floors, lift or closing reason hold every word of the query.
 * Order is kept.
 */
export function filterWalkways(walkways, { show = 'all', query = '' } = {}) {
    return walkways.filter((walkway) => (show !== 'closed' || walkway.closed) && holdsEvery([
        walkway.from, walkway.to, walkway.from_label, walkway.to_label, `floor ${walkway.from_floor}`, `floor ${walkway.to_floor}`,
        walkway.connector, walkway.closed ? `closed ${walkway.reason ?? ''}` : 'open',
    ].filter(Boolean).join(' '), query));
}

/** A code's state, and for a working one whether it was checked: "active · moved: check its sign". */
function codeState(code) {
    const status = CODE_STATUS[code.status] ?? code.status;
    return code.status === 'active' && code.placement ? `${status} · ${CODE_PLACEMENT[code.placement] ?? code.placement}` : status;
}

/** Where a QR code hangs and whether it works: "Main entrance · floor G · active · checked". */
export function describeCode(code) {
    return [code.label ?? 'no place name', `floor ${code.floor_code}`, codeState(code)].join(' · ');
}

/** Whether a code's row asks for attention: it does not work, or its sign is new or moved. */
export function codeNeedsLook(code) {
    return code.status !== 'active' || (code.placement !== null && code.placement !== undefined && code.placement !== 'checked');
}

/** The QR codes whose code, place, floor, node or state holds every word of the query. Order is kept. */
export function filterCodes(codes, query = '') {
    return codes.filter((code) => holdsEvery([
        code.checkpoint_code, code.label, `floor ${code.floor_code}`, code.node_code, codeState(code),
    ].filter(Boolean).join(' '), query));
}

/** A synced shop as the Shop selector shows it: its name and codes (ISM-197). */
export function shopLabel(shop) {
    const codes = shop.codes ?? [];
    return codes.length ? `${shop.name} (${codes.join(', ')})` : shop.name;
}

/**
 * The options of the editor's Shop selector (ISM-197): Unassigned first, then
 * the shops attached to the map whose name or codes hold every word of the
 * query, by name. The chosen shop stays listed whatever the query.
 *
 * @returns {{value: string, label: string}[]}
 */
export function shopChoices(shops, query = '', chosen = '') {
    const options = [{ value: '', label: 'Unassigned' }];
    const byName = [...shops].sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base', numeric: true }));
    for (const shop of byName) {
        if (shop.shop_id === chosen || holdsEvery(`${shop.name} ${(shop.codes ?? []).join(' ')}`, query)) {
            options.push({ value: shop.shop_id, label: shopLabel(shop) });
        }
    }
    return options;
}

/**
 * What a shop entrance is assigned to, in words: its shop; "unit G-07 (not
 * linked)" for a door with a unit code that no shop is linked to (never
 * linked by matching names); or Unassigned.
 */
export function entranceAssignment({ shop = null, unitCode = null } = {}) {
    if (shop) return shopLabel(shop);
    if (unitCode) return `unit ${unitCode} (not linked)`;
    return 'Unassigned';
}

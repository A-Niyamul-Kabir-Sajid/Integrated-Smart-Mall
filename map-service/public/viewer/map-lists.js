/**
 * Plain helpers of the 3D editor's QR codes and Closures lists (ISM-195,
 * ISM-196), its Shop selector (ISM-197) and its facilities (ISM-94):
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

/** A Smart Mall app facility's status, as its row says it (ISM-94). */
export const FACILITY_STATUS = {
    open: 'open',
    temporarily_closed: 'temporarily closed',
    archived: 'archived: no destination',
};

/**
 * Where a facility stands, in words: placed on its node, not placed yet, or
 * moved to another floor in the Smart Mall app and to be placed again.
 */
export function facilityPlacement(facility) {
    if (facility.placement === 'placed') return `placed at ${facility.node_code}`;
    if (facility.placement === 'moved') return `moved to floor ${facility.floor_code}: place it again`;
    return `not placed: link it to a node on floor ${facility.floor_code}`;
}

/** A facility's row: "toilet · floor G · step-free · open · placed at G-N0012". */
export function describeFacility(facility) {
    return [
        facility.facility_type.replaceAll('_', ' '),
        `floor ${facility.floor_code}`,
        facility.is_accessible ? 'step-free' : null,
        FACILITY_STATUS[facility.status] ?? facility.status,
        facilityPlacement(facility),
    ].filter(Boolean).join(' · ');
}

/** Whether a facility's row asks for attention: it is not placed, or it moved. */
export function facilityNeedsLook(facility) {
    return facility.status !== 'archived' && facility.placement !== 'placed';
}

/** The facilities whose name, type, floor, status or placement holds every word of the query. Order is kept. */
export function filterFacilities(facilities, query = '') {
    return facilities.filter((facility) => holdsEvery([facility.name, describeFacility(facility), facility.node_code].filter(Boolean).join(' '), query));
}

/**
 * The options of a node's Facility selector: None, then the facilities of
 * the node's floor by name. One placed at another node says so, as choosing
 * it moves it here. The facility linked to this node stays listed.
 *
 * @returns {{value: string, label: string}[]}
 */
export function facilityChoices(facilities, floorCode, nodeCode) {
    const options = [{ value: '', label: 'None' }];
    const byName = [...facilities].sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base', numeric: true }));
    for (const facility of byName) {
        const here = facility.node_code === nodeCode;
        if (!here && facility.floor_code !== floorCode) continue;
        const elsewhere = !here && facility.placement === 'placed' ? ` (now at ${facility.node_code})` : '';
        options.push({ value: facility.facility_id, label: `${facility.name}, ${facility.facility_type.replaceAll('_', ' ')}${elsewhere}` });
    }
    return options;
}

/**
 * A Smart Mall app ad or sign's row (ISM-198): "advertisement · hidden ·
 * shown 10:00-21:00 · placed as ann-0003 on floor G" or "… · not placed".
 * The schedule is summarised by the caller (it needs the time zone).
 */
export function describeDisplay(display, scheduleText = '') {
    return [
        display.kind === 'shop_sign' ? 'shop sign' : 'advertisement',
        display.hidden ? 'hidden in the Smart Mall app' : null,
        scheduleText || null,
        display.picture ? 'with picture' : null,
        displayPlacement(display),
    ].filter(Boolean).join(' · ');
}

/** Where a display stands on this map, in words. */
export function displayPlacement(display) {
    if (display.placement === 'placed') return `placed as ${display.annotation_id}${display.floor_code ? ` on floor ${display.floor_code}` : ''}`;
    return 'not placed: choose it and click a wall or the floor';
}

/** Whether a display's row asks for attention: it is not placed yet. */
export function displayNeedsLook(display) {
    return display.placement !== 'placed';
}

/** The displays whose text, second line, kind or placement holds every word of the query. Order is kept. */
export function filterDisplays(displays, query = '') {
    return displays.filter((display) => holdsEvery([display.text, display.subtitle, describeDisplay(display), display.annotation_id].filter(Boolean).join(' '), query));
}

/**
 * The content an annotation placing a display takes from it. The editor
 * shows it read-only; the map service takes it from the display whatever
 * an editor sends, so an older tab cannot undo the mall's change.
 */
export function displayContent(display) {
    return {
        display_id: display.display_id,
        kind: display.kind,
        text: display.text,
        subtitle: display.subtitle ?? '',
        image: display.picture ?? null,
        hidden: Boolean(display.hidden),
        when_closed: 'hide',
        schedule: display.schedule ?? null,
    };
}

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

export const SIGN_SHOP_NONE = '';
export const SIGN_SHOP_NEW = '__new__';
export const SIGN_SHOP_MANUAL = '__manual__';
export const SIGN_SHOP_UNAVAILABLE = '__unavailable__';

/** Same unit-code format rule as Smart Mall's ShopService::assignUnit(). */
export const UNIT_CODE_PATTERN = /^[A-Z0-9][A-Z0-9-]{0,39}$/;

/** Normalise a provisional unit code: trimmed uppercase. */
export function normaliseUnitCode(raw) {
    return String(raw ?? '').trim().toUpperCase();
}

/** Validation message for a provisional unit code, or '' when empty/valid. */
export function unitCodeProblem(raw) {
    const code = normaliseUnitCode(raw);
    if (code === '') return '';
    return UNIT_CODE_PATTERN.test(code) ? '' : 'A unit code uses letters, digits and hyphens, up to 40 characters (e.g. F1-205).';
}

/** Encode a (shop_id, unit_code) directory pair for a <select> option value. */
export function signShopOptionValue(shopId, unitCode = null) {
    return `shop:${encodeURIComponent(shopId)}|${unitCode ? encodeURIComponent(unitCode) : ''}`;
}

/**
 * The text a shop sign takes when a Smart Mall shop is chosen for it: the
 * shop's name, cut to the sign's 60 characters. Empty when the name is unknown,
 * so the sign keeps its own text.
 */
export function signTextForShop(name) {
    return String(name ?? '').trim().slice(0, 60);
}

/** Decode a shop-sign picker <select> option value. */
export function parseSignShopValue(value) {
    if (!value) return { mode: 'none', shop_id: null, unit_code: null };
    if (value === SIGN_SHOP_NEW) return { mode: 'new' };
    if (value === SIGN_SHOP_MANUAL) return { mode: 'manual' };
    if (value === SIGN_SHOP_UNAVAILABLE) return { mode: 'unavailable' };
    if (value.startsWith('shop:')) {
        const rest = value.slice('shop:'.length);
        const sep = rest.indexOf('|');
        const encodedShop = sep === -1 ? rest : rest.slice(0, sep);
        const encodedUnit = sep === -1 ? '' : rest.slice(sep + 1);
        return {
            mode: 'shop',
            shop_id: decodeURIComponent(encodedShop),
            unit_code: encodedUnit ? decodeURIComponent(encodedUnit) : null,
        };
    }
    return { mode: 'none', shop_id: null, unit_code: null };
}

/**
 * Options for the shop-sign picker:
 * - "No shop linked" first
 * - If the sign has a previously saved shop/unit that is no longer in the
 *   directory, a preserved "(unavailable)" option so unrelated edits keep it
 * - If the sign has only a manual/provisional unit code, a preserved manual
 *   option showing that exact code so unrelated edits keep it
 * - One option per (shop, unit_code) pair of the designated mall's synced
 *   shops, or "Shop — No unit code" when a shop has no codes (never fabricated)
 * - "+ New (not in mall yet)" last
 *
 * @returns {{options: {value: string, label: string}[], value: string, unavailable: boolean, manual: boolean}}
 */
export function signShopChoices(directory, { query = '', annotation = null, forceNew = false } = {}) {
    const byName = [...(directory ?? [])].sort((a, b) =>
        a.name.localeCompare(b.name, undefined, { sensitivity: 'base', numeric: true })
        || String(a.shop_id).localeCompare(String(b.shop_id)));

    const entries = [];
    for (const shop of byName) {
        const codes = (shop.codes ?? []).map((code) => String(code).trim()).filter(Boolean);
        if (!codes.length) {
            entries.push({
                value: signShopOptionValue(shop.shop_id, null),
                label: `${shop.name} — No unit code`,
                searchText: `${shop.name} no unit code`,
            });
            continue;
        }
        for (const code of codes) {
            entries.push({
                value: signShopOptionValue(shop.shop_id, code),
                label: `${shop.name} — ${code}`,
                searchText: `${shop.name} ${code}`,
            });
        }
    }

    let value = SIGN_SHOP_NONE;
    let unavailable = false;
    let manual = false;
    if (forceNew) {
        value = SIGN_SHOP_NEW;
    } else if (annotation?.shop_id) {
        const target = signShopOptionValue(annotation.shop_id, annotation.unit_code ?? null);
        if (entries.some((entry) => entry.value === target)) {
            value = target;
        } else {
            value = SIGN_SHOP_UNAVAILABLE;
            unavailable = true;
        }
    } else if (annotation?.unit_code) {
        value = SIGN_SHOP_MANUAL;
        manual = true;
    }

    const noneLabel = annotation?.kind === 'advertisement'
        ? 'Mall advertisement (no shop)'
        : 'No shop linked';
    const options = [{ value: SIGN_SHOP_NONE, label: noneLabel }];
    if (unavailable) {
        const name = annotation.shop_name || `Shop ${annotation.shop_id}`;
        const unitLabel = annotation.unit_code || 'No unit code';
        options.push({ value: SIGN_SHOP_UNAVAILABLE, label: `${name} — ${unitLabel} (unavailable)` });
    }
    if (manual) {
        options.push({ value: SIGN_SHOP_MANUAL, label: `Manual unit code — ${annotation.unit_code}` });
    }
    for (const entry of entries) {
        if (entry.value === value || holdsEvery(entry.searchText, query)) {
            options.push({ value: entry.value, label: entry.label });
        }
    }
    options.push({ value: SIGN_SHOP_NEW, label: '+ New (not in mall yet)' });

    return { options, value, unavailable, manual };
}

/**
 * Status and helper notes shown under the shop-sign picker for empty/unassigned
 * malls, failed directory lookups, manual codes, unavailable selections and
 * provisional entries.
 *
 * @returns {{directoryNote: string, directoryWarn: boolean, selectionNote: string}}
 */
export function signShopNotes({ hasService = true, loadState = 'loaded', error = '', editorMallId = null, directoryCount = 0, annotation = null, selectedValue = SIGN_SHOP_NONE } = {}) {
    let directoryNote = '';
    let directoryWarn = false;
    if (!hasService) {
        directoryNote = 'Open this map from the map service to pick from the mall’s synced shops. You can still enter a provisional unit code with “+ New (not in mall yet)”.';
    } else if (loadState === 'error') {
        directoryWarn = true;
        directoryNote = `Could not load this mall’s shop directory${error ? `: ${error}` : ''}. Existing selection is kept; provisional unit codes still work via “+ New (not in mall yet)”.`;
    } else if (loadState === 'loading') {
        directoryNote = 'Loading this mall’s shop directory…';
    } else if (!editorMallId) {
        directoryNote = 'This map has no designated mall yet (set Shop editor mall ID on the Maps page). You can still enter a provisional unit code with “+ New (not in mall yet)”.';
    } else if (directoryCount === 0) {
        directoryNote = 'No shops have synced for this mall yet. You can still enter a provisional unit code with “+ New (not in mall yet)”.';
    }

    let selectionNote = '';
    if (selectedValue === SIGN_SHOP_UNAVAILABLE) {
        selectionNote = 'Saved shop or unit is no longer in this mall’s directory. Unrelated edits keep it as stored; choose another option above to replace or clear it.';
    } else if (selectedValue === SIGN_SHOP_MANUAL) {
        selectionNote = `Current manual unit code: “${annotation?.unit_code ?? ''}” (not linked to a Smart Mall shop). Unrelated edits keep it as stored; choose a synced shop above to link it, or “+ New (not in mall yet)” to enter a different code.`;
    } else if (selectedValue === SIGN_SHOP_NEW) {
        selectionNote = 'Provisional map entry only: saving does not create a Smart Mall shop, attach a shop, or place an entrance.';
    } else if (annotation?.kind === 'advertisement') {
        selectionNote = selectedValue === SIGN_SHOP_NONE
            ? 'Mall advertisement (not attached to a shop). Pick a shop above to make it a shop advertisement.'
            : `Shop advertisement attached to ${annotation.shop_name || 'the selected shop'}.`;
    }

    return { directoryNote, directoryWarn, selectionNote };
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
        shop_id: display.shop_id ?? null,
        text: display.text,
        subtitle: display.subtitle ?? '',
        image: display.picture ?? null,
        hidden: Boolean(display.hidden),
        when_closed: 'hide',
        schedule: display.schedule ?? null,
    };
}

/** Catalogue filter pills for Mall shops, Mall facilities, and Mall ads and signs. */
export const SHOP_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'mall', label: 'In Smart Mall' },
    { value: 'placed', label: 'Placed' },
    { value: 'unplaced', label: 'Not placed' },
    { value: 'map_only', label: 'Map only' },
];

export const FACILITY_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'mall', label: 'In Smart Mall' },
    { value: 'placed', label: 'Placed' },
    { value: 'unplaced', label: 'Not placed' },
    { value: 'map_only', label: 'Map only' },
];

export const DISPLAY_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'mall', label: 'In Smart Mall' },
    { value: 'shop_ad', label: 'Shop ads' },
    { value: 'mall_ad', label: 'Mall ads' },
    { value: 'shop_sign', label: 'Shop signs' },
    { value: 'map_only', label: 'Map only' },
];

/** Describe a synced Smart Mall shop attached to the map. */
export function describeMallShop(shop) {
    const codes = (shop.codes ?? []).filter(Boolean);
    const entrances = shop.entrances ?? [];
    const placement = entrances.length
        ? `placed at ${entrances.map((e) => `${e.node_code} (${e.floor_code})`).join(', ')}`
        : 'not placed: open a shop entrance node and choose it under Shop';

    return [
        codes.length ? `unit ${codes.join(', ')}` : 'no unit code',
        shop.open_now ? 'open now' : (shop.hours || 'closed'),
        placement,
    ].filter(Boolean).join(' · ');
}

export function mallShopNeedsLook(shop) {
    return (shop.entrances ?? []).length === 0;
}

export function filterMallShops(shops, query = '') {
    return (shops ?? []).filter((shop) => holdsEvery([
        shop.name,
        ...(shop.codes ?? []),
        describeMallShop(shop),
        'in smart mall',
    ].filter(Boolean).join(' '), query));
}

/** Map-only shop entrance points not linked to a synced Smart Mall shop. */
export function mapOnlyShopEntrances(points, graphNodes = new Map(), query = '') {
    return (points ?? []).filter((point) => {
        if (point.kind !== 'shop_entrance') return false;
        const linkedNode = [...(graphNodes?.values?.() ?? [])].find((n) => n.point_key === point.key);
        if (linkedNode?.entrance?.shop_id) return false;
        return holdsEvery([
            point.name,
            point.unit_code,
            point.floor_code ? `floor ${point.floor_code}` : '',
            point.key,
            'shop entrance placed on map only not in Smart Mall yet',
        ].filter(Boolean).join(' '), query);
    });
}

export function describeMapOnlyShopEntrance(point) {
    return [
        point.unit_code ? `unit ${point.unit_code}` : 'shop entrance',
        point.floor_code ? `floor ${point.floor_code}` : null,
        'placed on map only (not in Smart Mall yet)',
    ].filter(Boolean).join(' · ');
}

/** Map-only facility points added directly in the 3D editor (not synced from Smart Mall yet). */
export function mapOnlyFacilities(points, query = '') {
    return (points ?? []).filter((point) => point.kind === 'facility' && holdsEvery([
        point.name,
        (point.facility_type ?? 'facility').replaceAll('_', ' '),
        point.floor_code ? `floor ${point.floor_code}` : '',
        point.key,
        'placed on map only not in Smart Mall yet',
    ].filter(Boolean).join(' '), query));
}

/** Description for a map-only facility point shown under Mall facilities. */
export function describeMapOnlyFacility(point) {
    return [
        (point.facility_type || 'facility').replaceAll('_', ' '),
        point.floor_code ? `floor ${point.floor_code}` : null,
        'placed on map only (not in Smart Mall yet)',
    ].filter(Boolean).join(' · ');
}

/** Map-only ads and signs created directly in the 3D editor (not synced from Smart Mall yet). */
export function mapOnlyDisplays(annotations, query = '') {
    return (annotations ?? []).filter((annotation) => !annotation.display_id && holdsEvery([
        annotation.text,
        annotation.subtitle,
        annotation.kind === 'shop_sign' ? 'shop sign' : (annotation.shop_id || annotation.shop_name ? 'shop advertisement' : 'mall advertisement'),
        annotation.shop_name,
        annotation.unit_code,
        annotation.floor_code ? `floor ${annotation.floor_code}` : '',
        annotation.id,
        'placed on map only not in Smart Mall yet',
    ].filter(Boolean).join(' '), query));
}

/** Description for a map-only advertisement or sign shown under Mall ads and signs. */
export function describeMapOnlyDisplay(annotation) {
    const kindLabel = annotation.kind === 'shop_sign'
        ? 'shop sign'
        : (annotation.shop_id || annotation.shop_name
            ? `shop advertisement (${annotation.shop_name || annotation.unit_code || 'shop'})`
            : 'mall advertisement');

    return [
        kindLabel,
        annotation.floor_code ? `floor ${annotation.floor_code}` : null,
        'placed on map only (not in Smart Mall yet)',
    ].filter(Boolean).join(' · ');
}

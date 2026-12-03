/**
 * Hidden items of the 3D editor (ISM-195): signs, advertisements, shop doors,
 * facilities and points that visitors do not see now, because an
 * administrator hid them or because they are outside their opening hours and
 * set to hide then. Plain functions, so Node can test them.
 */
import * as S from './schedule.js';

/** What a hidden item is, as the catalogue names it. */
export const KIND_LABELS = {
    sign: 'Shop sign',
    advertisement: 'Advertisement',
    door: 'Shop door',
    facility: 'Facility',
    point: 'Point',
    place: 'Place',
};

/** Why visitors do not see it. */
export const REASONS = {
    hidden: 'hidden by an administrator',
    closed: 'outside its hours, hidden then',
};

/**
 * What visitors see now of something with hide and hours settings
 * ({hidden, when_closed, schedule}; none means always shown).
 */
export function seenNow(settings, moment, timeZone) {
    return S.state(Boolean(settings?.hidden), settings?.when_closed ?? 'hide', settings?.schedule ?? null, moment, timeZone);
}

/** Whether visitors do not see it now: hidden, or closed and set to hide when closed. */
export function isHidden(settings, moment, timeZone) {
    return !seenNow(settings, moment, timeZone).visible;
}

/** The catalogue kind of a node of the navigation graph. */
export function nodeKind(node) {
    if (node.point_key) {
        return 'point';
    }
    return { entrance: 'door', facility: 'facility' }[node.type] ?? 'place';
}

/**
 * Every sign, advertisement, shop door, facility and point visitors do not
 * see now: the signs and advertisements first, then the nodes, each in the
 * order given. A node can be hidden only when the graph sends its
 * visibility (doors, facilities and points).
 *
 * @returns {Array<{ type: 'annotation'|'node', kind: string, id: string, label: string, floor: string|null, detail: string|null, reason: 'hidden'|'closed', hours: string }>}
 */
export function hiddenCatalogue({ annotations = [], nodes = [], moment = new Date(), timeZone = 'UTC' } = {}) {
    const items = [];
    for (const annotation of annotations) {
        const seen = seenNow(annotation, moment, timeZone);
        if (!seen.visible) {
            items.push({
                type: 'annotation',
                kind: annotation.kind === 'advertisement' ? 'advertisement' : 'sign',
                id: annotation.id,
                label: annotation.text || annotation.id,
                floor: annotation.floor_code ?? null,
                detail: annotation.unit_code ?? null,
                reason: seen.state === 'hidden' ? 'hidden' : 'closed',
                hours: seen.hours,
            });
        }
    }
    for (const node of nodes) {
        if (!node.visibility) {
            continue;
        }
        const seen = seenNow(node.visibility, moment, timeZone);
        if (!seen.visible) {
            items.push({
                type: 'node',
                kind: nodeKind(node),
                id: node.code,
                label: node.label ?? node.code,
                floor: node.floor ?? null,
                detail: node.point_key ?? node.code,
                reason: seen.state === 'hidden' ? 'hidden' : 'closed',
                hours: seen.hours,
            });
        }
    }
    return items;
}

/** The words the catalogue's search box looks in for an item. */
export function searchText(item) {
    return [item.label, KIND_LABELS[item.kind], item.id, item.detail, item.floor ? `floor ${item.floor}` : null, REASONS[item.reason], item.hours]
        .filter(Boolean).join(' ').toLowerCase();
}

/** The items holding every word of the query, case ignored. Order is kept. */
export function filterCatalogue(items, query = '') {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    return items.filter((item) => {
        const text = searchText(item);
        return words.every((word) => text.includes(word));
    });
}

/** One line about a hidden item: what it is, where, and why visitors do not see it. */
export function describe(item) {
    const where = item.floor ? ` · floor ${item.floor}` : '';
    const detail = item.detail && item.detail !== item.label ? ` · ${item.detail}` : '';
    const why = item.reason === 'hidden' ? REASONS.hidden : `${REASONS.closed} (${item.hours})`;
    return `${KIND_LABELS[item.kind] ?? item.kind}${detail}${where} · ${why}`;
}

/**
 * Whether the view draws an item: "Show hidden items too" off leaves hidden
 * items out (what visitors see); "Show only hidden items" leaves everything
 * else out.
 */
export function shownInView(hidden, { withHidden = true, onlyHidden = false } = {}) {
    if (onlyHidden) {
        return hidden;
    }
    return withHidden || !hidden;
}

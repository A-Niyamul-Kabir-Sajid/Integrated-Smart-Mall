/**
 * Plain helpers of the 3D editor's "Map points and edits" lists (every point
 * on the map, drawn paths and graph changes): the All / Recently edited /
 * Previously edited filter and the search box. No three.js and no DOM, so
 * Node can test them (tests/js/edit-list.test.mjs).
 */

/** An item an administrator added or changed within this many hours counts as recently edited. */
export const RECENT_HOURS = 24;

/** The filters, in the order the editor shows them. */
export const CATEGORIES = [
    { value: 'all', label: 'All', title: 'Every point on the map, imported or added' },
    { value: 'recent', label: 'Recently edited', title: `Added or changed in the last ${RECENT_HOURS} hours` },
    { value: 'previous', label: 'Previously edited', title: `Added or changed before the last ${RECENT_HOURS} hours` },
];

/** When an administrator last added or changed the item, in milliseconds, or null if never. */
export function editedTime(item) {
    const time = Date.parse(item?.edited_at ?? item?.created_at ?? '');
    return Number.isNaN(time) ? null : time;
}

/**
 * "recent" when the item was added or changed within RECENT_HOURS of now,
 * "previous" when earlier, and "never" when nobody edited it (as imported).
 */
export function editCategory(item, now = Date.now()) {
    const time = editedTime(item);
    if (time === null) {
        return 'never';
    }
    return now - time <= RECENT_HOURS * 3600 * 1000 ? 'recent' : 'previous';
}

/**
 * The items in the chosen category whose text holds every word of the query,
 * case ignored. Recently / previously edited lists are newest edit first; All
 * keeps the given order.
 *
 * @param {Array<object>} items
 * @param {{category?: string, query?: string, now?: number, text: (item: object) => string}} filter
 */
export function filterEdits(items, { category = 'all', query = '', now = Date.now(), text }) {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    const kept = items
        .filter((item) => category === 'all' || editCategory(item, now) === category)
        .filter((item) => {
            const haystack = text(item).toLowerCase();
            return words.every((word) => haystack.includes(word));
        });
    if (category === 'all') {
        return kept;
    }
    return kept
        .map((item, index) => ({ item, index, time: editedTime(item) ?? 0 }))
        .sort((a, b) => b.time - a.time || a.index - b.index)
        .map(({ item }) => item);
}

/** The count after a list heading: "", "(3)" or, when filtered, "(1 of 3)". */
export function countLabel(shown, total) {
    if (!total) {
        return '';
    }
    return shown === total ? `(${total})` : `(${shown} of ${total})`;
}

/** What to show in a list that is empty only because of the filter. */
export function noMatchText(category, query) {
    const where = { recent: ` edited in the last ${RECENT_HOURS} hours`, previous: ` edited before the last ${RECENT_HOURS} hours` }[category] ?? '';
    return query.trim() ? `Nothing${where} matches “${query.trim()}”.` : `Nothing${where}.`;
}

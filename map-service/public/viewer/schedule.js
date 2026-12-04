/**
 * Opening hours and hiding of signs, advertisements, shop doors, facilities
 * and points in the 3D editor: the same rules as the map service's
 * App\Services\Availability, so the editor shows "Open now" or "Closed now"
 * without asking the server. No three.js and no DOM, so Node can test it
 * (tests/js/schedule.test.mjs).
 *
 * A schedule is null (always on) or one of
 *   {type: 'once', start: '2026-12-10T09:00', end: '2026-12-20T21:00'}
 *   {type: 'daily', opens: '10:00', closes: '22:00'}
 *   {type: 'weekly', days: [5, 6], opens, closes}        (0 Sunday … 6 Saturday)
 *   {type: 'per_day', hours: {'1': {opens, closes}, …}}
 * A closing time before the opening time runs past midnight into the next day.
 * A day may have up to four intervals instead (ISM-197): {intervals: [{opens,
 * closes}, …]} in place of opens and closes, sorted, not overlapping, a night
 * interval last and ending before the next day's first one. The Smart Mall
 * app keeps shop hours in the same format (tests/Fixtures/schedule-contract.json).
 */

/** The schedule types, in the order the editor offers them. */
export const TYPES = [
    { value: 'always', label: 'Always on' },
    { value: 'once', label: 'One time (start → end)' },
    { value: 'daily', label: 'Every day' },
    { value: 'weekly', label: 'Weekly (chosen days, same hours)' },
    { value: 'per_day', label: 'Per day of the week (own hours)' },
];

/** What visitors see outside the hours. */
export const WHEN_CLOSED = [
    { value: 'hide', label: 'Hide it' },
    { value: 'show_closed', label: 'Show it as closed' },
];

export const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** The most opening intervals one day may have. */
export const MAX_INTERVALS = 4;

const TIME = /^([01]\d|2[0-3]):([0-5]\d)(:\d\d)?$/;
const DATE_TIME = /^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d)/;

function hours(value, where = '') {
    const opens = typeof value?.opens === 'string' && TIME.test(value.opens) ? value.opens.slice(0, 5) : null;
    const closes = typeof value?.closes === 'string' && TIME.test(value.closes) ? value.closes.slice(0, 5) : null;
    if (opens === null) throw new Error(`Give the opening time${where} as HH:MM, such as 09:30.`);
    if (closes === null) throw new Error(`Give the closing time${where} as HH:MM, such as 22:00.`);
    if (opens === closes) throw new Error(`The opening and closing times${where} must differ (use Always on for all day).`);
    return { opens, closes };
}

/** One day's hours: {opens, closes}, or {intervals: […]} sorted when there are several. */
function dayHours(value, where = '') {
    if (!value || !('intervals' in value)) return hours(value, where);
    const list = value.intervals;
    if (!Array.isArray(list) || !list.length) throw new Error(`Give at least one opening interval${where}.`);
    if (list.length > MAX_INTERVALS) throw new Error(`A day has at most ${MAX_INTERVALS} opening intervals.`);
    const sorted = list.map((interval) => hours(interval, where)).sort((a, b) => (a.opens < b.opens ? -1 : a.opens > b.opens ? 1 : 0));
    return sorted.length === 1 ? sorted[0] : { intervals: sorted };
}

/** The opening intervals of a day's hours: one for {opens, closes}, several for {intervals}. None for null. */
export function intervalsOf(value) {
    if (!value) return [];
    return value.intervals ?? [{ opens: value.opens, closes: value.closes }];
}

/** The intervals of each day of the week a schedule has hours on (0 Sunday … 6 Saturday); none for once. */
export function weekHours(schedule) {
    const week = {};
    for (let day = 0; day <= 6; day++) {
        let value = null;
        if (schedule.type === 'daily') value = schedule;
        else if (schedule.type === 'weekly') value = schedule.days.includes(day) ? schedule : null;
        else if (schedule.type === 'per_day') value = schedule.hours[String(day)] ?? null;
        if (value) week[day] = intervalsOf(value);
    }
    return week;
}

/** Refuse intervals that overlap in a day, a night interval that is not the day's last, and night hours running into the next day's. */
function refuseOverlaps(schedule) {
    const week = weekHours(schedule);
    const show = (interval) => `${interval.opens}–${interval.closes}`;
    for (const [key, list] of Object.entries(week)) {
        const day = Number(key);
        list.forEach((interval, at) => {
            const next = list[at + 1];
            if (next && (interval.closes < interval.opens || interval.closes > next.opens)) {
                throw new Error(`The hours of ${DAY_NAMES[day]} overlap: ${show(interval)} and ${show(next)}.`);
            }
        });
        const last = list[list.length - 1];
        const tomorrow = week[(day + 1) % 7]?.[0];
        if (last.closes < last.opens && tomorrow && last.closes > tomorrow.opens) {
            throw new Error(`The night hours of ${DAY_NAMES[day]} (${show(last)}) overlap the hours of ${DAY_NAMES[(day + 1) % 7]} (${show(tomorrow)}).`);
        }
    }
}

/**
 * A schedule in its stored form (null: always on). Throws an Error with a
 * message for the administrator when it is not a valid schedule.
 */
export function normalise(schedule) {
    const normalised = shape(schedule);
    if (normalised && normalised.type !== 'once') refuseOverlaps(normalised);
    return normalised;
}

function shape(schedule) {
    if (schedule === null || schedule === undefined || schedule === '') return null;
    if (typeof schedule !== 'object') throw new Error('The schedule must be an object with a type.');
    switch (schedule.type) {
        case 'always':
            return null;
        case 'once': {
            const start = DATE_TIME.test(schedule.start ?? '') ? schedule.start.slice(0, 16) : null;
            const end = DATE_TIME.test(schedule.end ?? '') ? schedule.end.slice(0, 16) : null;
            if (start === null) throw new Error('Give the start as a date and time.');
            if (end === null) throw new Error('Give the end as a date and time.');
            if (end <= start) throw new Error('The end must be after the start.');
            return { type: 'once', start, end };
        }
        case 'daily':
            return { type: 'daily', ...dayHours(schedule) };
        case 'weekly': {
            const days = [...new Set((schedule.days ?? []).map(Number))].sort((a, b) => a - b);
            if (!days.length) throw new Error('Choose at least one day of the week.');
            if (days.some((day) => !Number.isInteger(day) || day < 0 || day > 6)) throw new Error('Days of the week are 0 (Sunday) to 6 (Saturday).');
            return { type: 'weekly', days, ...dayHours(schedule) };
        }
        case 'per_day': {
            const list = {};
            const entries = Object.entries(schedule.hours ?? {}).sort(([a], [b]) => Number(a) - Number(b));
            if (!entries.length) throw new Error('Give the hours of at least one day of the week.');
            for (const [day, value] of entries) {
                const number = Number(day);
                if (!Number.isInteger(number) || number < 0 || number > 6) throw new Error('Days of the week are 0 (Sunday) to 6 (Saturday).');
                list[String(number)] = dayHours(value, ` of ${DAY_NAMES[number]}`);
            }
            return { type: 'per_day', hours: list };
        }
        default:
            throw new Error('Choose a schedule type.');
    }
}

/** The problem with a schedule, or null when it is valid. */
export function problem(schedule) {
    try {
        normalise(schedule);
        return null;
    } catch (error) {
        return error.message;
    }
}

/**
 * The wall-clock date, time and weekday of a moment in a time zone.
 *
 * @returns {{date: string, time: string, day: number}}
 */
export function localParts(moment, timeZone) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
        timeZone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', weekday: 'short',
    }).formatToParts(moment).map((part) => [part.type, part.value]));
    return { date: `${parts.year}-${parts.month}-${parts.day}`, time: `${parts.hour}:${parts.minute}`, day: DAY_NAMES.indexOf(parts.weekday) };
}

/** Whether a schedule is open at a moment (a Date), read in the mall's time zone. */
export function isOpenAt(schedule, moment, timeZone) {
    if (!schedule) return true;
    const local = localParts(moment, timeZone);
    if (schedule.type === 'once') {
        const now = `${local.date}T${local.time}`;
        return now >= schedule.start && now < schedule.end;
    }
    if (schedule.type === 'always') return true;
    const week = weekHours(schedule);
    const t = local.time;
    if ((week[local.day] ?? []).some((i) => (i.opens < i.closes ? t >= i.opens && t < i.closes : t >= i.opens))) return true;
    return (week[(local.day + 6) % 7] ?? []).some((i) => i.closes < i.opens && t < i.closes);
}

/** The hours in words, such as "Fri, Sat 15:00–23:00". */
export function describe(schedule) {
    if (!schedule || schedule.type === 'always') return 'Always on';
    const hoursText = (value) => intervalsOf(value).map((i) => `${i.opens}–${i.closes}`).join(', ');
    switch (schedule.type) {
        case 'once': return `${schedule.start.replace('T', ' ')} – ${schedule.end.replace('T', ' ')}`;
        case 'daily': return `Every day ${hoursText(schedule)}`;
        case 'weekly': return `${schedule.days.map((day) => DAY_NAMES[day]).join(', ')} ${hoursText(schedule)}`;
        case 'per_day': return Object.entries(schedule.hours).map(([day, value]) => `${DAY_NAMES[Number(day)]} ${hoursText(value)}`).join(' · ');
        default: return '';
    }
}

/**
 * What visitors see now.
 *
 * @returns {{state: 'hidden'|'open'|'closed', visible: boolean, open_now: boolean, hours: string}}
 */
export function state(hidden, whenClosed, schedule, moment, timeZone) {
    const value = hidden ? 'hidden' : (isOpenAt(schedule, moment, timeZone) ? 'open' : 'closed');
    return {
        state: value,
        visible: value === 'open' || (value === 'closed' && whenClosed === 'show_closed'),
        open_now: value === 'open',
        hours: describe(schedule),
    };
}

/** A synced shop's hours in words (ISM-197): no schedule means it has no hours and is closed. */
export function describeShop(schedule) {
    if (!schedule) return 'No opening hours (closed)';
    if (schedule.type === 'always') return 'Always open';
    return describe(schedule);
}

/**
 * What visitors see now of something with {hidden, when_closed, schedule}
 * settings. A door of a synced shop (settings.shop, ISM-197) takes the shop's
 * hours in the shop's time zone instead of its own; a shop without hours is
 * closed. Its hide and when closed stay its own.
 *
 * @returns {{state: 'hidden'|'open'|'closed', visible: boolean, open_now: boolean, hours: string}}
 */
export function stateOf(settings, moment, timeZone) {
    const shop = settings?.shop;
    if (!shop) {
        return state(Boolean(settings?.hidden), settings?.when_closed ?? 'hide', settings?.schedule ?? null, moment, timeZone);
    }
    const open = shop.schedule ? isOpenAt(shop.schedule, moment, shop.timezone || timeZone) : false;
    const value = settings.hidden ? 'hidden' : (open ? 'open' : 'closed');
    return {
        state: value,
        visible: value === 'open' || (value === 'closed' && (settings.when_closed ?? 'hide') === 'show_closed'),
        open_now: value === 'open',
        hours: describeShop(shop.schedule),
    };
}

/** A short line for the editor, such as "Closed now · shown as closed · Fri 12:00–14:00". */
export function summary(visibility) {
    if (!visibility) return '';
    if (visibility.state === 'hidden') return 'Hidden from visitors';
    const now = visibility.state === 'open' ? 'Open now' : (visibility.visible ? 'Closed now · shown as closed' : 'Closed now · hidden from visitors');
    return visibility.hours === 'Always on' ? `${now} · always on` : `${now} · ${visibility.hours}`;
}

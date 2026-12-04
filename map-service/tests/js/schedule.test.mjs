// Run with: node --test tests/js/schedule.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as S from '../../public/viewer/schedule.js';

const ZONE = 'Asia/Dhaka'; // UTC+6, no summer time
/** A moment written in Dhaka time. */
const at = (local) => new Date(`${local}:00+06:00`);

test('schedules are stored in one form and wrong ones are refused with a message', () => {
    assert.equal(S.normalise(null), null);
    assert.equal(S.normalise({ type: 'always', opens: '10:00' }), null);
    assert.deepEqual(S.normalise({ type: 'daily', opens: '10:00:00', closes: '22:00' }), { type: 'daily', opens: '10:00', closes: '22:00' });
    assert.deepEqual(S.normalise({ type: 'weekly', days: ['6', 5, 0, 5], opens: '15:00', closes: '23:00' }), { type: 'weekly', days: [0, 5, 6], opens: '15:00', closes: '23:00' });
    assert.deepEqual(S.normalise({ type: 'per_day', hours: { 5: { opens: '14:00', closes: '22:00' }, 1: { opens: '09:00', closes: '17:00' } } }),
        { type: 'per_day', hours: { 1: { opens: '09:00', closes: '17:00' }, 5: { opens: '14:00', closes: '22:00' } } });
    assert.deepEqual(S.normalise({ type: 'once', start: '2026-12-10T09:00:00', end: '2026-12-20T21:00' }), { type: 'once', start: '2026-12-10T09:00', end: '2026-12-20T21:00' });

    assert.match(S.problem({ type: 'daily', opens: '10:00' }), /closing time/);
    assert.match(S.problem({ type: 'daily', opens: '10:00', closes: '10:00' }), /must differ/);
    assert.match(S.problem({ type: 'weekly', days: [], opens: '10:00', closes: '22:00' }), /at least one day/);
    assert.match(S.problem({ type: 'weekly', days: [7], opens: '10:00', closes: '22:00' }), /0 \(Sunday\) to 6/);
    assert.match(S.problem({ type: 'per_day', hours: { 5: { opens: '25:00', closes: '22:00' } } }), /opening time of Fri/);
    assert.match(S.problem({ type: 'once', start: '2026-12-20T09:00', end: '2026-12-10T09:00' }), /after the start/);
    assert.match(S.problem({ type: 'monthly' }), /schedule type/);
    assert.equal(S.problem({ type: 'daily', opens: '10:00', closes: '22:00' }), null);
});

test('hours are read in the mall time zone, closing time is no longer open', () => {
    const daily = { type: 'daily', opens: '10:00', closes: '22:00' };
    assert.equal(S.isOpenAt(null, at('2026-12-07T03:00'), ZONE), true);
    assert.equal(S.isOpenAt(daily, at('2026-12-07T09:59'), ZONE), false);
    assert.equal(S.isOpenAt(daily, at('2026-12-07T10:00'), ZONE), true);
    assert.equal(S.isOpenAt(daily, new Date('2026-12-07T04:00:00Z'), ZONE), true, '04:00 UTC is 10:00 in Dhaka');
    assert.equal(S.isOpenAt(daily, new Date('2026-12-07T04:00:00Z'), 'UTC'), false);
    assert.equal(S.isOpenAt(daily, at('2026-12-07T22:00'), ZONE), false);
    assert.deepEqual(S.localParts(at('2026-12-11T23:30'), ZONE), { date: '2026-12-11', time: '23:30', day: 5 });
});

test('weekly and per-day hours, and hours past midnight', () => {
    // 2026-12-11 is a Friday (5).
    const fridayNights = { type: 'weekly', days: [5], opens: '22:00', closes: '02:00' };
    assert.equal(S.isOpenAt(fridayNights, at('2026-12-11T23:30'), ZONE), true);
    assert.equal(S.isOpenAt(fridayNights, at('2026-12-12T01:30'), ZONE), true, 'Friday night runs into Saturday');
    assert.equal(S.isOpenAt(fridayNights, at('2026-12-12T02:00'), ZONE), false);
    assert.equal(S.isOpenAt(fridayNights, at('2026-12-12T23:30'), ZONE), false);

    const perDay = { type: 'per_day', hours: { 1: { opens: '09:00', closes: '17:00' }, 5: { opens: '14:00', closes: '22:00' } } };
    assert.equal(S.isOpenAt(perDay, at('2026-12-07T09:30'), ZONE), true, 'Monday');
    assert.equal(S.isOpenAt(perDay, at('2026-12-11T09:30'), ZONE), false, 'Friday opens at 14:00');
    assert.equal(S.isOpenAt(perDay, at('2026-12-08T12:00'), ZONE), false, 'Tuesday has no hours');
});

test('one time runs from its start to its end', () => {
    const once = { type: 'once', start: '2026-12-10T09:00', end: '2026-12-20T21:00' };
    assert.equal(S.isOpenAt(once, at('2026-12-10T08:59'), ZONE), false);
    assert.equal(S.isOpenAt(once, at('2026-12-10T09:00'), ZONE), true);
    assert.equal(S.isOpenAt(once, at('2026-12-20T21:00'), ZONE), false);
});

test('state, words and the editor summary; hidden and show-as-closed are separate', () => {
    const friday = { type: 'weekly', days: [5], opens: '12:00', closes: '14:00' };
    const monday = at('2026-12-07T12:00');
    assert.deepEqual(S.state(false, 'hide', null, monday, ZONE), { state: 'open', visible: true, open_now: true, hours: 'Always on' });
    assert.deepEqual(S.state(false, 'hide', friday, monday, ZONE), { state: 'closed', visible: false, open_now: false, hours: 'Fri 12:00–14:00' });
    assert.deepEqual(S.state(false, 'show_closed', friday, monday, ZONE), { state: 'closed', visible: true, open_now: false, hours: 'Fri 12:00–14:00' });
    assert.equal(S.state(true, 'show_closed', null, monday, ZONE).visible, false, 'hidden wins over show as closed');

    assert.equal(S.describe({ type: 'per_day', hours: { 1: { opens: '09:00', closes: '17:00' }, 5: { opens: '14:00', closes: '22:00' } } }), 'Mon 09:00–17:00 · Fri 14:00–22:00');
    assert.equal(S.describe({ type: 'once', start: '2026-12-10T09:00', end: '2026-12-20T21:00' }), '2026-12-10 09:00 – 2026-12-20 21:00');
    assert.equal(S.summary(S.state(false, 'hide', null, monday, ZONE)), 'Open now · always on');
    assert.equal(S.summary(S.state(false, 'show_closed', friday, monday, ZONE)), 'Closed now · shown as closed · Fri 12:00–14:00');
    assert.equal(S.summary(S.state(false, 'hide', friday, monday, ZONE)), 'Closed now · hidden from visitors · Fri 12:00–14:00');
    assert.equal(S.summary(S.state(true, 'hide', null, monday, ZONE)), 'Hidden from visitors');
    assert.equal(S.TYPES.map((type) => type.value).join(','), 'always,once,daily,weekly,per_day');
});

test('the editor reads the schedules shared with the Smart Mall app as the contract says (ISM-197)', async () => {
    const { readFile } = await import('node:fs/promises');
    const contract = JSON.parse(await readFile(new URL('../Fixtures/schedule-contract.json', import.meta.url), 'utf8'));
    assert.equal(contract.time_zone, ZONE, 'the moments below are written in Dhaka time');
    for (const item of contract.cases) {
        if (!item.valid) {
            assert.ok(S.problem(item.schedule)?.includes(item.error), `“${item.name}” is refused with “${item.error}”, not “${S.problem(item.schedule)}”`);
            continue;
        }
        const schedule = S.normalise(item.schedule);
        for (const [local, open] of Object.entries(item.open)) {
            assert.equal(S.isOpenAt(schedule, at(local), ZONE), open, `“${item.name}” at ${local}`);
        }
    }
    assert.equal(S.describe(S.normalise({ type: 'daily', intervals: [{ opens: '17:00', closes: '23:30' }, { opens: '11:00', closes: '15:00' }] })), 'Every day 11:00–15:00, 17:00–23:30');
    assert.deepEqual(S.normalise({ type: 'weekly', days: [1], intervals: [{ opens: '10:00', closes: '22:00' }] }), { type: 'weekly', days: [1], opens: '10:00', closes: '22:00' }, 'one interval keeps the short form');
    assert.equal(S.describe({ type: 'always' }), 'Always on');
    assert.equal(S.isOpenAt({ type: 'always' }, at('2026-12-07T03:00'), ZONE), true);
});

test('a door of a synced shop opens and closes with the shop, in the shop time zone; no hours is closed (ISM-197)', () => {
    // Monday 2026-12-07 12:00 in Dhaka is 06:00 UTC.
    const noon = new Date('2026-12-07T06:00:00Z');
    const shop = { name: 'Tech Galaxy', timezone: 'Asia/Dhaka', schedule: { type: 'daily', opens: '10:00', closes: '22:00' } };
    // The door's own hours (always on) are not used while it is linked.
    assert.equal(S.stateOf({ hidden: false, when_closed: 'hide', schedule: null, shop }, noon, 'UTC').state, 'open');
    assert.equal(S.stateOf({ hidden: false, when_closed: 'hide', schedule: null, shop: { ...shop, schedule: { type: 'daily', opens: '13:00', closes: '22:00' } } }, noon, 'UTC').visible, false);
    const closed = S.stateOf({ hidden: false, when_closed: 'show_closed', schedule: null, shop: { ...shop, schedule: null } }, noon, 'UTC');
    assert.deepEqual(closed, { state: 'closed', visible: true, open_now: false, hours: 'No opening hours (closed)' });
    assert.equal(S.stateOf({ hidden: true, when_closed: 'show_closed', shop }, noon, 'UTC').state, 'hidden');
    assert.equal(S.stateOf({ hidden: false, when_closed: 'hide', shop: { ...shop, schedule: { type: 'always' } } }, noon, 'UTC').hours, 'Always open');
    // Without a shop it is the node's own hours, as before.
    assert.equal(S.stateOf({ hidden: false, when_closed: 'hide', schedule: { type: 'daily', opens: '13:00', closes: '22:00' } }, noon, 'Asia/Dhaka').state, 'closed');
    assert.equal(S.stateOf(null, noon, 'Asia/Dhaka').state, 'open');
});

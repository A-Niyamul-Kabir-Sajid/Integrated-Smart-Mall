<?php

namespace App\Modules\MallShopDirectory\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;

/**
 * A shop's opening schedule in the format the Smart Mall app and the map
 * service share (ISM-197, decision D-032). Stored on shops.opening_schedule:
 *
 * - null: no opening hours, the shop is closed;
 * - {type: always}: always open;
 * - {type: once, start: "2026-12-10T09:00", end: "2026-12-12T21:00"}: open only then;
 * - {type: daily, opens: "10:00", closes: "22:00"}: every day;
 * - {type: weekly, days: [5, 6], opens, closes}: on the days chosen (0 Sunday … 6 Saturday);
 * - {type: per_day, hours: {"0": {opens, closes}, …}}: each day its own hours.
 *
 * A day may have up to four intervals, {intervals: [{opens, closes}, …]} in
 * place of opens and closes: sorted, not overlapping, a night interval last.
 * A closing time before the opening time runs past midnight into the next
 * day and must end before that day's first interval. Times are wall-clock
 * times in the mall's time zone. The map service reads the same format
 * (map-service/app/Services/Availability.php); both run
 * map-service/tests/Fixtures/schedule-contract.json.
 */
final class ShopSchedule
{
    public const TYPES = ['always', 'once', 'daily', 'weekly', 'per_day'];

    /** The most opening intervals one day may have. */
    public const MAX_INTERVALS = 4;

    public const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    /**
     * The schedule in its stored form: null for no hours (closed).
     *
     * @return array<string, mixed>|null
     *
     * @throws BusinessRuleViolation opening_schedule.invalid when it is not a valid schedule
     */
    public static function normalise(mixed $schedule): ?array
    {
        if ($schedule === null) {
            return null;
        }

        if (! is_array($schedule)) {
            self::refuse(__('The schedule must be an object with a type.'));
        }

        $type = $schedule['type'] ?? null;

        if (! in_array($type, self::TYPES, true)) {
            self::refuse(__('Choose a schedule type: :types.', ['types' => implode(', ', self::TYPES)]));
        }

        $normalised = match ($type) {
            'always' => ['type' => 'always'],
            'once' => self::once($schedule),
            'daily' => ['type' => 'daily'] + self::dayHours($schedule),
            'weekly' => ['type' => 'weekly', 'days' => self::days($schedule['days'] ?? null)] + self::dayHours($schedule),
            'per_day' => ['type' => 'per_day', 'hours' => self::perDay($schedule['hours'] ?? null)],
        };

        if (in_array($normalised['type'], ['daily', 'weekly', 'per_day'], true)) {
            self::refuseOverlaps($normalised);
        }

        return $normalised;
    }

    /**
     * The opening intervals of one day's hours, sorted; none for null.
     *
     * @param  array<string, mixed>|null  $dayHours
     * @return list<array{opens: string, closes: string}>
     */
    public static function intervalsOf(?array $dayHours): array
    {
        if ($dayHours === null) {
            return [];
        }

        return $dayHours['intervals'] ?? [['opens' => $dayHours['opens'], 'closes' => $dayHours['closes']]];
    }

    /**
     * The intervals of each day of the week that has hours (0 Sunday … 6
     * Saturday). Always open and one-time schedules have no weekly hours.
     *
     * @param  array<string, mixed>  $schedule
     * @return array<int, list<array{opens: string, closes: string}>>
     */
    public static function weekHours(array $schedule): array
    {
        $week = [];

        foreach (range(0, 6) as $day) {
            $hours = match ($schedule['type']) {
                'daily' => $schedule,
                'weekly' => in_array($day, $schedule['days'], true) ? $schedule : null,
                'per_day' => $schedule['hours'][(string) $day] ?? null,
                default => null,
            };

            if ($hours !== null) {
                $week[$day] = self::intervalsOf($hours);
            }
        }

        return $week;
    }

    /**
     * Whether the shop is open at a moment, read in the mall's time zone. No schedule is closed.
     *
     * @param  array<string, mixed>|null  $schedule
     */
    public static function isOpenAt(?array $schedule, CarbonInterface $moment, string $timezone): bool
    {
        return self::intervalAt($schedule, $moment, $timezone) !== null;
    }

    /**
     * The opening interval the moment falls in, as local start and end
     * moments, or null when the shop is closed then. Always open gives an
     * interval of eight days either side.
     *
     * @param  array<string, mixed>|null  $schedule
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public static function intervalAt(?array $schedule, CarbonInterface $moment, string $timezone): ?array
    {
        if ($schedule === null) {
            return null;
        }

        $local = CarbonImmutable::instance($moment)->setTimezone($timezone);

        if ($schedule['type'] === 'always') {
            return [$local->subDays(8), $local->addDays(8)];
        }

        if ($schedule['type'] === 'once') {
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $schedule['start'], $timezone);
            $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $schedule['end'], $timezone);

            return $local->greaterThanOrEqualTo($start) && $local->lessThan($end) ? [$start, $end] : null;
        }

        $week = self::weekHours($schedule);
        $today = $local->startOfDay();
        $yesterday = $today->subDay();
        $at = fn (CarbonImmutable $day, string $time): CarbonImmutable => $day->setTimeFromTimeString($time);

        foreach ($week[$today->dayOfWeek] ?? [] as $interval) {
            $start = $at($today, $interval['opens']);
            $end = $interval['opens'] < $interval['closes'] ? $at($today, $interval['closes']) : $at($today->addDay(), $interval['closes']);

            if ($local->greaterThanOrEqualTo($start) && $local->lessThan($end)) {
                return [$start, $end];
            }
        }

        foreach ($week[$yesterday->dayOfWeek] ?? [] as $interval) {
            $end = $at($today, $interval['closes']);

            if ($interval['closes'] < $interval['opens'] && $local->lessThan($end)) {
                return [$at($yesterday, $interval['opens']), $end];
            }
        }

        return null;
    }

    /**
     * The hours in words, such as "Fri, Sat 15:00–23:00"; "Closed (no opening hours)" for none.
     *
     * @param  array<string, mixed>|null  $schedule
     */
    public static function describe(?array $schedule): string
    {
        if ($schedule === null) {
            return __('Closed (no opening hours)');
        }

        $hours = fn (array $dayHours): string => implode(', ', array_map(fn (array $interval): string => "{$interval['opens']}–{$interval['closes']}", self::intervalsOf($dayHours)));
        $day = fn (int|string $day): string => __(self::DAY_NAMES[(int) $day]);

        return match ($schedule['type']) {
            'always' => __('Always open'),
            'once' => __('Only :start – :end', ['start' => str_replace('T', ' ', $schedule['start']), 'end' => str_replace('T', ' ', $schedule['end'])]),
            'daily' => __('Every day :hours', ['hours' => $hours($schedule)]),
            'weekly' => implode(', ', array_map($day, $schedule['days'])).' '.$hours($schedule),
            'per_day' => implode(' · ', array_map(fn (string $dayKey, array $dayHours): string => $day($dayKey).' '.$hours($dayHours), array_keys($schedule['hours']), $schedule['hours'])),
            default => '',
        };
    }

    /**
     * The shared schedule for weekly opening intervals in the earlier form
     * (ISO weekday 1 Monday … 7 Sunday, closes_next_day for past midnight,
     * equal times with closes_next_day for 24 hours). Every day open round
     * the clock from midnight is always open; days with the same hours become
     * daily or weekly, otherwise per_day. An interval of 24 hours or more is
     * kept as two touching intervals, the second running past midnight.
     *
     * @param  iterable<array{weekday: int, opens_at: string, closes_at: string, closes_next_day?: bool}>  $intervals
     * @return array<string, mixed>|null null when there are none (closed)
     */
    public static function fromWeeklyIntervals(iterable $intervals): ?array
    {
        $week = [];

        foreach ($intervals as $interval) {
            $day = ((int) $interval['weekday']) % 7;
            $opens = substr((string) $interval['opens_at'], 0, 5);
            $closes = substr((string) $interval['closes_at'], 0, 5);
            $nextDay = (bool) ($interval['closes_next_day'] ?? false);

            if (! $nextDay || $closes < $opens) {
                $week[$day][] = ['opens' => $opens, 'closes' => $closes];

                continue;
            }

            // 24 hours or more: open until a split time, then a night interval to the closing time.
            $split = self::midpointToMidnight(max($opens, $closes));
            $week[$day][] = ['opens' => $opens, 'closes' => $split];
            $week[$day][] = ['opens' => $split, 'closes' => $closes];
        }

        if ($week === []) {
            return null;
        }

        ksort($week);
        $allDay = [['opens' => '00:00', 'closes' => '12:00'], ['opens' => '12:00', 'closes' => '00:00']];
        $hours = [];

        foreach ($week as $day => $list) {
            usort($list, fn (array $a, array $b): int => strcmp($a['opens'], $b['opens']));
            $hours[(string) $day] = count($list) === 1 ? $list[0] : ['intervals' => $list];
            $week[$day] = $list;
        }

        if (count($week) === 7 && count(array_filter($week, fn (array $list): bool => $list === $allDay)) === 7) {
            return ['type' => 'always'];
        }

        if (count(array_unique(array_map('serialize', $hours))) === 1) {
            $dayHours = reset($hours);

            return count($hours) === 7
                ? ['type' => 'daily'] + $dayHours
                : ['type' => 'weekly', 'days' => array_map('intval', array_keys($hours))] + $dayHours;
        }

        return ['type' => 'per_day', 'hours' => $hours];
    }

    /**
     * A time halfway between the given time and midnight, for splitting a long interval.
     */
    private static function midpointToMidnight(string $time): string
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));
        $minutes = intdiv($hour * 60 + $minute + 1440, 2);

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @return array{type: string, start: string, end: string}
     */
    private static function once(array $schedule): array
    {
        $parse = function (mixed $value, string $what): CarbonImmutable {
            try {
                $parsed = is_string($value) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d/', $value) === 1
                    ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', substr($value, 0, 16))
                    : null;
            } catch (InvalidFormatException) {
                $parsed = null;
            }

            if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d\TH:i') !== substr((string) $value, 0, 16)) {
                self::refuse(__('Give the :what as a date and time, such as 2026-12-10T09:00.', ['what' => __($what)]));
            }

            return $parsed;
        };
        $start = $parse($schedule['start'] ?? null, 'start');
        $end = $parse($schedule['end'] ?? null, 'end');

        if (! $end->greaterThan($start)) {
            self::refuse(__('The end must be after the start.'));
        }

        return ['type' => 'once', 'start' => $start->format('Y-m-d\TH:i'), 'end' => $end->format('Y-m-d\TH:i')];
    }

    /**
     * One day's hours: one interval as {opens, closes}, or up to MAX_INTERVALS as {intervals: […]}.
     *
     * @param  array<string, mixed>  $dayHours
     * @return array{opens: string, closes: string}|array{intervals: list<array{opens: string, closes: string}>}
     */
    private static function dayHours(array $dayHours): array
    {
        if (! array_key_exists('intervals', $dayHours)) {
            return self::hours($dayHours);
        }

        $intervals = $dayHours['intervals'];

        if (! is_array($intervals) || $intervals === []) {
            self::refuse(__('Give at least one opening interval.'));
        }

        if (count($intervals) > self::MAX_INTERVALS) {
            self::refuse(__('A day has at most :max opening intervals.', ['max' => self::MAX_INTERVALS]));
        }

        $list = array_map(function (mixed $interval): array {
            if (! is_array($interval)) {
                self::refuse(__('Each opening interval has opens and closes.'));
            }

            return self::hours($interval);
        }, array_values($intervals));
        usort($list, fn (array $a, array $b): int => strcmp($a['opens'], $b['opens']));

        return count($list) === 1 ? $list[0] : ['intervals' => $list];
    }

    /**
     * Refuses intervals that overlap within a day, a night interval that is
     * not the day's last, and night hours that run into the next day's.
     *
     * @param  array<string, mixed>  $schedule
     */
    private static function refuseOverlaps(array $schedule): void
    {
        $week = self::weekHours($schedule);
        $show = fn (array $interval): string => "{$interval['opens']}–{$interval['closes']}";

        foreach ($week as $day => $intervals) {
            foreach ($intervals as $at => $interval) {
                $next = $intervals[$at + 1] ?? null;

                if ($next !== null && ($interval['closes'] < $interval['opens'] || $interval['closes'] > $next['opens'])) {
                    self::refuse(__('The hours of :day overlap: :first and :second.', ['day' => __(self::DAY_NAMES[$day]), 'first' => $show($interval), 'second' => $show($next)]));
                }
            }

            $last = $intervals[count($intervals) - 1];
            $tomorrow = $week[($day + 1) % 7][0] ?? null;

            if ($last['closes'] < $last['opens'] && $tomorrow !== null && $last['closes'] > $tomorrow['opens']) {
                self::refuse(__('The night hours of :day (:night) overlap the hours of :next (:hours).', [
                    'day' => __(self::DAY_NAMES[$day]),
                    'night' => $show($last),
                    'next' => __(self::DAY_NAMES[($day + 1) % 7]),
                    'hours' => $show($tomorrow),
                ]));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $interval
     * @return array{opens: string, closes: string}
     */
    private static function hours(array $interval): array
    {
        $opens = self::time($interval['opens'] ?? null, 'opening');
        $closes = self::time($interval['closes'] ?? null, 'closing');

        if ($opens === $closes) {
            self::refuse(__('The opening and closing times must differ (use Always open for all day).'));
        }

        return ['opens' => $opens, 'closes' => $closes];
    }

    private static function time(mixed $value, string $what): string
    {
        if (! is_string($value) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d\d)?$/', $value) !== 1) {
            self::refuse(__('Give the :what time as HH:MM, such as 09:30.', ['what' => __($what)]));
        }

        return substr($value, 0, 5);
    }

    /**
     * @return list<int>
     */
    private static function days(mixed $days): array
    {
        if (! is_array($days) || $days === []) {
            self::refuse(__('Choose at least one day of the week.'));
        }

        $list = [];

        foreach ($days as $day) {
            if (! is_numeric($day) || (int) $day < 0 || (int) $day > 6) {
                self::refuse(__('Days of the week are 0 (Sunday) to 6 (Saturday).'));
            }

            $list[] = (int) $day;
        }

        $list = array_values(array_unique($list));
        sort($list);

        return $list;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function perDay(mixed $hours): array
    {
        if (! is_array($hours) || $hours === []) {
            self::refuse(__('Give the hours of at least one day of the week.'));
        }

        $list = [];

        foreach ($hours as $day => $dayHours) {
            if (! is_numeric($day) || (int) $day < 0 || (int) $day > 6 || ! is_array($dayHours)) {
                self::refuse(__('Days of the week are 0 (Sunday) to 6 (Saturday), each with opens and closes.'));
            }

            $list[(string) (int) $day] = self::dayHours($dayHours);
        }

        ksort($list);

        return $list;
    }

    private static function refuse(string $message): never
    {
        throw new BusinessRuleViolation('opening_schedule.invalid', $message);
    }
}

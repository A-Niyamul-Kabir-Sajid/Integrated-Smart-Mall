<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapNodeSetting;
use App\Models\MapShop;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * When visitors see a shop sign, an advertisement, a shop door or a facility.
 *
 * - hidden: an administrator took it away; visitors never see it and apps
 *   cannot route to it.
 * - schedule: its opening hours, null for always on. One of
 *   {type: once, start: "2026-12-10T09:00", end: "2026-12-20T21:00"},
 *   {type: daily, opens: "10:00", closes: "22:00"},
 *   {type: weekly, days: [5, 6], opens, closes} (0 Sunday … 6 Saturday), or
 *   {type: per_day, hours: {"0": {opens, closes}, …}}. A closing time
 *   before the opening time runs past midnight into the next day. A day may
 *   have up to four intervals instead (ISM-197, D-032): {intervals: [{opens,
 *   closes}, …]} in place of opens and closes, sorted, not overlapping, a
 *   night interval last and ending before the next day's first one. The
 *   Smart Mall app keeps shop hours in the same format
 *   (tests/Fixtures/schedule-contract.json).
 * - when_closed: outside its hours, hide (as if hidden) or show_closed
 *   (visitors see it marked closed; routes still reach it).
 *
 * Hours are read in the mall's time zone (MallMap::$timezone, else
 * config('mapservice.timezone')).
 *
 * A shop entrance assigned to a synced shop (ISM-197) takes the shop's
 * schedule and time zone instead of its own: no schedule means the shop has
 * no hours and is closed. Its hide and "outside its hours" settings stay the
 * map's own.
 */
class Availability
{
    public function __construct(private EntranceShops $entranceShops) {}

    public const TYPES = ['always', 'once', 'daily', 'weekly', 'per_day'];

    public const WHEN_CLOSED = ['hide', 'show_closed'];

    public const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    /** The most opening intervals one day may have. */
    public const MAX_INTERVALS = 4;

    /**
     * A shop's schedule from the Smart Mall app in its stored form: null when
     * the shop has no hours (closed), {type: always} for always open.
     *
     * @throws InvalidArgumentException when it is not a valid schedule
     */
    public static function normaliseShopSchedule(mixed $schedule): ?array
    {
        if ($schedule === null) {
            return null;
        }
        if (! is_array($schedule) || ! isset($schedule['type'])) {
            throw new InvalidArgumentException('Choose a schedule type: '.implode(', ', self::TYPES).', or send null for no opening hours.');
        }

        return self::normaliseSchedule($schedule) ?? ['type' => 'always'];
    }

    /**
     * A schedule in its stored form, or null for always on.
     *
     * @throws InvalidArgumentException when it is not a valid schedule
     */
    public static function normaliseSchedule(mixed $schedule): ?array
    {
        if ($schedule === null || $schedule === '' || $schedule === []) {
            return null;
        }
        if (! is_array($schedule)) {
            throw new InvalidArgumentException('The schedule must be an object with a type.');
        }
        $type = $schedule['type'] ?? null;
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Choose a schedule type: '.implode(', ', self::TYPES).'.');
        }

        $normalised = match ($type) {
            'always' => null,
            'once' => self::once($schedule),
            'daily' => ['type' => 'daily'] + self::dayHours($schedule),
            'weekly' => ['type' => 'weekly', 'days' => self::days($schedule['days'] ?? null)] + self::dayHours($schedule),
            'per_day' => ['type' => 'per_day', 'hours' => self::perDay($schedule['hours'] ?? null)],
        };
        if ($normalised !== null && $normalised['type'] !== 'once') {
            self::refuseOverlaps($normalised);
        }

        return $normalised;
    }

    /**
     * The opening intervals of a day's hours, sorted: {opens, closes} is one
     * interval, {intervals: […]} several. None for null.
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
     * The hours of each day of the week a schedule has hours on (0 Sunday …
     * 6 Saturday); none for once.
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
     * Whether the schedule is open at a moment, read in the given time zone.
     */
    public static function isOpenAt(?array $schedule, CarbonInterface $moment, string $timezone): bool
    {
        if ($schedule === null) {
            return true;
        }
        $local = CarbonImmutable::instance($moment)->setTimezone($timezone);
        if ($schedule['type'] === 'once') {
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $schedule['start'], $timezone);
            $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $schedule['end'], $timezone);

            return $local->greaterThanOrEqualTo($start) && $local->lessThan($end);
        }
        if ($schedule['type'] === 'always') {
            return true;
        }
        $today = $local->dayOfWeek;
        $time = $local->format('H:i');
        $week = self::weekHours($schedule);
        foreach ($week[$today] ?? [] as $interval) {
            if ($interval['opens'] < $interval['closes'] ? $time >= $interval['opens'] && $time < $interval['closes'] : $time >= $interval['opens']) {
                return true;
            }
        }
        foreach ($week[($today + 6) % 7] ?? [] as $interval) {
            if ($interval['closes'] < $interval['opens'] && $time < $interval['closes']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The hours in words, such as "Fri, Sat 15:00–23:00".
     */
    public static function describe(?array $schedule): string
    {
        if ($schedule === null) {
            return 'Always on';
        }

        $hours = fn (array $dayHours): string => implode(', ', array_map(fn (array $interval): string => "{$interval['opens']}–{$interval['closes']}", self::intervalsOf($dayHours)));

        return match ($schedule['type']) {
            'always' => 'Always on',
            'once' => str_replace('T', ' ', $schedule['start']).' – '.str_replace('T', ' ', $schedule['end']),
            'daily' => 'Every day '.$hours($schedule),
            'weekly' => implode(', ', array_map(fn (int $day): string => self::DAY_NAMES[$day], $schedule['days'])).' '.$hours($schedule),
            'per_day' => implode(' · ', array_map(fn (string $day, array $dayHours): string => self::DAY_NAMES[(int) $day].' '.$hours($dayHours), array_keys($schedule['hours']), $schedule['hours'])),
            default => '',
        };
    }

    public function timezone(MallMap $map): string
    {
        return $map->timezone ?: (string) config('mapservice.timezone', 'UTC');
    }

    /**
     * What visitors see now.
     *
     * @return array{state: string, visible: bool, open_now: bool, hours: string}
     */
    public function state(MallMap $map, bool $hidden, string $whenClosed, ?array $schedule, ?CarbonInterface $now = null): array
    {
        $open = self::isOpenAt($schedule, $now ?? CarbonImmutable::now(), $this->timezone($map));
        $state = $hidden ? 'hidden' : ($open ? 'open' : 'closed');

        return [
            'state' => $state,
            'visible' => $state === 'open' || ($state === 'closed' && $whenClosed === 'show_closed'),
            'open_now' => $state === 'open',
            'hours' => self::describe($schedule),
        ];
    }

    /**
     * The settings of a map's doors and facilities, by node code.
     *
     * @return array<string, MapNodeSetting>
     */
    public function nodeSettings(MallMap $map): array
    {
        return MapNodeSetting::query()->where('mall_map_id', $map->id)->get()->keyBy('node_code')->all();
    }

    /**
     * What visitors see now of each node that has settings, by node code.
     *
     * @return array<string, array{state: string, visible: bool, open_now: bool, hours: string}>
     */
    public function nodeStates(MallMap $map, ?CarbonInterface $now = null): array
    {
        $settings = $this->nodeSettings($map);
        $states = array_map(
            fn (MapNodeSetting $setting): array => $this->state($map, $setting->hidden, $setting->when_closed, $setting->schedule, $now),
            $settings,
        );
        foreach ($this->entranceShops->byNodeCode($map) as $code => $shop) {
            $setting = $settings[$code] ?? null;
            $states[$code] = $this->shopState($shop, $setting?->hidden ?? false, $setting?->when_closed ?? 'hide', $now);
        }

        return $states;
    }

    /**
     * What visitors see now of an entrance assigned to $shop: the shop's
     * hours in its time zone, the entrance's own hide and when closed.
     *
     * @return array{state: string, visible: bool, open_now: bool, hours: string}
     */
    public function shopState(MapShop $shop, bool $hidden, string $whenClosed, ?CarbonInterface $now = null): array
    {
        $open = $shop->schedule !== null && self::isOpenAt($shop->schedule, $now ?? CarbonImmutable::now(), $shop->timezone);
        $state = $hidden ? 'hidden' : ($open ? 'open' : 'closed');

        return [
            'state' => $state,
            'visible' => $state === 'open' || ($state === 'closed' && $whenClosed === 'show_closed'),
            'open_now' => $state === 'open',
            'hours' => self::describeShop($shop->schedule),
        ];
    }

    /**
     * A shop's hours in words; "No opening hours" when it has none.
     */
    public static function describeShop(?array $schedule): string
    {
        return match (true) {
            $schedule === null => 'No opening hours (closed)',
            $schedule['type'] === 'always' => 'Always open',
            default => self::describe($schedule),
        };
    }

    /**
     * Ids of the nodes visitors cannot see now (hidden, or closed and hidden
     * when closed): routes do not end there and places leave them out.
     *
     * @return list<int>
     */
    public function unavailableNodeIds(MallMap $map, ?CarbonInterface $now = null): array
    {
        $codes = array_keys(array_filter($this->nodeStates($map, $now), fn (array $state): bool => ! $state['visible']));
        if ($codes === []) {
            return [];
        }

        return DB::table('map_nodes')->where('mall_map_id', $map->id)->whereIn('node_code', $codes)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @return array{type: string, start: string, end: string}
     */
    private static function once(array $schedule): array
    {
        $parse = function (mixed $value, string $what): CarbonImmutable {
            $parsed = is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', substr($value, 0, 16)) : false;
            if ($parsed === false || $parsed === null) {
                throw new InvalidArgumentException("Give the {$what} as a date and time, such as 2026-12-10T09:00.");
            }

            return $parsed;
        };
        $start = $parse($schedule['start'] ?? null, 'start');
        $end = $parse($schedule['end'] ?? null, 'end');
        if (! $end->greaterThan($start)) {
            throw new InvalidArgumentException('The end must be after the start.');
        }

        return ['type' => 'once', 'start' => $start->format('Y-m-d\TH:i'), 'end' => $end->format('Y-m-d\TH:i')];
    }

    /**
     * One day's hours: one interval as {opens, closes}, or up to
     * MAX_INTERVALS as {intervals: […]} sorted by opening time.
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
            throw new InvalidArgumentException('Give at least one opening interval.');
        }
        if (count($intervals) > self::MAX_INTERVALS) {
            throw new InvalidArgumentException('A day has at most '.self::MAX_INTERVALS.' opening intervals.');
        }
        $list = array_map(function (mixed $interval): array {
            if (! is_array($interval)) {
                throw new InvalidArgumentException('Each opening interval has opens and closes.');
            }

            return self::hours($interval);
        }, array_values($intervals));
        usort($list, fn (array $a, array $b): int => strcmp($a['opens'], $b['opens']));

        return count($list) === 1 ? $list[0] : ['intervals' => $list];
    }

    /**
     * Refuse intervals that overlap within a day, a night interval that is
     * not the day's last, and night hours that run into the next day's.
     *
     * @param  array<string, mixed>  $schedule
     *
     * @throws InvalidArgumentException
     */
    private static function refuseOverlaps(array $schedule): void
    {
        $week = self::weekHours($schedule);
        $show = fn (array $interval): string => "{$interval['opens']}–{$interval['closes']}";
        foreach ($week as $day => $intervals) {
            foreach ($intervals as $at => $interval) {
                $next = $intervals[$at + 1] ?? null;
                if ($next !== null && ($interval['closes'] < $interval['opens'] || $interval['closes'] > $next['opens'])) {
                    throw new InvalidArgumentException('The hours of '.self::DAY_NAMES[$day].' overlap: '.$show($interval).' and '.$show($next).'.');
                }
            }
            $last = $intervals[count($intervals) - 1];
            $tomorrow = $week[($day + 1) % 7][0] ?? null;
            if ($last['closes'] < $last['opens'] && $tomorrow !== null && $last['closes'] > $tomorrow['opens']) {
                throw new InvalidArgumentException('The night hours of '.self::DAY_NAMES[$day].' ('.$show($last).') overlap the hours of '.self::DAY_NAMES[($day + 1) % 7].' ('.$show($tomorrow).').');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @return array{opens: string, closes: string}
     */
    private static function hours(array $schedule): array
    {
        $opens = self::time($schedule['opens'] ?? null, 'opening');
        $closes = self::time($schedule['closes'] ?? null, 'closing');
        if ($opens === $closes) {
            throw new InvalidArgumentException('The opening and closing times must differ (use Always on for all day).');
        }

        return ['opens' => $opens, 'closes' => $closes];
    }

    private static function time(mixed $value, string $what): string
    {
        if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d\d)?$/', $value)) {
            throw new InvalidArgumentException("Give the {$what} time as HH:MM, such as 09:30.");
        }

        return substr($value, 0, 5);
    }

    /**
     * @return list<int>
     */
    private static function days(mixed $days): array
    {
        if (! is_array($days) || $days === []) {
            throw new InvalidArgumentException('Choose at least one day of the week.');
        }
        $list = [];
        foreach ($days as $day) {
            if (! is_numeric($day) || (int) $day < 0 || (int) $day > 6) {
                throw new InvalidArgumentException('Days of the week are 0 (Sunday) to 6 (Saturday).');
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
            throw new InvalidArgumentException('Give the hours of at least one day of the week.');
        }
        $list = [];
        foreach ($hours as $day => $dayHours) {
            if (! is_numeric($day) || (int) $day < 0 || (int) $day > 6 || ! is_array($dayHours)) {
                throw new InvalidArgumentException('Days of the week are 0 (Sunday) to 6 (Saturday), each with opens and closes.');
            }
            $list[(string) (int) $day] = self::dayHours($dayHours);
        }
        ksort($list);

        return $list;
    }
}

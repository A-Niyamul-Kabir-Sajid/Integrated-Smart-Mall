<?php

namespace App\Services;

use App\Models\MallMap;
use App\Models\MapNodeSetting;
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
 *   before the opening time runs past midnight into the next day.
 * - when_closed: outside its hours, hide (as if hidden) or show_closed
 *   (visitors see it marked closed; routes still reach it).
 *
 * Hours are read in the mall's time zone (MallMap::$timezone, else
 * config('mapservice.timezone')).
 */
class Availability
{
    public const TYPES = ['always', 'once', 'daily', 'weekly', 'per_day'];

    public const WHEN_CLOSED = ['hide', 'show_closed'];

    public const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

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

        return match ($type) {
            'always' => null,
            'once' => self::once($schedule),
            'daily' => ['type' => 'daily'] + self::hours($schedule),
            'weekly' => ['type' => 'weekly', 'days' => self::days($schedule['days'] ?? null)] + self::hours($schedule),
            'per_day' => ['type' => 'per_day', 'hours' => self::perDay($schedule['hours'] ?? null)],
        };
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
        $today = $local->dayOfWeek;
        $yesterday = ($today + 6) % 7;
        $time = $local->format('H:i');
        $hoursOn = fn (int $day): ?array => match ($schedule['type']) {
            'daily' => $schedule,
            'weekly' => in_array($day, $schedule['days'], true) ? $schedule : null,
            'per_day' => $schedule['hours'][(string) $day] ?? null,
            default => null,
        };
        $todays = $hoursOn($today);
        if ($todays !== null && ($todays['opens'] < $todays['closes']
            ? $time >= $todays['opens'] && $time < $todays['closes']
            : $time >= $todays['opens'])) {
            return true;
        }
        $yesterdays = $hoursOn($yesterday);

        return $yesterdays !== null && $yesterdays['closes'] <= $yesterdays['opens'] && $time < $yesterdays['closes'];
    }

    /**
     * The hours in words, such as "Fri, Sat 15:00–23:00".
     */
    public static function describe(?array $schedule): string
    {
        if ($schedule === null) {
            return 'Always on';
        }

        return match ($schedule['type']) {
            'once' => str_replace('T', ' ', $schedule['start']).' – '.str_replace('T', ' ', $schedule['end']),
            'daily' => "Every day {$schedule['opens']}–{$schedule['closes']}",
            'weekly' => implode(', ', array_map(fn (int $day): string => self::DAY_NAMES[$day], $schedule['days']))." {$schedule['opens']}–{$schedule['closes']}",
            'per_day' => implode(' · ', array_map(fn (string $day, array $hours): string => self::DAY_NAMES[(int) $day]." {$hours['opens']}–{$hours['closes']}", array_keys($schedule['hours']), $schedule['hours'])),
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
        return array_map(
            fn (MapNodeSetting $setting): array => $this->state($map, $setting->hidden, $setting->when_closed, $setting->schedule, $now),
            $this->nodeSettings($map),
        );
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
     * @return array<string, array{opens: string, closes: string}>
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
            $list[(string) (int) $day] = self::hours($dayHours);
        }
        ksort($list);

        return $list;
    }
}

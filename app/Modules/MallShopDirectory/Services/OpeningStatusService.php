<?php

namespace App\Modules\MallShopDirectory\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Reads a shop's opening schedule (shops.opening_schedule, the format shared
 * with the map service: ShopSchedule) in the mall's time zone.
 *
 * Business rules: no schedule means closed; a closing time before the
 * opening time runs past midnight; touching intervals read as one stretch,
 * so a day open round the clock shows as "Open 24 hours". A weekly day off
 * is a day without hours; a closure on one date is the shop suspended by the
 * mall (status closed), and a one-time schedule ({type: once}) opens a shop
 * only on given dates. Nothing is inferred.
 */
class OpeningStatusService
{
    /**
     * @param  array<string, mixed>|null  $schedule
     */
    public function isOpenAt(?array $schedule, CarbonInterface $moment, string $timezone): bool
    {
        return ShopSchedule::isOpenAt($schedule, $moment, $timezone);
    }

    /**
     * The intervals of one ISO weekday (1 Monday … 7 Sunday), formatted for display.
     * A one-time schedule has none: show describe() instead.
     *
     * @param  array<string, mixed>|null  $schedule
     * @return list<string>
     */
    public function intervalsForDay(?array $schedule, int $isoWeekday): array
    {
        if ($schedule === null || $schedule['type'] === 'once') {
            return [];
        }

        if ($schedule['type'] === 'always') {
            return [__('Open 24 hours')];
        }

        $intervals = ShopSchedule::weekHours($schedule)[$isoWeekday % 7] ?? [];

        return array_map(fn (array $interval): string => $this->formatInterval($interval), $this->joinTouching($intervals));
    }

    /**
     * Opening hours grouped by ISO weekday (1 = Monday) for a weekly table.
     *
     * @param  array<string, mixed>|null  $schedule
     * @return array<int, list<string>>
     */
    public function weeklySchedule(?array $schedule): array
    {
        $week = [];

        foreach (range(1, 7) as $weekday) {
            $week[$weekday] = $this->intervalsForDay($schedule, $weekday);
        }

        return $week;
    }

    /**
     * How long a shop that is open at the moment stays open, for "Open until 23:00" labels:
     * the closing time ("HH:MM", mall time) of the stretch it is open in, "24h" when that
     * stretch lasts a day or more, or null when the shop is closed.
     *
     * @param  array<string, mixed>|null  $schedule
     */
    public function closesAt(?array $schedule, CarbonInterface $moment, string $timezone): ?string
    {
        $interval = ShopSchedule::intervalAt($schedule, $moment, $timezone);

        if ($interval === null) {
            return null;
        }

        [$start, $end] = $interval;
        $now = CarbonImmutable::instance($moment)->setTimezone($timezone);
        $latest = $now->addDays(8);
        $earliest = $now->subDays(8);

        while ($end->lessThan($latest) && ($next = ShopSchedule::intervalAt($schedule, $end, $timezone)) !== null && $next[1]->greaterThan($end)) {
            $end = $next[1];
        }

        while ($start->greaterThan($earliest) && ($previous = ShopSchedule::intervalAt($schedule, $start->subMinute(), $timezone)) !== null && $previous[0]->lessThan($start)) {
            $start = $previous[0];
        }

        return ! $end->lessThan($latest) || $start->diffInMinutes($end) >= 1440 ? '24h' : $end->format('H:i');
    }

    /**
     * The whole schedule in words, such as "Every day 10:00–22:00".
     *
     * @param  array<string, mixed>|null  $schedule
     */
    public function describe(?array $schedule): string
    {
        return ShopSchedule::describe($schedule);
    }

    /**
     * Joins intervals where one closes as the next opens, so 00:00–12:00 and
     * 12:00–00:00 read as one day round the clock.
     *
     * @param  list<array{opens: string, closes: string}>  $intervals
     * @return list<array{opens: string, closes: string}>
     */
    private function joinTouching(array $intervals): array
    {
        $joined = [];

        foreach ($intervals as $interval) {
            $last = $joined === [] ? null : $joined[count($joined) - 1];

            if ($last !== null && $last['opens'] < $last['closes'] && $last['closes'] === $interval['opens']) {
                $joined[count($joined) - 1]['closes'] = $interval['closes'];

                continue;
            }

            $joined[] = $interval;
        }

        return $joined;
    }

    /**
     * @param  array{opens: string, closes: string}  $interval
     */
    private function formatInterval(array $interval): string
    {
        return match (true) {
            $interval['opens'] === $interval['closes'] => __('Open 24 hours'),
            $interval['closes'] < $interval['opens'] => $interval['opens'].' – '.$interval['closes'].' (+1)',
            default => $interval['opens'].' – '.$interval['closes'],
        };
    }
}

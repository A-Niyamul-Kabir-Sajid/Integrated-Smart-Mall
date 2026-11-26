<?php

namespace App\Modules\MallShopDirectory\Services;

/**
 * Reads the simple forms of OpenStreetMap's opening_hours tag into the weekly
 * intervals ShopService::setOpeningHours() takes (ISM-190). Understood:
 * "24/7"; rules separated by ";", each with optional days ("Mo-Fr", "Sa,Su",
 * "Mo-Th,Sa") and times ("10:00-22:00", "10:00-14:00,16:00-21:00", times
 * past midnight such as "18:00-02:00") or "off"/"closed". A later rule
 * replaces the days it names, as in OpenStreetMap. Anything else (public
 * holidays, months, sunrise …) gives null, so nothing wrong is stored.
 */
class OsmOpeningHours
{
    private const DAYS = ['Mo' => 1, 'Tu' => 2, 'We' => 3, 'Th' => 4, 'Fr' => 5, 'Sa' => 6, 'Su' => 7];

    /**
     * @return list<array{weekday: int, opens_at: string, closes_at: string, closes_next_day: bool}>|null
     */
    public static function parse(?string $value): ?array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if ($value === '24/7') {
            return array_map(fn (int $day): array => ['weekday' => $day, 'opens_at' => '00:00', 'closes_at' => '00:00', 'closes_next_day' => true], range(1, 7));
        }

        /** @var array<int, list<array{weekday: int, opens_at: string, closes_at: string, closes_next_day: bool}>> $week */
        $week = [];
        foreach (array_filter(array_map('trim', explode(';', $value)), fn (string $rule): bool => $rule !== '') as $rule) {
            if (preg_match('/^(?:(?<days>[A-Z][a-z](?:-[A-Z][a-z])?(?:,[A-Z][a-z](?:-[A-Z][a-z])?)*)\s+)?(?<times>.+)$/', $rule, $parts) !== 1) {
                return null;
            }
            $days = $parts['days'] === '' ? range(1, 7) : self::days($parts['days']);
            $times = trim($parts['times']);
            if ($days === null) {
                return null;
            }
            if (in_array(strtolower($times), ['off', 'closed'], true)) {
                foreach ($days as $day) {
                    $week[$day] = [];
                }

                continue;
            }
            $intervals = [];
            foreach (explode(',', $times) as $span) {
                if (preg_match('/^\s*([01]?\d|2[0-4]):([0-5]\d)\s*-\s*([01]?\d|2[0-4]):([0-5]\d)\+?\s*$/', $span, $time) !== 1) {
                    return null;
                }
                $opens = ((int) $time[1]) * 60 + (int) $time[2];
                $closes = ((int) $time[3]) * 60 + (int) $time[4];
                if ($opens >= 1440) {
                    return null;
                }
                $intervals[] = [$opens, $closes];
            }
            foreach ($days as $day) {
                $week[$day] = array_map(fn (array $interval): array => [
                    'weekday' => $day,
                    'opens_at' => self::clock($interval[0]),
                    'closes_at' => self::clock($interval[1] % 1440),
                    'closes_next_day' => $interval[1] <= $interval[0] || $interval[1] >= 1440,
                ], $intervals);
            }
        }
        ksort($week);

        return array_values(array_merge(...array_values($week ?: [[]])));
    }

    /**
     * @return list<int>|null
     */
    private static function days(string $text): ?array
    {
        $days = [];
        foreach (explode(',', $text) as $part) {
            [$from, $to] = array_pad(explode('-', $part), 2, null);
            if (! isset(self::DAYS[$from]) || ($to !== null && ! isset(self::DAYS[$to]))) {
                return null;
            }
            $start = self::DAYS[$from];
            $end = $to === null ? $start : self::DAYS[$to];
            for ($day = $start, $count = 0; $count < 7; $day = $day % 7 + 1, $count++) {
                $days[] = $day;
                if ($day === $end) {
                    break;
                }
            }
        }

        return array_values(array_unique($days));
    }

    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}

<?php

namespace Tests\Feature;

use App\Services\Availability;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The opening-hours rules of signs, advertisements, doors and facilities.
 * Moments are given in UTC and read in Asia/Dhaka (UTC+6, no summer time).
 */
class AvailabilityTest extends TestCase
{
    private const ZONE = 'Asia/Dhaka';

    /**
     * A moment written in Dhaka time.
     */
    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, self::ZONE)->utc();
    }

    public function test_schedules_are_stored_in_one_form(): void
    {
        $this->assertNull(Availability::normaliseSchedule(null));
        $this->assertNull(Availability::normaliseSchedule(['type' => 'always', 'opens' => '10:00']));
        $this->assertSame(['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'], Availability::normaliseSchedule(['type' => 'daily', 'opens' => '10:00:00', 'closes' => '22:00', 'days' => [1]]));
        $this->assertSame(['type' => 'weekly', 'days' => [0, 5, 6], 'opens' => '15:00', 'closes' => '23:00'], Availability::normaliseSchedule(['type' => 'weekly', 'days' => ['6', 5, 0, 5], 'opens' => '15:00', 'closes' => '23:00']));
        $this->assertSame(['type' => 'per_day', 'hours' => ['1' => ['opens' => '09:00', 'closes' => '17:00'], '5' => ['opens' => '14:00', 'closes' => '22:00']]],
            Availability::normaliseSchedule(['type' => 'per_day', 'hours' => [5 => ['opens' => '14:00', 'closes' => '22:00'], 1 => ['opens' => '09:00', 'closes' => '17:00']]]));
        $this->assertSame(['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00'], Availability::normaliseSchedule(['type' => 'once', 'start' => '2026-12-10T09:00:00', 'end' => '2026-12-20T21:00']));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function badSchedules(): array
    {
        return [
            'not an object' => ['daily'],
            'unknown type' => [['type' => 'monthly']],
            'no closing time' => [['type' => 'daily', 'opens' => '10:00']],
            'bad time' => [['type' => 'daily', 'opens' => '25:00', 'closes' => '22:00']],
            'same times' => [['type' => 'daily', 'opens' => '10:00', 'closes' => '10:00']],
            'no days' => [['type' => 'weekly', 'days' => [], 'opens' => '10:00', 'closes' => '22:00']],
            'day 7' => [['type' => 'weekly', 'days' => [7], 'opens' => '10:00', 'closes' => '22:00']],
            'no day hours' => [['type' => 'per_day', 'hours' => []]],
            'end before start' => [['type' => 'once', 'start' => '2026-12-20T09:00', 'end' => '2026-12-10T09:00']],
            'not a date' => [['type' => 'once', 'start' => 'tomorrow', 'end' => '2026-12-10T09:00']],
        ];
    }

    #[DataProvider('badSchedules')]
    public function test_a_wrong_schedule_is_refused(mixed $schedule): void
    {
        $this->expectException(InvalidArgumentException::class);
        Availability::normaliseSchedule($schedule);
    }

    public function test_every_day_hours_are_read_in_the_malls_time_zone(): void
    {
        $daily = ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'];

        $this->assertTrue(Availability::isOpenAt(null, $this->at('2026-12-07 03:00'), self::ZONE), 'always on');
        $this->assertFalse(Availability::isOpenAt($daily, $this->at('2026-12-07 09:59'), self::ZONE));
        $this->assertTrue(Availability::isOpenAt($daily, $this->at('2026-12-07 10:00'), self::ZONE));
        $this->assertTrue(Availability::isOpenAt($daily, CarbonImmutable::parse('2026-12-07 04:00', 'UTC'), self::ZONE), '04:00 UTC is 10:00 in Dhaka');
        $this->assertFalse(Availability::isOpenAt($daily, CarbonImmutable::parse('2026-12-07 04:00', 'UTC'), 'UTC'), 'but not in UTC');
        $this->assertFalse(Availability::isOpenAt($daily, $this->at('2026-12-07 22:00'), self::ZONE), 'closing time is no longer open');
    }

    public function test_weekly_and_per_day_hours_and_hours_past_midnight(): void
    {
        // 2026-12-11 is a Friday (5), 2026-12-12 a Saturday (6).
        $weekendNights = ['type' => 'weekly', 'days' => [5], 'opens' => '22:00', 'closes' => '02:00'];
        $this->assertTrue(Availability::isOpenAt($weekendNights, $this->at('2026-12-11 23:30'), self::ZONE));
        $this->assertTrue(Availability::isOpenAt($weekendNights, $this->at('2026-12-12 01:30'), self::ZONE), 'Friday night runs into Saturday');
        $this->assertFalse(Availability::isOpenAt($weekendNights, $this->at('2026-12-12 02:00'), self::ZONE));
        $this->assertFalse(Availability::isOpenAt($weekendNights, $this->at('2026-12-12 23:30'), self::ZONE), 'Saturday is not a chosen day');
        $this->assertFalse(Availability::isOpenAt($weekendNights, $this->at('2026-12-11 01:30'), self::ZONE), 'Thursday night is not chosen');

        $perDay = ['type' => 'per_day', 'hours' => ['1' => ['opens' => '09:00', 'closes' => '17:00'], '5' => ['opens' => '14:00', 'closes' => '22:00']]];
        $this->assertTrue(Availability::isOpenAt($perDay, $this->at('2026-12-07 09:30'), self::ZONE), 'Monday morning');
        $this->assertFalse(Availability::isOpenAt($perDay, $this->at('2026-12-11 09:30'), self::ZONE), 'Friday opens at 14:00');
        $this->assertTrue(Availability::isOpenAt($perDay, $this->at('2026-12-11 21:59'), self::ZONE));
        $this->assertFalse(Availability::isOpenAt($perDay, $this->at('2026-12-08 12:00'), self::ZONE), 'Tuesday has no hours');
    }

    public function test_one_time_runs_from_its_start_to_its_end(): void
    {
        $once = ['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00'];

        $this->assertFalse(Availability::isOpenAt($once, $this->at('2026-12-10 08:59'), self::ZONE));
        $this->assertTrue(Availability::isOpenAt($once, $this->at('2026-12-10 09:00'), self::ZONE));
        $this->assertTrue(Availability::isOpenAt($once, $this->at('2026-12-15 03:00'), self::ZONE));
        $this->assertFalse(Availability::isOpenAt($once, $this->at('2026-12-20 21:00'), self::ZONE));
    }

    public function test_hours_in_words(): void
    {
        $this->assertSame('Always on', Availability::describe(null));
        $this->assertSame('Every day 10:00–22:00', Availability::describe(['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00']));
        $this->assertSame('Fri, Sat 15:00–23:00', Availability::describe(['type' => 'weekly', 'days' => [5, 6], 'opens' => '15:00', 'closes' => '23:00']));
        $this->assertSame('Mon 09:00–17:00 · Fri 14:00–22:00', Availability::describe(['type' => 'per_day', 'hours' => ['1' => ['opens' => '09:00', 'closes' => '17:00'], '5' => ['opens' => '14:00', 'closes' => '22:00']]]));
        $this->assertSame('2026-12-10 09:00 – 2026-12-20 21:00', Availability::describe(['type' => 'once', 'start' => '2026-12-10T09:00', 'end' => '2026-12-20T21:00']));
    }
}

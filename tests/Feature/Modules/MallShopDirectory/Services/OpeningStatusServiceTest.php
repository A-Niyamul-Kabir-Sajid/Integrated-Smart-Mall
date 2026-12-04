<?php

namespace Tests\Feature\Modules\MallShopDirectory\Services;

use App\Modules\MallShopDirectory\Services\OpeningStatusService;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OpeningStatusServiceTest extends TestCase
{
    /**
     * Weekly intervals in the earlier form (ISO weekday, interval number, opens, closes, closes
     * the next day), converted to the shared schedule the way saved hours were (ISM-197).
     *
     * @param  list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>  $rows
     * @return array<string, mixed>|null
     */
    private function hours(array $rows): ?array
    {
        return ShopSchedule::normalise(ShopSchedule::fromWeeklyIntervals(array_map(fn (array $row): array => [
            'weekday' => $row[0], 'opens_at' => $row[2], 'closes_at' => $row[3], 'closes_next_day' => $row[4],
        ], $rows)));
    }

    /**
     * Moments are given in Asia/Dhaka local time; 2026-11-02 is a Monday.
     *
     * @return array<string, array{0: list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>, 1: string, 2: bool}>
     */
    public static function moments(): array
    {
        $daily = [[1, 1, '10:00', '21:00', false]];
        $split = [[1, 1, '11:00', '15:00', false], [1, 2, '17:00', '23:30', false]];
        $lateNight = [[1, 1, '18:00', '02:00', true]];
        $allDay = [[1, 1, '00:00', '00:00', true]];
        $sundayNight = [[7, 1, '22:00', '03:00', true]];

        return [
            'inside a daily interval' => [$daily, '2026-11-02 12:00', true],
            'at closing time is closed' => [$daily, '2026-11-02 21:00', false],
            'before opening' => [$daily, '2026-11-02 09:59', false],
            'gap between split intervals' => [$split, '2026-11-02 16:00', false],
            'second split interval' => [$split, '2026-11-02 18:00', true],
            'overnight, before midnight' => [$lateNight, '2026-11-02 23:00', true],
            'overnight, after midnight next day' => [$lateNight, '2026-11-03 01:30', true],
            'overnight, after it closed' => [$lateNight, '2026-11-03 02:00', false],
            'twenty-four hours' => [$allDay, '2026-11-02 04:00', true],
            'twenty-four hours ends at the next midnight' => [$allDay, '2026-11-03 00:30', false],
            'twenty-four hours from 03:00 reaches the next morning' => [[[1, 1, '03:00', '03:00', true]], '2026-11-03 02:59', true],
            'sunday night wraps to monday' => [$sundayNight, '2026-11-02 02:00', true],
            'no interval that day means closed' => [$daily, '2026-11-03 12:00', false],
        ];
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>  $rows
     */
    #[DataProvider('moments')]
    public function test_decides_whether_a_shop_is_open_in_the_mall_timezone(array $rows, string $localMoment, bool $expected): void
    {
        $moment = CarbonImmutable::parse($localMoment, 'Asia/Dhaka')->utc();

        $this->assertSame($expected, (new OpeningStatusService)->isOpenAt($this->hours($rows), $moment, 'Asia/Dhaka'));
    }

    /**
     * @return array<string, array{0: list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>, 1: string, 2: string|null}>
     */
    public static function closingTimes(): array
    {
        $split = [[1, 1, '11:00', '15:00', false], [1, 2, '17:00', '23:30', false]];
        $lateNight = [[1, 1, '18:00', '02:00', true]];

        return [
            'inside a daily interval' => [[[1, 1, '10:00', '21:00', false]], '2026-11-02 12:00', '21:00'],
            'closed after closing time' => [[[1, 1, '10:00', '21:00', false]], '2026-11-02 21:00', null],
            'first split interval' => [$split, '2026-11-02 12:00', '15:00'],
            'second split interval' => [$split, '2026-11-02 18:00', '23:30'],
            'gap between split intervals' => [$split, '2026-11-02 16:00', null],
            'overnight, before midnight' => [$lateNight, '2026-11-02 23:00', '02:00'],
            'overnight, after midnight next day' => [$lateNight, '2026-11-03 01:30', '02:00'],
            'round the clock' => [[[1, 1, '00:00', '00:00', true]], '2026-11-02 04:00', '24h'],
            'round the clock ends at the next midnight' => [[[1, 1, '00:00', '00:00', true]], '2026-11-03 00:30', null],
        ];
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>  $rows
     */
    #[DataProvider('closingTimes')]
    public function test_tells_when_an_open_shop_closes_in_the_mall_timezone(array $rows, string $localMoment, ?string $expected): void
    {
        $moment = CarbonImmutable::parse($localMoment, 'Asia/Dhaka')->utc();

        $this->assertSame($expected, (new OpeningStatusService)->closesAt($this->hours($rows), $moment, 'Asia/Dhaka'));
    }

    public function test_weekly_schedule_formats_split_overnight_and_all_day_intervals(): void
    {
        $schedule = (new OpeningStatusService)->weeklySchedule($this->hours([
            [1, 2, '17:00', '23:30', false], [1, 1, '11:00', '15:00', false],
            [4, 1, '18:00', '02:00', true],
            [6, 1, '00:00', '00:00', true],
        ]));

        $this->assertSame(['11:00 – 15:00', '17:00 – 23:30'], $schedule[1]);
        $this->assertSame(['18:00 – 02:00 (+1)'], $schedule[4]);
        $this->assertSame(['Open 24 hours'], $schedule[6]);
        $this->assertSame([], $schedule[2]);
    }

    public function test_always_open_one_time_and_no_hours_read_as_the_shared_format_says(): void
    {
        $service = new OpeningStatusService;
        $mondayNoon = CarbonImmutable::parse('2026-11-02 12:00', 'Asia/Dhaka');
        $always = ['type' => 'always'];
        $once = ['type' => 'once', 'start' => '2026-11-02T10:00', 'end' => '2026-11-02T18:00'];

        $this->assertTrue($service->isOpenAt($always, $mondayNoon, 'Asia/Dhaka'));
        $this->assertSame('24h', $service->closesAt($always, $mondayNoon, 'Asia/Dhaka'));
        $this->assertSame(['Open 24 hours'], $service->weeklySchedule($always)[3]);

        $this->assertTrue($service->isOpenAt($once, $mondayNoon, 'Asia/Dhaka'));
        $this->assertFalse($service->isOpenAt($once, $mondayNoon->addDay(), 'Asia/Dhaka'));
        $this->assertSame('18:00', $service->closesAt($once, $mondayNoon, 'Asia/Dhaka'));
        $this->assertSame([], $service->weeklySchedule($once)[1]);
        $this->assertSame('Only 2026-11-02 10:00 – 2026-11-02 18:00', $service->describe($once));

        $this->assertFalse($service->isOpenAt(null, $mondayNoon, 'Asia/Dhaka'));
        $this->assertNull($service->closesAt(null, $mondayNoon, 'Asia/Dhaka'));
        $this->assertSame([], $service->weeklySchedule(null)[1]);
        $this->assertSame('Closed (no opening hours)', $service->describe(null));
    }

    public function test_touching_intervals_read_as_one_stretch(): void
    {
        $service = new OpeningStatusService;
        $lunchThenLate = ['type' => 'daily', 'intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '15:00', 'closes' => '01:00']]];
        $fromThreeRoundTheClock = $this->hours([[1, 1, '03:00', '03:00', true]]);

        $this->assertSame('01:00', $service->closesAt($lunchThenLate, CarbonImmutable::parse('2026-11-02 12:00', 'Asia/Dhaka'), 'Asia/Dhaka'));
        $this->assertSame(['11:00 – 01:00 (+1)'], $service->weeklySchedule($lunchThenLate)[1]);
        $this->assertSame('24h', $service->closesAt($fromThreeRoundTheClock, CarbonImmutable::parse('2026-11-02 23:00', 'Asia/Dhaka'), 'Asia/Dhaka'));
        $this->assertSame(['Open 24 hours'], $service->weeklySchedule($fromThreeRoundTheClock)[1]);
    }
}

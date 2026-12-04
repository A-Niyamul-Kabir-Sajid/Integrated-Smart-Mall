<?php

namespace Tests\Feature\Modules\MallShopDirectory\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ISM-197, D-032: the opening schedule the Smart Mall app and the map service
 * share. Every case of map-service/tests/Fixtures/schedule-contract.json is
 * accepted or refused as the file says and is open or closed at its local
 * times, exactly as in the map service (its tests/Unit/ScheduleContractTest.php).
 */
class ShopScheduleTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function contractCases(): array
    {
        $contract = json_decode((string) file_get_contents(dirname(__DIR__, 5).'/map-service/tests/Fixtures/schedule-contract.json'), true, flags: JSON_THROW_ON_ERROR);

        return collect($contract['cases'])->mapWithKeys(fn (array $case): array => [$case['name'] => [$case, $contract['time_zone']]])->all();
    }

    /**
     * @param  array{name: string, schedule: array<string, mixed>, valid: bool, error?: string, open?: array<string, bool>}  $case
     */
    #[DataProvider('contractCases')]
    public function test_the_app_reads_the_shared_schedule_as_the_contract_says(array $case, string $timeZone): void
    {
        if (! $case['valid']) {
            try {
                ShopSchedule::normalise($case['schedule']);
                $this->fail("“{$case['name']}” must be refused.");
            } catch (BusinessRuleViolation $error) {
                $this->assertSame('opening_schedule.invalid', $error->rule);
                $this->assertStringContainsString($case['error'], $error->getMessage());
            }

            return;
        }

        $schedule = ShopSchedule::normalise($case['schedule']);

        foreach ($case['open'] as $local => $open) {
            $moment = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $local, $timeZone);
            $this->assertSame($open, ShopSchedule::isOpenAt($schedule, $moment, $timeZone), "“{$case['name']}” at {$local}");
        }
    }

    public function test_no_schedule_is_closed_and_always_is_kept_as_a_type(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 12:00', 'Asia/Dhaka');

        $this->assertNull(ShopSchedule::normalise(null));
        $this->assertFalse(ShopSchedule::isOpenAt(null, $now, 'Asia/Dhaka'));
        $this->assertSame(['type' => 'always'], ShopSchedule::normalise(['type' => 'always']));
        $this->assertSame(['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'], ShopSchedule::normalise(['type' => 'daily', 'intervals' => [['opens' => '10:00', 'closes' => '22:00:00']]]));
        $this->assertSame('Every day 11:00–15:00, 17:00–23:30', ShopSchedule::describe(ShopSchedule::normalise(['type' => 'daily', 'intervals' => [['opens' => '17:00', 'closes' => '23:30'], ['opens' => '11:00', 'closes' => '15:00']]])));
    }

    /**
     * Weekly hours saved before ISM-197 (ISO weekday 1 Monday … 7 Sunday) and the shared schedule they become.
     *
     * @return array<string, array{0: list<array{weekday: int, opens_at: string, closes_at: string, closes_next_day?: bool}>, 1: array<string, mixed>|null}>
     */
    public static function savedWeeklyHours(): array
    {
        $everyDay = fn (string $opens, string $closes, bool $nextDay = false): array => array_map(
            fn (int $weekday): array => ['weekday' => $weekday, 'opens_at' => $opens.':00', 'closes_at' => $closes.':00', 'closes_next_day' => $nextDay],
            range(1, 7),
        );

        return [
            'no hours stay closed' => [[], null],
            'every day round the clock from midnight is always open' => [$everyDay('00:00', '00:00', true), ['type' => 'always']],
            'the same hours every day' => [$everyDay('10:00', '22:00'), ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00']],
            'the same hours on some days, Sunday as day 0' => [[
                ['weekday' => 7, 'opens_at' => '15:00', 'closes_at' => '23:00'],
                ['weekday' => 5, 'opens_at' => '15:00', 'closes_at' => '23:00'],
            ], ['type' => 'weekly', 'days' => [0, 5], 'opens' => '15:00', 'closes' => '23:00']],
            'different days with a break and a late night' => [[
                ['weekday' => 1, 'opens_at' => '17:00', 'closes_at' => '23:30'],
                ['weekday' => 1, 'opens_at' => '11:00', 'closes_at' => '15:00'],
                ['weekday' => 5, 'opens_at' => '18:00', 'closes_at' => '02:00', 'closes_next_day' => true],
            ], ['type' => 'per_day', 'hours' => [
                '1' => ['intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '17:00', 'closes' => '23:30']]],
                '5' => ['opens' => '18:00', 'closes' => '02:00'],
            ]]],
            'one day round the clock from midnight' => [[
                ['weekday' => 6, 'opens_at' => '00:00', 'closes_at' => '00:00', 'closes_next_day' => true],
            ], ['type' => 'weekly', 'days' => [6], 'intervals' => [['opens' => '00:00', 'closes' => '12:00'], ['opens' => '12:00', 'closes' => '00:00']]]],
            'more than a day, into the next morning' => [[
                ['weekday' => 2, 'opens_at' => '10:00', 'closes_at' => '12:00', 'closes_next_day' => true],
            ], ['type' => 'weekly', 'days' => [2], 'intervals' => [['opens' => '10:00', 'closes' => '18:00'], ['opens' => '18:00', 'closes' => '12:00']]]],
        ];
    }

    /**
     * @param  list<array{weekday: int, opens_at: string, closes_at: string, closes_next_day?: bool}>  $intervals
     * @param  array<string, mixed>|null  $expected
     */
    #[DataProvider('savedWeeklyHours')]
    public function test_saved_weekly_hours_become_a_valid_shared_schedule(array $intervals, ?array $expected): void
    {
        $schedule = ShopSchedule::fromWeeklyIntervals($intervals);

        $this->assertSame($expected, $schedule);
        $this->assertSame($expected, ShopSchedule::normalise($schedule));
    }

    public function test_converted_hours_are_open_at_the_same_times_as_before(): void
    {
        $schedule = ShopSchedule::fromWeeklyIntervals([
            ['weekday' => 2, 'opens_at' => '10:00', 'closes_at' => '12:00', 'closes_next_day' => true],
            ['weekday' => 7, 'opens_at' => '22:00', 'closes_at' => '03:00', 'closes_next_day' => true],
        ]);
        $at = fn (string $local): bool => ShopSchedule::isOpenAt($schedule, CarbonImmutable::parse($local, 'Asia/Dhaka'), 'Asia/Dhaka');

        // 2026-12-08 is a Tuesday: open from 10:00 until 12:00 on Wednesday.
        $this->assertFalse($at('2026-12-08 09:59'));
        $this->assertTrue($at('2026-12-08 10:00'));
        $this->assertTrue($at('2026-12-08 23:59'));
        $this->assertTrue($at('2026-12-09 11:59'));
        $this->assertFalse($at('2026-12-09 12:00'));
        // Sunday night runs into Monday morning.
        $this->assertTrue($at('2026-12-14 02:59'));
        $this->assertFalse($at('2026-12-14 03:00'));
    }
}

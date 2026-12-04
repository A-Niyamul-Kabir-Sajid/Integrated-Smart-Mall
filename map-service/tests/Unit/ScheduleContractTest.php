<?php

namespace Tests\Unit;

use App\Services\Availability;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ISM-197, D-032: the opening schedules the map service and the Smart Mall
 * app share. Every case of tests/Fixtures/schedule-contract.json is accepted
 * or refused as the file says and is open or closed at its local times; the
 * Smart Mall app runs the same file.
 */
class ScheduleContractTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function cases(): array
    {
        $contract = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/schedule-contract.json'), true, flags: JSON_THROW_ON_ERROR);

        return collect($contract['cases'])->mapWithKeys(fn (array $case): array => [$case['name'] => [$case, $contract['time_zone']]])->all();
    }

    /**
     * @param  array{name: string, schedule: array<string, mixed>, valid: bool, error?: string, open?: array<string, bool>}  $case
     */
    #[DataProvider('cases')]
    public function test_the_map_service_reads_the_shared_schedule_as_the_contract_says(array $case, string $timeZone): void
    {
        if (! $case['valid']) {
            try {
                Availability::normaliseSchedule($case['schedule']);
                $this->fail("“{$case['name']}” must be refused.");
            } catch (InvalidArgumentException $error) {
                $this->assertStringContainsString($case['error'], $error->getMessage());
            }

            return;
        }

        // The map stores "always" as no schedule; a shop keeps it as {type: always} (ShopDirectory).
        $schedule = Availability::normaliseSchedule($case['schedule']) ?? ['type' => 'always'];
        foreach ($case['open'] as $local => $open) {
            $moment = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $local, $timeZone);
            $this->assertSame($open, Availability::isOpenAt($schedule, $moment, $timeZone), "“{$case['name']}” at {$local}");
        }
        $this->assertNotSame('', Availability::describe($schedule));
    }

    public function test_one_interval_is_kept_as_before_and_several_are_sorted(): void
    {
        $this->assertSame(['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'], Availability::normaliseSchedule(['type' => 'daily', 'intervals' => [['opens' => '10:00', 'closes' => '22:00']]]));
        $this->assertSame(
            ['type' => 'per_day', 'hours' => ['1' => ['intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '17:00', 'closes' => '23:30']]]]],
            Availability::normaliseSchedule(['type' => 'per_day', 'hours' => ['1' => ['intervals' => [['opens' => '17:00', 'closes' => '23:30'], ['opens' => '11:00', 'closes' => '15:00']]]]]),
        );
        $this->assertSame('Every day 11:00–15:00, 17:00–23:30', Availability::describe(Availability::normaliseSchedule(['type' => 'daily', 'intervals' => [['opens' => '17:00', 'closes' => '23:30'], ['opens' => '11:00', 'closes' => '15:00']]])));
        $this->assertSame('Always on', Availability::describe(['type' => 'always']));
    }
}

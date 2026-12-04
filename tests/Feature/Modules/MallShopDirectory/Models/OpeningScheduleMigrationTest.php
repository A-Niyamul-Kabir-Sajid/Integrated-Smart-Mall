<?php

namespace Tests\Feature\Modules\MallShopDirectory\Models;

use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopOpeningHour;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ISM-197, D-032: the migration that gives shops one opening schedule converts
 * the weekly hours saved before it, keeps the old rows, and leaves shops
 * without hours closed.
 */
class OpeningScheduleMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_055235_add_opening_schedule_to_shops_table.php');
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string, 3: string, 4: bool}>  $rows  weekday, interval number, opens, closes, closes the next day
     */
    private function savedHours(Shop $shop, array $rows): void
    {
        ShopOpeningHour::query()->insert(array_map(fn (array $row): array => [
            'shop_id' => $shop->getKey(), 'weekday' => $row[0], 'interval_no' => $row[1], 'opens_at' => $row[2], 'closes_at' => $row[3], 'closes_next_day' => $row[4],
        ], $rows));
    }

    public function test_saved_weekly_hours_are_converted_and_kept(): void
    {
        $cafe = Shop::factory()->create();
        $pharmacy = Shop::factory()->create();
        $bar = Shop::factory()->create();
        $books = Shop::factory()->create();
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('shops', 'opening_schedule'));

        $this->savedHours($cafe, array_map(fn (int $weekday): array => [$weekday, 1, '08:00:00', '23:00:00', false], range(1, 7)));
        $this->savedHours($pharmacy, array_map(fn (int $weekday): array => [$weekday, 1, '00:00:00', '00:00:00', true], range(1, 7)));
        $this->savedHours($bar, [[1, 2, '17:00:00', '23:30:00', false], [1, 1, '11:00:00', '15:00:00', false], [5, 1, '18:00:00', '02:00:00', true]]);

        $migration->up();

        $this->assertSame(['type' => 'daily', 'opens' => '08:00', 'closes' => '23:00'], $cafe->refresh()->opening_schedule);
        $this->assertSame(['type' => 'always'], $pharmacy->refresh()->opening_schedule);
        $this->assertSame(['type' => 'per_day', 'hours' => [
            '1' => ['intervals' => [['opens' => '11:00', 'closes' => '15:00'], ['opens' => '17:00', 'closes' => '23:30']]],
            '5' => ['opens' => '18:00', 'closes' => '02:00'],
        ]], $bar->refresh()->opening_schedule);
        $this->assertNull($books->refresh()->opening_schedule);
        $this->assertSame(1, $bar->directory_version);
        $this->assertSame(17, ShopOpeningHour::query()->count());
    }
}

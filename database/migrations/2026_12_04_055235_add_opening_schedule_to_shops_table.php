<?php

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ISM-197, decision D-032: a shop's opening hours move to one schedule in
 * the format the map service shares (ShopSchedule): always, once, daily,
 * weekly or per_day, up to four intervals a day, null for no hours (closed).
 * directory_version grows with every change the map service is sent, so an
 * older update arriving late never overwrites a newer one.
 *
 * Saved weekly hours are converted (ShopSchedule::fromWeeklyIntervals): every
 * day round the clock from midnight becomes always open, days with the same
 * hours become daily or weekly, others per_day, and an interval of 24 hours
 * or more becomes two touching intervals. A shop without hours stays closed.
 * shop_opening_hours is kept, unchanged, as the record of the earlier hours;
 * the app no longer reads or writes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->json('opening_schedule')->nullable()->after('contact_phone');
            $table->unsignedBigInteger('directory_version')->default(1)->after('opening_schedule');
        });

        DB::table('shop_opening_hours')
            ->orderBy('shop_id')
            ->orderBy('weekday')
            ->orderBy('interval_no')
            ->get()
            ->groupBy('shop_id')
            ->each(function ($rows, string $shopId): void {
                $intervals = $rows->map(fn (object $row): array => [
                    'weekday' => (int) $row->weekday,
                    'opens_at' => (string) $row->opens_at,
                    'closes_at' => (string) $row->closes_at,
                    'closes_next_day' => (bool) $row->closes_next_day,
                ]);

                try {
                    $schedule = ShopSchedule::normalise(ShopSchedule::fromWeeklyIntervals($intervals));
                } catch (BusinessRuleViolation $error) {
                    Log::warning("The opening hours of shop {$shopId} could not be converted and are left in shop_opening_hours: {$error->getMessage()}");

                    return;
                }

                DB::table('shops')->where('shop_id', $shopId)->update(['opening_schedule' => json_encode($schedule)]);
            });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['opening_schedule', 'directory_version']);
        });
    }
};

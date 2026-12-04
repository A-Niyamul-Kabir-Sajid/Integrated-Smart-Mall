<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A shop entrance added in the 3D editor may have no unit code (ISM-197):
     * it is unassigned, or assigned to a synced shop. Entrances that have a
     * code keep it, and unit:<code> routes keep finding them.
     */
    public function up(): void
    {
        $partial = in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true);
        if ($partial) {
            DB::statement('DROP INDEX IF EXISTS map_shop_entrances_one_primary');
        }
        Schema::table('map_shop_entrances', function (Blueprint $table) {
            $table->string('unit_code', 40)->nullable()->change();
        });
        if ($partial) {
            DB::statement('CREATE UNIQUE INDEX map_shop_entrances_one_primary ON map_shop_entrances (mall_map_id, unit_code) WHERE is_primary');
        }
    }

    /**
     * Entrances without a code are removed: the graph is rebuilt from the
     * package and the points on the next edit.
     */
    public function down(): void
    {
        DB::table('map_shop_entrances')->whereNull('unit_code')->delete();
        $partial = in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true);
        if ($partial) {
            DB::statement('DROP INDEX IF EXISTS map_shop_entrances_one_primary');
        }
        Schema::table('map_shop_entrances', function (Blueprint $table) {
            $table->string('unit_code', 40)->nullable(false)->change();
        });
        if ($partial) {
            DB::statement('CREATE UNIQUE INDEX map_shop_entrances_one_primary ON map_shop_entrances (mall_map_id, unit_code) WHERE is_primary');
        }
    }
};

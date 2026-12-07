<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link a shop sign annotation to a synced Smart Mall shop (map_shops) while
     * keeping unit_code for the specific chosen unit or a provisional/manual
     * code. Deleting a shop copy leaves the sign intact.
     */
    public function up(): void
    {
        Schema::table('annotations', function (Blueprint $table) {
            $table->foreignId('map_shop_id')->nullable()->after('map_display_id')->constrained('map_shops')->nullOnDelete();
            $table->index(['mall_map_id', 'map_shop_id']);
        });
    }

    public function down(): void
    {
        Schema::table('annotations', function (Blueprint $table) {
            $table->dropIndex(['mall_map_id', 'map_shop_id']);
            $table->dropConstrainedForeignId('map_shop_id');
        });
    }
};

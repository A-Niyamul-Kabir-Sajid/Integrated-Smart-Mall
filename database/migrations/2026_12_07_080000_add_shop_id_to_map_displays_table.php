<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('map_displays', function (Blueprint $table) {
            $table->foreignUuid('shop_id')->nullable()->after('mall_id')->constrained('shops', 'shop_id')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('map_displays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shop_id');
        });
    }
};

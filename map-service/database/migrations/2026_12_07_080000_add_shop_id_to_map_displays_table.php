<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('map_displays', function (Blueprint $table) {
            $table->string('shop_id', 64)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('map_displays', function (Blueprint $table) {
            $table->dropColumn('shop_id');
        });
    }
};

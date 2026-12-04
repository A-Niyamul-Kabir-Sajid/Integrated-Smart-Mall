<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The mall's time zone (an IANA name such as Asia/Dhaka) that opening hours
 * are read in. Empty: config('mapservice.timezone').
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};

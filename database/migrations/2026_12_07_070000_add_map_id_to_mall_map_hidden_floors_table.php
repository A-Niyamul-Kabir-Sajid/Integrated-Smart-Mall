<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scope hidden visitor-map floors to (mall_id, map_id, floor_code) so a mall
 * with multiple connected maps/buildings can hide a floor on one map without
 * affecting another map that shares the same floor code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mall_map_hidden_floors', function (Blueprint $table) {
            $table->string('map_id', 64)->default('')->after('mall_id');
            $table->dropUnique(['mall_id', 'floor_code']);
            $table->unique(['mall_id', 'map_id', 'floor_code']);
        });
    }

    public function down(): void
    {
        Schema::table('mall_map_hidden_floors', function (Blueprint $table) {
            $table->dropUnique(['mall_id', 'map_id', 'floor_code']);
            $table->dropColumn('map_id');
            $table->unique(['mall_id', 'floor_code']);
        });
    }
};

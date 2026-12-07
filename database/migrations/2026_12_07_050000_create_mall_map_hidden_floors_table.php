<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-mall hidden map floor settings owned by MapsNavigation.
 *
 * A row in this table marks one floor code as hidden from visitors on that
 * mall's indoor map (excluding it from 2D, 3D, routing, QR, and AR views).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mall_map_hidden_floors', function (Blueprint $table) {
            $table->uuid('hidden_floor_id')->primary();
            $table->foreignUuid('mall_id')->constrained('malls', 'mall_id')->cascadeOnDelete();
            $table->string('floor_code', 20);
            $table->foreignUuid('updated_by_user_id')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['mall_id', 'floor_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mall_map_hidden_floors');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hide and opening hours of a shop door or facility node, by node code, so
 * they stay when the graph is rebuilt and are copied into a new map version
 * of the same mall (App\Services\Availability).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('map_node_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->string('node_code', 80);
            $table->boolean('hidden')->default(false);
            $table->string('when_closed', 12)->default('hide');
            $table->json('schedule')->nullable();
            $table->timestamps();
            $table->unique(['mall_map_id', 'node_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('map_node_settings');
    }
};

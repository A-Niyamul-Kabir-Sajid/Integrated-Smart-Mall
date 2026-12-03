<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Names administrators give nodes of a map's navigation graph (ISM-114,
     * decision D-025), by node code. A name changes no route; it is kept when
     * the graph is rebuilt and copied into a new map version of the same mall.
     */
    public function up(): void
    {
        Schema::create('map_node_names', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->string('node_code', 80);
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['mall_map_id', 'node_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_node_names');
    }
};

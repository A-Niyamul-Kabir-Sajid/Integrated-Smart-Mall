<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Smart Mall app's facilities on the maps (ISM-94, D-033).
     *
     * - map_facilities: one row per mall and facility id: name, type, floor
     *   code, accessible, status, location note and the version taken.
     * - map_facility_attachments: a facility listed on a map.
     * - map_facility_links: the node a facility stands on, one per map, set
     *   only in the 3D editor. By node code, because a map's graph tables
     *   are rebuilt on every edit.
     */
    public function up(): void
    {
        Schema::create('map_facilities', function (Blueprint $table) {
            $table->id();
            $table->string('mall_id', 64);
            $table->string('facility_id', 64);
            $table->string('name', 160);
            $table->string('facility_type', 40);
            $table->string('floor_code', 40);
            $table->boolean('is_accessible')->default(false);
            $table->string('status', 30);
            $table->string('location_note', 500)->nullable();
            $table->unsignedBigInteger('synced_version')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['mall_id', 'facility_id']);
        });

        Schema::create('map_facility_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->foreignId('map_facility_id')->constrained('map_facilities')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['mall_map_id', 'map_facility_id']);
            $table->index('map_facility_id');
        });

        Schema::create('map_facility_links', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->foreignId('map_facility_id')->constrained('map_facilities')->cascadeOnDelete();
            $table->string('node_code', 80);
            $table->timestamps();
            $table->unique(['mall_map_id', 'map_facility_id']);
            $table->index(['mall_map_id', 'node_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_facility_links');
        Schema::dropIfExists('map_facility_attachments');
        Schema::dropIfExists('map_facilities');
    }
};

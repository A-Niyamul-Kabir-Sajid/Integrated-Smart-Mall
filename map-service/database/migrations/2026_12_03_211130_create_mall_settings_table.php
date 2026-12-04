<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings of a mall shared by every map of it, the maps imported later
 * too (ISM-196): the background colour of its printed QR codes. A mall is
 * known by its slug (mall_ref), as on mall_maps and checkpoints.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mall_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mall_ref', 100)->unique();
            $table->string('qr_background', 7)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mall_settings');
    }
};

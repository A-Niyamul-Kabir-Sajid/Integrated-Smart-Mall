<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ads and signs a mall shows on its indoor maps (ISM-198, decision D-033). A MallOwnerAdmin
 * table outside the ERD: mall administrators keep the content here (kind, text, second line,
 * picture, display schedule, hidden) and the map service places it in its 3D editor. A removed
 * display keeps its row (removed_at) and can no longer be edited. content_version grows with
 * every change, so the map service ignores an older update that arrives late.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_displays', function (Blueprint $table) {
            $table->uuid('display_id')->primary();
            $table->foreignUuid('mall_id')->constrained('malls', 'mall_id');
            $table->enum('kind', ['advertisement', 'shop_sign']);
            $table->string('text', 60);
            $table->string('subtitle', 80)->default('');
            $table->string('picture_path')->nullable();
            $table->json('schedule')->nullable();
            $table->boolean('hidden')->default(false);
            $table->unsignedInteger('content_version')->default(1);
            $table->timestampTz('removed_at')->nullable();
            $table->foreignUuid('created_by_user_id')->constrained('users', 'user_id');
            $table->timestampsTz();

            $table->index(['mall_id', 'removed_at'], 'map_displays_mall_removed_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_displays');
    }
};

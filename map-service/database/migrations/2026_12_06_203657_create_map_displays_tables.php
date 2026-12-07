<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Smart Mall app's ads and signs on the maps (ISM-198, D-033).
     *
     * - map_displays: one row per mall and display id: kind, text, second
     *   line, picture (stored once), schedule, hidden and the version taken.
     *   A removed display keeps its row (removed_at) so a late update cannot
     *   bring it back.
     * - map_display_attachments: a display listed on a map.
     * - annotations.map_display_id: the placement of a display on a map, at
     *   most one per map. Its content comes from the display.
     */
    public function up(): void
    {
        Schema::create('map_displays', function (Blueprint $table) {
            $table->id();
            $table->string('mall_id', 64);
            $table->string('display_id', 64);
            $table->string('kind', 20);
            $table->string('text', 60);
            $table->string('subtitle', 80)->default('');
            $table->string('picture_path')->nullable();
            $table->char('picture_sha256', 64)->nullable();
            $table->json('schedule')->nullable();
            $table->boolean('hidden')->default(false);
            $table->unsignedBigInteger('synced_version')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->unique(['mall_id', 'display_id']);
        });

        Schema::create('map_display_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->foreignId('map_display_id')->constrained('map_displays')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['mall_map_id', 'map_display_id']);
            $table->index('map_display_id');
        });

        Schema::table('annotations', function (Blueprint $table) {
            $table->foreignId('map_display_id')->nullable()->after('mall_map_id')->constrained('map_displays')->cascadeOnDelete();
            $table->unique(['mall_map_id', 'map_display_id']);
        });
    }

    public function down(): void
    {
        Schema::table('annotations', function (Blueprint $table) {
            $table->dropUnique(['mall_map_id', 'map_display_id']);
            $table->dropConstrainedForeignId('map_display_id');
        });
        Schema::dropIfExists('map_display_attachments');
        Schema::dropIfExists('map_displays');
    }
};

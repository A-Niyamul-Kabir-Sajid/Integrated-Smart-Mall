<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A record of the Smart Mall app (a shop, a facility or an ad or sign)
     * taken off a map on purpose (D-033). Registering the record again skips
     * that map; only an explicit attach removes the row.
     */
    public function up(): void
    {
        Schema::create('map_content_detachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->string('mall_id', 64);
            $table->string('kind', 20);
            $table->string('content_id', 64);
            $table->timestamps();
            $table->unique(['mall_map_id', 'mall_id', 'kind', 'content_id'], 'map_content_detachments_unique');
            $table->index(['mall_id', 'kind', 'content_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_content_detachments');
    }
};

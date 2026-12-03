<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which maps an API key may use (ISM-194, decision D-030). A key with no
     * row here is a key from before grants and still reaches every map. Keys
     * share the maps: a grant copies nothing. A re-issued key remembers the
     * revoked key it replaces.
     */
    public function up(): void
    {
        Schema::create('api_key_map', function (Blueprint $table) {
            $table->foreignId('api_key_id')->constrained('api_keys')->cascadeOnDelete();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['api_key_id', 'mall_map_id']);
            $table->index('mall_map_id');
        });

        Schema::table('api_keys', function (Blueprint $table) {
            $table->foreignId('reissued_from_id')->nullable()->after('revoked_at')->constrained('api_keys')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reissued_from_id');
        });
        Schema::dropIfExists('api_key_map');
    }
};

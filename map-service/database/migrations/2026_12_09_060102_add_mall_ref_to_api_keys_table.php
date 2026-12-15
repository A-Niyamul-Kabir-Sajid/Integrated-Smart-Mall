<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Smart Mall app mall slug a key serves, learned when the app checks its
 * key (GET /api/v1/key?mall_ref=); a map given to the key without a mall is
 * linked to it (decision D-041).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->string('mall_ref', 100)->nullable()->after('mall_id');
            $table->index('mall_ref');
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropIndex(['mall_ref']);
            $table->dropColumn('mall_ref');
        });
    }
};

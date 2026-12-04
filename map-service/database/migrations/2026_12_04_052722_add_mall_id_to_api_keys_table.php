<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The stable id of the Smart Mall app mall a key serves (ISM-197, D-032).
     * It is not the mall name label: renaming the mall keeps the id and the
     * key's grants. The shops:sync ability needs it; keys without it keep
     * working for everything else.
     */
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->string('mall_id', 64)->nullable()->after('name');
            $table->index('mall_id');
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropIndex(['mall_id']);
            $table->dropColumn('mall_id');
        });
    }
};

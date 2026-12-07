<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mall_map_service_connections', function (Blueprint $table) {
            $table->json('accessible_maps')->nullable()->after('published_map_name');
        });
    }

    public function down(): void
    {
        Schema::table('mall_map_service_connections', function (Blueprint $table) {
            $table->dropColumn('accessible_maps');
        });
    }
};

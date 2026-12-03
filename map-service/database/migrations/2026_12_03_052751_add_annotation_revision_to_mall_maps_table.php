<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->unsignedBigInteger('annotation_revision')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->dropColumn('annotation_revision');
        });
    }
};

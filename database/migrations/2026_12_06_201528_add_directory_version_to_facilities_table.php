<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ISM-94, D-033: directory_version grows with every change of a facility
     * the map service is sent (name, type, floor, accessibility, status,
     * location note), so a retried or late update never undoes a newer one.
     */
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->unsignedBigInteger('directory_version')->default(1)->after('location_note');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn('directory_version');
        });
    }
};

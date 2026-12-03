<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When visitors see a shop sign or advertisement (App\Services\Availability):
 * hidden takes it away at once; schedule (null: always on) gives its hours,
 * and when_closed says what visitors see outside them: hide, or show closed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('annotations', function (Blueprint $table) {
            $table->boolean('hidden')->default(false);
            $table->string('when_closed', 12)->default('hide');
            $table->json('schedule')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('annotations', function (Blueprint $table) {
            $table->dropColumn(['hidden', 'when_closed', 'schedule']);
        });
    }
};

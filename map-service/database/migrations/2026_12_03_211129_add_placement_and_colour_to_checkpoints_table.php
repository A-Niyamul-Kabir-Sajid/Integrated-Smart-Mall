<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per printed QR code of a mall (ISM-196): its own background colour (empty:
 * the mall's, see mall_settings) and where an administrator last checked
 * that the sign hangs as the map places it. Codes that were never checked
 * are new; a map that places a code elsewhere shows it as moved.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('checkpoints', function (Blueprint $table) {
            $table->string('qr_background', 7)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->json('checked_pose')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('checkpoints', function (Blueprint $table) {
            $table->dropColumn(['qr_background', 'checked_at', 'checked_pose']);
        });
    }
};

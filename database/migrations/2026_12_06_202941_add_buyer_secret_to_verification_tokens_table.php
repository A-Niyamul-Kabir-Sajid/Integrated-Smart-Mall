<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A copy of the review key for the named buyer of a sale (decision D-035), encrypted with
 * the application key, so the buyer can open it again from their account. The digest
 * stays the only thing a key is looked up by. Walk-in sales never get a copy, and the
 * copy is removed once the key is used or revoked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_tokens', function (Blueprint $table) {
            $table->text('buyer_secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verification_tokens', function (Blueprint $table) {
            $table->dropColumn('buyer_secret');
        });
    }
};

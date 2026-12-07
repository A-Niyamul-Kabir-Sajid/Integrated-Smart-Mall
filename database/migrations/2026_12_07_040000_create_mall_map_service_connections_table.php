<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-mall map-service API key connection settings owned by MapsNavigation.
 *
 * At most one row per mall (unique on mall_id):
 * - No row: mall was never configured through the admin UI (falls back to legacy env rules).
 * - status = connected: encrypted UI key takes priority for this mall.
 * - status = disconnected: explicitly disabled for this mall, blocking legacy env fallback too.
 *
 * The monotonic version column guards against concurrent replacements or disconnects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mall_map_service_connections', function (Blueprint $table) {
            $table->uuid('connection_id')->primary();
            $table->foreignUuid('mall_id')->unique()->constrained('malls', 'mall_id');
            $table->string('status', 20);
            $table->text('api_key_encrypted')->nullable();
            $table->string('key_identifier', 32)->nullable();
            $table->string('key_label', 100)->nullable();
            $table->json('verified_abilities')->nullable();
            $table->string('remote_mall_id', 64)->nullable();
            $table->json('allowed_origins')->nullable();
            $table->timestampTz('key_expires_at')->nullable();
            $table->timestampTz('last_verified_at')->nullable();
            $table->string('last_check_status', 40)->nullable();
            $table->string('last_check_message', 255)->nullable();
            $table->string('published_map_name', 160)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('disconnected_at')->nullable();
            $table->foreignUuid('updated_by_user_id')->nullable()->constrained('users', 'user_id');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mall_map_service_connections');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Smart Mall app's shops on the maps (ISM-197, D-032).
     *
     * - map_shops: the local copy of one shop of one mall, by the app's
     *   stable ids. The app owns the name, the codes and the opening
     *   schedule; synced_version only grows, so an older update that arrives
     *   late changes nothing.
     * - map_shop_attachments: the shops attached to a map, the ones its
     *   entrances can be assigned to.
     * - map_entrance_shops: which shop a shop entrance is assigned to, kept
     *   by node code like node names and settings, because the graph (and
     *   map_shop_entrances with it) is rebuilt on every edit.
     */
    public function up(): void
    {
        Schema::create('map_shops', function (Blueprint $table) {
            $table->id();
            $table->string('mall_id', 64);
            $table->string('shop_id', 64);
            $table->string('name', 160);
            $table->json('codes')->nullable();
            $table->json('schedule')->nullable();
            $table->string('timezone', 64);
            $table->unsignedBigInteger('synced_version')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['mall_id', 'shop_id']);
        });

        Schema::create('map_shop_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->foreignId('map_shop_id')->constrained('map_shops')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['mall_map_id', 'map_shop_id']);
            $table->index('map_shop_id');
        });

        Schema::create('map_entrance_shops', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mall_map_id')->constrained('mall_maps')->cascadeOnDelete();
            $table->string('node_code', 80);
            $table->foreignId('map_shop_id')->constrained('map_shops')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['mall_map_id', 'node_code']);
            $table->index('map_shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_entrance_shops');
        Schema::dropIfExists('map_shop_attachments');
        Schema::dropIfExists('map_shops');
    }
};

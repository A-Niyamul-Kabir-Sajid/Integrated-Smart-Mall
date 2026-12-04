<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One mall edits a map's shop list; every other key granted the map only
     * views it (ISM-197, D-032). A map that already has shops is edited by
     * the mall they came from (until now a map held one mall's shops).
     */
    public function up(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->string('shop_editor_mall_id', 64)->nullable()->after('timezone');
        });

        $editors = DB::table('map_shop_attachments as a')->join('map_shops as s', 's.id', '=', 'a.map_shop_id')
            ->orderBy('a.id')->get(['a.mall_map_id', 's.mall_id']);
        foreach ($editors->unique('mall_map_id') as $editor) {
            DB::table('mall_maps')->where('id', $editor->mall_map_id)->update(['shop_editor_mall_id' => $editor->mall_id]);
        }
    }

    public function down(): void
    {
        Schema::table('mall_maps', function (Blueprint $table) {
            $table->dropColumn('shop_editor_mall_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When an administrator last added or changed a point, path or graph change.
 * Unlike updated_at it is not touched when the graph is rebuilt, so the 3D
 * editor can split "recently edited" from "previously edited".
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['map_end_points', 'map_paths', 'map_graph_edits'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable();
            });
            DB::table($name)->update(['edited_at' => DB::raw('created_at')]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('edited_at');
            });
        }
    }
};

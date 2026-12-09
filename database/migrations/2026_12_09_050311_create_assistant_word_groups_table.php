<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Words that mean the same in one mall (owned by ChatbotRag; Jira ISM-130, decision D-018).
 *
 * Retrieval is lexical: a question about a "powder room" finds a passage about the "toilet" only when
 * something links the two. The assistant has a fixed list of such groups; this table holds the groups
 * a mall's administrators add for their own names ("Sky Court", "food zone"). `words` is a JSON list of
 * lower-case words or short phrases. Outside the ERD, like assistant_interactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_word_groups', function (Blueprint $table) {
            $table->uuid('word_group_id')->primary();
            $table->foreignUuid('mall_id')->constrained('malls', 'mall_id');
            $table->json('words');
            $table->timestampsTz();

            $table->index('mall_id', 'assistant_word_groups_mall_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_word_groups');
    }
};

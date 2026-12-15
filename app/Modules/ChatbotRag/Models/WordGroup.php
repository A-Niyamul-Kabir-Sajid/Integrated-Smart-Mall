<?php

namespace App\Modules\ChatbotRag\Models;

use App\Modules\MallShopDirectory\Models\Mall;
use Database\Factories\WordGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Words or short phrases that mean the same in one mall, added by its administrators. Retrieval
 * treats them like the assistant's fixed list of synonyms, for this mall only.
 *
 * @property list<string> $words
 */
#[Table(name: 'assistant_word_groups', key: 'word_group_id')]
#[Fillable(['mall_id', 'words'])]
#[UseFactory(WordGroupFactory::class)]
class WordGroup extends Model
{
    /** @use HasFactory<WordGroupFactory> */
    use HasFactory, HasUuids;

    /**
     * @return BelongsTo<Mall, $this>
     */
    public function mall(): BelongsTo
    {
        return $this->belongsTo(Mall::class, 'mall_id');
    }

    protected function casts(): array
    {
        return [
            'words' => 'array',
        ];
    }
}

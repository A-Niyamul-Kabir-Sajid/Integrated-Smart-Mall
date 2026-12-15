<?php

namespace App\Modules\ChatbotRag\Services\Knowledge;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\ChatbotRag\Models\WordGroup;
use App\Modules\ChatbotRag\Services\Retrieval\Vocabulary;
use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The words that mean the same in one mall (Jira ISM-130). Retrieval matches words, not meanings: a
 * question about the "powder room" finds a passage about the "toilet" only when a group links them.
 * The assistant has a fixed list of common groups; administrators add the names their mall uses.
 * A saved group applies to the next question; no document is re-read.
 */
class WordGroupService
{
    /**
     * Most groups one mall may have.
     */
    public const MAX_GROUPS = 100;

    /**
     * Most entries in one group.
     */
    public const MAX_WORDS = 12;

    /**
     * Longest entry, in characters.
     */
    public const MAX_ENTRY_LENGTH = 40;

    public function __construct(private TextAnalyzer $analyzer, private AuditLogger $audit) {}

    /**
     * @return Collection<int, WordGroup>
     */
    public function listForMall(User $actor, Mall $mall): Collection
    {
        $this->authorize($actor, $mall);

        return WordGroup::query()->where('mall_id', $mall->getKey())->orderBy('created_at')->orderBy('word_group_id')->get();
    }

    /**
     * Reads a line such as "Powder room, toilet, ladies" into the entries of a group: lower case,
     * each once, in the order written. Commas, semicolons and line breaks separate entries.
     *
     * @return list<string>
     *
     * @throws BusinessRuleViolation When the line is not a usable group
     */
    public function parse(string $line): array
    {
        $entries = [];

        foreach (preg_split('/[,;،\n]+/u', $line) ?: [] as $raw) {
            $words = $this->analyzer->tokens($raw, joinCompounds: false);

            if ($words === []) {
                continue;
            }

            $entry = implode(' ', $words);

            if (count($words) > Vocabulary::MAX_PHRASE_WORDS || mb_strlen($entry) > self::MAX_ENTRY_LENGTH) {
                throw new BusinessRuleViolation('knowledge.word_too_long', __('":entry" is too long. Use single words or phrases of up to :words words and :length characters.', [
                    'entry' => trim($raw), 'words' => Vocabulary::MAX_PHRASE_WORDS, 'length' => self::MAX_ENTRY_LENGTH,
                ]));
            }

            if (count(array_filter($words, fn (string $word): bool => ! $this->analyzer->isStopWord($word))) === 0) {
                throw new BusinessRuleViolation('knowledge.word_too_common', __('":entry" is too common a word to search for. Use a word that names the thing.', ['entry' => trim($raw)]));
            }

            $entries[$entry] = true;
        }

        $entries = array_map('strval', array_keys($entries));

        if (count($entries) < 2) {
            throw new BusinessRuleViolation('knowledge.word_group_too_small', __('Write at least two different words or phrases, separated by commas.'));
        }

        if (count($entries) > self::MAX_WORDS) {
            throw new BusinessRuleViolation('knowledge.word_group_too_large', __('A group may hold at most :max words or phrases. Split it into groups of things that mean exactly the same.', ['max' => self::MAX_WORDS]));
        }

        return $entries;
    }

    public function create(User $actor, Mall $mall, string $line): WordGroup
    {
        $this->authorize($actor, $mall);
        $words = $this->parse($line);

        if (WordGroup::query()->where('mall_id', $mall->getKey())->count() >= self::MAX_GROUPS) {
            throw new BusinessRuleViolation('knowledge.word_groups_full', __('This mall already has :max word groups. Remove or merge some first.', ['max' => self::MAX_GROUPS]));
        }

        $group = WordGroup::query()->create(['mall_id' => $mall->getKey(), 'words' => $words]);
        $this->audit->record('knowledge.word_group_created', $group, ['words' => $words], mallId: (string) $mall->getKey());

        return $group;
    }

    public function update(User $actor, WordGroup $group, string $line): WordGroup
    {
        $this->authorize($actor, $group->mall);
        $before = $group->words;
        $words = $this->parse($line);

        if ($words !== $before) {
            $group->update(['words' => $words]);
            $this->audit->record('knowledge.word_group_updated', $group, ['before' => $before, 'words' => $words], mallId: (string) $group->mall_id);
        }

        return $group;
    }

    public function delete(User $actor, WordGroup $group): void
    {
        $this->authorize($actor, $group->mall);

        $group->delete();
        $this->audit->record('knowledge.word_group_deleted', $group, ['words' => $group->words], mallId: (string) $group->mall_id);
    }

    private function authorize(User $actor, Mall $mall): void
    {
        Gate::forUser($actor)->authorize(Ability::AdministerMall->value, $mall);
    }
}

<?php

namespace App\Modules\ChatbotRag\Services\Retrieval;

use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;

/**
 * Groups of words and short phrases that mean the same thing, for one mall: the fixed list plus the
 * groups the mall's administrators added. Reads a question as its terms, where a phrase the
 * vocabulary knows ("rest room", "food court") is one term, and gives each term's alternatives.
 *
 * A word is looked up as typed, then by its English stem ("restrooms" finds "restroom"), then without
 * a Bangla case ending ("দোকানে" finds "দোকান").
 */
class Vocabulary
{
    /**
     * Case endings a Bangla noun may carry, longest first.
     */
    private const BANGLA_ENDINGS = ['গুলোর', 'গুলো', 'য়ের', 'তে', 'ের', 'এর', 'টি', 'টা', 'কে', 'য়', 'ে', 'র'];

    /**
     * The longest phrase, in words, that is read as one term.
     */
    public const MAX_PHRASE_WORDS = 4;

    /** @var array<string, list<string>> Every entry, and the stem of every single English word, to its group */
    private array $index = [];

    /** @var list<list<string>> The phrases' words, longest phrase first */
    private array $phrases = [];

    /** @var list<string> */
    private array $endings;

    /**
     * Groups that share an entry are one meaning: a mall's group "food court, sky court" joins the
     * fixed group "foodcourt, food court", so "sky court" finds "foodcourt" too.
     *
     * @param  list<list<string>>  $groups  Each group is one meaning: words or phrases, any case
     */
    public function __construct(array $groups, private TextAnalyzer $analyzer)
    {
        $this->endings = array_map($analyzer->normalise(...), self::BANGLA_ENDINGS);

        /** @var array<int, list<string>> $merged */
        $merged = [];
        /** @var array<string, int> $owner Entry or stem => key in $merged */
        $owner = [];

        foreach ($groups as $number => $group) {
            $entries = array_values(array_unique(array_filter(array_map($this->entry(...), $group))));
            $joined = array_values(array_unique(array_filter(array_map(fn (string $entry): ?int => $owner[$entry] ?? $owner[$this->stemOfWord($entry)] ?? null, $entries), 'is_int')));

            foreach ($joined as $other) {
                $entries = [...$merged[$other], ...$entries];
                unset($merged[$other]);
            }

            $merged[$number] = array_values(array_unique($entries));

            foreach ($merged[$number] as $entry) {
                $owner[$entry] = $owner[$this->stemOfWord($entry)] = $number;
            }
        }

        foreach ($owner as $key => $number) {
            $this->index[$key] = $merged[$number];
        }

        foreach (array_merge([], ...array_values($merged)) as $entry) {
            if (str_contains($entry, ' ')) {
                $this->phrases[$entry] = explode(' ', $entry);
            }
        }

        $this->phrases = array_values($this->phrases);
        usort($this->phrases, fn (array $a, array $b): int => count($b) <=> count($a));
    }

    /**
     * The terms of a question in the order they first appear, each once: a known phrase as one term
     * written with single spaces, every other word that carries meaning on its own.
     *
     * @return list<string>
     */
    public function terms(string $question): array
    {
        $tokens = $this->analyzer->tokens($question, joinCompounds: false);
        $terms = [];

        for ($position = 0; $position < count($tokens);) {
            $phrase = $this->phraseAt($tokens, $position);

            if ($phrase !== null) {
                $terms[implode(' ', $phrase)] = true;
                $position += count($phrase);

                continue;
            }

            if (! $this->analyzer->isStopWord($tokens[$position])) {
                $terms[$tokens[$position]] = true;
            }

            $position++;
        }

        return array_map('strval', array_keys($terms));
    }

    /**
     * Other words and phrases with the same meaning; empty when the term is in no group.
     *
     * @param  string  $term  A word or phrase as terms() returns it
     * @return list<string>
     */
    public function alternatives(string $term): array
    {
        $group = $this->index[$term]
            ?? $this->index[$this->stemOfWord($term)]
            ?? $this->index[$this->withoutBanglaEnding($term) ?? '']
            ?? [];

        return array_values(array_filter($group, fn (string $other): bool => $other !== $term));
    }

    /**
     * The phrase that starts at the position, as the vocabulary writes it, if any. Each word of the
     * question may differ from the phrase's word by its ending: "rest rooms" is "rest room".
     *
     * @param  list<string>  $tokens
     * @return list<string>|null
     */
    private function phraseAt(array $tokens, int $position): ?array
    {
        foreach ($this->phrases as $phrase) {
            if ($position + count($phrase) > count($tokens)) {
                continue;
            }

            foreach ($phrase as $offset => $word) {
                $typed = $tokens[$position + $offset];

                if ($typed !== $word && $this->analyzer->stem($typed) !== $this->analyzer->stem($word)) {
                    continue 2;
                }
            }

            return $phrase;
        }

        return null;
    }

    /**
     * One entry of a group as questions are read: lower case, words separated by single spaces.
     */
    private function entry(string $entry): string
    {
        return implode(' ', array_slice($this->analyzer->tokens($entry, joinCompounds: false), 0, self::MAX_PHRASE_WORDS));
    }

    /**
     * The stem of a single English word; any other term is returned unchanged.
     */
    private function stemOfWord(string $term): string
    {
        return str_contains($term, ' ') ? $term : $this->analyzer->stem($term);
    }

    /**
     * A Bangla word carries its case ending ("দোকানে", "কফির"): the listed word it is built on, if any.
     */
    private function withoutBanglaEnding(string $word): ?string
    {
        if (str_contains($word, ' ') || preg_match('/[\x{0980}-\x{09FF}]/u', $word) !== 1) {
            return null;
        }

        foreach ($this->endings as $ending) {
            if (mb_strlen($word) > mb_strlen($ending) + 1 && str_ends_with($word, $ending)) {
                $base = mb_substr($word, 0, mb_strlen($word) - mb_strlen($ending));

                if (isset($this->index[$base])) {
                    return $base;
                }
            }
        }

        return null;
    }
}

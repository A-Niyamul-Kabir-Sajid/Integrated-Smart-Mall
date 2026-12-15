<?php

namespace App\Modules\ChatbotRag\Services\Assistant;

use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;

/**
 * Whether a visitor's question is about where they are (ISM-206): "near
 * me", "nearest", "closest", "how far", "আমার কাছে", "কাছাকাছি", "নিকটতম",
 * "সবচেয়ে কাছে". Fixed word lists decide it, as the tool router does, so the
 * same question is always read the same way.
 *
 * A question is general (no such words), relative (only such words and a
 * subject, "nearest toilet") or mixed ("a phone charger under 1500 taka
 * near me"). The location words are taken out before the question is
 * answered, so the rest is answered as usual and no tool or model is asked
 * what is near; distances come only from the map.
 */
class NearbyIntent
{
    /**
     * Location words. Bangla "য়" is written as য + nukta (U+09AF U+09BC), the
     * form the text normaliser leaves.
     */
    private const NEARBY = '/(?<![\p{L}\p{M}\p{N}])(?:near (?:to )?me|near here|near my location|near where i am|nearby|near by|close to me|close by|closest|nearest|around me|around here|from here|from my location|from where i am|how far(?: away)?(?: is| are)?|আমার কাছাকাছি|আমার কাছে|আমার পাশে|সবচে\x{09AF}\x{09BC}ে কাছের|সবচে\x{09AF}\x{09BC}ে কাছে|কাছাকাছি|নিকটতম|নিকটবর্তী|আশেপাশে|কাছের|এখান থেকে|কত দূরে|কতদূর|কত দূর)(?![\p{L}\p{M}\p{N}])/u';

    /**
     * Words that say nothing about what is wanted once the location words
     * are gone: "which shops are nearest?" asks for every shop.
     */
    private const FILLER = '/(?<![\p{L}\p{M}\p{N}])(?:what(?:\'s| is| are)?|whats|which|where(?:\'s| is| are)?|is|are|the|a|an|any|some|me|my|show|find|tell|list|give|please|shops?|stores?|places?|outlets?|there|here|to|of|for|can|could|would|i|we|go|get|it|things?|everything|all|located|you|do|have|near|close|far|from|location|দোকানগুলো|দোকান|জা\x{09AF}\x{09BC}গাগুলো|জা\x{09AF}\x{09BC}গা|কোথা\x{09AF}\x{09BC}|কোনটা|কোনগুলো|কোন|কোনো|কী|কি|আছে|দেখাও|বলো|বলুন|গুলো)(?![\p{L}\p{M}\p{N}])/u';

    public function __construct(private TextAnalyzer $analyzer) {}

    /**
     * Null for a general question. Otherwise the question without its
     * location words, and the subject left once filler words are gone too
     * ("" when it asks for every shop).
     *
     * @return array{question: string, subject: string}|null
     */
    public function read(string $question): ?array
    {
        $text = $this->analyzer->normalise($question);

        if (preg_match(self::NEARBY, $text) !== 1) {
            return null;
        }

        $rest = $this->tidy((string) preg_replace(self::NEARBY, ' ', $text));
        $subject = $this->tidy((string) preg_replace(['/[^\p{L}\p{M}\p{N}\']+/u', self::FILLER], ' ', $rest));

        return ['question' => $rest, 'subject' => $subject];
    }

    /**
     * Joins what is left without the gaps and dangling punctuation the
     * removed words leave ("phone charger ?" becomes "phone charger").
     */
    private function tidy(string $text): string
    {
        $text = (string) preg_replace('/\s+([,.;:!?।])/u', '$1', (string) preg_replace('/\s+/u', ' ', $text));

        return (string) preg_replace('/^[\s,.;:!?।\-]+|[\s,.;:!?।\-]+$/u', '', $text);
    }
}

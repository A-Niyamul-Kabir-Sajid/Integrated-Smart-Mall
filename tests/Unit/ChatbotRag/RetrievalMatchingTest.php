<?php

namespace Tests\Unit\ChatbotRag;

use App\Modules\ChatbotRag\Services\Retrieval\QueryExpander;
use App\Modules\ChatbotRag\Services\Retrieval\TermMatcher;
use App\Modules\ChatbotRag\Services\Retrieval\Vocabulary;
use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RetrievalMatchingTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function nearAndFarWords(): array
    {
        return [
            'one letter missing' => ['parkng', 'parking', true],
            'one letter wrong' => ['cofee', 'coffee', true],
            'two letters wrong in a long word' => ['accesible', 'accessible', true],
            'different word' => ['park', 'bank', false],
            'short word' => ['atm', 'arm', false],
            'bangla word with an ending' => ['দোকানে', 'দোকান', true],
            'different bangla words' => ['দোকান', 'দাম', false],
            'number' => ['100', '1000', false],
        ];
    }

    #[DataProvider('nearAndFarWords')]
    public function test_a_misspelt_or_inflected_word_is_near_and_another_word_is_not(string $term, string $candidate, bool $near): void
    {
        $this->assertSame($near, (new TermMatcher)->isNear($term, $candidate));
    }

    public function test_a_word_matches_exactly_by_its_stem_and_nearly_by_its_spelling(): void
    {
        $matcher = new TermMatcher;
        $chunkTerms = ['park' => 2, 'cost' => 1];
        $chunkWords = ['parking' => true, 'costs' => true];

        $this->assertSame(TermMatcher::EXACT, $matcher->match('parked', 'park', $chunkTerms, $chunkWords));
        $this->assertSame(TermMatcher::NEAR, $matcher->match('parkng', 'parkng', $chunkTerms, $chunkWords));
        $this->assertSame(0.0, $matcher->match('helicopter', 'helicopter', $chunkTerms, $chunkWords));
    }

    public function test_words_with_the_same_meaning_are_alternatives_across_languages(): void
    {
        $analyzer = new TextAnalyzer;
        $expander = new QueryExpander($analyzer);

        $this->assertContains('toilet', $expander->alternatives('washroom'));
        $this->assertContains('prayer', $expander->alternatives($analyzer->normalise('নামাজ')));
        $this->assertNotContains('washroom', $expander->alternatives('washroom'));
        $this->assertSame([], $expander->alternatives('umbrella'));
    }

    public function test_a_plural_finds_the_group_of_its_singular(): void
    {
        $expander = new QueryExpander(new TextAnalyzer);

        $this->assertContains('washroom', $expander->alternatives('restrooms'));
        $this->assertContains('elevator', $expander->alternatives('lifts'));
    }

    public function test_the_catalogue_alternatives_are_single_words_only(): void
    {
        $alternatives = (new QueryExpander(new TextAnalyzer))->alternatives('toilet');

        $this->assertContains('washroom', $alternatives);
        $this->assertNotContains('rest room', $alternatives);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function questionsAndTerms(): array
    {
        return [
            'a phrase is one term' => ['Where is the rest room?', ['rest room']],
            'a phrase with a plural' => ['rest rooms please', ['rest room']],
            'a phrase with a common word inside' => ['Is there a lost and found desk?', ['lost and found', 'desk']],
            'the words apart are words' => ['Can I rest in a room?', ['rest', 'room']],
            'a mall phrase' => ['sky court opening hours', ['sky court', 'opening', 'hours']],
            'a question without phrases' => ['parking cost', ['parking', 'cost']],
        ];
    }

    /**
     * @param  list<string>  $terms
     */
    #[DataProvider('questionsAndTerms')]
    public function test_a_question_is_read_as_terms_with_known_phrases_kept_whole(string $question, array $terms): void
    {
        $vocabulary = new Vocabulary([['toilet', 'rest room'], ['lost and found', 'lost property'], ['sky court', 'food court']], new TextAnalyzer);

        $this->assertSame($terms, $vocabulary->terms($question));
    }

    public function test_a_group_of_the_mall_joins_a_fixed_group_that_shares_an_entry(): void
    {
        $vocabulary = new Vocabulary([['foodcourt', 'food court'], ['Food Court', 'Sky-Court']], new TextAnalyzer);

        $this->assertSame(['foodcourt', 'sky court'], $vocabulary->alternatives('food court'));
        $this->assertSame(['foodcourt', 'food court'], $vocabulary->alternatives('sky court'));
    }

    public function test_a_phrase_is_held_only_when_its_words_stand_together(): void
    {
        $matcher = new TermMatcher;
        $analyzer = new TextAnalyzer;
        $text = 'the rest rooms are next to lift b please rest in the lounge';
        $terms = $analyzer->termCounts($text);
        $stemmed = $matcher->stemmedText($text);

        $this->assertTrue($matcher->holds('rest room', $terms, $stemmed));
        $this->assertTrue($matcher->holds('lift', $terms, $stemmed));
        $this->assertFalse($matcher->holds('rest lounge', $terms, $stemmed));
        $this->assertFalse($matcher->holds('next lift', $terms, $stemmed));
        $this->assertSame(0.0, $matcher->matchTerm('rest area', $terms, array_fill_keys(explode(' ', $text), true), $stemmed), 'A phrase is never matched nearly.');
    }
}

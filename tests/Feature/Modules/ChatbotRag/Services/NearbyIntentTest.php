<?php

namespace Tests\Feature\Modules\ChatbotRag\Services;

use App\Modules\ChatbotRag\Services\Assistant\NearbyIntent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ISM-206: which questions are about where the visitor is, in English and
 * Bangla, and what is left to answer once the location words are gone.
 */
class NearbyIntentTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function generalQuestions(): array
    {
        return [
            'parking' => ['What does parking cost?'],
            'a product' => ['Where can I buy a phone charger under 1,500 taka?'],
            'a shop by name' => ['Is Cafe Brew open now?'],
            'near a named place' => ['Is there a washroom near the food court?'],
            'bangla price' => ['১৫০০ টাকার মধ্যে চার্জার কোথায় কিনতে পারি?'],
            'bangla near a named place' => ['বুক নুকের কাছে কী আছে?'],
            'word inside another word' => ['Is the clearance sale still on?'],
        ];
    }

    #[DataProvider('generalQuestions')]
    public function test_a_general_question_is_left_alone(string $question): void
    {
        $this->assertNull(app(NearbyIntent::class)->read($question));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function relativeQuestions(): array
    {
        return [
            'nearest shops' => ['Which shops are nearest?', 'which shops are', ''],
            'shops near me' => ['Show me shops near me', 'show me shops', ''],
            'what is nearby' => ["What's nearby?", "what's", ''],
            'nearest toilet' => ['Where is the nearest washroom?', 'where is the washroom', 'washroom'],
            'closest atm' => ['Closest ATM please', 'atm please', 'atm'],
            'how far' => ['How far is Cafe Brew?', 'cafe brew', 'cafe brew'],
            'mixed: product near me' => ['A phone charger under 1,500 taka near me?', 'a phone charger under 1,500 taka', 'phone charger under 1 500 taka'],
            'mixed: open now near me' => ['Which shops near me are open now?', 'which shops are open now', 'open now'],
            'bangla near me' => ['আমার কাছে কোন দোকান আছে?', 'কোন দোকান আছে', ''],
            'bangla nearby' => ['কাছাকাছি কী আছে?', 'কী আছে', ''],
            'bangla nearest toilet' => ['নিকটতম টয়লেট কোথায়?', 'টয়লেট কোথায়', 'টয়লেট'],
            'bangla closest' => ['সবচেয়ে কাছে কফি কোথায় পাব?', 'কফি কোথায় পাব', 'কফি পাব'],
            'bangla how far' => ['ক্যাফে ব্রু কত দূরে?', 'ক্যাফে ব্রু', 'ক্যাফে ব্রু'],
        ];
    }

    #[DataProvider('relativeQuestions')]
    public function test_location_words_are_taken_out_and_the_subject_is_kept(string $question, string $rest, string $subject): void
    {
        $this->assertSame(['question' => $rest, 'subject' => $subject], app(NearbyIntent::class)->read($question));
    }
}

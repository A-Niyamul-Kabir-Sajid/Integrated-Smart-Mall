<?php

namespace Tests\Feature\Modules\ChatbotRag\Http;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\ChatbotRag\Enums\AccessScope;
use App\Modules\ChatbotRag\Models\WordGroup;
use App\Modules\ChatbotRag\Services\Knowledge\WordGroupService;
use App\Modules\ChatbotRag\Services\Retrieval\KnowledgeRetriever;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Modules\ChatbotRag\CreatesKnowledge;
use Tests\TestCase;

class WordGroupAdminTest extends TestCase
{
    use CreatesKnowledge, RefreshDatabase;

    private Mall $mall;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mall = Mall::factory()->create();
        $this->admin = $this->administratorOf($this->mall);
    }

    public function test_an_administrator_links_names_and_the_assistant_finds_the_passage_by_either(): void
    {
        $this->knowledge($this->mall, 'Mall guide', 'The Powder Room is behind the cinema on level 4.', kind: 'mall_guide');
        $retrieve = fn (): array => app(KnowledgeRetriever::class)->retrieve($this->mall, AccessScope::Public, 'Where is the ladies lounge?');
        $this->assertSame([], $retrieve());

        $this->actingAs($this->admin)->get(route('assistant.admin.knowledge.index', $this->mall))->assertSee('Words that mean the same');
        $this->get(route('assistant.admin.knowledge.words.index', $this->mall))->assertOk()->assertSee('No group yet.');

        $this->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => 'Powder Room, Ladies Lounge, powder room'])
            ->assertRedirect(route('assistant.admin.knowledge.words.index', $this->mall))
            ->assertSessionHas('status', 'Saved: powder room, ladies lounge. The assistant treats these as the same from the next question.');

        $group = WordGroup::query()->sole();
        $this->assertSame(['powder room', 'ladies lounge'], $group->words);
        $this->assertSame('The Powder Room is behind the cinema on level 4.', $retrieve()[0]->text);
        $this->assertDatabaseHas('audit_logs', ['action' => 'knowledge.word_group_created', 'subject_id' => $group->getKey(), 'mall_id' => $this->mall->getKey()]);
        $this->get(route('assistant.admin.knowledge.words.index', $this->mall))->assertSee('powder room, ladies lounge')->assertSee('(1 / 100)');
    }

    public function test_an_administrator_changes_and_removes_a_group(): void
    {
        $group = WordGroup::factory()->for($this->mall)->create(['words' => ['sky court', 'food court']]);

        $this->actingAs($this->admin)->put(route('assistant.admin.knowledge.words.update', [$this->mall, $group]), ['words' => 'sky court, food court, rooftop dining'])
            ->assertRedirect(route('assistant.admin.knowledge.words.index', $this->mall));
        $this->assertSame(['sky court', 'food court', 'rooftop dining'], $group->refresh()->words);
        $this->assertDatabaseHas('audit_logs', ['action' => 'knowledge.word_group_updated', 'subject_id' => $group->getKey()]);

        $this->delete(route('assistant.admin.knowledge.words.destroy', [$this->mall, $group]))->assertSessionHas('status', 'Removed: sky court, food court, rooftop dining.');
        $this->assertSame(0, WordGroup::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'knowledge.word_group_deleted', 'subject_id' => $group->getKey()]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unusableGroups(): array
    {
        return [
            'one word' => ['toilet', 'Write at least two different words or phrases, separated by commas.'],
            'the same word twice' => ['Toilet, toilet', 'Write at least two different words or phrases, separated by commas.'],
            'a common word' => ['toilet, the', '"the" is too common a word to search for. Use a word that names the thing.'],
            'a long phrase' => ['toilet, the small room next to the lift', '"the small room next to the lift" is too long. Use single words or phrases of up to 4 words and 40 characters.'],
            'only punctuation' => ['?!, ...', 'Write at least two different words or phrases, separated by commas.'],
        ];
    }

    #[DataProvider('unusableGroups')]
    public function test_an_unusable_group_is_refused_with_the_reason(string $words, string $message): void
    {
        $this->actingAs($this->admin)
            ->from(route('assistant.admin.knowledge.words.index', $this->mall))
            ->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => $words])
            ->assertRedirect(route('assistant.admin.knowledge.words.index', $this->mall))
            ->assertSessionHasErrors(['business' => $message]);

        $this->assertSame(0, WordGroup::query()->count());
    }

    public function test_a_group_of_more_than_twelve_entries_is_refused(): void
    {
        $words = implode(', ', array_map(fn (int $number): string => 'room'.$number, range(1, WordGroupService::MAX_WORDS + 1)));

        $this->actingAs($this->admin)->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => $words])->assertSessionHasErrors('business');
        $this->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => ''])->assertSessionHasErrors('words');

        $this->assertSame(0, WordGroup::query()->count());
    }

    public function test_a_mall_may_have_at_most_one_hundred_groups(): void
    {
        WordGroup::factory()->for($this->mall)->count(WordGroupService::MAX_GROUPS)->create();

        $this->actingAs($this->admin)->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => 'kiosk, stall'])
            ->assertSessionHasErrors(['business' => 'This mall already has 100 word groups. Remove or merge some first.']);

        $this->assertSame(WordGroupService::MAX_GROUPS, WordGroup::query()->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function peopleWithoutTheMall(): array
    {
        return ['customer' => ['customer'], 'shop owner' => ['owner'], 'administrator of another mall' => ['other-admin']];
    }

    #[DataProvider('peopleWithoutTheMall')]
    public function test_only_administrators_of_the_mall_may_open_or_change_its_word_groups(string $who): void
    {
        $user = User::factory()->create();

        match ($who) {
            'owner' => app(MembershipService::class)->grantShopRole($user, Shop::factory()->for($this->mall)->create(), RoleCode::ShopOwner),
            'other-admin' => app(MembershipService::class)->grantMallRole($user, Mall::factory()->create(), RoleCode::MallAdmin),
            default => null,
        };
        $group = WordGroup::factory()->for($this->mall)->create(['words' => ['sky court', 'food court']]);

        $this->actingAs($user)->get(route('assistant.admin.knowledge.words.index', $this->mall))->assertForbidden();
        $this->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => 'kiosk, stall'])->assertForbidden();
        $this->put(route('assistant.admin.knowledge.words.update', [$this->mall, $group]), ['words' => 'kiosk, stall'])->assertForbidden();
        $this->delete(route('assistant.admin.knowledge.words.destroy', [$this->mall, $group]))->assertForbidden();

        $this->assertSame([['sky court', 'food court']], WordGroup::query()->pluck('words')->all());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('assistant.admin.knowledge.words.index', $this->mall))->assertRedirect(route('login'));
        $this->post(route('assistant.admin.knowledge.words.store', $this->mall), ['words' => 'kiosk, stall'])->assertRedirect(route('login'));

        $this->assertSame(0, WordGroup::query()->count());
    }

    public function test_a_group_of_another_mall_is_not_found_through_this_mall(): void
    {
        $foreign = WordGroup::factory()->create(['words' => ['sky court', 'food court']]);

        $this->actingAs($this->admin)->put(route('assistant.admin.knowledge.words.update', [$this->mall, $foreign]), ['words' => 'kiosk, stall'])->assertNotFound();
        $this->delete(route('assistant.admin.knowledge.words.destroy', [$this->mall, $foreign]))->assertNotFound();
        $this->delete(route('assistant.admin.knowledge.words.destroy', [$this->mall, 'not-a-uuid']))->assertNotFound();

        $this->assertSame(['sky court', 'food court'], $foreign->refresh()->words);
    }
}

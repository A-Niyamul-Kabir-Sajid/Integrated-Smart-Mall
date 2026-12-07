<?php

namespace Tests\Feature\Modules\PurchaseVerification;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\PurchaseVerification\Contracts\PurchaseVerifier;
use App\Modules\PurchaseVerification\Enums\CredentialState;
use App\Modules\PurchaseVerification\Enums\PurchaseStatus;
use App\Modules\PurchaseVerification\Models\Purchase;
use App\Modules\PurchaseVerification\Models\VerificationToken;
use App\Modules\PurchaseVerification\Services\PurchaseService;
use App\Modules\PurchaseVerification\Services\VerificationCredentialService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Review keys issued with a sale (D-035): one per line, an encrypted copy kept only for a
 * named buyer and dropped once the key can no longer be used, and the per-line state the
 * buyer and the shop see.
 */
class ReviewKeyLifecycleTest extends TestCase
{
    use CreatesPurchaseFixtures, RefreshDatabase;

    private Shop $shop;

    private User $staff;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->staff = $this->staffOf($this->shop);
        $this->buyer = User::factory()->create();
    }

    private function service(): VerificationCredentialService
    {
        return app(VerificationCredentialService::class);
    }

    private function sale(?User $buyer, int $lines = 2): Purchase
    {
        $factory = Purchase::factory()->for($this->shop);

        foreach (range(1, $lines) as $line) {
            $factory = $factory->withLine();
        }

        return ($buyer === null ? $factory : $factory->forBuyer($buyer))->create();
    }

    public function test_every_line_gets_a_key_in_line_order_and_lines_that_have_one_are_skipped(): void
    {
        $purchase = $this->sale($this->buyer, lines: 3);
        $first = $this->service()->issueCredential($this->staff, $purchase->items()->where('line_no', 1)->sole());

        $issued = $this->service()->issueForPurchase($this->staff, $purchase);

        $this->assertSame([2, 3], array_map(fn ($credential): int => $credential->token->purchaseItem->line_no, $issued));
        $this->assertSame(3, VerificationToken::query()->count());
        $this->assertNotContains($first->secret, array_map(fn ($credential): string => $credential->secret, $issued));
        $this->assertSame([], $this->service()->issueForPurchase($this->staff, $purchase), 'a second run issues nothing');
    }

    public function test_issuing_for_a_sale_needs_its_staff_and_a_completed_sale(): void
    {
        $this->assertRuleViolated('verification.purchase_not_completed', fn () => $this->service()->issueForPurchase($this->staff, Purchase::factory()->for($this->shop)->voided()->withLine()->create()));

        try {
            $this->service()->issueForPurchase($this->staffOf(Shop::factory()->create()), $this->sale($this->buyer));
            $this->fail('Staff of another shop must be refused.');
        } catch (AuthorizationException) {
            $this->assertSame(0, VerificationToken::query()->count());
        }
    }

    public function test_the_named_buyer_gets_an_encrypted_copy_and_a_walk_in_sale_none(): void
    {
        $bound = $this->service()->issueForPurchase($this->staff, $this->sale($this->buyer, lines: 1))[0];
        $walkIn = $this->service()->issueForPurchase($this->staff, $this->sale(null, lines: 1))[0];

        $boundRow = DB::table('verification_tokens')->where('verification_token_id', $bound->token->getKey())->sole();
        $this->assertNotNull($boundRow->buyer_secret);
        $this->assertStringNotContainsString($bound->secret, $boundRow->buyer_secret, 'only ciphertext is stored');
        $this->assertStringNotContainsString(substr($bound->secret, 5), json_encode(DB::table('verification_tokens')->get()));
        $this->assertSame($bound->secret, $bound->token->fresh()->buyer_secret);
        $this->assertArrayNotHasKey('buyer_secret', $bound->token->fresh()->toArray());

        $this->assertNull(DB::table('verification_tokens')->where('verification_token_id', $walkIn->token->getKey())->value('buyer_secret'));
    }

    public function test_the_buyer_sees_the_secret_only_while_the_key_can_be_used(): void
    {
        $purchase = $this->sale($this->buyer, lines: 2);
        [$first, $second] = $this->service()->issueForPurchase($this->staff, $purchase);

        $summaries = $this->service()->summariesForBuyer($this->buyer, $purchase);
        $this->assertSame($first->secret, $summaries[$first->token->purchase_item_id]->secret);
        $this->assertSame(CredentialState::Active, $summaries[$second->token->purchase_item_id]->state);
        $this->assertTrue($summaries[$first->token->purchase_item_id]->listingActive);
        $this->assertStringNotContainsString($first->secret, print_r($summaries, true));
        $this->assertStringNotContainsString($first->secret, serialize($summaries));

        app(PurchaseVerifier::class)->redeem($this->buyer->getKey(), $first->secret);
        $this->service()->revokeCredential($this->staff, $second->token);

        $summaries = $this->service()->summariesForBuyer($this->buyer, $purchase);
        $this->assertSame(CredentialState::Used, $summaries[$first->token->purchase_item_id]->state);
        $this->assertSame(CredentialState::Revoked, $summaries[$second->token->purchase_item_id]->state);
        $this->assertNull($summaries[$first->token->purchase_item_id]->secret);
        $this->assertNull($summaries[$second->token->purchase_item_id]->secret);
        $this->assertSame(0, VerificationToken::query()->whereNotNull('buyer_secret')->count(), 'used and revoked keys keep no copy');

        $replaced = $this->service()->reissueCredential($this->staff, $second->token->fresh());
        $this->assertSame($replaced->secret, $this->service()->summariesForBuyer($this->buyer, $purchase)[$second->token->purchase_item_id]->secret);
    }

    public function test_expired_keys_and_voided_sales_show_their_state_without_the_secret(): void
    {
        $purchase = $this->sale($this->buyer, lines: 2);
        [$first, $second] = $this->service()->issueForPurchase($this->staff, $purchase);
        $first->token->forceFill(['issued_at' => now()->subDays(10), 'expires_at' => now()->subMinute()])->save();

        $summaries = $this->service()->summariesForBuyer($this->buyer, $purchase);
        $this->assertSame(CredentialState::Expired, $summaries[$first->token->purchase_item_id]->state);
        $this->assertNull($summaries[$first->token->purchase_item_id]->secret);

        app(PurchaseService::class)->changeStatus($this->staff, $purchase, PurchaseStatus::Voided);

        $this->assertSame(CredentialState::PurchaseEnded, $this->service()->summariesForBuyer($this->buyer, $purchase->fresh())[$second->token->purchase_item_id]->state);
        $this->assertSame(0, VerificationToken::query()->whereNotNull('buyer_secret')->count(), 'a voided sale keeps no copies');
        $this->assertFalse(CredentialState::PurchaseEnded->canBeReplaced());
        $this->assertFalse(CredentialState::Used->canBeReplaced());
        $this->assertTrue(CredentialState::Expired->canBeReplaced());
    }

    public function test_an_unreadable_copy_shows_no_secret_and_an_archived_listing_is_flagged(): void
    {
        $purchase = $this->sale($this->buyer, lines: 1);
        $issued = $this->service()->issueForPurchase($this->staff, $purchase)[0];
        DB::table('verification_tokens')->update(['buyer_secret' => 'not-a-valid-payload']);
        ShopProduct::query()->whereKey($issued->token->purchaseItem->shop_product_id)->update(['status' => 'archived']);

        $summary = $this->service()->summariesForBuyer($this->buyer, $purchase)[$issued->token->purchase_item_id];

        $this->assertSame(CredentialState::Active, $summary->state);
        $this->assertNull($summary->secret);
        $this->assertFalse($summary->listingActive);
    }

    public function test_only_the_named_buyer_reads_secrets_and_the_shop_reads_states_only(): void
    {
        $purchase = $this->sale($this->buyer, lines: 1);
        $issued = $this->service()->issueForPurchase($this->staff, $purchase)[0];

        $staffView = $this->service()->summariesForShop($this->staff, $purchase);
        $this->assertSame(CredentialState::Active, $staffView[$issued->token->purchase_item_id]->state);
        $this->assertNull($staffView[$issued->token->purchase_item_id]->secret);

        $walkIn = $this->sale(null, lines: 1);
        $this->service()->issueForPurchase($this->staff, $walkIn);

        foreach ([
            fn () => $this->service()->summariesForBuyer(User::factory()->create(), $purchase),
            fn () => $this->service()->summariesForBuyer($this->buyer, $walkIn),
            fn () => $this->service()->summariesForShop($this->buyer, $purchase),
            fn () => $this->service()->summariesForShop($this->staffOf(Shop::factory()->create()), $purchase),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected the read to be refused.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}

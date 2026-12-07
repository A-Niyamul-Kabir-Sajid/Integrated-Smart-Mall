<?php

namespace App\Modules\PurchaseVerification\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\PurchaseVerification\DTOs\CredentialSummaryData;
use App\Modules\PurchaseVerification\DTOs\IssuedCredentialData;
use App\Modules\PurchaseVerification\Enums\CredentialState;
use App\Modules\PurchaseVerification\Enums\PurchaseStatus;
use App\Modules\PurchaseVerification\Models\Purchase;
use App\Modules\PurchaseVerification\Models\PurchaseItem;
use App\Modules\PurchaseVerification\Models\TokenRedemption;
use App\Modules\PurchaseVerification\Models\VerificationToken;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Issues, rotates and revokes the credentials that back verified reviews; people see
 * a credential as the sale line's review key.
 *
 * Use policy: one credential per purchase line (a quantity of three still allows
 * one verified review of that listing), valid for 90 days unless the staff member
 * chooses another expiry of at most one year, and redeemable once. The raw secret
 * is returned a single time and never logged or audited. When the sale names a
 * buyer, an encrypted copy is kept for that buyer's account until the credential is
 * used or revoked (D-035); a walk-in sale's secret is not kept at all.
 */
class VerificationCredentialService
{
    public const DEFAULT_VALIDITY_DAYS = 90;

    public const MAX_VALIDITY_DAYS = 365;

    public function __construct(
        private CredentialSecrets $secrets,
        private AuditLogger $audit,
    ) {}

    /**
     * Issues the credential for a purchase line of a completed sale.
     */
    public function issueCredential(User $issuer, PurchaseItem $item, ?CarbonInterface $expiresAt = null): IssuedCredentialData
    {
        $purchase = $item->purchase;
        $shop = $purchase->shop;
        Gate::forUser($issuer)->authorize(Ability::WorkInShop->value, $shop);

        $this->ensureCompleted($purchase->status);
        $expiry = $this->expiry($expiresAt);

        if (VerificationToken::query()->where('purchase_item_id', $item->getKey())->exists()) {
            throw new BusinessRuleViolation('verification.already_issued', __('This purchase line already has a credential; reissue it to replace the secret.'));
        }

        $secret = $this->secrets->generate();

        try {
            $token = VerificationToken::query()->create([
                'purchase_item_id' => $item->getKey(),
                'token_digest' => $this->secrets->digest($secret),
                'buyer_secret' => $purchase->buyer_user_id === null ? null : $secret,
                'issued_by_user_id' => $issuer->getKey(),
                'issued_at' => now(),
                'expires_at' => $expiry,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('verification.already_issued', __('This purchase line already has a credential; reissue it to replace the secret.'));
        }

        $this->audit->record('verification.credential_issued', $token, [
            'purchase_item_id' => $item->getKey(),
            'expires_at' => $expiry->toIso8601String(),
        ], $shop->mall_id, $shop->getKey());

        return new IssuedCredentialData($token, $secret);
    }

    /**
     * Replaces the secret of a credential that has not been redeemed. The old secret stops
     * working immediately, the expiry restarts, and a revoked credential becomes usable again.
     */
    public function reissueCredential(User $issuer, VerificationToken $token, ?CarbonInterface $expiresAt = null): IssuedCredentialData
    {
        $item = $token->purchaseItem;
        $purchase = $item->purchase;
        $shop = $purchase->shop;
        Gate::forUser($issuer)->authorize(Ability::WorkInShop->value, $shop);

        $this->ensureCompleted($purchase->status);
        $expiry = $this->expiry($expiresAt);
        $secret = $this->secrets->generate();
        $buyerCopy = $purchase->buyer_user_id === null ? null : $secret;

        DB::transaction(function () use ($token, $issuer, $secret, $buyerCopy, $expiry): void {
            $locked = VerificationToken::query()->lockForUpdate()->findOrFail($token->getKey());
            $this->ensureNotRedeemed($locked);

            $locked->forceFill([
                'token_digest' => $this->secrets->digest($secret),
                'buyer_secret' => $buyerCopy,
                'issued_by_user_id' => $issuer->getKey(),
                'issued_at' => now(),
                'expires_at' => $expiry,
                'revoked_at' => null,
            ])->save();

            $token->setRawAttributes($locked->getAttributes(), true);
        });

        $this->audit->record('verification.credential_reissued', $token, [
            'purchase_item_id' => $item->getKey(),
            'expires_at' => $expiry->toIso8601String(),
        ], $shop->mall_id, $shop->getKey());

        return new IssuedCredentialData($token, $secret);
    }

    /**
     * Invalidates a credential that has not been redeemed. Revoking twice changes nothing.
     */
    public function revokeCredential(User $actor, VerificationToken $token): VerificationToken
    {
        $shop = $token->purchaseItem->purchase->shop;
        Gate::forUser($actor)->authorize(Ability::WorkInShop->value, $shop);

        $revoked = false;

        DB::transaction(function () use ($token, &$revoked): void {
            $locked = VerificationToken::query()->lockForUpdate()->findOrFail($token->getKey());
            $this->ensureNotRedeemed($locked);

            if ($locked->revoked_at === null) {
                $locked->forceFill(['revoked_at' => now(), 'buyer_secret' => null])->save();
                $token->setRawAttributes($locked->getAttributes(), true);
                $revoked = true;
            }
        });

        if ($revoked) {
            $this->audit->record('verification.credential_revoked', $token, ['purchase_item_id' => $token->purchase_item_id], $shop->mall_id, $shop->getKey());
        }

        return $token;
    }

    /**
     * Issues the credential of every line of a completed sale that has none yet. Recording a
     * sale calls this inside its own transaction, so a sale and its review keys are saved
     * together. The credentials come back in line order, each with its line loaded.
     *
     * @return list<IssuedCredentialData>
     */
    public function issueForPurchase(User $issuer, Purchase $purchase, ?CarbonInterface $expiresAt = null): array
    {
        $purchase->loadMissing('shop');
        $issued = [];

        foreach ($purchase->items()->whereDoesntHave('verificationToken')->orderBy('line_no')->get() as $item) {
            $credential = $this->issueCredential($issuer, $item->setRelation('purchase', $purchase), $expiresAt);
            $credential->token->setRelation('purchaseItem', $item);
            $issued[] = $credential;
        }

        return $issued;
    }

    /**
     * Where the credential of each line of the shop's sale stands, for its staff. Never the secret.
     *
     * @return array<string, CredentialSummaryData> keyed by purchase line id; a line without a credential is missing
     */
    public function summariesForShop(User $staff, Purchase $purchase): array
    {
        Gate::forUser($staff)->authorize(Ability::WorkInShop->value, $purchase->loadMissing('shop')->shop);

        return $this->summaries($purchase, withSecrets: false);
    }

    /**
     * The named buyer's own credentials of a sale, with the secret of each one that can still be used.
     *
     * @return array<string, CredentialSummaryData> keyed by purchase line id; a line without a credential is missing
     *
     * @throws AuthorizationException when the account is not the sale's named buyer
     */
    public function summariesForBuyer(User $buyer, Purchase $purchase): array
    {
        if ($purchase->buyer_user_id === null || $purchase->buyer_user_id !== $buyer->getKey()) {
            throw new AuthorizationException;
        }

        return $this->summaries($purchase, withSecrets: true);
    }

    /**
     * @return array<string, CredentialSummaryData>
     */
    private function summaries(Purchase $purchase, bool $withSecrets): array
    {
        $items = $purchase->items()
            ->whereHas('verificationToken')
            ->with(['listing:shop_product_id,status', 'verificationToken' => fn ($query) => $query->withExists('redemption')])
            ->get();

        $summaries = [];

        foreach ($items as $item) {
            $token = $item->verificationToken;

            $state = match (true) {
                (bool) $token->redemption_exists => CredentialState::Used,
                $token->isRevoked() => CredentialState::Revoked,
                $purchase->status !== PurchaseStatus::Completed => CredentialState::PurchaseEnded,
                $token->isExpired() => CredentialState::Expired,
                default => CredentialState::Active,
            };

            $summaries[$item->getKey()] = new CredentialSummaryData(
                verificationTokenId: $token->getKey(),
                purchaseItemId: $item->getKey(),
                shopProductId: $item->shop_product_id,
                listingActive: $item->listing?->status === 'active',
                state: $state,
                expiresAt: $token->expires_at,
                secret: $withSecrets && $state === CredentialState::Active ? $this->buyerCopy($token) : null,
            );
        }

        return $summaries;
    }

    /**
     * The kept copy of the secret, or null when there is none or it can no longer be read
     * (for example after the application key changed); the shop can then replace the key.
     */
    private function buyerCopy(VerificationToken $token): ?string
    {
        try {
            return $token->buyer_secret;
        } catch (DecryptException) {
            return null;
        }
    }

    private function ensureCompleted(PurchaseStatus $status): void
    {
        if ($status !== PurchaseStatus::Completed) {
            throw new BusinessRuleViolation('verification.purchase_not_completed', __('Credentials are only issued for completed sales.'));
        }
    }

    /**
     * A redeemed credential is spent: it backs a verified review, so its secret can no longer be replaced or revoked.
     */
    private function ensureNotRedeemed(VerificationToken $token): void
    {
        if (TokenRedemption::query()->whereKey($token->getKey())->exists()) {
            throw new BusinessRuleViolation('verification.already_redeemed', __('This credential was already redeemed and can no longer be changed.'));
        }
    }

    private function expiry(?CarbonInterface $expiresAt): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $expiry = $expiresAt === null ? $now->addDays(self::DEFAULT_VALIDITY_DAYS) : CarbonImmutable::instance($expiresAt);

        if ($expiry->lessThanOrEqualTo($now) || $expiry->greaterThan($now->addDays(self::MAX_VALIDITY_DAYS))) {
            throw new BusinessRuleViolation('verification.invalid_expiry', __('Choose an expiry between now and :days days from now.', ['days' => self::MAX_VALIDITY_DAYS]));
        }

        return $expiry;
    }
}

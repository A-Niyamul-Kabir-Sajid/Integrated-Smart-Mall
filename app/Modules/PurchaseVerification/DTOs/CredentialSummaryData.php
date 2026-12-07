<?php

namespace App\Modules\PurchaseVerification\DTOs;

use App\Modules\PurchaseVerification\Enums\CredentialState;
use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * The credential (review key) of one purchase line as its holder or the shop sees it.
 * The secret is filled in only for the named buyer of the sale, and only while the
 * key can still be used; it is kept out of dumps and serialisation.
 */
final readonly class CredentialSummaryData
{
    public function __construct(
        public string $verificationTokenId,
        public string $purchaseItemId,
        public string $shopProductId,
        public bool $listingActive,
        public CredentialState $state,
        public CarbonImmutable $expiresAt,
        #[SensitiveParameter] public ?string $secret = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['token' => $this->verificationTokenId, 'state' => $this->state->value, 'secret' => $this->secret === null ? null : '[hidden]'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return ['token' => $this->verificationTokenId, 'state' => $this->state->value];
    }
}

<?php

namespace App\Modules\PurchaseVerification\DTOs;

use App\Modules\PurchaseVerification\Models\VerificationToken;
use SensitiveParameter;

/**
 * A freshly issued credential (review key): the stored record and the raw secret.
 *
 * Show the secret to the shop staff once (copy or QR) and drop it. Staff cannot
 * recover it later, only replace it by reissuing; the sale's named buyer, if any, can
 * open the encrypted copy kept for their account (D-035). The secret is kept out of
 * dumps and serialisation so it cannot slip into a log.
 */
final readonly class IssuedCredentialData
{
    public function __construct(
        public VerificationToken $token,
        #[SensitiveParameter] public string $secret,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['token' => $this->token->getKey(), 'secret' => '[hidden]'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return ['token' => $this->token->getKey()];
    }
}

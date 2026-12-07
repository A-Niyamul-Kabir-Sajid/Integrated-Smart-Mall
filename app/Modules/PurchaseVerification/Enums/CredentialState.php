<?php

namespace App\Modules\PurchaseVerification\Enums;

/**
 * Where a credential (a review key) stands, for the people who hold or hand it out.
 * Checked in the order of redemption's own rules: used first, then revoked, then the
 * sale, then the expiry.
 */
enum CredentialState: string
{
    case Active = 'active';
    case Used = 'used';
    case Revoked = 'revoked';
    case PurchaseEnded = 'purchase_ended';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Ready to use'),
            self::Used => __('Used for a review'),
            self::Revoked => __('Revoked'),
            self::PurchaseEnded => __('Sale voided or refunded'),
            self::Expired => __('Expired'),
        };
    }

    /**
     * Whether staff may still replace the secret: only a key that was not used and whose sale stands.
     */
    public function canBeReplaced(): bool
    {
        return in_array($this, [self::Active, self::Revoked, self::Expired], true);
    }
}

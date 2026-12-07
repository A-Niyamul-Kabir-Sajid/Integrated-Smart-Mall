<?php

namespace App\Modules\ShopOwnerOperations\DTOs;

use App\Modules\PurchaseVerification\DTOs\IssuedCredentialData;
use App\Modules\PurchaseVerification\Models\Purchase;

/**
 * A counter sale as it was just recorded: the sale and the review key issued for each of
 * its lines. The keys' secrets are shown to the staff member once and then dropped.
 */
final readonly class RecordedSaleData
{
    /**
     * @param  list<IssuedCredentialData>  $reviewKeys  in line order, each token with its purchase line loaded
     */
    public function __construct(
        public Purchase $purchase,
        public array $reviewKeys,
    ) {}
}

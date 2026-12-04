<?php

namespace App\Modules\MallShopDirectory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * What the map service shows of a shop changed: its name, unit codes,
 * opening schedule or status. $version is the shop's new directory_version.
 * Dispatched only after the change is committed (ISM-197, D-032).
 */
final class ShopDirectoryChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $shopId,
        public readonly string $mallId,
        public readonly int $version,
    ) {}
}

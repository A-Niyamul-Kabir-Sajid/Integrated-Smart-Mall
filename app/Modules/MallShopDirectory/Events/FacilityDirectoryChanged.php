<?php

namespace App\Modules\MallShopDirectory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * What the map service shows of a facility changed: it was created, or its
 * name, type, floor, accessibility, status or location note changed.
 * $version is the facility's new directory_version. Dispatched only after
 * the change is committed (ISM-94, D-033).
 */
final class FacilityDirectoryChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $facilityId,
        public readonly string $mallId,
        public readonly int $version,
    ) {}
}

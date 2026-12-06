<?php

namespace App\Modules\MallOwnerAdmin\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An ad or sign of a mall's maps was created, changed or removed (ISM-198, D-033). $version
 * is its new content_version. Dispatched only after the change is committed.
 */
final class MapDisplayChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $displayId,
        public readonly string $mallId,
        public readonly int $version,
    ) {}
}

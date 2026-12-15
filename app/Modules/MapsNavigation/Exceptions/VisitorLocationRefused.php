<?php

namespace App\Modules\MapsNavigation\Exceptions;

use RuntimeException;

/**
 * A scanned QR code did not set the visitor's place; the place they had
 * before is kept. $reason is one of not_a_location_code, other_mall,
 * unknown, retired, no_map, floor_hidden or unavailable.
 */
class VisitorLocationRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}

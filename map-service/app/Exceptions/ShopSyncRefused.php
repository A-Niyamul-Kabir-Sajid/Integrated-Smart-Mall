<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A change to a map's shops that cannot be made (ISM-197). The reason is
 * still_assigned (detaching a shop whose entrances are assigned; entrances
 * names them), not_editor (another mall edits the map's shop list; this
 * key only views it), not_attached (the shop is not attached to the map) or
 * not_an_entrance (the node is no shop entrance of the map).
 */
class ShopSyncRefused extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $entrances
     */
    public function __construct(public readonly string $reason, string $message, public readonly array $entrances = [])
    {
        parent::__construct($message);
    }

    /**
     * The HTTP status the API answers with.
     */
    public function status(): int
    {
        return match ($this->reason) {
            'not_editor' => 403,
            'still_assigned' => 409,
            default => 422,
        };
    }
}

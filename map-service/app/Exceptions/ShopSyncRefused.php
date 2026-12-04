<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A change to a map's shops that cannot be made (ISM-197). The reason is
 * still_assigned (detaching a shop whose entrances are assigned; entrances
 * names them), other_mall (the map holds another mall's shops), not_attached
 * (the shop is not attached to the map) or not_an_entrance (the node is no
 * shop entrance of the map).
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
        return in_array($this->reason, ['still_assigned', 'other_mall'], true) ? 409 : 422;
    }
}

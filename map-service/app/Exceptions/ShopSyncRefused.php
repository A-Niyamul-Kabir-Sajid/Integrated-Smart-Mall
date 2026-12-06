<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A change to a map's shops, facilities or ads and signs that cannot be made
 * (ISM-197, ISM-94, ISM-198). The reason is still_assigned (detaching a shop
 * whose entrances are assigned; entrances names them), still_linked
 * (detaching a facility linked to a node), still_placed (detaching an ad or
 * sign placed on the map), removed (registering an ad or sign the app
 * removed), not_editor (another mall edits the map's directory;
 * this key only views it), not_attached (the shop is not attached to the
 * map), not_an_entrance (the node is no shop entrance of the map),
 * not_a_node (no such node on the map) or wrong_floor (the node is not on
 * the facility's floor).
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
            'still_assigned', 'still_linked', 'still_placed', 'removed' => 409,
            default => 422,
        };
    }
}

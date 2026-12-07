<?php

namespace App\Modules\MapsNavigation\Contracts;

/**
 * Records another module keeps for the mall's maps and registers with the map service, such
 * as MallOwnerAdmin's ads and signs (ISM-198, D-033). maps:register runs every source tagged
 * MapContentSource::TAG under its kind, so a module that owns such records plugs into the
 * command without MapsNavigation depending on it.
 */
interface MapContentSource
{
    public const TAG = 'maps.content-sources';

    /**
     * The kind the command names it by, such as "displays".
     */
    public function kind(): string;

    /**
     * The column heading of one record, such as "Ad or sign".
     */
    public function label(): string;

    /**
     * Ids of the mall's records to register.
     *
     * @return list<string>
     */
    public function registrableIds(string $mallId): array;

    /**
     * Registers one record with the mall's own key; null when it no longer exists.
     *
     * @return array{name: string, answer: array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}}|null
     *
     * @throws MapServiceUnavailable
     */
    public function register(string $mallId, string $id): ?array;
}

<?php

namespace App\Modules\MapsNavigation\Contracts;

/**
 * Access to the separate map service (map-service/, decisions D-020 and
 * D-021): published maps, their map package, shop signs and advertisements,
 * QR checkpoints, routes and links to the embedded map, and the mall's shops
 * on its maps (ISM-197, D-032). Each mall may have its own key
 * (MAP_SERVICE_KEYS); its abilities on the map service decide whether the
 * mall only views its map or also keeps its shops there (shops:sync).
 * MAP_SERVICE_KEY serves the malls without one, for viewing only.
 * Floor files and images come back as temporary signed URLs that a browser
 * can load directly; the API key never leaves the server.
 */
interface MapServiceGateway
{
    /**
     * The same access with the mall's resolved key (saved UI key, else
     * MAP_SERVICE_KEYS, else MAP_SERVICE_KEY unless explicitly disconnected).
     */
    public function forMall(string $mallId): MapServiceGateway;

    /**
     * Read-only capability and identity check for a candidate or active API
     * key against the configured map service (GET /api/v1/key).
     *
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable
     */
    public function inspectKey(string $apiKey, ?string $mallSlug = null): array;

    /**
     * Published maps: id, name, floor_codes, stats, annotations_count, ...
     *
     * @return list<array<string, mixed>>
     *
     * @throws MapServiceUnavailable
     */
    public function maps(): array;

    /**
     * The full map package of one published map, with file_urls.
     *
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable
     */
    public function package(string $mapId): array;

    /**
     * Signs and advertisements of one published map, optionally filtered.
     *
     * @param  array{floor?: string, unit_code?: string, kind?: string}  $filters
     * @return list<array<string, mixed>>
     *
     * @throws MapServiceUnavailable
     */
    public function annotations(string $mapId, array $filters = []): array;

    /**
     * The mall's published map: id, name, floor_codes, stats and places
     * (floors, units, facilities, facility_types, checkpoints).
     *
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable reason no_map when the mall has none
     */
    public function mall(string $mallSlug): array;

    /**
     * Where a scanned QR code puts the visitor: checkpoint_code, label,
     * mall_ref, floor_code, node, qr and start (a place for routes).
     *
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable reason unknown, retired, not_on_map or no_map
     */
    public function checkpoint(string $slug): array;

    /**
     * A route on the mall's published map. Places are written kind:value
     * (checkpoint:, unit:, shop:, facility:, facility-type:, node:, point:).
     * A unit or shop stands for all its doors: the route goes to the nearest.
     *
     * @param  list<string>  $to  destinations, visited in order
     * @param  'time'|'distance'  $cost
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable reason unknown_place, unreachable or closed (the destination is hidden or closed now)
     */
    public function route(string $mallSlug, string $from, array $to, bool $stepFree = false, string $cost = 'time'): array;

    /**
     * Walking distances from one place to up to 50 places on the mall's
     * published map (ISM-206), each exactly what route() would give for
     * that one place. Each result has place, label, status (ok,
     * unreachable, closed, floor_hidden or unknown_place), message and,
     * when ok, length_m, seconds, minutes, node_code and floor_code.
     *
     * @param  list<string>  $to
     * @param  list<string>  $hiddenFloors  floor codes hidden from visitors
     * @return array{from?: array<string, mixed>, results?: list<array<string, mixed>>, computed_at?: string}
     *
     * @throws MapServiceUnavailable reason unknown_place or floor_hidden (the start), no_map, or an outage
     */
    public function distances(string $mallSlug, string $from, array $to, bool $stepFree = false, array $hiddenFloors = []): array;

    /**
     * A short-lived signed link to the embedded map, for an iframe.
     *
     * @param  array{map_id?: string|null, from?: string|null, to?: list<string>, step_free?: bool, cost?: string, lang?: string, hidden_floors?: list<string>}  $options
     * @return array{url: string, expires_at: string, map_id: string, mall_ref: string|null}
     *
     * @throws MapServiceUnavailable reason no_map, unknown_place, no_origins or all_floors_hidden
     */
    public function embedLink(string $mallSlug, array $options = []): array;

    /**
     * A short-lived signed link that opens the map service's 3D ISM Map Viewer
     * (/viewer/index.html?map=<id>) for a mall whose own API key has proper
     * configuration access. Never uses the shared read-only MAP_SERVICE_KEY.
     *
     * @return array{url: string, expires_at: string, map_id: string, map_name: string, status: string}
     *
     * @throws MapServiceUnavailable reason disconnected, no_mall_key, no_mall, missing_ability, not_editor or no_map
     */
    public function viewerLink(string $mallId, ?string $mallSlug = null, ?string $mapId = null, ?string $returnUrl = null): array;

    /**
     * Renames a map in the map service on behalf of the owning mall's
     * administrator. Uses the mall's own configure/sync API key.
     *
     * @return array<string, mixed>
     *
     * @throws MapServiceUnavailable reason disconnected, no_mall_key, no_mall, missing_ability, not_editor, no_map, or HTTP 422 validation error
     */
    public function renameMap(string $mallId, string $mapId, string $name): array;

    /**
     * Whether the mall has its own key (MAP_SERVICE_KEYS). Only a mall's own
     * key sends its shops, and only when the map service gave it shops:sync.
     */
    public function hasMallKey(string $mallId): bool;

    /**
     * Sends a shop's name, unit codes, opening schedule, time zone and version to every map
     * of the mall's key the shop is attached to. The map service keeps the newest version:
     * details says created, updated, unchanged (same version) or stale (older version).
     *
     * @param  array{name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int}  $details
     * @return array{details: string, maps: list<string>}
     *
     * @throws MapServiceUnavailable reason not_attached (404) when no map of the key has the shop, missing_ability (403) when the key only views
     */
    public function syncShop(string $mallId, string $shopId, array $details): array;

    /**
     * Registers a shop (D-033): sends its details and attaches it to every map of the mall's
     * key whose shop list the mall edits, except maps it was detached from on purpose. Safe to
     * repeat; maps is empty while the mall edits no map, and a stale version attaches nowhere.
     *
     * @param  array{name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int}  $details
     * @return array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     *
     * @throws MapServiceUnavailable reason missing_ability (403) when the key only views, no_mall (403)
     */
    public function registerShop(string $mallId, string $shopId, array $details): array;

    /**
     * Registers a facility (ISM-94, D-033): sends its details and lists it on every map of the
     * mall's key whose directory the mall edits, except maps it was detached from on purpose.
     * Safe to repeat. Placing it on a node is done in the map service's 3D editor only.
     *
     * @param  array{name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null, version: int}  $details
     * @return array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     *
     * @throws MapServiceUnavailable reason missing_ability (403) when the key has no facilities:sync, no_mall (403)
     */
    public function registerFacility(string $mallId, string $facilityId, array $details): array;

    /**
     * Registers an ad or sign (ISM-198, D-033): sends its content and lists it on every map of
     * the mall's key whose directory the mall edits, except maps it was detached from on
     * purpose. Safe to repeat. The picture is sent whole as a data URL (or null for none); the
     * map service keeps the file it has when the bytes are the same. Placing it is done in the
     * map service's 3D editor only.
     *
     * @param  array{kind: string, text: string, subtitle: string, picture: string|null, schedule: array<string, mixed>|null, hidden: bool, version: int}  $content
     * @return array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     *
     * @throws MapServiceUnavailable reason missing_ability (403) when the key has no displays:sync, no_mall (403), removed (409) after it was removed
     */
    public function registerDisplay(string $mallId, string $displayId, array $content): array;

    /**
     * Removes an ad or sign from every map of the mall, placed or not; it can never be
     * registered again. Safe to repeat.
     *
     * @throws MapServiceUnavailable reason missing_ability (403) when the key has no displays:sync, no_mall (403)
     */
    public function removeDisplay(string $mallId, string $displayId): void;

    /**
     * Attaches a shop to a map with its current details; safe to repeat. It also undoes an
     * earlier detach from that map, so registering reaches it again.
     *
     * @param  array{name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int}  $details
     * @return array{attached: bool, details: string, shop: array<string, mixed>}
     *
     * @throws MapServiceUnavailable reason not_editor (403) when another mall edits the map's shop list
     */
    public function attachShop(string $mallId, string $mapId, string $shopId, array $details): array;

    /**
     * Detaches a shop from a map; nothing happens when it is not attached. It stays off that
     * map: registering it skips the map until it is attached there again.
     *
     * @throws MapServiceUnavailable reason still_assigned (409) while entrances are assigned to it, not_editor (403)
     */
    public function detachShop(string $mallId, string $mapId, string $shopId): void;

    /**
     * The shops attached to a map (shop_id, name, codes, schedule, version,
     * entrances, ...) and the mall that edits the list; other malls view it.
     *
     * @return array{shops: list<array<string, mixed>>, editor_mall_id: string|null}
     *
     * @throws MapServiceUnavailable
     */
    public function mapShops(string $mallId, string $mapId): array;
}

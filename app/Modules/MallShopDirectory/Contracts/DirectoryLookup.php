<?php

namespace App\Modules\MallShopDirectory\Contracts;

use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use Illuminate\Support\Collection;

/**
 * Read-only directory facts other modules depend on. Changes to directory data
 * go through ShopService, MallService and FloorService, never through this contract.
 *
 * Consumers: ProductsCatalogue (which shops may sell, which are visible),
 * MapsNavigation (floors, shop locations and what the map service is sent of a shop), ShopOwnerOperations and
 * MallOwnerAdmin (the shop or mall being worked on).
 */
interface DirectoryLookup
{
    /**
     * The active mall with this slug, or null for drafts, archived and unknown malls.
     */
    public function activeMallBySlug(string $slug): ?Mall;

    /**
     * Any shop by id regardless of status, for workspaces that manage it; null when unknown.
     */
    public function shop(string $shopId): ?Shop;

    /**
     * Whether the shop may offer products to customers: it exists and is active.
     */
    public function isShopOperational(string $shopId): bool;

    /**
     * Ids of the mall's shops customers may see (active or closed).
     *
     * @return list<string>
     */
    public function listedShopIds(string $mallId): array;

    /**
     * The mall's shops customers may see (active or closed) with their units and floors loaded,
     * by name. For consumers that need names and locations of every listed shop at once.
     *
     * @return Collection<int, Shop>
     */
    public function listedShops(string $mallId): Collection;

    /**
     * Ids of the mall's active shops, the only ones whose listings customers may buy from.
     *
     * @return list<string>
     */
    public function operationalShopIds(string $mallId): array;

    /**
     * The mall's active floors in display order.
     *
     * @return Collection<int, Floor>
     */
    public function floorsOf(string $mallId): Collection;

    /**
     * The shop's current (non-archived) units with their floors, for map entrances.
     *
     * @return Collection<int, ShopUnit>
     */
    public function locationsOf(string $shopId): Collection;

    /**
     * What the map service is sent of a shop (ISM-197, D-032): its mall, name, current unit
     * codes, opening schedule in the shared format (ShopSchedule; null, closed, unless the shop
     * is active), the mall's time zone, its directory version and whether it is active (only
     * an active shop is registered with the mall's maps, D-033). Null when unknown.
     *
     * @return array{mall_id: string, name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int, active: bool}|null
     */
    public function mapDetails(string $shopId): ?array;

    /**
     * Batch-loaded map details for all active shops of one mall, keyed by shop_id.
     *
     * @return array<string, array{mall_id: string, name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int, active: bool}>
     */
    public function mapDetailsForMall(string $mallId): array;

    /**
     * What the map service is sent of a facility (ISM-94, D-033): its mall, name, type, the
     * code of its floor, whether it is step-free, its status, location note and directory
     * version. Null when unknown.
     *
     * @return array{mall_id: string, name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null, version: int}|null
     */
    public function facilityMapDetails(string $facilityId): ?array;

    /**
     * Batch-loaded map details for all non-archived facilities of one mall, keyed by facility_id.
     *
     * @return array<string, array{mall_id: string, name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null, version: int}>
     */
    public function facilityMapDetailsForMall(string $mallId): array;

    /**
     * Ids of the mall's facilities that are not archived, for registering them with its maps.
     *
     * @return list<string>
     */
    public function mapFacilityIds(string $mallId): array;
}

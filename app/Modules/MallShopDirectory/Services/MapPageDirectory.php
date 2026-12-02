<?php

namespace App\Modules\MallShopDirectory\Services;

use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * The directory data around the embedded map (MapsNavigation's map page): the listed shops
 * with their units and opening state for "Find on the map", the shop chosen as destination,
 * the floors and the facility summary. The map itself comes from the map service.
 */
class MapPageDirectory
{
    public function __construct(private DirectoryService $directory, private OpeningStatusService $openingStatus, private FacilityService $facilities) {}

    /**
     * @param  string|null  $destination  the map place the page routes to, e.g. "unit:G-03"
     * @return array{mapShops: Collection<int, Shop>, mapCategories: Collection<int, mixed>, mapFloors: Collection<int, Floor>, mapFacilities: Collection<int, array{type: string, count: int, floors: list<string>}>, selectedShop: Shop|null, selectedUnit: ShopUnit|null, shopCount: int, openShopCount: int}
     */
    public function forMapPage(Mall $mall, ?string $destination): array
    {
        $now = Date::now();
        $openShopIds = $this->directory->openShopIds($mall);

        $shops = Shop::query()->whereBelongsTo($mall)->listed()
            ->with(['category', 'openingHours', 'units' => fn ($units) => $units->where('status', '!=', 'archived')->with('floor')->orderBy('unit_code')])
            ->orderBy('name')
            ->get()
            ->each(fn (Shop $shop): Shop => $shop
                ->setAttribute('is_open_now', in_array($shop->getKey(), $openShopIds, true))
                ->setAttribute('closes_at', $this->openingStatus->closesAt($shop->openingHours, $now, $mall->timezone)));

        $floors = $mall->floors()->active()->get()->sortByDesc('sort_order')->values()
            ->each(fn (Floor $floor): Floor => $floor->setAttribute('listed_shops_count', $shops->filter(fn (Shop $shop): bool => $shop->units->contains('floor_id', $floor->getKey()))->count()));

        $unitCode = is_string($destination) && str_starts_with($destination, 'unit:') ? substr($destination, 5) : null;
        $selectedShop = $unitCode === null ? null : $shops->first(fn (Shop $shop): bool => $shop->units->contains('unit_code', $unitCode));

        return [
            'mapShops' => $shops,
            'mapCategories' => $shops->pluck('category')->filter()->unique('shop_category_id')->sortBy('name')->values(),
            'mapFloors' => $floors,
            'mapFacilities' => $this->facilities->find($mall)
                ->groupBy(fn (Facility $facility): string => $facility->facility_type->value)
                ->map(fn (Collection $group, string $type): array => ['type' => $type, 'count' => $group->count(), 'floors' => $group->map(fn (Facility $facility): string => $facility->floor->name)->unique()->values()->all()])
                ->values(),
            'selectedShop' => $selectedShop,
            'selectedUnit' => $selectedShop?->units->firstWhere('unit_code', $unitCode),
            'shopCount' => $shops->count(),
            'openShopCount' => count($openShopIds),
        ];
    }
}

<?php

namespace App\Modules\MallShopDirectory\Services;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use Illuminate\Support\Collection;

class DirectoryLookupService implements DirectoryLookup
{
    public function activeMallBySlug(string $slug): ?Mall
    {
        return Mall::query()->active()->where('slug', $slug)->first();
    }

    public function shop(string $shopId): ?Shop
    {
        return Shop::query()->find($shopId);
    }

    public function isShopOperational(string $shopId): bool
    {
        return Shop::query()->whereKey($shopId)->where('status', ShopStatus::Active->value)->exists();
    }

    /**
     * @return list<string>
     */
    public function listedShopIds(string $mallId): array
    {
        return Shop::query()->where('mall_id', $mallId)->listed()->orderBy('shop_id')->pluck('shop_id')->all();
    }

    /**
     * @return Collection<int, Shop>
     */
    public function listedShops(string $mallId): Collection
    {
        return Shop::query()->where('mall_id', $mallId)->listed()->with('units.floor')->orderBy('name')->orderBy('shop_id')->get();
    }

    /**
     * @return list<string>
     */
    public function operationalShopIds(string $mallId): array
    {
        return Shop::query()->where('mall_id', $mallId)->where('status', ShopStatus::Active->value)->orderBy('shop_id')->pluck('shop_id')->all();
    }

    /**
     * @return Collection<int, Floor>
     */
    public function floorsOf(string $mallId): Collection
    {
        return Floor::query()->where('mall_id', $mallId)->active()->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, ShopUnit>
     */
    public function locationsOf(string $shopId): Collection
    {
        return ShopUnit::query()
            ->where('shop_id', $shopId)
            ->where('status', '!=', 'archived')
            ->with('floor')
            ->orderBy('unit_code')
            ->get();
    }

    /**
     * @return array{mall_id: string, name: string, codes: list<string>, schedule: array<string, mixed>|null, timezone: string, version: int, active: bool}|null
     */
    public function mapDetails(string $shopId): ?array
    {
        $shop = Shop::query()->with('mall')->find($shopId);

        if ($shop === null) {
            return null;
        }

        return [
            'mall_id' => $shop->mall_id,
            'name' => $shop->name,
            'codes' => $this->locationsOf($shopId)->pluck('unit_code')->unique()->values()->all(),
            'schedule' => $shop->status === ShopStatus::Active ? $shop->opening_schedule : null,
            'timezone' => $shop->mall->timezone,
            'version' => (int) $shop->directory_version,
            'active' => $shop->status === ShopStatus::Active,
        ];
    }
}

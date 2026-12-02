<?php

namespace App\Modules\ParkingFacilities\Providers;

use App\Core\Modules\ModuleServiceProvider;
use App\Modules\ParkingFacilities\Services\ParkingZoneService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewInstance;

/**
 * Registers ParkingFacilities: the facility finder, saved parking and the mall
 * administrators' facility and parking-zone screens (decision D-013).
 */
class ParkingFacilitiesServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('parking', fn (Request $request): Limit => Limit::perMinute(20)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // The mall home (MallShopDirectory) and the map page (MapsNavigation) list parking floors with their zones and spaces.
        View::composer(['customer.malls.show', 'customer.maps.show'], function (ViewInstance $view): void {
            $mall = $view->getData()['mall'] ?? null;

            if ($mall !== null) {
                $view->with('parkingByFloor', app(ParkingZoneService::class)->activeZonesOf($mall)->groupBy('floor_id')
                    ->map(fn ($zones): array => ['zones' => $zones->count(), 'spaces' => (int) $zones->sum('capacity')])->all());
            }
        });
    }
}

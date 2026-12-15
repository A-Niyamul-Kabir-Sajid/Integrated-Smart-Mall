<?php

namespace App\Modules\MapsNavigation\Providers;

use App\Core\Modules\ModuleServiceProvider;
use App\Modules\MallShopDirectory\Events\FacilityDirectoryChanged;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MapsNavigation\Adapters\HttpMapServiceGateway;
use App\Modules\MapsNavigation\Console\CheckMapService;
use App\Modules\MapsNavigation\Console\ManageMapShops;
use App\Modules\MapsNavigation\Console\RegisterMapContent;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Listeners\SyncFacilityToMapService;
use App\Modules\MapsNavigation\Listeners\SyncShopToMapService;
use App\Modules\MapsNavigation\Services\MapServiceCredentialResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Registers MapsNavigation: the client of the separate map service, which
 * owns maps, the navigation graph, QR checkpoints and routes (decisions
 * D-020 and D-021), and the visitor's map pages. The module has no tables.
 * Shop and facility changes are sent to the map service after they commit
 * (ISM-197, ISM-94).
 */
class MapsNavigationServiceProvider extends ModuleServiceProvider
{
    /**
     * @var array<class-string, list<class-string>>
     */
    protected array $listen = [
        ShopDirectoryChanged::class => [SyncShopToMapService::class],
        FacilityDirectoryChanged::class => [SyncFacilityToMapService::class],
    ];

    public function register(): void
    {
        $this->app->bind(MapServiceGateway::class, fn ($app): MapServiceGateway => new HttpMapServiceGateway($app->make(MapServiceCredentialResolver::class)));
    }

    public function boot(): void
    {
        parent::boot();

        $this->commands([CheckMapService::class, ManageMapShops::class, RegisterMapContent::class]);

        // Each map page view asks the map service for a new embed link.
        RateLimiter::for('maps', fn (Request $request): Limit => Limit::perMinute(30)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Each scan asks the map service where a QR code hangs.
        RateLimiter::for('map-location', fn (Request $request): Limit => Limit::perMinute(20)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}

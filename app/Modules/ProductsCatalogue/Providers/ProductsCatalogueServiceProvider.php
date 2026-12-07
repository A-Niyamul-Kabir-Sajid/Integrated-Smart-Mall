<?php

namespace App\Modules\ProductsCatalogue\Providers;

use App\Core\Modules\ModuleServiceProvider;
use App\Modules\ProductsCatalogue\Contracts\CatalogueLookup;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Services\ProductDiscoveryService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewInstance;

/**
 * Registers ProductsCatalogue: shared products, shop listings and customer discovery.
 */
class ProductsCatalogueServiceProvider extends ModuleServiceProvider
{
    public const SHOP_PREVIEW_LIMIT = 6;

    public function register(): void
    {
        $this->app->bind(CatalogueLookup::class, ProductDiscoveryService::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Public product pages resolve active products by id; malformed ids are 404 before any query.
        Route::bind('publicProduct', function (string $id): Product {
            abort_unless(Str::isUuid($id), 404);

            return Product::query()->active()->findOrFail($id);
        });

        // Pushes a shop's active products into the shop landing page so MallShopDirectory needs no dependency on ProductsCatalogue.
        View::composer('customer.shops.show', function (ViewInstance $view): void {
            $mall = $view->getData()['mall'] ?? null;
            $shop = $view->getData()['shop'] ?? null;

            if ($mall !== null && $shop !== null) {
                $view->with(
                    'shopProducts',
                    app(CatalogueLookup::class)->searchProducts(
                        $mall,
                        ['shop' => $shop->slug, 'sort' => 'name'],
                        self::SHOP_PREVIEW_LIMIT,
                    ),
                );
            }
        });
    }
}

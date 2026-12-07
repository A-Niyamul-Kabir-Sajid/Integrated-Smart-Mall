<?php

namespace App\Modules\ProductsCatalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\ProductsCatalogue\Contracts\CatalogueLookup;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Models\ProductCategory;
use App\Modules\ProductsCatalogue\Services\ProductDiscoveryService;
use App\Modules\SharedPlatform\Enums\ActivityType;
use App\Modules\SharedPlatform\Events\VisitorActivity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customer product pages: search, product offers across shops and comparison.
 */
class ProductController extends Controller
{
    public const MAX_COMPARED = 4;

    public function index(Request $request, Mall $publicMall, CatalogueLookup $catalogue, DirectoryLookup $directory): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'shop' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($request->filled('min_price'), ['gte:min_price'])],
            'available_only' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ProductDiscoveryService::SORTS)],
        ]);

        $products = $catalogue->searchProducts($publicMall, [...$filters, 'available_only' => $request->boolean('available_only')]);
        $activeShop = filled($filters['shop'] ?? null)
            ? $directory->listedShops($publicMall->getKey())->firstWhere('slug', $filters['shop'])
            : null;

        if (filled($filters['q'] ?? null) && (int) $request->query('page', 1) <= 1) {
            VisitorActivity::report(new VisitorActivity(ActivityType::ProductSearch, $publicMall->getKey(), term: $filters['q'], resultCount: $products->total(), category: $filters['category'] ?? null));
        }

        return view('customer.products.index', [
            'mall' => $publicMall,
            'products' => $products,
            'filters' => $filters,
            'activeShop' => $activeShop,
            'categories' => ProductCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function show(Mall $publicMall, Product $publicProduct, CatalogueLookup $catalogue): View
    {
        $offers = $catalogue->offersFor($publicMall, $publicProduct);

        abort_if($offers->isEmpty(), 404);

        VisitorActivity::report(new VisitorActivity(ActivityType::ProductView, $publicMall->getKey(), productId: $publicProduct->getKey()));

        return view('customer.products.show', [
            'mall' => $publicMall,
            'product' => $publicProduct->load(['category', 'images']),
            'offers' => $offers,
        ]);
    }

    public function compare(Request $request, Mall $publicMall, CatalogueLookup $catalogue): View
    {
        $ids = $request->validate([
            'listings' => ['required', 'array', 'min:1', 'max:'.self::MAX_COMPARED],
            'listings.*' => ['uuid'],
        ], [
            'listings.required' => __('Tick at least one shop to compare.'),
            'listings.min' => __('Tick at least one shop to compare.'),
            'listings.max' => __('You can compare up to :max offers at a time.'),
            'listings.*.uuid' => __('That offer could not be found.'),
        ])['listings'];

        return view('customer.products.compare', [
            'mall' => $publicMall,
            'listings' => collect(array_unique($ids))
                ->map(fn (string $id) => $catalogue->visibleListing($publicMall, $id))
                ->filter()
                ->values(),
        ]);
    }
}

<?php

/*
 * Prints every full URL and id the manual guide files refer to, for the data that is
 * in the database right now (ids are random and change after migrate:fresh --seed).
 * Read-only: it changes nothing.
 *
 *   php artisan tinker guide/TestByYourself/scripts/show-links.php
 *
 * Optional environment variable: BASE_URL (default http://127.0.0.1:8000).
 */

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\ReviewsModeration\Models\Review;

$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$mall = Mall::query()->where('slug', 'niagara-city-mall')->firstOrFail();
$mallUrl = "{$base}/malls/{$mall->slug}";

echo "\n== MALL ==\n";
echo "Mall id          : {$mall->getKey()}\n";
echo "Mall home        : {$mallUrl}\n";
echo "Shop directory   : {$mallUrl}/shops\n";
echo "Products         : {$mallUrl}/products\n";
echo "Moderation desk  : {$base}/admin/malls/{$mall->getKey()}/moderation   (mall.admin@demo.test)\n";
echo "Admin home       : {$base}/admin/malls/{$mall->getKey()}   (mall.admin@demo.test)\n";
echo "Admin shops      : {$base}/admin/malls/{$mall->getKey()}/shops\n";
echo "Admin floors     : {$base}/admin/malls/{$mall->getKey()}/floors\n";
echo "Activity log     : {$base}/admin/malls/{$mall->getKey()}/activity\n";
echo "Announcements    : {$base}/admin/malls/{$mall->getKey()}/announcements\n";
echo "Complaints desk  : {$base}/admin/malls/{$mall->getKey()}/complaints\n";
echo "Maintenance desk : {$base}/admin/malls/{$mall->getKey()}/maintenance\n";
echo "Work orders      : {$base}/admin/malls/{$mall->getKey()}/work-orders\n";
echo "Public news      : {$mallUrl}/news\n";
echo "My complaints    : {$base}/account/complaints   (customer@demo.test)\n";
echo "Shop categories  : {$base}/admin/categories   (platform@demo.test)\n";
echo "Search demand    : {$base}/admin/malls/{$mall->getKey()}/analytics/search\n";
echo "Page views       : {$base}/admin/malls/{$mall->getKey()}/analytics/views\n";
echo "Sales and performance : {$base}/admin/malls/{$mall->getKey()}/analytics   (mall.admin@demo.test)\n";
echo "Sales forecast   : {$base}/admin/malls/{$mall->getKey()}/analytics/forecast\n";
echo "Monthly reports  : {$base}/admin/malls/{$mall->getKey()}/analytics/reports\n";
echo "Metric catalogue : {$base}/admin/malls/{$mall->getKey()}/analytics/metrics\n";
echo "Visitor assistant: {$mallUrl}/assistant   (anyone, also signed out)\n";
echo "Admin assistant  : {$base}/admin/malls/{$mall->getKey()}/assistant   (mall.admin@demo.test)\n";
echo "Assistant knowledge : {$base}/admin/malls/{$mall->getKey()}/assistant/knowledge\n";
echo "Assistant activity  : {$base}/admin/malls/{$mall->getKey()}/assistant/activity\n";

echo "\n== SHOPS ==\n";
Shop::query()->whereBelongsTo($mall)->orderBy('name')->get()->each(function (Shop $shop) use ($base, $mallUrl): void {
    echo "\n{$shop->name}  [{$shop->status->value}]  id {$shop->getKey()}\n";
    echo "  page            : {$mallUrl}/shops/{$shop->slug}\n";
    echo "  shop reviews    : {$mallUrl}/shops/{$shop->slug}/reviews\n";
    echo "  workspace       : {$base}/workspace/shops/{$shop->getKey()}/catalogue\n";
    echo "  profile, hours  : {$base}/workspace/shops/{$shop->getKey()}/profile   (owner only)\n";
    echo "  CSV import      : {$base}/workspace/shops/{$shop->getKey()}/catalogue/import\n";
    echo "  review inbox    : {$base}/workspace/shops/{$shop->getKey()}/reviews\n";
    echo "  visitors/views  : {$base}/workspace/shops/{$shop->getKey()}/analytics   (owner only)\n";
    echo "  sales and performance : {$base}/workspace/shops/{$shop->getKey()}/insights   (owner only)\n";
    echo "  sales forecast  : {$base}/workspace/shops/{$shop->getKey()}/insights/forecast\n";
    echo "  monthly reports : {$base}/workspace/shops/{$shop->getKey()}/insights/reports\n";
    echo "  metric catalogue: {$base}/workspace/shops/{$shop->getKey()}/insights/metrics\n";
});

echo "\n== LISTINGS (product reviews) ==\n";
ShopProduct::query()->active()->with(['shop', 'variant.product'])
    ->whereIn('shop_id', Shop::query()->whereBelongsTo($mall)->select('shop_id'))
    ->get()
    ->sortBy(fn (ShopProduct $listing) => $listing->shop->name.$listing->variant->product->name.$listing->variant->label)
    ->each(fn (ShopProduct $listing) => printf(
        "%s | %s (%s) | %s | %s\n",
        $listing->shop->name,
        $listing->variant->product->name,
        $listing->variant->label,
        $listing->getKey(),
        "{$mallUrl}/listings/{$listing->getKey()}/reviews",
    ));

echo "\n== PRODUCT PAGES ==\n";
Product::query()->orderBy('name')->get()->each(fn (Product $product) => print ("{$product->name} : {$mallUrl}/products/{$product->getKey()}\n"));

echo "\n== REVIEWS THAT EXIST (ids for the reply and report checks) ==\n";
$reviews = Review::query()->with(['shop', 'author', 'listing.variant.product'])->latest()->limit(30)->get();

if ($reviews->isEmpty()) {
    echo "(none yet)\n";
}

$reviews->each(fn (Review $review) => printf(
    "%s | %s | %s | %d stars | by %s | %s\n",
    $review->getKey(),
    $review->shop->name,
    $review->isShopReview() ? 'shop review' : $review->listing->variant->product->name,
    $review->rating,
    $review->author->email ?? '?',
    $review->status->value,
));
echo "\n";

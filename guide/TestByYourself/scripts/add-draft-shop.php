<?php

/*
 * Adds the draft shop "Tech Galaxy" (slug tech-galaxy, Electronics, no unit) to the
 * demo mall, for the checks that a draft shop stays hidden from customers. The demo
 * seed has no draft shop: its 16 shops are all listed. Run it with Tinker from the
 * project root after `php artisan migrate:fresh --seed`:
 *
 *   php artisan tinker guide/TestByYourself/scripts/add-draft-shop.php
 *
 * It goes through ShopService::create, so the shop starts as a draft awaiting mall
 * approval, exactly like a new shop application. Running it twice changes nothing.
 * Only for the demo data; never run it against real data.
 */

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Services\ShopService;
use Database\Seeders\DemoMallSeeder;

$mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->firstOrFail();
$shop = $mall->shops()->where('slug', 'tech-galaxy')->first()
    ?? app(ShopService::class)->create($mall, ShopCategory::query()->where('slug', 'electronics')->firstOrFail(), [
        'slug' => 'tech-galaxy',
        'name' => 'Tech Galaxy',
        'description' => 'Awaiting mall approval.',
    ]);

echo "Draft shop       : {$shop->name} ({$shop->status->value})\n";
echo "Shop id          : {$shop->getKey()}\n";
echo "Page (must 404)  : http://127.0.0.1:8000/malls/{$mall->slug}/shops/{$shop->slug}\n";

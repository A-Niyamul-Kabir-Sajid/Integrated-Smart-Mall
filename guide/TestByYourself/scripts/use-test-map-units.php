<?php

/*
 * Moves three demo shops onto the unit codes of the two-floor Blender test mall, so
 * the assistant's "near me" answers can be measured on that map: Cafe Brew to G-101,
 * Gadget Hub to G-201 (both on the ground floor) and Book Nook to 1-105 (first
 * floor). The other demo shops keep codes the test map does not have. Run it with
 * Tinker from the project root after `php artisan migrate:fresh --seed`:
 *
 *   php artisan tinker guide/TestByYourself/scripts/use-test-map-units.php
 *
 * Running it twice changes nothing. Only for the demo data; never run it against
 * real data.
 */

use App\Modules\MallShopDirectory\Models\Mall;
use Database\Seeders\DemoMallSeeder;

$mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->firstOrFail();

foreach (['cafe-brew' => 'G-101', 'gadget-hub' => 'G-201', 'book-nook' => '1-105'] as $slug => $unitCode) {
    $shop = $mall->shops()->where('slug', $slug)->with('units')->firstOrFail();
    $unit = $shop->units->firstOrFail();
    $unit->forceFill(['unit_code' => $unitCode])->save();

    echo str_pad($shop->name, 12)." : unit {$unit->unit_code}\n";
}

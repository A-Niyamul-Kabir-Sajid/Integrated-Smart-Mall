<?php

/*
| Writes the shop name of every unit of a mall (unit code => shop name) to a
| JSON file, for map-shop-signs.php in the map service. Read-only.
| Run from the project folder:
|
|   $env:OUT = "$env:TEMP\niagara-units.json"; php artisan tinker guide/TestByYourself/scripts/export-unit-names.php
|
| Optional: MALL (default niagara-city-mall).
*/

use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Support\Facades\DB;

$mall = Mall::query()->where('slug', getenv('MALL') ?: 'niagara-city-mall')->first();
$out = getenv('OUT') ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'niagara-units.json';
if ($mall === null) {
    echo 'There is no such mall.'.PHP_EOL;

    return;
}

$names = DB::table('shop_units')
    ->join('shops', 'shops.shop_id', '=', 'shop_units.shop_id')
    ->where('shops.mall_id', $mall->getKey())
    ->where('shops.status', '!=', 'archived')
    ->where('shop_units.status', '!=', 'archived')
    ->orderBy('unit_code')
    ->pluck('shops.name', 'unit_code');

file_put_contents($out, json_encode($names, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo count($names)." units of {$mall->name} written to {$out}".PHP_EOL;

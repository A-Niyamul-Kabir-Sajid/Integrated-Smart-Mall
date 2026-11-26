<?php

/*
| Puts a shop sign with the shop's name at every shop door of a mall's
| published map, from the file export-unit-names.php writes, so the map and
| its routes say "Shoilo" instead of "Shop F1-09". Doors that already have a
| sign are left alone. Run from the map-service folder:
|
|   $env:UNITS = "$env:TEMP\niagara-units.json"; php artisan tinker ..\guide\TestByYourself\scripts\map-shop-signs.php
|
| Optional: MALL (default niagara-city-mall).
*/

use App\Models\MallMap;
use App\Services\AnnotationStore;
use Illuminate\Support\Facades\DB;

$names = json_decode((string) @file_get_contents((string) getenv('UNITS')), true);
$map = MallMap::publishedFor(getenv('MALL') ?: 'niagara-city-mall');
if (! is_array($names) || $map === null) {
    echo 'Give UNITS (the file from export-unit-names.php) and make sure the mall has a published map.'.PHP_EOL;

    return;
}

$store = app(AnnotationStore::class);
$made = 0;
foreach (DB::table('map_shop_entrances')->where('mall_map_id', $map->id)->orderBy('unit_code')->get() as $door) {
    $name = $names[$door->unit_code] ?? null;
    if ($name === null || $map->annotations()->where('kind', 'shop_sign')->where('unit_code', $door->unit_code)->exists()) {
        continue;
    }
    $node = DB::table('map_nodes')->find($door->map_node_id);
    // Face along the walkway the door is joined to.
    $edge = DB::table('map_edges')->where('mall_map_id', $map->id)->where('from_node_id', $node->id)->whereNull('map_connector_id')->first();
    $next = $edge === null ? null : DB::table('map_nodes')->find($edge->to_node_id);
    $yaw = $next === null ? 0 : fmod(rad2deg(atan2($next->y_m - $node->y_m, $next->x_m - $node->x_m)) + 360, 360);
    $store->create($map, [
        'id' => null, 'kind' => 'shop_sign', 'floor_code' => $node->floor_code, 'unit_code' => $door->unit_code,
        'text' => mb_substr($name, 0, 60), 'subtitle' => null, 'background' => '#1f2a44', 'color' => '#ffffff', 'image' => null,
        'width_m' => 1.4, 'lift_m' => 2.2, 'mount' => 'floor',
        'position' => ['x' => (float) $node->x_m, 'y' => (float) $node->y_m, 'z' => (float) $node->z_m], 'yaw_deg' => round($yaw),
    ]);
    $made++;
}

echo "{$made} shop signs added to {$map->name}".PHP_EOL;

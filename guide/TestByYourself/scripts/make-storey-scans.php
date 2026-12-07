<?php

/*
| Writes two small .glb scans for checking automatic floor detection on the
| Maps page (manual guide 50), into tools/blender/work/manual50/:
|
|   Two storeys.glb  two corridors 30 m x 3 m in ONE mesh, the lower floor at
|                    0 m and the upper floor at 3.4 m, with walls, a 0.2 m slab
|                    and a roof. Import it: floors G (0 m) and F1 (3.4 m).
|   Small corner.glb one square metre of floor and a wall: too little to tell
|                    floors apart. Import it: one floor G at 0 m, "inconclusive".
|
| Run from the map-service folder (it needs the dev packages of composer install):
|
|   php artisan tinker ..\guide\TestByYourself\scripts\make-storey-scans.php
|
| Writes files only; the database is not touched.
*/

use Tests\Fixtures\GlbBuilder;

$folder = base_path('../tools/blender/work/manual50');
if (! is_dir($folder)) {
    mkdir($folder, 0777, true);
}

$twoStoreys = (new GlbBuilder)
    ->floor(0, 0, 30, 3, 0)->room(0, 0, 30, 3, 0, 3.2)->ceiling(0, 0, 30, 3, 3.2)
    ->floor(0, 0, 30, 3, 3.4)->room(0, 0, 30, 3, 3.4, 6.4)->ceiling(0, 0, 30, 3, 6.4);
file_put_contents($folder.'/Two storeys.glb', $twoStoreys->bytes());

$corner = (new GlbBuilder)->floor(0, 0, 1, 1, 0.3)->wall(0, 0, 1, 0, 0.3, 2);
file_put_contents($folder.'/Small corner.glb', $corner->bytes());

echo 'Wrote '.realpath($folder.'/Two storeys.glb').' ('.$twoStoreys->triangleCount().' triangles)'.PHP_EOL;
echo 'Wrote '.realpath($folder.'/Small corner.glb').PHP_EOL;

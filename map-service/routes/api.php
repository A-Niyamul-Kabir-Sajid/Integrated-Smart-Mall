<?php

use App\Http\Controllers\Api\AnnotationController;
use App\Http\Controllers\Api\CheckpointController;
use App\Http\Controllers\Api\DisplayController;
use App\Http\Controllers\Api\DistanceController;
use App\Http\Controllers\Api\EdgeController;
use App\Http\Controllers\Api\EmbedLinkController;
use App\Http\Controllers\Api\FacilityController;
use App\Http\Controllers\Api\KeyController;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\PlaceController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\ViewerLinkController;
use App\Models\ApiKey;
use Illuminate\Support\Facades\Route;

/*
| Version 1 of the map service API. Every request needs an API key
| (Authorization: Bearer ism_... or X-Api-Key: ism_...) with the ability named
| on its group. Keys are created on /admin/api-keys or with php artisan api-key:create.
*/

Route::prefix('v1')->middleware('throttle:api-key')->name('api.')->group(function () {
    Route::get('/key', [KeyController::class, 'show'])->middleware('api.key')->name('key.show');
    Route::post('/viewer-links', [ViewerLinkController::class, 'store'])->middleware('api.key')->name('viewer-links.store');
    Route::patch('/maps/{mallMap}', [MapController::class, 'update'])->middleware('api.key')->name('maps.update');

    Route::middleware('api.key:maps:read')->group(function () {
        Route::get('/maps', [MapController::class, 'index'])->name('maps.index');
        Route::get('/maps/{mallMap}', [MapController::class, 'show'])->name('maps.show');
        Route::get('/maps/{mallMap}/annotations', [AnnotationController::class, 'index'])->name('annotations.index');
        Route::get('/maps/{mallMap}/annotations/{code}', [AnnotationController::class, 'show'])->name('annotations.show');
        Route::get('/maps/{mallMap}/places', [PlaceController::class, 'places'])->name('maps.places');
        Route::match(['get', 'post'], '/maps/{mallMap}/routes', [RouteController::class, 'forMap'])->name('maps.routes');
        Route::match(['get', 'post'], '/maps/{mallMap}/distances', [DistanceController::class, 'forMap'])->name('maps.distances');
        Route::get('/maps/{mallMap}/closures', [EdgeController::class, 'closed'])->name('maps.closures');
        Route::get('/malls/{mallRef}', [PlaceController::class, 'mall'])->where('mallRef', '[a-z0-9][a-z0-9-]*')->name('malls.show');
        Route::match(['get', 'post'], '/malls/{mallRef}/routes', [RouteController::class, 'forMall'])->where('mallRef', '[a-z0-9][a-z0-9-]*')->name('malls.routes');
        Route::match(['get', 'post'], '/malls/{mallRef}/distances', [DistanceController::class, 'forMall'])->where('mallRef', '[a-z0-9][a-z0-9-]*')->name('malls.distances');
        Route::post('/embed-links', [EmbedLinkController::class, 'store'])->name('embed-links.store');
        Route::get('/checkpoints/{slug}', [CheckpointController::class, 'show'])->where('slug', '[a-z0-9]{1,24}')->name('checkpoints.show');
    });

    Route::middleware('api.key:annotations:write')->group(function () {
        Route::post('/maps/{mallMap}/annotations', [AnnotationController::class, 'store'])->name('annotations.store');
        Route::put('/maps/{mallMap}/annotations/{code}', [AnnotationController::class, 'update'])->name('annotations.update');
        Route::delete('/maps/{mallMap}/annotations/{code}', [AnnotationController::class, 'destroy'])->name('annotations.destroy');
    });

    Route::middleware('api.key:graph:write')->group(function () {
        Route::patch('/maps/{mallMap}/edges', [EdgeController::class, 'update'])->name('edges.update');
    });

    // ISM-197, D-032, D-033: the mall's shops on its maps. Only the key's own mall, only its granted maps.
    Route::middleware('api.key:shops:sync')->where(['shopId' => ApiKey::ID_PATTERN, 'nodeCode' => '[A-Za-z0-9][A-Za-z0-9_.\-]{0,79}'])->group(function () {
        Route::get('/maps/{mallMap}/shops', [ShopController::class, 'index'])->name('shops.index');
        Route::get('/maps/{mallMap}/entrances', [ShopController::class, 'entrances'])->name('shops.entrances');
        Route::put('/maps/{mallMap}/shops/{shopId}', [ShopController::class, 'attach'])->name('shops.attach');
        Route::delete('/maps/{mallMap}/shops/{shopId}', [ShopController::class, 'detach'])->name('shops.detach');
        Route::put('/maps/{mallMap}/entrances/{nodeCode}/shop', [ShopController::class, 'assign'])->name('shops.assign');
        Route::delete('/maps/{mallMap}/entrances/{nodeCode}/shop', [ShopController::class, 'clear'])->name('shops.clear');
        Route::put('/shops/{shopId}', [ShopController::class, 'register'])->name('shops.register');
        Route::patch('/shops/{shopId}', [ShopController::class, 'update'])->name('shops.update');
    });

    // ISM-94, D-033: the mall's facilities on the maps it edits. Placing them is done in the 3D editor only.
    Route::middleware('api.key:facilities:sync')->where(['facilityId' => ApiKey::ID_PATTERN])->group(function () {
        Route::get('/maps/{mallMap}/facilities', [FacilityController::class, 'index'])->name('facilities.index');
        Route::put('/maps/{mallMap}/facilities/{facilityId}', [FacilityController::class, 'attach'])->name('facilities.attach');
        Route::delete('/maps/{mallMap}/facilities/{facilityId}', [FacilityController::class, 'detach'])->name('facilities.detach');
        Route::put('/facilities/{facilityId}', [FacilityController::class, 'register'])->name('facilities.register');
    });

    // ISM-198, D-033: the mall's ads and signs on the maps it edits. Placing them is done in the 3D editor only.
    Route::middleware('api.key:displays:sync')->where(['displayId' => ApiKey::ID_PATTERN])->group(function () {
        Route::get('/maps/{mallMap}/displays', [DisplayController::class, 'index'])->name('displays.index');
        Route::put('/maps/{mallMap}/displays/{displayId}', [DisplayController::class, 'attach'])->name('displays.attach');
        Route::delete('/maps/{mallMap}/displays/{displayId}', [DisplayController::class, 'detach'])->name('displays.detach');
        Route::put('/displays/{displayId}', [DisplayController::class, 'register'])->name('displays.register');
        Route::delete('/displays/{displayId}', [DisplayController::class, 'remove'])->name('displays.remove');
    });
});

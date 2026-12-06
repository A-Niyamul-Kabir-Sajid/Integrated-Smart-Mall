<?php

use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\CheckpointController;
use App\Http\Controllers\Admin\ClosureController;
use App\Http\Controllers\Admin\EndPointController;
use App\Http\Controllers\Admin\GraphController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\MapController;
use App\Http\Controllers\Admin\MapDisplayController;
use App\Http\Controllers\Admin\MapFacilityController;
use App\Http\Controllers\Admin\MapShopController;
use App\Http\Controllers\Admin\PathController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\FileController;
use App\Models\ApiKey;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/maps');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:6,1');
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/maps', [MapController::class, 'index'])->name('maps.index');
    Route::get('/scans/{scan}', [MapController::class, 'scan'])->name('scans.show');
    Route::get('/scans/{scan}/model', [MapController::class, 'scanModel'])->name('scans.model');
    Route::post('/maps/import', [MapController::class, 'import'])->name('maps.import');
    Route::get('/maps/{mallMap}', [MapController::class, 'show'])->name('maps.show');
    Route::get('/maps/{mallMap}/package', [MapController::class, 'package'])->name('maps.package');
    Route::get('/maps/{mallMap}/annotations', [MapController::class, 'annotations'])->name('maps.annotations');
    Route::put('/maps/{mallMap}/annotations', [MapController::class, 'saveAnnotations'])->name('maps.annotations.save');
    Route::patch('/maps/{mallMap}/name', [MapController::class, 'rename'])->name('maps.rename');
    Route::patch('/maps/{mallMap}/status', [MapController::class, 'status'])->name('maps.status');
    Route::patch('/maps/{mallMap}/mall', [MapController::class, 'mall'])->name('maps.mall');
    Route::patch('/maps/{mallMap}/timezone', [MapController::class, 'timezone'])->name('maps.timezone');
    Route::delete('/maps/{mallMap}', [MapController::class, 'destroy'])->name('maps.destroy');
    Route::get('/maps/{mallMap}/closures', [ClosureController::class, 'index'])->name('maps.closures');
    Route::post('/maps/{mallMap}/closures', [ClosureController::class, 'update'])->name('maps.closures.update');
    Route::get('/maps/{mallMap}/end-points', [EndPointController::class, 'index'])->name('maps.end-points');
    Route::post('/maps/{mallMap}/end-points', [EndPointController::class, 'store'])->name('maps.end-points.store');
    Route::patch('/maps/{mallMap}/end-points/{endPoint}', [EndPointController::class, 'update'])->name('maps.end-points.update');
    Route::delete('/maps/{mallMap}/end-points/{endPoint}', [EndPointController::class, 'destroy'])->name('maps.end-points.destroy');
    Route::post('/maps/{mallMap}/paths', [PathController::class, 'store'])->name('maps.paths.store');
    Route::patch('/maps/{mallMap}/paths/{path}', [PathController::class, 'update'])->name('maps.paths.update');
    Route::delete('/maps/{mallMap}/paths/{path}', [PathController::class, 'destroy'])->name('maps.paths.destroy');
    Route::post('/maps/{mallMap}/paths/{path}/merge', [PathController::class, 'merge'])->name('maps.paths.merge');
    Route::get('/maps/{mallMap}/shops', [MapShopController::class, 'index'])->name('maps.shops');
    Route::get('/maps/{mallMap}/facilities', [MapFacilityController::class, 'index'])->name('maps.facilities');
    Route::get('/maps/{mallMap}/displays', [MapDisplayController::class, 'index'])->name('maps.displays');
    Route::put('/maps/{mallMap}/facilities/{facilityId}/node', [MapFacilityController::class, 'link'])->where('facilityId', ApiKey::ID_PATTERN)->name('maps.facilities.link');
    Route::delete('/maps/{mallMap}/facilities/{facilityId}/node', [MapFacilityController::class, 'unlink'])->where('facilityId', ApiKey::ID_PATTERN)->name('maps.facilities.unlink');
    Route::patch('/maps/{mallMap}/shop-editor', [MapShopController::class, 'editor'])->name('maps.shop-editor');
    Route::put('/maps/{mallMap}/entrances/{nodeCode}/shop', [MapShopController::class, 'assign'])->where('nodeCode', '[A-Za-z0-9][A-Za-z0-9_.\-]{0,79}')->name('maps.entrances.shop');
    Route::get('/maps/{mallMap}/graph', [GraphController::class, 'index'])->name('maps.graph');
    Route::post('/maps/{mallMap}/graph', [GraphController::class, 'store'])->name('maps.graph.store');
    Route::patch('/maps/{mallMap}/graph/{graphEdit}', [GraphController::class, 'update'])->name('maps.graph.update');
    Route::delete('/maps/{mallMap}/graph/{graphEdit}', [GraphController::class, 'destroy'])->name('maps.graph.destroy');
    Route::post('/maps/{mallMap}/node-names', [GraphController::class, 'name'])->name('maps.node-names');
    Route::post('/maps/{mallMap}/node-settings', [GraphController::class, 'setting'])->name('maps.node-settings');

    // QR codes belong to their map (ISM-193); the old page of every mall's codes leads to Maps.
    Route::redirect('/checkpoints', '/admin/maps')->name('checkpoints.index');
    Route::get('/maps/{mallMap}/qr-codes', [CheckpointController::class, 'index'])->name('maps.qr-codes');
    // One code per page, checked, named and coloured (ISM-196); codes as the 3D editor accepts them.
    Route::post('/maps/{mallMap}/qr-codes/check-all', [CheckpointController::class, 'checkAll'])->name('maps.qr-codes.check-all');
    Route::patch('/maps/{mallMap}/qr-background', [CheckpointController::class, 'mallBackground'])->name('maps.qr-background');
    Route::get('/maps/{mallMap}/qr-codes/{code}', [CheckpointController::class, 'show'])->where('code', '[A-Za-z0-9][A-Za-z0-9_.\-]*')->name('maps.qr-codes.show');
    Route::post('/maps/{mallMap}/qr-codes/{code}/check', [CheckpointController::class, 'check'])->where('code', '[A-Za-z0-9][A-Za-z0-9_.\-]*')->name('maps.qr-codes.check');
    Route::patch('/maps/{mallMap}/qr-codes/{code}/name', [CheckpointController::class, 'rename'])->where('code', '[A-Za-z0-9][A-Za-z0-9_.\-]*')->name('maps.qr-codes.rename');
    Route::patch('/maps/{mallMap}/qr-codes/{code}/background', [CheckpointController::class, 'background'])->where('code', '[A-Za-z0-9][A-Za-z0-9_.\-]*')->name('maps.qr-codes.background');
    Route::post('/checkpoints/{checkpoint}/retire', [CheckpointController::class, 'retire'])->name('checkpoints.retire');
    Route::post('/checkpoints/{checkpoint}/reactivate', [CheckpointController::class, 'reactivate'])->name('checkpoints.reactivate');
    Route::post('/checkpoints/{checkpoint}/replace', [CheckpointController::class, 'replace'])->name('checkpoints.replace');

    Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('/api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
    Route::patch('/api-keys/{apiKey}/name', [ApiKeyController::class, 'rename'])->name('api-keys.rename');
    Route::patch('/api-keys/{apiKey}/maps', [ApiKeyController::class, 'maps'])->name('api-keys.maps');
    Route::patch('/api-keys/{apiKey}/abilities', [ApiKeyController::class, 'abilities'])->name('api-keys.abilities');
    Route::patch('/api-keys/{apiKey}/mall-id', [ApiKeyController::class, 'mallId'])->name('api-keys.mall-id');
    Route::patch('/api-keys/{apiKey}/expiry', [ApiKeyController::class, 'extend'])->name('api-keys.extend');
    Route::patch('/api-keys/{apiKey}/origins', [ApiKeyController::class, 'origins'])->name('api-keys.origins');
    Route::post('/api-keys/{apiKey}/revoke', [ApiKeyController::class, 'revoke'])->name('api-keys.revoke');
    Route::post('/api-keys/{apiKey}/reissue', [ApiKeyController::class, 'reissue'])->name('api-keys.reissue');
});

Route::get('/files/maps/{mallMap}/{path}', [FileController::class, 'show'])
    ->where('path', '.*')
    ->middleware('signed')
    ->name('files.show');

// The picture of a Smart Mall app ad or sign (ISM-198); v names the picture, so a new one gets a new link.
Route::get('/files/displays/{mapDisplay}', [FileController::class, 'displayPicture'])
    ->whereNumber('mapDisplay')
    ->middleware('signed')
    ->name('files.display-picture');

// Public API documentation.
Route::get('/docs', DocsController::class)->name('docs');

// The embedded map: the page opens from a signed link created through POST /api/v1/embed-links;
// its JSON calls carry the page's session token.
Route::get('/embed/maps/{mallMap}', [EmbedController::class, 'show'])->middleware('signed')->name('embed.show');
// The AR directions page (ISM-65), opened in its own tab from a signed link an open embed asks for.
Route::get('/embed/maps/{mallMap}/ar', [EmbedController::class, 'ar'])->middleware('signed')->name('embed.ar');
Route::middleware(['embed.session', 'throttle:embed'])->group(function () {
    Route::get('/embed/maps/{mallMap}/data', [EmbedController::class, 'data'])->name('embed.data');
    Route::get('/embed/maps/{mallMap}/route', [EmbedController::class, 'route'])->name('embed.route');
    Route::get('/embed/maps/{mallMap}/ar-link', [EmbedController::class, 'arLink'])->name('embed.ar-link');
});

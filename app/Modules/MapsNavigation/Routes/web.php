<?php

use App\Modules\MapsNavigation\Http\Controllers\MallMapController;
use App\Modules\MapsNavigation\Http\Controllers\VisitorLocationController;
use Illuminate\Support\Facades\Route;

// The visitor's indoor map of a mall and the address printed in its QR codes.
Route::middleware('throttle:maps')->group(function (): void {
    Route::get('/malls/{publicMall}/map', [MallMapController::class, 'show'])->name('maps.show');
    Route::get('/malls/{publicMall}/map/qr/{slug}', [MallMapController::class, 'qr'])->where('slug', '[a-z0-9]{1,24}')->name('maps.qr');
});

// Set My Location: the visitor's place in a mall, from a scanned QR code, kept in their session.
Route::middleware('throttle:map-location')->prefix('malls/{publicMall}/location')->name('maps.location.')->group(function (): void {
    Route::get('/', [VisitorLocationController::class, 'show'])->name('show');
    Route::post('/', [VisitorLocationController::class, 'store'])->name('store');
    Route::delete('/', [VisitorLocationController::class, 'destroy'])->name('destroy');
});

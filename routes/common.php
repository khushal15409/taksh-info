<?php

use App\Http\Controllers\Ajax\Common\CommonCatalogController;
use Illuminate\Support\Facades\Route;

// The common screens (one home, categories, listing and search for Quick + Standard) - same paths and payloads as the Taksh API.
Route::get('app/home-config', [CommonCatalogController::class, 'homeConfig'])->name('app.home-config');

Route::prefix('common')->name('common.')->group(function () {
    Route::get('dashboard', [CommonCatalogController::class, 'dashboard'])->name('dashboard');
    Route::get('categories', [CommonCatalogController::class, 'categories'])->name('categories');
    Route::get('products', [CommonCatalogController::class, 'products'])->name('products');
    Route::get('products/{id}/resolve', [CommonCatalogController::class, 'resolve'])->whereNumber('id')->name('products.resolve');
    Route::get('search', [CommonCatalogController::class, 'search'])->name('search');
    Route::post('image-search', [CommonCatalogController::class, 'imageSearch'])->middleware('throttle:10,1')->name('image-search');
});

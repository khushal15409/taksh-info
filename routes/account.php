<?php

use App\Http\Controllers\Ajax\Account\AddressController;
use App\Http\Controllers\Ajax\Account\LocationController;
use App\Http\Controllers\Ajax\Account\WishlistController;
use Illuminate\Support\Facades\Route;

// Signed-in customer's wishlist and addresses - same payloads as the Taksh API.
Route::middleware('auth')->group(function () {
    // My Coupons and Refer & Earn (GET /coupons/mine, GET /referral in the app).
    Route::get('coupons/mine', [\App\Http\Controllers\Ajax\Account\MyAccountExtrasController::class, 'coupons'])->name('coupons.mine');
    Route::get('referral', [\App\Http\Controllers\Ajax\Account\MyAccountExtrasController::class, 'referral'])->name('referral.show');

    Route::prefix('wishlist')->name('wishlist.')->group(function () {
        Route::get('items', [WishlistController::class, 'index'])->name('index');
        Route::post('add', [WishlistController::class, 'add'])->name('add');
        Route::post('remove/{productId}', [WishlistController::class, 'remove'])->whereNumber('productId')->name('remove');
    });

    Route::prefix('address')->name('address.')->group(function () {
        Route::post('add', [AddressController::class, 'store'])->name('add');
        Route::get('addresses', [AddressController::class, 'index'])->name('index');
        Route::get('user/addresses', [AddressController::class, 'index'])->name('user.index');
        Route::post('user/addresses', [AddressController::class, 'store'])->name('user.store');
        Route::post('user/addresses/set-default', [AddressController::class, 'setDefault'])->name('default');
        Route::post('user/addresses/delete', [AddressController::class, 'destroy'])->name('delete');
        Route::put('{id}', [AddressController::class, 'update'])->whereNumber('id')->name('update');
    });
});

// Map place search / reverse lookup for the address form (public, throttled; answers are cached)
Route::prefix('location')->middleware('throttle:30,1')->name('location.')->group(function () {
    Route::get('search', [LocationController::class, 'search'])->name('search');
    Route::get('geocode', [LocationController::class, 'geocode'])->name('geocode');
    Route::get('reverse-geocode', [LocationController::class, 'reverse'])->name('reverse');
    // the website posts these (an address or a position is not put in a URL); the app keeps using GET
    Route::post('search', [LocationController::class, 'search'])->name('search.post');
    Route::post('details', [LocationController::class, 'details'])->name('details');
    Route::post('reverse-geocode', [LocationController::class, 'reverse'])->name('reverse.post');
});

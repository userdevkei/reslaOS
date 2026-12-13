<?php

use App\Http\Controllers\Api\OpenApiController;
use App\Http\Controllers\Api\V1\MapsApiController;
use App\Http\Controllers\Api\V1\MessageApiController;
use App\Http\Controllers\Api\V1\MpesaApiController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\ProductApiController;
use App\Http\Controllers\Api\V1\StockApiController;
use App\Http\Controllers\Api\V1\UserApiController;
use Illuminate\Support\Facades\Route;

// Prefixed with /api by bootstrap/app.php. Versioned: breaking changes go to /api/v2.
Route::get('/v1/openapi.yaml', [OpenApiController::class, 'show'])->name('api.v1.openapi');

Route::prefix('v1')->name('api.v1.')->middleware(['api.context', 'api.client', 'throttle:api-client'])->group(function () {
    Route::get('/ping', PingController::class)->name('ping');

    Route::get('/users', [UserApiController::class, 'index'])->middleware('api.scope:users:read')->name('users.index');
    Route::get('/users/{id}', [UserApiController::class, 'show'])->middleware('api.scope:users:read')->name('users.show');

    Route::get('/products', [ProductApiController::class, 'index'])->middleware('api.scope:products:read')->name('products.index');
    Route::get('/products/lookup', [ProductApiController::class, 'lookup'])->middleware('api.scope:products:read')->name('products.lookup');
    Route::get('/products/{sku}', [ProductApiController::class, 'show'])->middleware('api.scope:products:read')->where('sku', '[A-Za-z0-9\-_.]+')->name('products.show');

    Route::get('/stock/availability', [StockApiController::class, 'availability'])->middleware('api.scope:stock:read')->name('stock.availability');
    Route::post('/stock/reservations', [StockApiController::class, 'store'])->middleware(['api.scope:stock:reserve', 'api.idempotent'])->name('stock.reservations.store');
    Route::get('/stock/reservations/{number}', [StockApiController::class, 'show'])->middleware('api.scope:stock:reserve')->name('stock.reservations.show');
    Route::post('/stock/reservations/{number}/release', [StockApiController::class, 'release'])->middleware(['api.scope:stock:reserve', 'api.idempotent'])->name('stock.reservations.release');
    Route::post('/stock/reservations/{number}/issue', [StockApiController::class, 'issue'])->middleware(['api.scope:stock:issue', 'api.idempotent'])->name('stock.reservations.issue');

    Route::post('/payments/mpesa/stk', [MpesaApiController::class, 'store'])->middleware(['api.scope:payments:write', 'api.idempotent'])->name('mpesa.store');
    Route::get('/payments/mpesa/{id}', [MpesaApiController::class, 'show'])->middleware('api.scope:payments:read')->name('mpesa.show');

    Route::post('/messages/sms', [MessageApiController::class, 'sms'])->middleware(['api.scope:messages:write', 'api.idempotent'])->name('messages.sms');

    Route::get('/maps/geocode', [MapsApiController::class, 'geocode'])->middleware('api.scope:maps:read')->name('maps.geocode');
});

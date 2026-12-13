<?php

use App\Http\Controllers\Integrations\WebhookController;
use Illuminate\Support\Facades\Route;

// Registered before the generic webhook routes so /webhooks/capture/ping is not taken as {integration}/{token}.
// M016 staff channel capture: company SIM SMS & calls posted by the capture app / SMS forwarder (device token auth).
Route::prefix('webhooks/capture')->name('capture.')->middleware('throttle:600,1')->group(function () {
    Route::get('/ping', [\App\Http\Controllers\Comms\CaptureController::class, 'ping'])->name('ping');
    Route::post('/', [\App\Http\Controllers\Comms\CaptureController::class, 'store'])->name('store');
});

// Loaded from bootstrap/app.php WITHOUT the "web" group: no session, cookies or CSRF.
Route::prefix('webhooks')->name('webhooks.')->middleware('throttle:120,1')->group(function () {
    Route::get('/{integration}/{token}', [WebhookController::class, 'verify'])->name('verify');
    Route::post('/{integration}/{token}/{event?}', [WebhookController::class, 'receive'])
        ->where('event', '[a-z0-9\-]+')
        ->name('receive');
});


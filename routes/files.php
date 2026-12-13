<?php

use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

// Loaded from bootstrap/app.php WITHOUT the "web" middleware group (no session, cookies or CSRF).
Route::get('/files/{path}', [FileController::class, 'show'])
    ->where('path', '.+')
    ->name('files.show');

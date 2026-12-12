<?php

use App\Http\Controllers\Auth\CurrentUserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
    ]);
});

Route::get('/me', CurrentUserController::class)
    ->middleware(['auth:sanctum', 'current.resident']);

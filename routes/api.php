<?php

use App\Http\Controllers\Auth\CurrentUserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
    ]);
});

Route::get('/me', CurrentUserController::class)
    ->middleware(['auth:sanctum', 'active.account']);

Route::prefix('resident')->middleware('resident')->group(function () {
    // Endpoints for resident accounts that currently live in the house.
});

Route::prefix('admin')->middleware('admin')->group(function () {
    // Endpoints for administrator accounts.
});

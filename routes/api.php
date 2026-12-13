<?php

use App\Http\Controllers\Auth\CurrentUserController;
use App\Http\Controllers\Line\LineLinkController;
use App\Http\Controllers\Line\LineWebhookController;
use App\Http\Controllers\Resident\ResidentDashboardController;
use App\Http\Middleware\VerifyLineSignature;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
    ]);
});

Route::get('/me', CurrentUserController::class)
    ->middleware(['auth:sanctum', 'active.account']);

Route::prefix('resident')->middleware('resident')->group(function () {
    Route::get('/dashboard', ResidentDashboardController::class)->name('resident.dashboard');
    Route::post('/line-link', [LineLinkController::class, 'store'])->name('resident.line-link.store');
    Route::delete('/line-link', [LineLinkController::class, 'destroy'])->name('resident.line-link.destroy');
});

Route::prefix('admin')->middleware('admin')->group(function () {
    // Endpoints for administrator accounts.
});

// Called by the LINE Platform, not by the SPA: no auth or CSRF token, authenticated by its signature.
Route::post('/line/webhook', LineWebhookController::class)
    ->middleware(VerifyLineSignature::class)
    ->name('line.webhook');

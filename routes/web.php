<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

// The React app owns these pages and routes between them in the browser. Laravel only serves the page.
Route::view('/', 'app');
Route::view('/login', 'app');
Route::view('/resident/{path?}', 'app')->where('path', '.*');
Route::view('/admin/{path?}', 'app')->where('path', '.*');
// LINE opens this page with a link token to start account linking.
Route::view('/line/link', 'app')->name('line.link');

Route::prefix('api')->group(function () {
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')
        ->name('password.update');
    Route::post('/accept-invitation', [PasswordResetController::class, 'acceptInvitation'])
        ->middleware('throttle:password-reset')
        ->name('invitation.accept');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->middleware('auth:sanctum');
});

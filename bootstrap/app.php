<?php

use App\Http\Middleware\EnsureActiveAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // The LINE Platform authenticates the webhook with its signature, not with a CSRF token.
        $middleware->validateCsrfTokens(except: ['api/line/webhook']);
        $middleware->alias([
            'active.account' => EnsureActiveAccount::class,
        ]);
        $middleware->group('resident', [
            'auth:sanctum',
            'active.account',
            'can:resident',
        ]);
        $middleware->group('admin', [
            'auth:sanctum',
            'active.account',
            'can:admin',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

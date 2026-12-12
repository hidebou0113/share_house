<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\JapanClock;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function __construct(private readonly JapanClock $clock) {}

    /**
     * Log out an account that may no longer sign in, such as a resident who has moved out.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->canSignInOn($this->clock->today())) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        throw new AuthenticationException;
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\JapanClock;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Create an authenticated session.
     */
    public function store(LoginRequest $request, JapanClock $clock): Response
    {
        $portal = $request->portal();
        $today = $clock->today();

        // Checked before the session is created, so an account on the other kind of login page, or one that may not
        // sign in today, gets exactly the same answer as a wrong password and reveals nothing about the account.
        $signedIn = Auth::attemptWhen(
            $request->credentials(),
            fn (User $user): bool => $user->canSignInOn($today) && $portal->admits($user),
        );

        if (! $signedIn) {
            $this->throwFailedAuthentication();
        }

        $request->session()->regenerate();

        return response()->noContent();
    }

    /**
     * Destroy the authenticated session.
     */
    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * Return one generic response for every credential or residency failure.
     *
     * @throws ValidationException
     */
    private function throwFailedAuthentication(): never
    {
        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }
}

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
        if (! Auth::attempt($request->credentials())) {
            $this->throwFailedAuthentication();
        }

        $user = $request->user();

        if (! $user instanceof User || ! $user->isResidentOn($clock->today())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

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

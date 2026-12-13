<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Support\AccountInvitation;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Email a reset link when the address belongs to an account.
     *
     * The answer is the same whether or not the address is registered, and also when a link was sent moments ago,
     * so the page does not reveal which addresses have accounts.
     */
    public function sendLink(ForgotPasswordRequest $request): Response
    {
        Password::sendResetLink(['email' => $request->string('email')->toString()]);

        return response()->noContent();
    }

    /**
     * Set a new password with a token from the reset link, and sign the account out everywhere.
     *
     * @throws ValidationException
     */
    public function reset(ResetPasswordRequest $request, AccountInvitation $invitation): Response
    {
        $status = Password::reset(
            $request->resetCredentials(),
            fn (User $user, string $password) => $this->setPassword($user, $password, $invitation),
        );

        if ($status !== Password::PASSWORD_RESET) {
            // An unknown address and a wrong or expired token get one answer.
            throw ValidationException::withMessages([
                'token' => [__('This password reset link is invalid or has expired.')],
            ]);
        }

        return response()->noContent();
    }

    /**
     * Set the first password with a token from an invitation link (#101).
     *
     * @throws ValidationException
     */
    public function acceptInvitation(ResetPasswordRequest $request, AccountInvitation $invitation): Response
    {
        $status = Password::broker(AccountInvitation::BROKER)->reset(
            $request->resetCredentials(),
            fn (User $user, string $password) => $this->setPassword($user, $password, $invitation),
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => [__('This invitation link is invalid or has expired.')],
            ]);
        }

        return response()->noContent();
    }

    /**
     * Save the new password and sign the account out everywhere.
     */
    private function setPassword(User $user, string $password, AccountInvitation $invitation): void
    {
        $user->forceFill(['password' => $password]);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // A forgotten password may have been used by someone else, so every existing session ends.
        DB::table('sessions')->where('user_id', $user->getKey())->delete();

        // An invited resident who used "forgot password" instead of the invitation has a password now too.
        $invitation->forget($user);

        event(new PasswordReset($user));
    }
}

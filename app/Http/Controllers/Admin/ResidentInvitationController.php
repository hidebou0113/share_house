<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountInvitation;
use App\Support\JapanClock;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResidentInvitationController extends Controller
{
    /**
     * Send the invitation again, to a resident who has not set a password yet.
     *
     * @throws ValidationException
     */
    public function store(User $user, AccountInvitation $invitation, JapanClock $clock): Response
    {
        abort_unless($user->role === UserRole::Resident, 404);

        $invited = DB::table('invitation_tokens')->where('email', $user->getEmailForPasswordReset())->exists();

        if (! $invited) {
            throw ValidationException::withMessages(['invitation' => [__('This resident has already set a password.')]]);
        }

        if ($user->move_out_date !== null && $user->move_out_date->toDateString() < $clock->today()->toDateString()) {
            throw ValidationException::withMessages(['invitation' => [__('This resident has moved out.')]]);
        }

        if ($invitation->sentRecently($user)) {
            throw ValidationException::withMessages(['invitation' => [__('The invitation was sent a moment ago. Please wait before sending it again.')]]);
        }

        $invitation->send($user);

        return response()->noContent();
    }
}

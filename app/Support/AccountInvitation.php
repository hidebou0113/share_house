<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\QueuedInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Invitations to new accounts. An account is invited until its first password is set.
 */
class AccountInvitation
{
    public const BROKER = 'invitations';

    /**
     * Create a new invitation token, replacing any earlier one, and email the link.
     */
    public function send(User $user): void
    {
        $this->notify($user, $this->createToken($user));
    }

    /**
     * Record a new invitation token, replacing any earlier one. Once recorded the account counts as invited, so the
     * invitation can be sent again even if emailing this one fails.
     */
    public function createToken(User $user): string
    {
        return $this->broker()->createToken($user);
    }

    /**
     * Email the invitation link with a token from createToken().
     */
    public function notify(User $user, string $token): void
    {
        $user->notify(new QueuedInvitation($token));
    }

    /**
     * Whether an invitation was sent within the broker's throttle time.
     */
    public function sentRecently(User $user): bool
    {
        return $this->broker()->getRepository()->recentlyCreatedToken($user);
    }

    /**
     * The invitation state: `pending` until the password is set, `expired` after the link expired, or null for an
     * account that has set its password.
     */
    public function state(?object $row): ?string
    {
        if ($row === null) {
            return null;
        }

        $expiresAt = now()->subMinutes((int) config('auth.passwords.invitations.expire'));

        return $row->created_at < $expiresAt->toDateTimeString() ? 'expired' : 'pending';
    }

    /**
     * Invitation rows by email, for listing many accounts at once.
     *
     * @param  list<string>  $emails
     * @return array<string, object>
     */
    public function rowsFor(array $emails): array
    {
        return DB::table('invitation_tokens')
            ->whereIn('email', $emails)
            ->get(['email', 'created_at'])
            ->keyBy('email')
            ->all();
    }

    /**
     * Forget the invitation once the account has a password of its own.
     */
    public function forget(User $user): void
    {
        DB::table('invitation_tokens')->where('email', $user->getEmailForPasswordReset())->delete();
    }

    private function broker(): PasswordBroker
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker(self::BROKER);

        return $broker;
    }
}

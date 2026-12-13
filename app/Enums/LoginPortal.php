<?php

namespace App\Enums;

use App\Models\User;

/**
 * The login page an account signs in from. Administrators and residents use separate pages.
 */
enum LoginPortal: string
{
    /** `/admin/login`: the master and administrator accounts. */
    case Admin = 'admin';

    /** `/resident/login`: resident accounts. */
    case Resident = 'resident';

    /**
     * Whether the account may sign in from this login page.
     */
    public function admits(User $user): bool
    {
        return match ($this) {
            self::Admin => $user->isAdmin(),
            self::Resident => $user->role === UserRole::Resident,
        };
    }
}

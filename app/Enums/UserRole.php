<?php

namespace App\Enums;

enum UserRole: string
{
    /** The one operator account that may also add and stop administrator accounts. */
    case Master = 'master';

    /** An operator account. */
    case Admin = 'admin';

    /** A resident of the house. */
    case Resident = 'resident';

    /**
     * Whether the role is an operator account, which has administrator powers and no residency dates.
     */
    public function isOperator(): bool
    {
        return $this === self::Master || $this === self::Admin;
    }
}

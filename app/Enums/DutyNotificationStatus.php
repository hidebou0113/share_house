<?php

namespace App\Enums;

/**
 * Where a duty reminder stands.
 */
enum DutyNotificationStatus: string
{
    /** Not sent yet, or the last attempt can be retried. */
    case Pending = 'pending';

    /** LINE accepted the reminder. */
    case Sent = 'sent';

    /** The reminder will not be sent: a failure that retrying cannot fix, or too many attempts. */
    case Failed = 'failed';
}

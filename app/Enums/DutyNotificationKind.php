<?php

namespace App\Enums;

/**
 * When a duty reminder is sent for a collection day (#106).
 */
enum DutyNotificationKind: string
{
    /** The evening before the collection day, from 20:00. */
    case Evening = 'evening';

    /** The morning of the collection day, from 7:30; not sent once the assignee reported it was put out. */
    case Morning = 'morning';
}

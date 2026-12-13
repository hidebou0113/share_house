<?php

namespace App\Support;

use App\Models\DutyNotification;

/**
 * The text of a duty reminder. It is built only from the record, so every attempt sends the same text, as LINE
 * requires when the same retry key is sent again.
 */
final class DutyReminderMessage
{
    private const array WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    public static function for(DutyNotification $notification): string
    {
        $date = $notification->collection_date;

        return sprintf(
            "【ゴミ当番】\n明日 %d月%d日（%s）は%sの日です。\n今週のゴミ当番をお願いします。",
            $date->month,
            $date->day,
            self::WEEKDAYS[$date->dayOfWeek],
            $notification->garbage_type->label(),
        );
    }
}

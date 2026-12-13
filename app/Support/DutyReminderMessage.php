<?php

namespace App\Support;

use App\Enums\DutyNotificationKind;
use App\Models\DutyNotification;

/**
 * The text of a duty reminder. It is built only from the record, so every attempt sends the same text, as LINE
 * requires when the same retry key is sent again.
 */
final class DutyReminderMessage
{
    private const array WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /** The postback the 「出しました」 button sends; DutyReportRecorder reads it back. */
    public const string REPORT_ACTION = 'report';

    public static function for(DutyNotification $notification): string
    {
        $date = $notification->collection_date;
        $day = sprintf('%d月%d日（%s）', $date->month, $date->day, self::WEEKDAYS[$date->dayOfWeek]);
        $garbage = $notification->garbage_type->label();

        if ($notification->kind === DutyNotificationKind::Morning) {
            return sprintf(
                "【ゴミ当番】\n今日 %sは%sの日です。\n朝8時30分までに出してください。\n出したら「出しました」を押してください。",
                $day,
                $garbage,
            );
        }

        return sprintf(
            "【ゴミ当番】\n明日 %sは%sの日です。\n今週のゴミ当番をお願いします。\n出したら「出しました」を押してください。",
            $day,
            $garbage,
        );
    }

    /**
     * The LINE message: the text with a 「出しました」 button (#106).
     *
     * @return list<array<string, mixed>>
     */
    public static function lineMessages(DutyNotification $notification): array
    {
        $text = self::for($notification);

        return [[
            'type' => 'template',
            // Shown in the chat list and on devices that cannot show the button.
            'altText' => $text,
            'template' => [
                'type' => 'buttons',
                'text' => $text,
                'actions' => [[
                    'type' => 'postback',
                    'label' => '出しました',
                    'data' => self::reportData($notification),
                    'displayText' => '出しました',
                ]],
            ],
        ]];
    }

    /**
     * `action=report&date=YYYY-MM-DD`
     */
    public static function reportData(DutyNotification $notification): string
    {
        return http_build_query([
            'action' => self::REPORT_ACTION,
            'date' => $notification->collection_date->toDateString(),
        ]);
    }
}

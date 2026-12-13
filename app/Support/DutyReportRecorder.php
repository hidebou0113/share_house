<?php

namespace App\Support;

use App\Models\DutyReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Records the 「出しました」 button of a duty reminder (#106) and says what happened.
 *
 * Only the week's assignee can report, from the evening before the collection day to the end of the day.
 */
class DutyReportRecorder
{
    private const array WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /** The evening reminder starts at 20:00 Japan time (routes/console.php). */
    private const int EVENING_OPENS_AT_HOUR = 20;

    public function __construct(
        private readonly DutyReminderPlanner $planner,
        private readonly JapanClock $clock,
    ) {}

    /**
     * Record the report in a postback's data and return the reply for the resident.
     */
    public function record(string $lineUserId, string $postbackData): string
    {
        parse_str($postbackData, $data);
        $date = is_string($data['date'] ?? null) ? $data['date'] : '';

        if (($data['action'] ?? null) !== DutyReminderMessage::REPORT_ACTION
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
            || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            return 'このボタンは使えません。';
        }

        $collectionDate = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        $today = $this->clock->today()->toDateString();

        if ($date < $today) {
            return sprintf('%sのボタンの受付は終わりました。', $this->day($collectionDate));
        }

        if ($date > $this->clock->today()->addDay()->toDateString()) {
            return 'このボタンは使えません。';
        }

        // Tomorrow's report opens with the evening reminder, so a button pressed earlier cannot stop the morning one.
        if ($date > $today && CarbonImmutable::now(JapanClock::TIMEZONE)->hour < self::EVENING_OPENS_AT_HOUR) {
            return sprintf('%sのボタンは、前日の20時から押せます。', $this->day($collectionDate));
        }

        $user = User::query()->where('line_user_id', $lineUserId)->first();
        $plan = $this->planner->planFor($collectionDate);
        $assignment = $plan->assignment;

        if ($user === null || $plan->garbageType === null || $assignment === null
            || $assignment->rotationMembership->user_id !== $user->id) {
            return sprintf('%sの当番ではないため、記録できませんでした。', $this->day($collectionDate));
        }

        try {
            $report = new DutyReport;
            $report->collection_date = $collectionDate;
            $report->dutyAssignment()->associate($assignment);
            $report->user()->associate($user);
            $report->reported_at = CarbonImmutable::now();
            $report->save();
        } catch (UniqueConstraintViolationException) {
            return sprintf('%sのゴミ出しは記録済みです。', $this->day($collectionDate));
        }

        return sprintf('ありがとうございます。%sのゴミ出しを記録しました。', $this->day($collectionDate));
    }

    private function day(CarbonImmutable $date): string
    {
        return sprintf('%d月%d日（%s）', $date->month, $date->day, self::WEEKDAYS[$date->dayOfWeek]);
    }
}

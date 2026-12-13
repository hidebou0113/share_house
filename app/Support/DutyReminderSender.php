<?php

namespace App\Support;

use App\Enums\DutyNotificationKind;
use App\Enums\DutyNotificationStatus;
use App\Enums\LinePushOutcome;
use App\Models\DutyNotification;
use App\Models\DutyReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends the garbage duty reminder for tomorrow's collection day to the week's assignee on LINE.
 *
 * Each collection day has one `duty_notifications` row. Every attempt is counted and committed before LINE is
 * called, and every attempt sends the row's retry key, so running this again only retries what has not been
 * sent and LINE never delivers the reminder twice.
 *
 * @see docs/architecture/line-push.md
 */
class DutyReminderSender
{
    /**
     * Attempts before a retryable failure becomes final. duty:notify is scheduled every 10 minutes from 20:00 to
     * 22:50 Japan time (routes/console.php, #54), so this many attempts fit in one evening.
     */
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly DutyReminderPlanner $planner,
        private readonly LineMessagingApi $line,
    ) {}

    /**
     * Send tomorrow's reminder if it is due. Returns its record, or null when there is nothing to send.
     */
    public function sendForTomorrow(): ?DutyNotification
    {
        return $this->send($this->planner->planForTomorrow(), DutyNotificationKind::Evening);
    }

    /**
     * Send the morning reminder for today's collection day, unless the assignee already reported it was put out.
     */
    public function sendForToday(): ?DutyNotification
    {
        $plan = $this->planner->planForToday();

        if (DutyReport::query()->where('collection_date', $plan->collectionDate->toDateString())->exists()) {
            return null;
        }

        return $this->send($plan, DutyNotificationKind::Morning);
    }

    private function send(DutyReminderPlan $plan, DutyNotificationKind $kind): ?DutyNotification
    {
        if ($plan->garbageType === null || $plan->skip !== null) {
            return null;
        }

        if ($plan->assignment === null) {
            // rotation:assign runs every hour, so a later run can still send it.
            Log::warning('Duty reminder not sent: the week has no confirmed assignee yet.', [
                'collection_date' => $plan->collectionDate->toDateString(),
                'kind' => $kind->value,
            ]);

            return null;
        }

        $notification = $this->findOrCreate($plan, $kind);

        return $this->attempt($notification);
    }

    private function findOrCreate(DutyReminderPlan $plan, DutyNotificationKind $kind): DutyNotification
    {
        $attributes = [
            'collection_date' => $plan->collectionDate->toDateString(),
            'garbage_type' => $plan->garbageType,
            'kind' => $kind,
        ];

        $existing = DutyNotification::query()->where($attributes)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $notification = new DutyNotification;
            $notification->forceFill([
                ...$attributes,
                'duty_assignment_id' => $plan->assignment->id,
                'user_id' => $plan->assignment->rotationMembership->user_id,
            ])->save();

            return $notification;
        } catch (UniqueConstraintViolationException) {
            // Another run created it at the same moment.
            return DutyNotification::query()->where($attributes)->firstOrFail();
        }
    }

    /**
     * Count one attempt, then call LINE outside the transaction and record how it ended.
     */
    private function attempt(DutyNotification $notification): DutyNotification
    {
        $notification = DB::transaction(function () use ($notification): ?DutyNotification {
            $locked = DutyNotification::query()->with('user')->lockForUpdate()->findOrFail($notification->id);

            if ($locked->status !== DutyNotificationStatus::Pending) {
                return null;
            }

            $unsendable = $this->unsendableReason($locked);

            if ($unsendable !== null) {
                $locked->status = DutyNotificationStatus::Failed;
                $locked->last_error = $unsendable;
                $locked->save();

                return null;
            }

            $locked->attempts++;
            $locked->save();

            return $locked;
        }) ?? $notification->refresh();

        if ($notification->status !== DutyNotificationStatus::Pending) {
            return $notification;
        }

        try {
            $result = $this->line->push(
                $notification->user->line_user_id,
                DutyReminderMessage::lineMessages($notification),
                $notification->line_retry_key,
            );
        } catch (LineApiException $exception) {
            // A configuration error such as a missing access token; it may be fixed before the next run.
            $result = new LinePushResult(LinePushOutcome::Retryable, $exception->getMessage());
        }

        $this->record($notification, $result);

        return $notification;
    }

    /**
     * Why the reminder can never be sent to its recipient, or null when it can be sent.
     */
    private function unsendableReason(DutyNotification $notification): ?string
    {
        $user = $notification->user;

        if (! $user->isResidentOn($notification->collection_date)) {
            return 'The assignee is not a resident on the collection day.';
        }

        if ($user->line_user_id === null) {
            return 'The assignee has not linked a LINE account.';
        }

        return null;
    }

    /**
     * Record how the attempt ended, on the row as it is now. Another run may have finished first: a reminder that
     * reached LINE always ends as sent, and a sent reminder is never changed again.
     */
    private function record(DutyNotification $notification, LinePushResult $result): void
    {
        $recorded = DB::transaction(function () use ($notification, $result): DutyNotification {
            $locked = DutyNotification::query()->lockForUpdate()->findOrFail($notification->id);

            if ($locked->status === DutyNotificationStatus::Sent) {
                return $locked;
            }

            if ($result->outcome->isDelivered()) {
                $locked->status = DutyNotificationStatus::Sent;
                $locked->sent_at = CarbonImmutable::now();
                $locked->last_error = null;
            } elseif ($locked->status !== DutyNotificationStatus::Pending) {
                return $locked;
            } elseif ($result->outcome === LinePushOutcome::Retryable && $locked->attempts < self::MAX_ATTEMPTS) {
                $locked->last_error = $result->reason;
            } else {
                $locked->status = DutyNotificationStatus::Failed;
                $locked->last_error = $result->outcome === LinePushOutcome::Retryable
                    ? sprintf('Gave up after %d attempts. %s', $locked->attempts, $result->reason)
                    : $result->reason;
            }

            $locked->save();

            if ($locked->status === DutyNotificationStatus::Failed) {
                Log::warning('Duty reminder failed.', [
                    'collection_date' => $locked->collection_date->toDateString(),
                    'reason' => $locked->last_error,
                ]);
            }

            return $locked;
        });

        $notification->setRawAttributes($recorded->getAttributes(), true);
    }
}

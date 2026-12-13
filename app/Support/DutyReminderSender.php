<?php

namespace App\Support;

use App\Enums\DutyNotificationStatus;
use App\Enums\LinePushOutcome;
use App\Models\DutyNotification;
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
     * Attempts before a retryable failure becomes final. duty:notify runs every 10 minutes from 20:00 to 22:50
     * Japan time, so this many attempts fit in one evening.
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
        $plan = $this->planner->planForTomorrow();

        if ($plan->garbageType === null || $plan->skip !== null) {
            return null;
        }

        if ($plan->assignment === null) {
            // rotation:assign runs every hour, so a later run can still send it.
            Log::warning('Duty reminder not sent: the week has no confirmed assignee yet.', [
                'collection_date' => $plan->collectionDate->toDateString(),
            ]);

            return null;
        }

        $notification = $this->findOrCreate($plan);

        return $this->attempt($notification);
    }

    private function findOrCreate(DutyReminderPlan $plan): DutyNotification
    {
        $attributes = [
            'collection_date' => $plan->collectionDate->toDateString(),
            'garbage_type' => $plan->garbageType,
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
            $result = $this->line->push($notification->user->line_user_id, [[
                'type' => 'text',
                'text' => DutyReminderMessage::for($notification),
            ]], $notification->line_retry_key);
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

    private function record(DutyNotification $notification, LinePushResult $result): void
    {
        if ($result->outcome === LinePushOutcome::Sent || $result->outcome === LinePushOutcome::AlreadyAccepted) {
            $notification->status = DutyNotificationStatus::Sent;
            $notification->sent_at = CarbonImmutable::now();
            $notification->last_error = null;
        } elseif ($result->outcome === LinePushOutcome::Retryable && $notification->attempts < self::MAX_ATTEMPTS) {
            $notification->last_error = $result->reason;
        } else {
            $notification->status = DutyNotificationStatus::Failed;
            $notification->last_error = $result->outcome === LinePushOutcome::Retryable
                ? sprintf('Gave up after %d attempts. %s', $notification->attempts, $result->reason)
                : $result->reason;
        }

        $notification->save();

        if ($notification->status === DutyNotificationStatus::Failed) {
            Log::warning('Duty reminder failed.', [
                'collection_date' => $notification->collection_date->toDateString(),
                'reason' => $notification->last_error,
            ]);
        }
    }
}

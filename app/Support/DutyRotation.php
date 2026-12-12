<?php

namespace App\Support;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Decides who holds the garbage duty of each Monday-based week.
 */
class DutyRotation
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly RotationLock $lock,
        private readonly JapanClock $clock,
    ) {}

    /**
     * Register the first confirmed week of the rotation and its assignee.
     *
     * Later weeks follow the rotation order from this assignment. The week may not be later than
     * the current week, because a confirmed week blocks membership changes up to it.
     *
     * @throws DutyAssignmentException
     * @throws RotationBusyException
     */
    public function start(User $user, CarbonInterface $weekStart): DutyAssignment
    {
        $weekStart = CarbonImmutable::parse($weekStart->toDateString());

        if (! $weekStart->isMonday()) {
            throw new DutyAssignmentException('The week must start on a Monday.');
        }

        if ($weekStart->toDateString() > $this->currentWeek()->toDateString()) {
            throw new DutyAssignmentException('The week must not be later than the current week.');
        }

        try {
            return $this->lock->run(fn (): DutyAssignment => DB::transaction(function () use ($user, $weekStart): DutyAssignment {
                if (DutyAssignment::query()->exists()) {
                    throw new DutyAssignmentException('The rotation has already started.');
                }

                $membership = $user->rotationMemberships()
                    ->activeInWeek($weekStart)
                    ->first();

                if (! $membership instanceof RotationMembership) {
                    throw new DutyAssignmentException('The resident is not in the rotation in that week.');
                }

                $assignment = new DutyAssignment;
                $assignment->week_start_date = $weekStart;
                $assignment->rotationMembership()->associate($membership);
                $assignment->save();

                return $assignment;
            }));
        } catch (UniqueConstraintViolationException) {
            throw new DutyAssignmentException('The rotation has already started.');
        }
    }

    /**
     * Make sure the week has its confirmed duty, deciding every missing week up to it in order.
     *
     * Calling it again for the same week returns the same assignment. Weeks after the current
     * week are never decided. Returns null when the rotation has not started or nobody takes
     * part in the week.
     *
     * @throws DutyAssignmentException
     * @throws RotationBusyException
     */
    public function ensureAssignmentFor(CarbonInterface $weekStart): ?DutyAssignment
    {
        $weekStart = CarbonImmutable::parse($weekStart->toDateString());

        if (! $weekStart->isMonday()) {
            throw new DutyAssignmentException('The week must start on a Monday.');
        }

        if ($weekStart->toDateString() > $this->currentWeek()->toDateString()) {
            throw new DutyAssignmentException('The duty of a future week is not decided yet.');
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->lock->run(fn (): ?DutyAssignment => DB::transaction(fn (): ?DutyAssignment => $this->fillWeeksThrough($weekStart)));
            } catch (UniqueConstraintViolationException $exception) {
                // Another process confirmed one of the weeks first and this transaction was rolled back.
                // Running again continues from what the other process confirmed.
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Decide each week from the one after the latest confirmed week up to the given week.
     */
    private function fillWeeksThrough(CarbonImmutable $weekStart): ?DutyAssignment
    {
        $existing = $this->findAssignment($weekStart);

        if ($existing !== null) {
            return $existing;
        }

        $previous = DutyAssignment::query()
            ->with('rotationMembership')
            ->where('week_start_date', '<', $weekStart->toDateString())
            ->latest('week_start_date')
            ->first();

        if ($previous === null) {
            Log::warning('The garbage duty rotation has not started.', [
                'week_start_date' => $weekStart->toDateString(),
            ]);

            return null;
        }

        $assignment = null;

        for ($week = $previous->week_start_date->addWeek(); $week->lte($weekStart); $week = $week->addWeek()) {
            $assignment = $this->assignWeek($week, $previous->rotationMembership->position);
            $previous = $assignment ?? $previous;
        }

        return $assignment;
    }

    /**
     * Confirm the duty of one week for the member after the given position.
     */
    private function assignWeek(CarbonImmutable $week, int $previousPosition): ?DutyAssignment
    {
        $members = RotationMembership::query()
            ->activeInWeek($week)
            ->orderBy('position')
            ->get();

        // The next member is the smallest position after the previous one, or the first one again.
        $next = $members->first(fn (RotationMembership $member): bool => $member->position > $previousPosition)
            ?? $members->first();

        if ($next === null) {
            Log::warning('Nobody takes part in the garbage duty rotation this week.', [
                'week_start_date' => $week->toDateString(),
            ]);

            return null;
        }

        $assignment = new DutyAssignment;
        $assignment->week_start_date = $week;
        $assignment->rotationMembership()->associate($next);
        $assignment->save();
        $assignment->setRelation('rotationMembership', $next);

        return $assignment;
    }

    private function findAssignment(CarbonImmutable $weekStart): ?DutyAssignment
    {
        return DutyAssignment::query()
            ->where('week_start_date', $weekStart->toDateString())
            ->first();
    }

    private function currentWeek(): CarbonImmutable
    {
        return $this->clock->today()->startOfWeek(CarbonInterface::MONDAY);
    }
}

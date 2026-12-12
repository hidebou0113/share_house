<?php

namespace App\Support;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Decides who holds the garbage duty of each Monday-based week.
 */
class DutyRotation
{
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

        if ($weekStart->toDateString() > $this->clock->today()->startOfWeek(CarbonInterface::MONDAY)->toDateString()) {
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
}

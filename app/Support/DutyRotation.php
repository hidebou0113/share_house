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
    /**
     * Register the first confirmed week of the rotation and its assignee.
     *
     * Later weeks follow the rotation order from this assignment.
     *
     * @throws DutyAssignmentException
     */
    public function start(User $user, CarbonInterface $weekStart): DutyAssignment
    {
        $weekStart = CarbonImmutable::parse($weekStart->toDateString());

        if (! $weekStart->isMonday()) {
            throw new DutyAssignmentException('The week must start on a Monday.');
        }

        try {
            return DB::transaction(function () use ($user, $weekStart): DutyAssignment {
                if (DutyAssignment::query()->lockForUpdate()->exists()) {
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
            });
        } catch (UniqueConstraintViolationException) {
            throw new DutyAssignmentException('The rotation has already started.');
        }
    }
}

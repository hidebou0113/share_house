<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Adds residents to the garbage duty rotation and removes them when they move out.
 *
 * Changes never reach a week whose duty is already confirmed, so confirmed assignments stay facts.
 */
class RotationMembershipService
{
    public function __construct(private readonly RotationLock $lock) {}

    /**
     * Add a resident to the end of the rotation order from the week starting on the given Monday.
     *
     * @throws RotationMembershipException
     * @throws RotationBusyException
     */
    public function join(User $user, CarbonInterface $weekStart): RotationMembership
    {
        $weekStart = CarbonImmutable::parse($weekStart->toDateString());
        $this->ensureMonday($weekStart);

        try {
            return $this->lock->run(
                fn (): RotationMembership => DB::transaction(fn (): RotationMembership => $this->appendMembership($user, $weekStart)),
            );
        } catch (UniqueConstraintViolationException) {
            // Another join took the same position at the same time; nothing was saved.
            throw new RotationMembershipException('Another rotation change ran at the same time. Please try again.');
        }
    }

    /**
     * Save a new resident account and add it to the end of the rotation as one change, under the rotation lock.
     *
     * The lock is held until the transaction commits, so the weekly assignment cannot confirm the joining week
     * between the check and the commit. `$then` runs inside the same transaction after the join.
     *
     * @param  (Closure(User, RotationMembership): void)|null  $then
     *
     * @throws RotationMembershipException
     */
    public function joinNewAccount(User $user, CarbonInterface $weekStart, ?Closure $then = null): RotationMembership
    {
        $weekStart = CarbonImmutable::parse($weekStart->toDateString());
        $this->ensureMonday($weekStart);

        try {
            return $this->lock->run(fn (): RotationMembership => DB::transaction(function () use ($user, $weekStart, $then): RotationMembership {
                $user->save();
                $membership = $this->appendMembership($user, $weekStart);

                if ($then !== null) {
                    $then($user, $membership);
                }

                return $membership;
            }));
        } catch (UniqueConstraintViolationException $exception) {
            // The email, or the position, was taken at the same moment; nothing was saved.
            throw new RotationMembershipException('Another rotation change ran at the same time. Please try again.', previous: $exception);
        }
    }

    /**
     * Check the join rules and append the membership inside the caller's transaction.
     *
     * @throws RotationMembershipException
     */
    private function appendMembership(User $user, CarbonImmutable $weekStart): RotationMembership
    {
        $user = $this->lockUser($user);

        if ($user->role !== UserRole::Resident || $user->move_in_date === null) {
            throw new RotationMembershipException('Only resident accounts can join the rotation.');
        }

        if ($weekStart->lt($user->move_in_date)) {
            throw new RotationMembershipException('The rotation week must not start before the move-in date.');
        }

        // An open period would outlive the move-out, so a resident who is moving out cannot join.
        if ($user->move_out_date !== null) {
            throw new RotationMembershipException('A resident with a move-out date cannot join the rotation.');
        }

        $memberships = $user->rotationMemberships()->get();

        if ($memberships->contains(fn (RotationMembership $membership): bool => $membership->ends_on === null)) {
            throw new RotationMembershipException('The resident is already in the rotation.');
        }

        if ($memberships->contains(fn (RotationMembership $membership): bool => $membership->ends_on->gt($weekStart))) {
            throw new RotationMembershipException('The new period must start after the previous period ends.');
        }

        $this->ensureNoConfirmedDutyFrom($weekStart);

        $membership = new RotationMembership;
        $membership->user()->associate($user);
        $membership->position = (int) RotationMembership::query()->lockForUpdate()->max('position') + 1;
        $membership->starts_on = $weekStart;
        $membership->ends_on = null;
        $membership->save();

        return $membership;
    }

    /**
     * Record a resident's move-out date and end their rotation period from the following week.
     *
     * @throws RotationMembershipException
     * @throws RotationBusyException
     */
    public function leave(User $user, CarbonInterface $moveOutDate): void
    {
        $moveOutDate = CarbonImmutable::parse($moveOutDate->toDateString());
        $endsOn = $moveOutDate->startOfWeek(CarbonInterface::MONDAY)->addWeek();

        $this->lock->run(fn () => DB::transaction(function () use ($user, $moveOutDate, $endsOn): void {
            $user = $this->lockUser($user);

            if ($user->role !== UserRole::Resident || $user->move_in_date === null) {
                throw new RotationMembershipException('Only resident accounts can move out.');
            }

            if ($user->move_out_date !== null) {
                throw new RotationMembershipException('The move-out date is already recorded.');
            }

            if ($moveOutDate->lt($user->move_in_date)) {
                throw new RotationMembershipException('The move-out date must not be before the move-in date.');
            }

            $openMembership = $user->rotationMemberships()->whereNull('ends_on')->first();

            if ($openMembership !== null && $endsOn->lte($openMembership->starts_on)) {
                // The period would never take effect, so no duty can refer to it and it is removed.
                $this->ensureNoConfirmedDutyFrom($openMembership->starts_on);
                $openMembership->delete();
            } elseif ($openMembership !== null) {
                $this->ensureNoConfirmedDutyFrom($endsOn);

                $openMembership->ends_on = $endsOn;
                $openMembership->save();
            }

            $user->move_out_date = $moveOutDate;
            $user->save();
        }));
    }

    /**
     * Lock the user row so concurrent changes to the same resident run one at a time.
     */
    private function lockUser(User $user): User
    {
        return User::query()->lockForUpdate()->findOrFail($user->getKey());
    }

    /**
     * @throws RotationMembershipException
     */
    private function ensureMonday(CarbonImmutable $weekStart): void
    {
        if (! $weekStart->isMonday()) {
            throw new RotationMembershipException('The rotation week must start on a Monday.');
        }
    }

    /**
     * Reject a change that would alter the members of a week whose duty is already confirmed.
     *
     * @throws RotationMembershipException
     */
    private function ensureNoConfirmedDutyFrom(CarbonImmutable $weekStart): void
    {
        if (DutyAssignment::query()->where('week_start_date', '>=', $weekStart->toDateString())->exists()) {
            throw new RotationMembershipException('The duty of that week is already confirmed.');
        }
    }
}

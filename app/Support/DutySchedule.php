<?php

namespace App\Support;

use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\DutyReport;
use App\Models\NotificationSkip;
use App\Models\RotationMembership;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Reads the duty schedule for residents without changing anything.
 *
 * Confirmed weeks come from duty_assignments. A later week that is not confirmed yet is projected with the same rule
 * DutyRotation uses when it confirms a week: the member active in that week with the smallest position after the
 * previous week's assignee, or the first one again. A projection can still change when residents join or leave.
 */
class DutySchedule
{
    public function __construct(private readonly JapanClock $clock) {}

    /**
     * The current week and the following weeks, `$count` weeks in all.
     *
     * @return list<ScheduledWeek>
     */
    public function weeks(int $count): array
    {
        return $this->between($this->currentWeek(), $this->currentWeek()->addWeeks($count - 1));
    }

    /**
     * The weeks from `$firstWeek` to `$lastWeek`, both Mondays. Earlier weeks show what was confirmed; a week not
     * confirmed is projected, and a week before the rotation started has nobody.
     *
     * @return list<ScheduledWeek>
     */
    public function between(CarbonImmutable $firstWeek, CarbonImmutable $lastWeek): array
    {

        /** @var Collection<int, RotationMembership> $memberships */
        $memberships = RotationMembership::query()->with('user')->orderBy('position')->get();

        $previous = DutyAssignment::query()
            ->with('rotationMembership')
            ->where('week_start_date', '<', $firstWeek->toDateString())
            ->latest('week_start_date')
            ->first();

        // Weeks after the latest confirmed one before this week may not be confirmed yet (the scheduler did not run).
        // They are projected too, so the current week continues from them, as DutyRotation::fillWeeksThrough does.
        $startWeek = $previous === null ? $firstWeek : $previous->week_start_date->addWeek();

        $assignments = DutyAssignment::query()
            ->whereBetween('week_start_date', [$startWeek->toDateString(), $lastWeek->toDateString()])
            ->get()
            ->keyBy(fn (DutyAssignment $assignment): string => $assignment->week_start_date->toDateString());

        $skips = NotificationSkip::query()
            ->whereBetween('collection_date', [$firstWeek->toDateString(), $lastWeek->addDays(6)->toDateString()])
            ->get()
            ->keyBy(fn (NotificationSkip $skip): string => $skip->collection_date->toDateString());

        $reportedDates = DutyReport::query()
            ->whereBetween('collection_date', [$firstWeek->toDateString(), $lastWeek->addDays(6)->toDateString()])
            ->pluck('collection_date')
            ->map(fn (CarbonImmutable $date): string => $date->toDateString())
            ->flip();

        $previousPosition = $previous?->rotationMembership->position;

        $weeks = [];

        for ($week = $startWeek; $week->lte($lastWeek); $week = $week->addWeek()) {
            $assignment = $assignments->get($week->toDateString());
            $membership = $assignment !== null
                ? $memberships->firstWhere('id', $assignment->rotation_membership_id)
                : $this->project($memberships, $week, $previousPosition);

            // A week nobody can take keeps the previous position, as DutyRotation does.
            $previousPosition = $membership?->position ?? $previousPosition;

            if ($week->lt($firstWeek)) {
                continue;
            }

            $weeks[] = new ScheduledWeek(
                weekStart: $week,
                membership: $membership,
                confirmed: $assignment !== null,
                collections: $this->collectionsOf($week, $skips, $reportedDates),
            );
        }

        return $weeks;
    }

    /**
     * @param  Collection<int, RotationMembership>  $memberships
     */
    private function project(Collection $memberships, CarbonImmutable $week, ?int $previousPosition): ?RotationMembership
    {
        // Before the rotation has started there is no previous assignee to continue from.
        if ($previousPosition === null) {
            return null;
        }

        // Compared as date strings, like the activeInWeek scope: the stored dates and the Japanese week are in
        // different timezones.
        $weekDate = $week->toDateString();
        $active = $memberships->filter(fn (RotationMembership $membership): bool => $membership->starts_on->toDateString() <= $weekDate
            && ($membership->ends_on === null || $membership->ends_on->toDateString() > $weekDate));

        return $active->first(fn (RotationMembership $membership): bool => $membership->position > $previousPosition)
            ?? $active->first();
    }

    /**
     * @param  Collection<string, NotificationSkip>  $skips
     * @param  Collection<string, int>  $reportedDates
     * @return list<array{date: CarbonImmutable, garbageType: GarbageType, skipReason: string|null, skipped: bool, reported: bool}>
     */
    private function collectionsOf(CarbonImmutable $week, Collection $skips, Collection $reportedDates): array
    {
        $collections = [];

        // Monday to Sunday, counted explicitly so the week does not depend on the locale's first day of the week.
        for ($day = $week; $day->lte($week->addDays(6)); $day = $day->addDay()) {
            $garbageType = GarbageType::collectedOn($day);

            if ($garbageType === null) {
                continue;
            }

            $skip = $skips->get($day->toDateString());
            $collections[] = [
                'date' => $day,
                'garbageType' => $garbageType,
                'skipReason' => $skip?->reason,
                'skipped' => $skip !== null,
                'reported' => $reportedDates->has($day->toDateString()),
            ];
        }

        return $collections;
    }

    private function currentWeek(): CarbonImmutable
    {
        return $this->clock->today()->startOfWeek(CarbonInterface::MONDAY);
    }
}

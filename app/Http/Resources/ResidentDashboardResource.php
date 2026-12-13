<?php

namespace App\Http\Resources;

use App\Enums\GarbageType;
use App\Models\User;
use App\Support\ScheduledWeek;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The resident's home page: this week's duty, the resident's next duty, the next collection, and the coming weeks.
 *
 * Other residents appear by name only.
 *
 * @property-read array{user: User, today: CarbonImmutable, weeks: list<ScheduledWeek>, upcomingCount: int} $resource
 */
class ResidentDashboardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['user' => $user, 'today' => $today, 'weeks' => $weeks, 'upcomingCount' => $upcomingCount] = $this->resource;

        $isMine = fn (ScheduledWeek $week): bool => $week->membership?->user_id === $user->id;
        $nextDuty = collect($weeks)->slice(1)->first($isMine);
        $nextCollection = collect($weeks)
            ->flatMap(fn (ScheduledWeek $week): array => $week->collections)
            ->first(fn (array $collection): bool => $collection['date']->toDateString() >= $today->toDateString());

        return [
            'today' => $today->toDateString(),
            'current_week' => self::week($weeks[0], $user),
            'my_next_duty' => $nextDuty === null ? null : [
                'week_start' => $nextDuty->weekStart->toDateString(),
                'weeks_until' => (int) $weeks[0]->weekStart->diffInWeeks($nextDuty->weekStart),
                'confirmed' => $nextDuty->confirmed,
            ],
            'next_collection' => $nextCollection === null ? null : self::collectionDay($nextCollection),
            'upcoming_weeks' => array_map(
                fn (ScheduledWeek $week): array => self::week($week, $user),
                array_slice($weeks, 0, $upcomingCount),
            ),
        ];
    }

    /**
     * One week as the resident pages show it; other residents appear by name only. Also used by the calendar.
     *
     * @return array<string, mixed>
     */
    public static function week(ScheduledWeek $week, User $viewer): array
    {
        return [
            'week_start' => $week->weekStart->toDateString(),
            'assignee' => $week->membership === null ? null : [
                'name' => $week->membership->user->name,
                'is_me' => $week->membership->user_id === $viewer->id,
                // One of six colors for the calendar (#111), the same for a resident every week. Six is the most
                // residents the house has, so nobody shares a color.
                'color' => ($week->membership->position - 1) % 6,
            ],
            'confirmed' => $week->confirmed,
            'collections' => array_map(fn (array $collection): array => self::collectionDay($collection), $week->collections),
        ];
    }

    /**
     * @param  array{date: CarbonImmutable, garbageType: GarbageType, skipReason: string|null, skipped: bool, reported: bool}  $collection
     * @return array<string, mixed>
     */
    public static function collectionDay(array $collection): array
    {
        return [
            'date' => $collection['date']->toDateString(),
            'garbage_type' => $collection['garbageType']->value,
            'garbage_label' => $collection['garbageType']->label(),
            'skipped' => $collection['skipped'],
            'skip_reason' => $collection['skipReason'],
            // The assignee pressed 「出しました」 in the LINE reminder (#106).
            'reported' => $collection['reported'],
        ];
    }
}

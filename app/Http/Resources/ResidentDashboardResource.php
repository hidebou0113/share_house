<?php

namespace App\Http\Resources;

use App\Enums\GarbageType;
use App\Models\RotationMembership;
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
        $colors = self::colorsFor($weeks);
        $nextDuty = collect($weeks)->slice(1)->first($isMine);
        $nextCollection = collect($weeks)
            ->flatMap(fn (ScheduledWeek $week): array => $week->collections)
            ->first(fn (array $collection): bool => $collection['date']->toDateString() >= $today->toDateString());

        return [
            'today' => $today->toDateString(),
            'current_week' => self::week($weeks[0], $user, $colors),
            'my_next_duty' => $nextDuty === null ? null : [
                'week_start' => $nextDuty->weekStart->toDateString(),
                'weeks_until' => (int) $weeks[0]->weekStart->diffInWeeks($nextDuty->weekStart),
                'confirmed' => $nextDuty->confirmed,
            ],
            'next_collection' => $nextCollection === null ? null : self::collectionDay($nextCollection),
            'upcoming_weeks' => array_map(
                fn (ScheduledWeek $week): array => self::week($week, $user, $colors),
                array_slice($weeks, 0, $upcomingCount),
            ),
        ];
    }

    /**
     * One week as the resident pages show it; other residents appear by name only. Also used by the calendar.
     *
     * @param  array<int, int>  $colors  From colorsFor(), by user id.
     * @return array<string, mixed>
     */
    public static function week(ScheduledWeek $week, User $viewer, array $colors = []): array
    {
        return [
            'week_start' => $week->weekStart->toDateString(),
            'assignee' => $week->membership === null ? null : [
                'name' => $week->membership->user->name,
                'is_me' => $week->membership->user_id === $viewer->id,
                'color' => $colors[$week->membership->user_id] ?? 0,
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

    /**
     * A calendar color (0–5, #111) for every resident on duty in these weeks, by user id. Residents are numbered in
     * the order they first took part in the rotation, so within one response no two residents share a color, a
     * resident keeps one color across memberships, and the same residents get the same colors every time.
     *
     * @param  list<ScheduledWeek>  $weeks
     * @return array<int, int>
     */
    public static function colorsFor(array $weeks): array
    {
        $userIds = collect($weeks)
            ->map(fn (ScheduledWeek $week): ?int => $week->membership?->user_id)
            ->filter()
            ->unique()
            ->values();

        $firstPositions = RotationMembership::query()
            ->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, MIN(position) AS first_position')
            ->pluck('first_position', 'user_id');

        return $userIds
            ->sortBy(fn (int $userId): int => (int) $firstPositions[$userId])
            ->values()
            ->mapWithKeys(fn (int $userId, int $index): array => [$userId => $index % 6])
            ->all();
    }
}

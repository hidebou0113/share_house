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
            'current_week' => $this->week($weeks[0], $isMine),
            'my_next_duty' => $nextDuty === null ? null : [
                'week_start' => $nextDuty->weekStart->toDateString(),
                'weeks_until' => (int) $weeks[0]->weekStart->diffInWeeks($nextDuty->weekStart),
                'confirmed' => $nextDuty->confirmed,
            ],
            'next_collection' => $nextCollection === null ? null : $this->collectionDay($nextCollection),
            'upcoming_weeks' => array_map(
                fn (ScheduledWeek $week): array => $this->week($week, $isMine),
                array_slice($weeks, 0, $upcomingCount),
            ),
        ];
    }

    /**
     * @param  callable(ScheduledWeek): bool  $isMine
     * @return array<string, mixed>
     */
    private function week(ScheduledWeek $week, callable $isMine): array
    {
        return [
            'week_start' => $week->weekStart->toDateString(),
            'assignee' => $week->membership === null ? null : [
                'name' => $week->membership->user->name,
                'is_me' => $isMine($week),
            ],
            'confirmed' => $week->confirmed,
            'collections' => array_map(fn (array $collection): array => $this->collectionDay($collection), $week->collections),
        ];
    }

    /**
     * @param  array{date: CarbonImmutable, garbageType: GarbageType, skipReason: string|null, skipped: bool}  $collection
     * @return array<string, mixed>
     */
    private function collectionDay(array $collection): array
    {
        return [
            'date' => $collection['date']->toDateString(),
            'garbage_type' => $collection['garbageType']->value,
            'garbage_label' => $collection['garbageType']->label(),
            'skipped' => $collection['skipped'],
            'skip_reason' => $collection['skipReason'],
        ];
    }
}

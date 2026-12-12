<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\RotationMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A period in which a resident takes part in the garbage duty rotation.
 *
 * The period is half-open on Monday-based weeks: the member is active from the week of
 * `starts_on` and inactive from the week of `ends_on`. Memberships are closed, never deleted.
 */
class RotationMembership extends Model
{
    /** @use HasFactory<RotationMembershipFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    /**
     * Get the resident of this membership.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the weekly duties held by this membership.
     *
     * @return HasMany<DutyAssignment, $this>
     */
    public function dutyAssignments(): HasMany
    {
        return $this->hasMany(DutyAssignment::class);
    }

    /**
     * Limit the query to memberships that are active in the week starting on the given Monday.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function activeInWeek(Builder $query, CarbonInterface $weekStart): void
    {
        $week = $weekStart->toDateString();

        $query->where('starts_on', '<=', $week)
            ->where(function (Builder $query) use ($week): void {
                $query->whereNull('ends_on')->orWhere('ends_on', '>', $week);
            });
    }
}

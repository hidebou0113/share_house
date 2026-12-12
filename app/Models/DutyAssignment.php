<?php

namespace App\Models;

use Database\Factories\DutyAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The garbage duty of one Monday-based week, stored as a confirmed fact.
 */
class DutyAssignment extends Model
{
    /** @use HasFactory<DutyAssignmentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_start_date' => 'immutable_date',
        ];
    }

    /**
     * Get the rotation membership that holds the duty of this week.
     *
     * @return BelongsTo<RotationMembership, $this>
     */
    public function rotationMembership(): BelongsTo
    {
        return $this->belongsTo(RotationMembership::class);
    }
}

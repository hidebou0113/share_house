<?php

namespace App\Models;

use Database\Factories\DutyReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The assignee's report, from the button in the LINE reminder, that a collection day's garbage was put out.
 */
class DutyReport extends Model
{
    /** @use HasFactory<DutyReportFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'collection_date' => 'immutable_date',
            'reported_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the week's duty assignment the report belongs to.
     *
     * @return BelongsTo<DutyAssignment, $this>
     */
    public function dutyAssignment(): BelongsTo
    {
        return $this->belongsTo(DutyAssignment::class);
    }

    /**
     * Get the resident who reported it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

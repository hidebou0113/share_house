<?php

namespace App\Models;

use App\Enums\DutyNotificationKind;
use App\Enums\DutyNotificationStatus;
use App\Enums\GarbageType;
use Database\Factories\DutyNotificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * The garbage duty reminder for one collection day, and how sending it went.
 *
 * The LINE retry key is made when the row is created and never changes, so every attempt sends the same key and
 * LINE delivers the reminder at most once.
 *
 * @see docs/architecture/line-push.md
 */
class DutyNotification extends Model
{
    /** @use HasFactory<DutyNotificationFactory> */
    use HasFactory;

    /**
     * The evening reminder unless set otherwise, as the column's default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => 'evening',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'collection_date' => 'immutable_date',
            'garbage_type' => GarbageType::class,
            'kind' => DutyNotificationKind::class,
            'status' => DutyNotificationStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * Make the retry key on create and refuse to change it afterwards.
     */
    protected static function booted(): void
    {
        static::creating(function (DutyNotification $notification): void {
            $notification->line_retry_key ??= (string) Str::uuid();
        });

        static::updating(function (DutyNotification $notification): void {
            if ($notification->isDirty('line_retry_key')) {
                throw new LogicException('The LINE retry key of a duty notification never changes.');
            }
        });
    }

    /**
     * Get the week's duty assignment the reminder belongs to.
     *
     * @return BelongsTo<DutyAssignment, $this>
     */
    public function dutyAssignment(): BelongsTo
    {
        return $this->belongsTo(DutyAssignment::class);
    }

    /**
     * Get the resident the reminder is sent to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

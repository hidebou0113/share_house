<?php

namespace App\Models;

use Database\Factories\NotificationSkipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A collection day on which no garbage duty reminder is sent.
 */
class NotificationSkip extends Model
{
    /** @use HasFactory<NotificationSkipFactory> */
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
        ];
    }
}

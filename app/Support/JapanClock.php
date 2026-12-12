<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class JapanClock
{
    public const TIMEZONE = 'Asia/Tokyo';

    /**
     * Get today's Japanese calendar date.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today(self::TIMEZONE);
    }
}

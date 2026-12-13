<?php

namespace App\Support;

use App\Enums\LinePushOutcome;

/**
 * The result of one push message request. `reason` explains a failure without secrets or the message body.
 */
final readonly class LinePushResult
{
    public function __construct(
        public LinePushOutcome $outcome,
        public ?string $reason = null,
    ) {}
}

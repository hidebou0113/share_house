<?php

namespace App\Enums;

/**
 * How a push message request to LINE ended, sorted by what the sender should do next.
 *
 * @see https://developers.line.biz/en/docs/messaging-api/retrying-api-request/
 */
enum LinePushOutcome: string
{
    /** LINE accepted the message (2xx). */
    case Sent = 'sent';

    /** LINE had already accepted a request with the same retry key (409): the message was sent before. */
    case AlreadyAccepted = 'already_accepted';

    /** No answer, a timeout, 429, or 5xx: sending again with the same retry key may succeed. */
    case Retryable = 'retryable';

    /** Any other 4xx: sending again would not change the result. */
    case Failed = 'failed';

    /**
     * Whether the message has reached LINE, so it must not be sent again.
     */
    public function isDelivered(): bool
    {
        return $this === self::Sent || $this === self::AlreadyAccepted;
    }
}

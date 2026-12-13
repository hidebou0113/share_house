<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The password reset email, sent from the queue.
 *
 * Sending it during the request would answer registered addresses later, or with an error when the mail server
 * fails, which would reveal which addresses have accounts. The link and Japanese text come from the callbacks
 * registered in AppServiceProvider.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * Attempts before the job is recorded as failed.
     */
    public int $tries = 3;
}

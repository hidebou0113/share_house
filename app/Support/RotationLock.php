<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Runs every change to the duty rotation one at a time across processes.
 *
 * Joins, move-outs and assignments read memberships and assignments together, so running
 * them one at a time keeps a confirmed week from changing between a read and a write.
 */
class RotationLock
{
    private const NAME = 'duty-rotation';

    private const LOCK_SECONDS = 30;

    public function __construct(private readonly int $waitSeconds = 10) {}

    /**
     * Run the callback while holding the rotation lock.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     *
     * @throws RotationBusyException
     */
    public function run(Closure $callback): mixed
    {
        try {
            return Cache::lock(self::NAME, self::LOCK_SECONDS)->block($this->waitSeconds, $callback);
        } catch (LockTimeoutException) {
            throw new RotationBusyException('Another rotation change is running. Please try again.');
        }
    }
}

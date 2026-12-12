<?php

namespace Tests\Feature\Support;

use App\Support\RotationBusyException;
use App\Support\RotationLock;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RotationLockTest extends TestCase
{
    public function test_run_ロックが空いている場合_処理の結果を返すこと(): void
    {
        $this->assertSame('done', (new RotationLock)->run(fn (): string => 'done'));
    }

    public function test_run_ほかの変更がロックを持っている場合_処理せず例外にすること(): void
    {
        Cache::lock('duty-rotation', 30)->get();
        $ran = false;

        try {
            (new RotationLock(waitSeconds: 0))->run(function () use (&$ran): void {
                $ran = true;
            });
            $this->fail('The lock was not reported as busy.');
        } catch (RotationBusyException) {
            $this->assertFalse($ran);
        }
    }
}

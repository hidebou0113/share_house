<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class QueueWorkScheduleTest extends TestCase
{
    public function test_schedule_登録した場合_毎分キューを空になるまで処理すること(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertStringContainsString('--stop-when-empty', (string) $event->command);
    }

    public function test_schedule_実行中に止まった場合_重複防止のロックが2分で切れること(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'));

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(2, $event->expiresAt);
    }
}

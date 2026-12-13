<?php

namespace Tests\Feature\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DutyNotifyScheduleTest extends TestCase
{
    public function test_schedule_登録した場合_日本時間で10分ごとに重複せず実行すること(): void
    {
        $event = $this->dutyNotifyEvent();

        $this->assertSame('*/10 * * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_schedule_実行中に止まった場合_重複防止のロックが次の実行より前に切れること(): void
    {
        $this->assertSame(9, $this->dutyNotifyEvent()->expiresAt);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function japanTimes(): array
    {
        return [
            '19:50は実行しない' => ['19:50', false],
            '20:00は実行する' => ['20:00', true],
            '22:50は実行する' => ['22:50', true],
            '23:00は実行しない' => ['23:00', false],
        ];
    }

    #[DataProvider('japanTimes')]
    public function test_schedule_日本時間の時刻の場合_20時から22時50分の間だけ実行すること(string $time, bool $expected): void
    {
        $this->travelTo(CarbonImmutable::parse("2026-01-05 {$time}:00", 'Asia/Tokyo'));
        // `between()` reads the clock when the schedule is defined, as `schedule:run` does on every run.
        $this->refreshApplication();

        $event = $this->dutyNotifyEvent();

        $this->assertSame($expected, $event->isDue($this->app) && $event->filtersPass($this->app));
    }

    private function dutyNotifyEvent(): Event
    {
        return collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'duty:notify'));
    }
}

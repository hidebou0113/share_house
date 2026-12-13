<?php

namespace Tests\Feature\Console;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotationAssignCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotationAssign_起点がある場合_今週の担当を表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-02 00:05:00', 'Asia/Tokyo'));
        $first = RotationMembership::factory()->create(['position' => 1, 'starts_on' => '2026-01-05']);
        RotationMembership::factory()
            ->for(User::factory()->state(['name' => 'Second', 'move_in_date' => '2026-01-01']))
            ->create(['position' => 2, 'starts_on' => '2026-01-05']);
        DutyAssignment::factory()->for($first)->create(['week_start_date' => '2026-01-26']);

        $this->artisan('rotation:assign')
            ->expectsOutputToContain('Second is on duty in the week of 2026-02-02.')
            ->assertSuccessful();
    }

    public function test_rotationAssign_起点がない場合_担当が決まらなかったことを表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-02 00:05:00', 'Asia/Tokyo'));

        $this->artisan('rotation:assign')
            ->expectsOutputToContain('No duty was confirmed for the week of 2026-02-02.')
            ->assertSuccessful();
    }

    public function test_scheduleTimezone_設定した場合_日本時間になっていること(): void
    {
        $this->assertSame('Asia/Tokyo', config('app.schedule_timezone'));
    }

    public function test_schedule_登録した場合_日本時間で毎時5分に実行すること(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command, 'rotation:assign'));

        $this->assertSame('5 * * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
    }

    public function test_schedule_実行中に止まった場合_重複防止のロックが次の実行より前に切れること(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command, 'rotation:assign'));

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(55, $event->expiresAt);
    }
}

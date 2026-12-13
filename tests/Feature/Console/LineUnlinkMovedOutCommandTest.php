<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineUnlinkMovedOutCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-13 00:15:00', 'Asia/Tokyo'));
    }

    public function test_lineUnlinkMovedOut_退去日の翌日の場合_LINEのユーザーIDを空にすること(): void
    {
        $user = User::factory()->lineLinked()->create(['move_in_date' => '2026-01-05', 'move_out_date' => '2026-12-12']);

        $this->artisan('line:unlink-moved-out')->assertSuccessful();

        $this->assertNull($user->refresh()->line_user_id);
    }

    public function test_lineUnlinkMovedOut_退去日の当日の場合_LINEのユーザーIDを残すこと(): void
    {
        $user = User::factory()->lineLinked()->create(['move_in_date' => '2026-01-05', 'move_out_date' => '2026-12-13']);

        $this->artisan('line:unlink-moved-out')->assertSuccessful();

        $this->assertNotNull($user->refresh()->line_user_id);
    }

    public function test_lineUnlinkMovedOut_退去日がない住人の場合_LINEのユーザーIDを残すこと(): void
    {
        $user = User::factory()->lineLinked()->create(['move_in_date' => '2026-01-05', 'move_out_date' => null]);

        $this->artisan('line:unlink-moved-out')->assertSuccessful();

        $this->assertNotNull($user->refresh()->line_user_id);
    }

    public function test_schedule_登録した場合_日本時間で毎日0時15分に実行すること(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command, 'line:unlink-moved-out'));

        $this->assertSame('15 0 * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(60, $event->expiresAt);
    }
}

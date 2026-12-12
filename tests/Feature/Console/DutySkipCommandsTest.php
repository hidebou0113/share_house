<?php

namespace Tests\Feature\Console;

use App\Models\NotificationSkip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutySkipCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dutySkip_収集日を指定した場合_理由と一緒に登録すること(): void
    {
        $this->artisan('duty:skip', ['date' => '2026-01-06', '--reason' => '年末年始'])
            ->expectsOutputToContain('The reminder for 2026-01-06 will not be sent.')
            ->assertSuccessful();

        $skip = NotificationSkip::query()->sole();
        $this->assertSame('2026-01-06', $skip->collection_date->toDateString());
        $this->assertSame('年末年始', $skip->reason);
    }

    public function test_dutySkip_収集日でない日の場合_登録しないこと(): void
    {
        $this->artisan('duty:skip', ['date' => '2026-01-08'])
            ->expectsOutputToContain('The date is not a collection day.')
            ->assertFailed();

        $this->assertDatabaseCount('notification_skips', 0);
    }

    public function test_dutySkip_登録済みの日の場合_失敗すること(): void
    {
        NotificationSkip::factory()->create(['collection_date' => '2026-01-06']);

        $this->artisan('duty:skip', ['date' => '2026-01-06'])
            ->expectsOutputToContain('The reminder for that day is already stopped.')
            ->assertFailed();
    }

    public function test_dutySkip_日付の形式が正しくない場合_登録しないこと(): void
    {
        $this->artisan('duty:skip', ['date' => '2026/01/06'])->assertFailed();

        $this->assertDatabaseCount('notification_skips', 0);
    }

    public function test_dutyUnskip_登録済みの日を指定した場合_解除すること(): void
    {
        NotificationSkip::factory()->create(['collection_date' => '2026-01-06']);

        $this->artisan('duty:unskip', ['date' => '2026-01-06'])
            ->expectsOutputToContain('The reminder for 2026-01-06 will be sent again.')
            ->assertSuccessful();

        $this->assertDatabaseCount('notification_skips', 0);
    }

    public function test_dutyUnskip_登録されていない日の場合_失敗すること(): void
    {
        $this->artisan('duty:unskip', ['date' => '2026-01-06'])
            ->expectsOutputToContain('The reminder for that day is not stopped.')
            ->assertFailed();
    }
}

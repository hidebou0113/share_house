<?php

namespace Tests\Feature\Console;

use App\Models\DutyAssignment;
use App\Models\DutyReport;
use App\Models\NotificationSkip;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DutyNotifyCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dutyNotify_dryRunで明日が収集日の場合_ゴミの種類と担当者を表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-05 21:00:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05');

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('2026-01-06')
            ->expectsOutputToContain('燃えるゴミ')
            ->expectsOutputToContain('Alice')
            ->assertSuccessful();
    }

    public function test_dutyNotify_dryRunで日本時間の0時直前の場合_翌日を明日として扱うこと(): void
    {
        // 23:59 on Tuesday in Japan is still 14:59 on Tuesday in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-01-06 23:59:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05');

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('2026-01-07')
            ->expectsOutputToContain('プラ・ペット・缶・瓶・ダンボール')
            ->assertSuccessful();
    }

    public function test_dutyNotify_dryRunで日本時間の0時直後の場合_その翌日を明日として扱うこと(): void
    {
        // 00:01 on Wednesday in Japan is still Tuesday in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-01-07 00:01:00', 'Asia/Tokyo'));

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('Tomorrow (2026-01-08) is not a collection day.')
            ->assertSuccessful();
    }

    public function test_dutyNotify_dryRunで止める日の場合_止める理由を表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-05 21:00:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05');
        NotificationSkip::factory()->create(['collection_date' => '2026-01-06', 'reason' => '年末年始']);

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('Yes (年末年始)')
            ->assertSuccessful();
    }

    public function test_dutyNotify_dryRunで担当が確定していない場合_未確定と表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-05 21:00:00', 'Asia/Tokyo'));

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('Not confirmed for the week of 2026-01-05')
            ->assertSuccessful();

        $this->assertDatabaseCount('duty_assignments', 0);
    }

    public function test_dutyNotify_dryRunを付けない場合_送信して状態を表示すること(): void
    {
        config(['services.line.channel_access_token' => 'test-access-token']);
        Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []])]);
        $this->travelTo(CarbonImmutable::parse('2026-01-05 21:00:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05', 'U4af4980629a1b2c3d4e5f60718293a4b');

        $this->artisan('duty:notify')
            ->expectsOutputToContain('sent')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_dutyNotify_dryRunを付けない場合で送る通知がないとき_成功して送らないこと(): void
    {
        Http::fake();
        $this->travelTo(CarbonImmutable::parse('2026-01-07 21:00:00', 'Asia/Tokyo'));

        $this->artisan('duty:notify')
            ->expectsOutputToContain('No reminder to send for tomorrow.')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_dutyNotify_dryRunの場合_LINEに送らず記録も作らないこと(): void
    {
        Http::fake();
        $this->travelTo(CarbonImmutable::parse('2026-01-05 21:00:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05', 'U4af4980629a1b2c3d4e5f60718293a4b');

        $this->artisan('duty:notify', ['--dry-run' => true])->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDatabaseCount('duty_notifications', 0);
    }

    public function test_dutyNotify_morningの場合_今日の収集の朝のリマインドを送ること(): void
    {
        config(['services.line.channel_access_token' => 'test-access-token']);
        Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []])]);
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:30:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05', 'U4af4980629a1b2c3d4e5f60718293a4b');

        $this->artisan('duty:notify', ['--morning' => true])
            ->expectsOutputToContain('2026-01-06')
            ->expectsOutputToContain('sent')
            ->assertSuccessful();
    }

    public function test_dutyNotify_morningとdryRunで報告済みの場合_送らないと表示すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:00:00', 'Asia/Tokyo'));
        $this->confirmDuty('Alice', '2026-01-05');
        DutyReport::factory()->create([
            'collection_date' => '2026-01-06',
            'duty_assignment_id' => DutyAssignment::query()->sole()->id,
        ]);

        $this->artisan('duty:notify', ['--morning' => true, '--dry-run' => true])
            ->expectsOutputToContain('Reported as put out')
            ->assertSuccessful();
    }

    private function confirmDuty(string $name, string $week, ?string $lineUserId = null): void
    {
        $membership = RotationMembership::factory()
            ->for(User::factory()->state(['name' => $name, 'move_in_date' => '2026-01-01', 'line_user_id' => $lineUserId]))
            ->create(['starts_on' => '2026-01-05']);

        DutyAssignment::factory()->for($membership)->create(['week_start_date' => $week]);
    }
}

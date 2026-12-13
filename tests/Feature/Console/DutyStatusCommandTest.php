<?php

namespace Tests\Feature\Console;

use App\Models\DutyNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyStatusCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-12 21:00:00', 'Asia/Tokyo'));
    }

    public function test_dutyStatus_送信済みの通知がある場合_収集日と状態と日本時間の送信日時を表示すること(): void
    {
        DutyNotification::factory()->sent()->create([
            'collection_date' => '2026-01-06',
            // Stored in UTC, the application timezone: 11:00 UTC is 20:00 in Japan.
            'sent_at' => CarbonImmutable::parse('2026-01-05 11:00:00', 'UTC'),
        ]);

        $this->artisan('duty:status')
            ->expectsOutputToContain('2026-01-06')
            ->expectsOutputToContain('sent')
            ->expectsOutputToContain('2026-01-05 20:00')
            ->assertSuccessful();
    }

    public function test_dutyStatus_失敗した通知がある場合_理由を表示すること(): void
    {
        DutyNotification::factory()->failed('The assignee has not linked a LINE account.')->create(['collection_date' => '2026-01-06']);

        $this->artisan('duty:status')
            ->expectsOutputToContain('failed')
            ->expectsOutputToContain('The assignee has not linked a LINE account.')
            ->assertSuccessful();
    }

    public function test_dutyStatus_収集日を過ぎても未送信の通知がある場合_送られなかったと表示すること(): void
    {
        DutyNotification::factory()->create(['collection_date' => '2026-01-06', 'attempts' => 2]);

        $this->artisan('duty:status')
            ->expectsOutputToContain('pending (not sent)')
            ->assertSuccessful();
    }

    public function test_dutyStatus_明日の通知が未送信の場合_まだ送信中として表示すること(): void
    {
        DutyNotification::factory()->create(['collection_date' => '2026-01-13', 'attempts' => 1]);

        $this->artisan('duty:status')
            ->doesntExpectOutputToContain('not sent')
            ->expectsOutputToContain('pending')
            ->assertSuccessful();
    }

    public function test_dutyStatus_件数を指定した場合_新しい収集日から指定した件数だけ表示すること(): void
    {
        DutyNotification::factory()->sent()->create(['collection_date' => '2026-01-06']);
        DutyNotification::factory()->sent()->create(['collection_date' => '2026-01-09', 'garbage_type' => 'burnable']);

        $this->artisan('duty:status', ['--limit' => 1])
            ->expectsOutputToContain('2026-01-09')
            ->doesntExpectOutputToContain('2026-01-06')
            ->assertSuccessful();
    }

    public function test_dutyStatus_通知がない場合_まだ記録がないと表示すること(): void
    {
        $this->artisan('duty:status')
            ->expectsOutputToContain('No reminders have been recorded yet.')
            ->assertSuccessful();
    }

    public function test_dutyStatus_件数が範囲外の場合_失敗すること(): void
    {
        $this->artisan('duty:status', ['--limit' => 0])->assertFailed();
    }
}

<?php

namespace Tests\Feature\Models;

use App\Enums\DutyNotificationStatus;
use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\DutyNotification;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class DutyNotificationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_作成した場合_UUIDのretry_keyを発行すること(): void
    {
        $notification = DutyNotification::factory()->create();

        $this->assertTrue(Str::isUuid($notification->line_retry_key));
    }

    public function test_create_作成した場合_未送信で試行回数0になること(): void
    {
        $notification = DutyNotification::factory()->create();

        $this->assertSame(DutyNotificationStatus::Pending, $notification->refresh()->status);
        $this->assertSame(0, $notification->attempts);
        $this->assertNull($notification->sent_at);
    }

    public function test_save_状態を更新した場合_retry_keyが変わらないこと(): void
    {
        $notification = DutyNotification::factory()->create();
        $retryKey = $notification->line_retry_key;

        $notification->attempts = 1;
        $notification->save();

        $this->assertSame($retryKey, $notification->refresh()->line_retry_key);
    }

    public function test_save_retry_keyを変更した場合_例外になること(): void
    {
        $notification = DutyNotification::factory()->create();

        $this->expectException(LogicException::class);

        $notification->line_retry_key = (string) Str::uuid();
        $notification->save();
    }

    public function test_create_同じ収集日とゴミの種類を二重に登録した場合_DBが拒否すること(): void
    {
        $existing = DutyNotification::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        DutyNotification::factory()->create([
            'collection_date' => $existing->collection_date->toDateString(),
            'duty_assignment_id' => $existing->duty_assignment_id,
        ]);
    }

    public function test_create_retry_keyが重複した場合_DBが拒否すること(): void
    {
        $existing = DutyNotification::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        DutyNotification::factory()->create(['line_retry_key' => $existing->line_retry_key]);
    }

    public function test_create_ゴミの種類と曜日が合わない場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        // 2026-01-07 is a Wednesday, which is plastic garbage day.
        DutyNotification::factory()->create(['collection_date' => '2026-01-07', 'garbage_type' => GarbageType::Burnable]);
    }

    public function test_create_送信済みなのに送信日時がない場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DutyNotification::factory()->create(['status' => DutyNotificationStatus::Sent, 'sent_at' => null]);
    }

    public function test_dutyAssignment_関連を取得した場合_その週の担当を返すこと(): void
    {
        $assignment = DutyAssignment::factory()->create();
        $notification = DutyNotification::factory()->for($assignment)->create();

        $this->assertTrue($notification->dutyAssignment->is($assignment));
    }

    public function test_factory_作成した場合_その週の担当者を送信先にすること(): void
    {
        $notification = DutyNotification::factory()->create();

        $this->assertSame(
            $notification->dutyAssignment->rotationMembership->user_id,
            $notification->user_id,
        );
    }
}

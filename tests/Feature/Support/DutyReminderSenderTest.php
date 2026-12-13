<?php

namespace Tests\Feature\Support;

use App\Enums\DutyNotificationKind;
use App\Enums\DutyNotificationStatus;
use App\Models\DutyAssignment;
use App\Models\DutyNotification;
use App\Models\DutyReport;
use App\Models\NotificationSkip;
use App\Models\RotationMembership;
use App\Models\User;
use App\Support\DutyReminderSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DutyReminderSenderTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_USER_ID = 'U4af4980629a1b2c3d4e5f60718293a4b';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.line.channel_access_token' => 'test-access-token']);
        Http::preventStrayRequests();
        // Monday evening in Japan: tomorrow, Tuesday 2026-01-06, is burnable garbage day.
        $this->travelTo(CarbonImmutable::parse('2026-01-05 20:00:00', 'Asia/Tokyo'));
    }

    public function test_sendForTomorrow_LINEが受け付けた場合_送信済みにすること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Sent, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->sent_at);
    }

    public function test_sendForTomorrow_送信した場合_担当者のLINEに収集日とゴミの種類を送ること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);

        $notification = $this->sender()->sendForTomorrow();

        Http::assertSent(fn (Request $request): bool => $request['to'] === self::LINE_USER_ID
            && $request->hasHeader('X-Line-Retry-Key', $notification->line_retry_key)
            && $request['messages'][0]['template']['text'] === "【ゴミ当番】\n明日 1月6日（火）は燃えるゴミの日です。\n今週のゴミ当番をお願いします。\n出したら「出しました」を押してください。");
    }

    public function test_sendForTomorrow_送信した場合_出しましたボタンにその収集日を付けること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);

        $this->sender()->sendForTomorrow();

        Http::assertSent(fn (Request $request): bool => $request['messages'][0]['template']['actions'][0] === [
            'type' => 'postback',
            'label' => '出しました',
            'data' => 'action=report&date=2026-01-06',
            'displayText' => '出しました',
        ]);
    }

    public function test_sendForToday_収集日の朝の場合_今日の収集の朝のリマインドを送ること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:30:00', 'Asia/Tokyo'));

        $notification = $this->sender()->sendForToday();

        $this->assertSame(DutyNotificationKind::Morning, $notification->kind);
        Http::assertSent(fn (Request $request): bool => str_starts_with(
            $request['messages'][0]['template']['text'],
            "【ゴミ当番】\n今日 1月6日（火）は燃えるゴミの日です。\n朝8時30分までに出してください。",
        ));
    }

    public function test_sendForToday_前の晩の通知を送った後の場合_別の記録として送ること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);
        $this->sender()->sendForTomorrow();
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:30:00', 'Asia/Tokyo'));

        $this->assertSame(DutyNotificationStatus::Sent, $this->sender()->sendForToday()->status);
        $this->assertSame(2, DutyNotification::query()->count());
    }

    public function test_sendForToday_出しましたの報告がある場合_送らないこと(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);
        DutyReport::factory()->create([
            'collection_date' => '2026-01-06',
            'duty_assignment_id' => DutyAssignment::query()->sole()->id,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:30:00', 'Asia/Tokyo'));

        $this->assertNull($this->sender()->sendForToday());
        Http::assertNothingSent();
    }

    public function test_sendForToday_通知を止めた日の場合_送らないこと(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);
        $skip = new NotificationSkip;
        $skip->collection_date = CarbonImmutable::parse('2026-01-06');
        $skip->save();
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:30:00', 'Asia/Tokyo'));

        $this->assertNull($this->sender()->sendForToday());
    }

    public function test_sendForTomorrow_409の場合_すでに受け付けられているので送信済みにすること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(409);

        $this->assertSame(DutyNotificationStatus::Sent, $this->sender()->sendForTomorrow()->status);
    }

    public function test_sendForTomorrow_タイムアウトした場合_未送信のまま理由を残すこと(): void
    {
        $this->confirmDuty();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Pending, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertSame('LINE did not respond.', $notification->last_error);
    }

    public function test_sendForTomorrow_5xxの場合_未送信のままにすること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(500);

        $this->assertSame(DutyNotificationStatus::Pending, $this->sender()->sendForTomorrow()->status);
    }

    public function test_sendForTomorrow_400の場合_再試行しない失敗にすること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(400, 'Failed to send messages');

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Failed, $notification->status);
        $this->assertSame('LINE returned HTTP 400: Failed to send messages', $notification->last_error);
    }

    public function test_sendForTomorrow_試行回数の上限で再試行できる失敗の場合_失敗にすること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(500);
        $sender = $this->sender();

        for ($i = 1; $i <= DutyReminderSender::MAX_ATTEMPTS; $i++) {
            $notification = $sender->sendForTomorrow();
        }

        $this->assertSame(DutyNotificationStatus::Failed, $notification->status);
        $this->assertSame(DutyReminderSender::MAX_ATTEMPTS, $notification->attempts);
        $this->assertStringStartsWith('Gave up after 5 attempts.', $notification->last_error);
    }

    public function test_sendForTomorrow_再送した場合_同じretry_keyを送ること(): void
    {
        $this->confirmDuty();
        Http::fake(['api.line.me/*' => Http::sequence()->push([], 500)->push([], 200)]);
        $sender = $this->sender();

        $sender->sendForTomorrow();
        $sender->sendForTomorrow();

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('X-Line-Retry-Key')[0]);
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
    }

    public function test_sendForTomorrow_送信済みの後に何度実行しても_通知は1件で送信も1回だけであること(): void
    {
        $this->confirmDuty();
        $this->fakeLine(200);
        $sender = $this->sender();

        $sender->sendForTomorrow();
        $sender->sendForTomorrow();
        $sender->sendForTomorrow();

        $this->assertDatabaseCount('duty_notifications', 1);
        Http::assertSentCount(1);
    }

    public function test_sendForTomorrow_送信する前に_試行回数を保存していること(): void
    {
        $this->confirmDuty();
        $attemptsSeenByLine = null;
        Http::fake(function () use (&$attemptsSeenByLine) {
            $attemptsSeenByLine = DutyNotification::query()->sole()->attempts;

            return Http::response([], 200);
        });

        $this->sender()->sendForTomorrow();

        $this->assertSame(1, $attemptsSeenByLine);
    }

    public function test_sendForTomorrow_重なった別の実行が先に送信済みにした場合_失敗で上書きしないこと(): void
    {
        $this->confirmDuty();
        Http::fake(function () {
            // Another run finishes first and records the reminder as sent while this attempt is waiting for LINE.
            DutyNotification::query()->update(['status' => DutyNotificationStatus::Sent->value, 'sent_at' => now()]);

            return Http::response(['message' => 'Failed to send messages'], 400);
        });

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Sent, $notification->status);
        $this->assertNull($notification->last_error);
    }

    public function test_sendForTomorrow_担当者がLINE未連携の場合_送らずに理由を付けて失敗にすること(): void
    {
        $this->confirmDuty(lineUserId: null);
        Http::fake();

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Failed, $notification->status);
        $this->assertSame('The assignee has not linked a LINE account.', $notification->last_error);
        Http::assertNothingSent();
    }

    public function test_sendForTomorrow_担当者が収集日より前に退去した場合_送らずに失敗にすること(): void
    {
        $this->confirmDuty(moveOutDate: '2026-01-05');
        Http::fake();

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Failed, $notification->status);
        $this->assertSame('The assignee is not a resident on the collection day.', $notification->last_error);
        Http::assertNothingSent();
    }

    public function test_sendForTomorrow_通知を止める日の場合_記録も送信もしないこと(): void
    {
        $this->confirmDuty();
        NotificationSkip::factory()->create(['collection_date' => '2026-01-06']);
        Http::fake();

        $this->assertNull($this->sender()->sendForTomorrow());
        $this->assertDatabaseCount('duty_notifications', 0);
        Http::assertNothingSent();
    }

    public function test_sendForTomorrow_明日が収集日でない場合_何もしないこと(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-07 20:00:00', 'Asia/Tokyo'));
        $this->confirmDuty();
        Http::fake();

        $this->assertNull($this->sender()->sendForTomorrow());
        Http::assertNothingSent();
    }

    public function test_sendForTomorrow_担当が確定していない場合_記録も送信もしないこと(): void
    {
        Http::fake();

        $this->assertNull($this->sender()->sendForTomorrow());
        $this->assertDatabaseCount('duty_notifications', 0);
    }

    public function test_sendForTomorrow_アクセストークンが未設定の場合_未送信のまま理由を残すこと(): void
    {
        config(['services.line.channel_access_token' => null]);
        $this->confirmDuty();
        Http::fake();

        $notification = $this->sender()->sendForTomorrow();

        $this->assertSame(DutyNotificationStatus::Pending, $notification->status);
        $this->assertStringContainsString('the channel access token is not set', $notification->last_error);
    }

    private function sender(): DutyReminderSender
    {
        return $this->app->make(DutyReminderSender::class);
    }

    private function fakeLine(int $status, string $message = 'error'): void
    {
        Http::fake(['api.line.me/*' => Http::response($status < 300 ? ['sentMessages' => []] : ['message' => $message], $status)]);
    }

    private function confirmDuty(?string $lineUserId = self::LINE_USER_ID, ?string $moveOutDate = null): void
    {
        $user = User::factory()->create([
            'move_in_date' => '2026-01-01',
            'move_out_date' => $moveOutDate,
            'line_user_id' => $lineUserId,
        ]);
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        DutyAssignment::factory()->for($membership)->create(['week_start_date' => '2026-01-05']);
    }
}

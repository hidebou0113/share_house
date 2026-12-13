<?php

namespace Tests\Feature\Line;

use App\Models\DutyAssignment;
use App\Models\DutyReport;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DutyReportWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL_SECRET = 'test-channel-secret';

    private const ASSIGNEE_LINE_USER_ID = 'U4af4980629a1b2c3d4e5f60718293a4b';

    private const OTHER_LINE_USER_ID = 'U0000000000000000000000000000000a';

    private const REPLY_TOKEN = 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.line.channel_secret' => self::CHANNEL_SECRET,
            'services.line.channel_access_token' => 'test-access-token',
        ]);
        Http::fake(['api.line.me/*' => Http::response([], 200)]);
        // Monday evening in Japan; Tuesday 2026-01-06 is burnable garbage day.
        $this->travelTo(CarbonImmutable::parse('2026-01-05 20:10:00', 'Asia/Tokyo'));

        $assignee = User::factory()->create(['move_in_date' => '2026-01-01', 'line_user_id' => self::ASSIGNEE_LINE_USER_ID]);
        $membership = RotationMembership::factory()->for($assignee)->create(['starts_on' => '2026-01-05']);
        DutyAssignment::factory()->for($membership)->create(['week_start_date' => '2026-01-05']);
        User::factory()->create(['move_in_date' => '2026-01-01', 'line_user_id' => self::OTHER_LINE_USER_ID]);
    }

    public function test_webhook_担当者が前の晩に出しましたを押した場合_報告を記録すること(): void
    {
        $this->postReport('action=report&date=2026-01-06')->assertOk();

        $this->assertSame('2026-01-06', DutyReport::query()->sole()->collection_date->toDateString());
    }

    public function test_webhook_担当者が押した場合_記録したと返信すること(): void
    {
        $this->postReport('action=report&date=2026-01-06');

        $this->assertReplied('ありがとうございます。1月6日（火）のゴミ出しを記録しました。');
    }

    public function test_webhook_収集日の当日に押した場合_報告を記録すること(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-06 07:40:00', 'Asia/Tokyo'));

        $this->postReport('action=report&date=2026-01-06');

        $this->assertSame(1, DutyReport::query()->count());
    }

    public function test_webhook_2回押した場合_記録済みと返信し報告は1件のままにすること(): void
    {
        $this->postReport('action=report&date=2026-01-06');
        $this->postReport('action=report&date=2026-01-06');

        $this->assertSame(1, DutyReport::query()->count());
        $this->assertReplied('1月6日（火）のゴミ出しは記録済みです。');
    }

    public function test_webhook_担当者でない住人が押した場合_記録しないこと(): void
    {
        $this->postReport('action=report&date=2026-01-06', self::OTHER_LINE_USER_ID);

        $this->assertSame(0, DutyReport::query()->count());
        $this->assertReplied('1月6日（火）の当番ではないため、記録できませんでした。');
    }

    public function test_webhook_収集日を過ぎてから押した場合_記録しないこと(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-07 09:00:00', 'Asia/Tokyo'));

        $this->postReport('action=report&date=2026-01-06');

        $this->assertSame(0, DutyReport::query()->count());
        $this->assertReplied('1月6日（火）のボタンの受付は終わりました。');
    }

    public function test_webhook_前日の20時より前に押した場合_記録しないこと(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-05 19:59:00', 'Asia/Tokyo'));

        $this->postReport('action=report&date=2026-01-06');

        $this->assertSame(0, DutyReport::query()->count());
        $this->assertReplied('1月6日（火）のボタンは、前日の20時から押せます。');
    }

    public function test_webhook_2日以上先の日付の場合_記録しないこと(): void
    {
        $this->postReport('action=report&date=2026-01-09');

        $this->assertSame(0, DutyReport::query()->count());
    }

    public function test_webhook_日付が正しくない場合_記録しないこと(): void
    {
        $this->postReport('action=report&date=2026-02-30');

        $this->assertSame(0, DutyReport::query()->count());
        $this->assertReplied('このボタンは使えません。');
    }

    private function assertReplied(string $text): void
    {
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/message/reply')
            && $request['messages'][0]['text'] === $text);
    }

    private function postReport(string $data, string $lineUserId = self::ASSIGNEE_LINE_USER_ID): TestResponse
    {
        $body = (string) json_encode([
            'destination' => 'U8e742f61d673b39c7fff3cecb7536ef0',
            'events' => [[
                'type' => 'postback',
                'mode' => 'active',
                'timestamp' => 1765620000000,
                'webhookEventId' => '01JXXXXXXXXXXXXXXXXXXXXXXX',
                'deliveryContext' => ['isRedelivery' => false],
                'replyToken' => self::REPLY_TOKEN,
                'source' => ['type' => 'user', 'userId' => $lineUserId],
                'postback' => ['data' => $data],
            ]],
        ]);

        return $this->call('POST', '/api/line/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, self::CHANNEL_SECRET, true)),
        ], $body);
    }
}

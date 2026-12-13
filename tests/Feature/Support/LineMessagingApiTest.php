<?php

namespace Tests\Feature\Support;

use App\Enums\LinePushOutcome;
use App\Support\LineApiException;
use App\Support\LineMessagingApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class LineMessagingApiTest extends TestCase
{
    private const ACCESS_TOKEN = 'secret-access-token';

    private const LINE_USER_ID = 'U4af4980629a1b2c3d4e5f60718293a4b';

    private const RETRY_KEY = '123e4567-e89b-12d3-a456-426614174000';

    private const MESSAGES = [['type' => 'text', 'text' => '明日は燃えるゴミの日です。']];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.line.channel_access_token' => self::ACCESS_TOKEN]);
        Http::preventStrayRequests();
    }

    public function test_issueLinkToken_成功した場合_連携トークンを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['linkToken' => 'NMZTNuVrPTqlr2IF8Bnymkb7rXfYv5EY'])]);

        $linkToken = (new LineMessagingApi)->issueLinkToken('U4af4980629a1b2c3d4e5f60718293a4b');

        $this->assertSame('NMZTNuVrPTqlr2IF8Bnymkb7rXfYv5EY', $linkToken);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.line.me/v2/bot/user/U4af4980629a1b2c3d4e5f60718293a4b/linkToken'
            && $request->hasHeader('Authorization', 'Bearer '.self::ACCESS_TOKEN));
    }

    public function test_reply_送信した場合_返信トークンとメッセージを送ること(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []])]);

        (new LineMessagingApi)->reply('reply-token', [['type' => 'text', 'text' => 'こんにちは']]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.line.me/v2/bot/message/reply'
            && $request['replyToken'] === 'reply-token'
            && $request['messages'] === [['type' => 'text', 'text' => 'こんにちは']]);
    }

    public function test_reply_LINEがエラーを返した場合_アクセストークンを含まない例外にすること(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'Invalid reply token'], 400)]);

        try {
            (new LineMessagingApi)->reply('reply-token', []);
            $this->fail('LineApiException was not thrown.');
        } catch (LineApiException $exception) {
            $this->assertSame('Could not send a reply: LINE returned HTTP 400.', $exception->getMessage());
            $this->assertStringNotContainsString(self::ACCESS_TOKEN, $exception->getMessage());
        }
    }

    public function test_issueLinkToken_LINEに接続できない場合_LineApiExceptionにすること(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

        $this->expectException(LineApiException::class);
        $this->expectExceptionMessage('Could not issue a link token: LINE did not respond.');

        (new LineMessagingApi)->issueLinkToken('U4af4980629a1b2c3d4e5f60718293a4b');
    }

    public function test_issueLinkToken_アクセストークンが未設定の場合_送信せずに例外にすること(): void
    {
        config(['services.line.channel_access_token' => null]);
        Http::fake();

        try {
            (new LineMessagingApi)->issueLinkToken('U4af4980629a1b2c3d4e5f60718293a4b');
            $this->fail('LineApiException was not thrown.');
        } catch (LineApiException) {
            Http::assertNothingSent();
        }
    }

    public function test_push_受け付けられた場合_Sentを返し宛先とメッセージとretry_keyを送ること(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['sentMessages' => [['id' => '1']]])]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Sent, $result->outcome);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.line.me/v2/bot/message/push'
            && $request->hasHeader('X-Line-Retry-Key', self::RETRY_KEY)
            && $request->hasHeader('Authorization', 'Bearer '.self::ACCESS_TOKEN)
            && $request['to'] === self::LINE_USER_ID
            && $request['messages'] === self::MESSAGES);
    }

    public function test_push_同じretry_keyがすでに受け付けられていた場合_AlreadyAcceptedを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'The retry key is already accepted'], 409)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::AlreadyAccepted, $result->outcome);
        $this->assertTrue($result->outcome->isDelivered());
    }

    public function test_push_LINEのサーバーエラーの場合_Retryableを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'Internal server error'], 500)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Retryable, $result->outcome);
        $this->assertSame('LINE returned HTTP 500: Internal server error', $result->reason);
    }

    public function test_push_送信の頻度の上限による429の場合_Retryableを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'The API rate limit has been exceeded. Try again later.'], 429)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Retryable, $result->outcome);
    }

    public function test_push_月の送信数の上限による429の場合_LINEのメッセージを理由にして再試行しないFailedを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'You have reached your monthly limit.'], 429)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Failed, $result->outcome);
        $this->assertSame('LINE returned HTTP 429: You have reached your monthly limit.', $result->reason);
    }

    public function test_push_タイムアウトした場合_Retryableを返すこと(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Retryable, $result->outcome);
        $this->assertSame('LINE did not respond.', $result->reason);
    }

    public function test_push_400の場合_再試行しないFailedを返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'Failed to send messages'], 400)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Failed, $result->outcome);
        $this->assertFalse($result->outcome->isDelivered());
    }

    public function test_push_再送した場合_最初と同じretry_keyと内容を送ること(): void
    {
        Http::fake(['api.line.me/*' => Http::sequence()->push([], 500)->push([], 409)]);
        $api = new LineMessagingApi;

        $api->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);
        $api->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $sent = Http::recorded()->map(fn (array $pair): array => [$pair[0]->header('X-Line-Retry-Key'), $pair[0]->data()]);
        $this->assertCount(2, $sent);
        $this->assertSame($sent[0], $sent[1]);
    }

    public function test_push_失敗した場合_理由にアクセストークンを含めないこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'Authentication failed'], 401)]);

        $result = (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, self::RETRY_KEY);

        $this->assertSame(LinePushOutcome::Failed, $result->outcome);
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, (string) $result->reason);
    }

    public function test_push_retry_keyがUUIDでない場合_送らずに例外にすること(): void
    {
        Http::fake();

        try {
            (new LineMessagingApi)->push(self::LINE_USER_ID, self::MESSAGES, 'not-a-uuid');
            $this->fail('InvalidArgumentException was not thrown.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }
}

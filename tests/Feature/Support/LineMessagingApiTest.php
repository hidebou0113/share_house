<?php

namespace Tests\Feature\Support;

use App\Support\LineApiException;
use App\Support\LineMessagingApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LineMessagingApiTest extends TestCase
{
    private const ACCESS_TOKEN = 'secret-access-token';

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
}

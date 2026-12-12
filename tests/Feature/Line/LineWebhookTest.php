<?php

namespace Tests\Feature\Line;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LineWebhookTest extends TestCase
{
    private const CHANNEL_SECRET = 'test-channel-secret';

    /**
     * The body exactly as LINE sends it for a Console verification request.
     */
    private const BODY = '{"destination":"U8e742f61d673b39c7fff3cecb7536ef0","events":[]}';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.line.channel_secret' => self::CHANNEL_SECRET]);
    }

    public function test_webhook_署名が正しい場合_200を返すこと(): void
    {
        $this->postWebhook(self::BODY, $this->sign(self::BODY))->assertOk();
    }

    public function test_webhook_ドキュメントの例の場合_同じ署名を計算すること(): void
    {
        // Same algorithm as `echo -n BODY | openssl dgst -sha256 -hmac SECRET -binary | openssl base64`.
        $expected = rtrim(shell_exec(sprintf(
            "printf '%%s' %s | openssl dgst -sha256 -hmac %s -binary | openssl base64",
            escapeshellarg(self::BODY),
            escapeshellarg(self::CHANNEL_SECRET),
        )) ?? '');

        $this->assertSame($expected, $this->sign(self::BODY));
    }

    public function test_webhook_署名がない場合_403を返すこと(): void
    {
        $this->postWebhook(self::BODY, null)->assertForbidden();
    }

    public function test_webhook_署名が不正な場合_403を返すこと(): void
    {
        $this->postWebhook(self::BODY, base64_encode(str_repeat('x', 32)))->assertForbidden();
    }

    public function test_webhook_本文が書き換えられた場合_403を返すこと(): void
    {
        $signature = $this->sign(self::BODY);
        $tampered = '{"destination": "U8e742f61d673b39c7fff3cecb7536ef0", "events": []}';

        $this->postWebhook($tampered, $signature)->assertForbidden();
    }

    public function test_webhook_別のチャネルの秘密鍵で署名した場合_403を返すこと(): void
    {
        $signature = base64_encode(hash_hmac('sha256', self::BODY, 'another-secret', true));

        $this->postWebhook(self::BODY, $signature)->assertForbidden();
    }

    public function test_webhook_秘密鍵が設定されていない場合_403を返すこと(): void
    {
        config(['services.line.channel_secret' => null]);

        $this->postWebhook(self::BODY, base64_encode(hash_hmac('sha256', self::BODY, '', true)))->assertForbidden();
    }

    /**
     * @param  array<string, string>  $server
     */
    private function postWebhook(string $body, ?string $signature, array $server = []): TestResponse
    {
        $headers = ['CONTENT_TYPE' => 'application/json; charset=utf-8', 'HTTP_ACCEPT' => 'application/json', ...$server];

        if ($signature !== null) {
            $headers['HTTP_X_LINE_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/api/line/webhook', [], [], [], $headers, $body);
    }

    private function sign(string $body): string
    {
        return base64_encode(hash_hmac('sha256', $body, self::CHANNEL_SECRET, true));
    }
}

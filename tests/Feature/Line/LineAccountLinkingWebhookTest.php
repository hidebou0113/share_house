<?php

namespace Tests\Feature\Line;

use App\Models\LineAccountLinkNonce;
use App\Models\User;
use App\Support\LineAccountLinker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LineAccountLinkingWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL_SECRET = 'test-channel-secret';

    private const LINE_USER_ID = 'U4af4980629a1b2c3d4e5f60718293a4b';

    private const REPLY_TOKEN = 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.line.channel_secret' => self::CHANNEL_SECRET,
            'services.line.channel_access_token' => 'test-access-token',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00'));

        Http::preventStrayRequests();
        Http::fake([
            'api.line.me/v2/bot/user/*/linkToken' => Http::response(['linkToken' => 'NMZTNuVrPTqlr2IF8Bnymkb7rXfYv5EY']),
            'api.line.me/v2/bot/message/reply' => Http::response(['sentMessages' => []]),
        ]);
    }

    public function test_webhook_未連携のユーザーが友だち追加した場合_連携トークンを発行してリンクを返信すること(): void
    {
        $this->postEvent(['type' => 'follow', 'replyToken' => self::REPLY_TOKEN, 'follow' => ['isUnblocked' => false]])
            ->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.line.me/v2/bot/user/'.self::LINE_USER_ID.'/linkToken'
            && $request->hasHeader('Authorization', 'Bearer test-access-token'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.line.me/v2/bot/message/reply'
            && $request['replyToken'] === self::REPLY_TOKEN
            && $request['messages'][0]['template']['actions'][0]['uri'] === route('line.link', ['linkToken' => 'NMZTNuVrPTqlr2IF8Bnymkb7rXfYv5EY']));
    }

    public function test_webhook_未連携のユーザーがメッセージを送った場合_リンクを返信すること(): void
    {
        $this->postEvent(['type' => 'message', 'replyToken' => self::REPLY_TOKEN, 'message' => ['type' => 'text', 'text' => 'こんにちは']]);

        Http::assertSentCount(2);
    }

    public function test_webhook_連携済みのユーザーがメッセージを送った場合_返信しないこと(): void
    {
        User::factory()->create(['line_user_id' => self::LINE_USER_ID]);

        $this->postEvent(['type' => 'message', 'replyToken' => self::REPLY_TOKEN, 'message' => ['type' => 'text', 'text' => 'こんにちは']]);

        Http::assertNothingSent();
    }

    public function test_webhook_グループのメッセージの場合_何もしないこと(): void
    {
        $this->postEvent(
            ['type' => 'message', 'replyToken' => self::REPLY_TOKEN, 'message' => ['type' => 'text', 'text' => 'こんにちは']],
            ['type' => 'group', 'groupId' => 'Ca56f94637c0123456789abcdef012345', 'userId' => self::LINE_USER_ID],
        );

        Http::assertNothingSent();
    }

    public function test_webhook_LINEのAPIが失敗した場合_200を返すこと(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['message' => 'error'], 500)]);

        $this->postEvent(['type' => 'follow', 'replyToken' => self::REPLY_TOKEN])->assertOk();
    }

    public function test_webhook_連携の結果がokの場合_nonceのユーザーにLINEのユーザーIDを登録すること(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());

        $this->postAccountLink('ok', $nonce)->assertOk();

        $this->assertSame(self::LINE_USER_ID, $user->refresh()->line_user_id);
        $this->assertNotNull(LineAccountLinkNonce::query()->sole()->used_at);
        Http::assertSent(fn (Request $request): bool => ($request['messages'][0]['text'] ?? null) === LineAccountLinker::LINKED_TEXT);
    }

    public function test_webhook_同じ連携イベントが再送された場合_2回目は登録も返信もしないこと(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());
        $this->postAccountLink('ok', $nonce);
        $user->forceFill(['line_user_id' => null])->save();

        $this->postAccountLink('ok', $nonce);

        $this->assertNull($user->refresh()->line_user_id);
        Http::assertSent(fn (Request $request): bool => ($request['messages'][0]['text'] ?? null) === LineAccountLinker::NOT_LINKED_TEXT);
    }

    public function test_webhook_nonceの期限が切れている場合_登録しないこと(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());
        $this->travel(10)->minutes();

        $this->postAccountLink('ok', $nonce);

        $this->assertNull($user->refresh()->line_user_id);
    }

    public function test_webhook_発行していないnonceの場合_登録しないこと(): void
    {
        $user = $this->resident();

        $this->postAccountLink('ok', 'not-issued-nonce');

        $this->assertNull($user->refresh()->line_user_id);
    }

    public function test_webhook_連携の結果がfailedの場合_登録せずnonceも使わないこと(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());

        // LINE leaves out source and replyToken when linking failed.
        $this->postWebhook(['type' => 'accountLink', 'link' => ['result' => 'failed', 'nonce' => $nonce]]);

        $this->assertNull($user->refresh()->line_user_id);
        $this->assertNull(LineAccountLinkNonce::query()->sole()->used_at);
        Http::assertNothingSent();
    }

    public function test_webhook_LINEアカウントが別のユーザーと連携済みの場合_登録しないこと(): void
    {
        $other = User::factory()->create(['line_user_id' => self::LINE_USER_ID]);
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());

        $this->postAccountLink('ok', $nonce);

        $this->assertNull($user->refresh()->line_user_id);
        $this->assertSame(self::LINE_USER_ID, $other->refresh()->line_user_id);
    }

    public function test_webhook_同時に別のユーザーが同じLINEアカウントを連携した場合_登録せずnonceを使用済みのままにすること(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());
        // Another user links the same LINE account between the check and the save.
        User::saving(function (User $saving) use ($user): void {
            if ($saving->is($user)) {
                DB::table('users')->insert([
                    'name' => 'Other',
                    'email' => 'other@example.com',
                    'password' => 'x',
                    'role' => 'resident',
                    'move_in_date' => '2026-01-05',
                    'line_user_id' => self::LINE_USER_ID,
                ]);
            }
        });

        $this->postAccountLink('ok', $nonce)->assertOk();

        $this->assertNull($user->refresh()->line_user_id);
        $this->assertNotNull(LineAccountLinkNonce::query()->sole()->used_at);
        Http::assertSent(fn (Request $request): bool => ($request['messages'][0]['text'] ?? null) === LineAccountLinker::NOT_LINKED_TEXT);
    }

    public function test_webhook_nonceのユーザーが退去済みの場合_登録しないこと(): void
    {
        $user = User::factory()->create(['move_in_date' => '2026-01-05', 'move_out_date' => '2026-12-01']);
        $nonce = LineAccountLinkNonce::issueFor($user, now());

        $this->postAccountLink('ok', $nonce);

        $this->assertNull($user->refresh()->line_user_id);
    }

    public function test_webhook_LINEのユーザーIDの形式でない場合_何もしないこと(): void
    {
        $user = $this->resident();
        $nonce = LineAccountLinkNonce::issueFor($user, now());

        $this->postWebhook([
            'type' => 'accountLink',
            'replyToken' => self::REPLY_TOKEN,
            'source' => ['type' => 'user', 'userId' => 'not-a-line-user'],
            'link' => ['result' => 'ok', 'nonce' => $nonce],
        ]);

        $this->assertNull($user->refresh()->line_user_id);
        $this->assertNull(LineAccountLinkNonce::query()->sole()->used_at);
    }

    private function resident(): User
    {
        return User::factory()->create(['move_in_date' => '2026-01-05', 'move_out_date' => null]);
    }

    private function postAccountLink(string $result, string $nonce): TestResponse
    {
        return $this->postEvent(['type' => 'accountLink', 'replyToken' => self::REPLY_TOKEN, 'link' => ['result' => $result, 'nonce' => $nonce]]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, string>|null  $source
     */
    private function postEvent(array $event, ?array $source = null): TestResponse
    {
        return $this->postWebhook([...$event, 'source' => $source ?? ['type' => 'user', 'userId' => self::LINE_USER_ID]]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function postWebhook(array $event): TestResponse
    {
        $body = (string) json_encode([
            'destination' => 'U8e742f61d673b39c7fff3cecb7536ef0',
            'events' => [[
                'mode' => 'active',
                'timestamp' => 1765620000000,
                'webhookEventId' => '01JXXXXXXXXXXXXXXXXXXXXXXX',
                'deliveryContext' => ['isRedelivery' => false],
                ...$event,
            ]],
        ]);

        return $this->call('POST', '/api/line/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, self::CHANNEL_SECRET, true)),
        ], $body);
    }
}

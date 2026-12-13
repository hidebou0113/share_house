<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_PASSWORD = 'old-password-2025';

    private const NEW_PASSWORD = 'new-password-2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'Asia/Tokyo'));
        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => config('app.url').'/',
        ]);
    }

    public function test_forgotPassword_登録済みのメールアドレスの場合_再設定リンクを送ること(): void
    {
        Notification::fake();
        $user = $this->createResident();

        $this->postJson('/api/forgot-password', ['email' => ' RESIDENT@EXAMPLE.COM '])->assertNoContent();

        Notification::assertSentTo($user, QueuedResetPassword::class);
    }

    public function test_forgotPassword_未登録のメールアドレスの場合_登録済みと同じ応答を返すこと(): void
    {
        Notification::fake();
        $this->createResident();

        $registered = $this->postJson('/api/forgot-password', ['email' => 'resident@example.com']);
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'unknown@example.com']);

        $unknown->assertNoContent();
        $this->assertSame($registered->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($registered->getContent(), $unknown->getContent());
    }

    public function test_forgotPassword_続けて送った場合_2回目も同じ応答を返すこと(): void
    {
        Notification::fake();
        $this->createResident();

        $this->postJson('/api/forgot-password', ['email' => 'resident@example.com'])->assertNoContent();
        $this->postJson('/api/forgot-password', ['email' => 'resident@example.com'])->assertNoContent();
    }

    public function test_forgotPassword_同じメールアドレスで1分に4回送った場合_429を返すこと(): void
    {
        Notification::fake();

        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/forgot-password', ['email' => 'unknown@example.com'])->assertNoContent();
        }

        $this->postJson('/api/forgot-password', ['email' => 'unknown@example.com'])->assertTooManyRequests();
    }

    public function test_forgotPassword_登録済みのメールアドレスの場合_メールをその場で送らずキューに入れること(): void
    {
        Queue::fake();
        $this->createResident();

        $this->postJson('/api/forgot-password', ['email' => 'resident@example.com'])->assertNoContent();

        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof QueuedResetPassword);
    }

    public function test_forgotPassword_別のIPから同じメールアドレスで上限まで送られた場合_自分のIPからは送れること(): void
    {
        Notification::fake();

        foreach (range(1, 3) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
                ->postJson('/api/forgot-password', ['email' => 'resident@example.com'])
                ->assertNoContent();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->postJson('/api/forgot-password', ['email' => 'resident@example.com'])
            ->assertNoContent();
    }

    public function test_forgotPassword_住人の場合_住人の再設定画面へのリンクを送ること(): void
    {
        Notification::fake();
        $user = $this->createResident(['email' => 'name+tag@example.com']);

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertNoContent();

        Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.url').'/resident/reset-password?token=')
                && str_ends_with($url, '&email=name%2Btag%40example.com');
        });
    }

    public function test_forgotPassword_マスターの場合_管理者の再設定画面へのリンクを送ること(): void
    {
        Notification::fake();
        $master = User::factory()->master()->create(['email' => 'master@example.com']);

        $this->postJson('/api/forgot-password', ['email' => $master->email])->assertNoContent();

        Notification::assertSentTo($master, QueuedResetPassword::class, fn (QueuedResetPassword $notification): bool => str_starts_with(
            $notification->toMail($master)->actionUrl,
            config('app.url').'/admin/reset-password?token=',
        ));
    }

    public function test_forgotPassword_Hostヘッダーを偽った場合_APP_URLのリンクを送ること(): void
    {
        Notification::fake();
        config(['app.url' => 'https://sharehouse.example']);
        $user = $this->createResident();

        $this->withHeaders(['Host' => 'attacker.example', 'Referer' => 'http://attacker.example/'])
            ->postJson('http://attacker.example/api/forgot-password', ['email' => $user->email])
            ->assertNoContent();

        Notification::assertSentTo($user, QueuedResetPassword::class, fn (QueuedResetPassword $notification): bool => str_starts_with(
            $notification->toMail($user)->actionUrl,
            'https://sharehouse.example/resident/reset-password?token=',
        ));
    }

    public function test_forgotPassword_再設定メールを作った場合_英語の定型文が残らないこと(): void
    {
        Notification::fake();
        $user = $this->createResident();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertNoContent();

        Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use ($user): bool {
            $html = (string) $notification->toMail($user)->render();

            return str_contains($html, 'ボタンを押せない場合は')
                && ! str_contains($html, 'having trouble')
                && ! str_contains($html, 'Regards')
                && ! str_contains($html, 'All rights reserved');
        });
    }

    public function test_resetPassword_正しいトークンの場合_新しいパスワードに変わること(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/reset-password', $this->resetPayload($user, Password::createToken($user)))->assertNoContent();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
    }

    public function test_resetPassword_同じトークンを2回使った場合_2回目は失敗すること(): void
    {
        $user = $this->createResident();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', $this->resetPayload($user, $token))->assertNoContent();

        $this->postJson('/api/reset-password', $this->resetPayload($user, $token, 'another-password-1'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_resetPassword_誤ったトークンの場合_パスワードを変えないこと(): void
    {
        $user = $this->createResident();
        Password::createToken($user);

        $this->postJson('/api/reset-password', $this->resetPayload($user, 'wrong-token'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_resetPassword_60分を過ぎたトークンの場合_パスワードを変えないこと(): void
    {
        $user = $this->createResident();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->postJson('/api/reset-password', $this->resetPayload($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_resetPassword_再設定した場合_そのアカウントのほかのセッションを終わらせること(): void
    {
        $user = $this->createResident();
        $other = $this->createResident(['email' => 'other@example.com']);
        $this->insertSession('session-of-user', $user);
        $this->insertSession('session-of-other', $other);

        $this->postJson('/api/reset-password', $this->resetPayload($user, Password::createToken($user)))->assertNoContent();

        $this->assertDatabaseMissing('sessions', ['id' => 'session-of-user']);
        $this->assertDatabaseHas('sessions', ['id' => 'session-of-other']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function weakPasswords(): array
    {
        return [
            '11文字' => ['short-pass1'],
            '数字がない' => ['only-letters-password'],
            '英字がない' => ['123456789012'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_resetPassword_パスワードの決まりに合わない場合_パスワードを変えないこと(string $password): void
    {
        $user = $this->createResident();

        $this->postJson('/api/reset-password', $this->resetPayload($user, Password::createToken($user), $password))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createResident(array $overrides = []): User
    {
        return User::factory()->create([
            'email' => 'resident@example.com',
            'password' => self::OLD_PASSWORD,
            'move_in_date' => '2026-01-05',
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function resetPayload(User $user, string $token, string $password = self::NEW_PASSWORD): array
    {
        return [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}

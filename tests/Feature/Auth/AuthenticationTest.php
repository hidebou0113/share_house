<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:30:00', 'Asia/Tokyo'));
        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => config('app.url').'/',
        ]);
    }

    public function test_login_前後に空白がある大文字のメールアドレスの場合_正規化してログインできること(): void
    {
        $user = $this->createResident([
            'email' => 'resident@example.com',
        ]);

        $this->postJson('/api/login', [
            'email' => ' RESIDENT@EXAMPLE.COM ',
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_未登録・パスワード誤り・退去済み・入居前の場合_同じエラー応答を返すこと(): void
    {
        $currentUser = $this->createResident([
            'email' => 'current@example.com',
        ]);
        $retiredUser = $this->createResident([
            'email' => 'retired@example.com',
            'move_out_date' => '2026-11-30',
        ]);
        $futureUser = $this->createResident([
            'email' => 'future@example.com',
            'move_in_date' => '2026-12-02',
        ]);

        $unknownResponse = $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ]);
        $wrongPasswordResponse = $this->postJson('/api/login', [
            'email' => $currentUser->email,
            'password' => 'wrong-password',
            'portal' => 'resident',
        ]);
        $retiredResponse = $this->postJson('/api/login', [
            'email' => $retiredUser->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ]);
        $futureResponse = $this->postJson('/api/login', [
            'email' => $futureUser->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ]);

        $unknownResponse->assertUnprocessable()->assertJsonValidationErrors('email');
        $wrongPasswordResponse->assertUnprocessable()->assertJsonValidationErrors('email');
        $retiredResponse->assertUnprocessable()->assertJsonValidationErrors('email');
        $futureResponse->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($unknownResponse->json(), $wrongPasswordResponse->json());
        $this->assertSame($unknownResponse->json(), $retiredResponse->json());
        $this->assertSame($unknownResponse->json(), $futureResponse->json());
        $this->assertGuest();
    }

    public function test_login_パスワードが誤っている場合_日本語のメッセージを返すこと(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'portal' => 'resident',
        ])->assertJsonValidationErrors(['email' => 'メールアドレスまたはパスワードが正しくありません。']);
    }

    public function test_login_退去日の当日の場合_ログインできること(): void
    {
        $user = $this->createResident([
            'move_out_date' => '2026-12-01',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_管理者の場合_入居日がなくてもログインできること(): void
    {
        $admin = User::factory()->admin()->create([
            'password' => self::PASSWORD,
        ]);

        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
            'portal' => 'admin',
        ])->assertNoContent();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_me_管理者がログイン済みの場合_入居日と退去日をnullで返すこと(): void
    {
        $admin = User::factory()->admin()->create([
            'password' => self::PASSWORD,
        ]);

        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
            'portal' => 'admin',
        ])->assertNoContent();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.move_in_date', null)
            ->assertJsonPath('data.move_out_date', null);
    }

    public function test_login_マスターが管理者のログイン画面から入った場合_ログインできること(): void
    {
        $master = User::factory()->master()->create(['password' => self::PASSWORD]);

        $this->postJson('/api/login', [
            'email' => $master->email,
            'password' => self::PASSWORD,
            'portal' => 'admin',
        ])->assertNoContent();

        $this->assertAuthenticatedAs($master);
    }

    public function test_login_住人が管理者のログイン画面から入った場合_パスワード誤りと同じエラー応答を返すこと(): void
    {
        $resident = $this->createResident(['email' => 'resident@example.com']);

        $wrongPortalResponse = $this->postJson('/api/login', [
            'email' => $resident->email,
            'password' => self::PASSWORD,
            'portal' => 'admin',
        ]);
        $wrongPasswordResponse = $this->postJson('/api/login', [
            'email' => $resident->email,
            'password' => 'wrong-password',
            'portal' => 'admin',
        ]);

        $wrongPortalResponse->assertUnprocessable();
        $this->assertSame($wrongPasswordResponse->json(), $wrongPortalResponse->json());
        $this->assertGuest();
    }

    public function test_login_住人が管理者のログイン画面から入った場合_一度もログインしないこと(): void
    {
        Event::fake([Login::class]);
        $resident = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $resident->email,
            'password' => self::PASSWORD,
            'portal' => 'admin',
        ])->assertUnprocessable();

        Event::assertNotDispatched(Login::class);
    }

    public function test_login_管理者が住人のログイン画面から入った場合_ログインできないこと(): void
    {
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_マスターが住人のログイン画面から入った場合_ログインできないこと(): void
    {
        $master = User::factory()->master()->create(['password' => self::PASSWORD]);

        $this->postJson('/api/login', [
            'email' => $master->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_ログイン画面の種類がない場合_ログインできないこと(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('portal');

        $this->assertGuest();
    }

    public function test_me_未ログインの場合_401を返すこと(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_ログイン済みの場合_公開してよい項目だけを返すこと(): void
    {
        $user = $this->createResident([
            'move_in_date' => '2026-01-05',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'resident',
                    'move_in_date' => '2026-01-05',
                    'move_out_date' => null,
                    'line_linked' => false,
                ],
            ]);
    }

    public function test_logout_ログイン済みの場合_セッションを無効にすること(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();

        $this->postJson('/api/logout')->assertNoContent();

        Auth::forgetGuards();

        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_ログイン中に退去日が過ぎた場合_401を返すこと(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();

        $user->move_out_date = '2026-11-30';
        $user->save();

        Auth::forgetGuards();

        $this->getJson('/api/me')->assertUnauthorized();

        Auth::forgetGuards();

        $this->assertGuest();
    }

    public function test_login_5回失敗した後の場合_429を返すこと(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => ' UNKNOWN@EXAMPLE.COM ',
                'password' => self::PASSWORD,
                'portal' => 'resident',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => self::PASSWORD,
            'portal' => 'resident',
        ])->assertTooManyRequests();
    }

    public function test_csrfCookie_アクセスした場合_XSRFトークンのCookieを返すこと(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createResident(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'password' => self::PASSWORD,
            'move_in_date' => '2026-01-01',
            'move_out_date' => null,
        ], $overrides));
    }
}

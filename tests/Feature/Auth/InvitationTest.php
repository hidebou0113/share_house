<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\QueuedInvitation;
use App\Support\AccountInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'a-secure-password-2026';

    private User $resident;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-11 12:00:00', 'Asia/Tokyo'));
        Notification::fake();
        $this->resident = User::factory()->create(['email' => 'hanako@example.com', 'move_in_date' => '2026-01-01']);

        app(AccountInvitation::class)->send($this->resident);
        Notification::assertSentTo($this->resident, QueuedInvitation::class, function (QueuedInvitation $notification): bool {
            $this->token = $notification->token;

            return true;
        });
    }

    public function test_acceptInvitation_正しいトークンの場合_設定したパスワードでログインできること(): void
    {
        $this->accept($this->token)->assertNoContent();

        $this->postJson('/api/login', [
            'email' => 'hanako@example.com',
            'password' => self::NEW_PASSWORD,
            'portal' => 'resident',
        ])->assertNoContent();
    }

    public function test_acceptInvitation_7日を過ぎたトークンの場合_422を返すこと(): void
    {
        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->accept($this->token)->assertJsonValidationErrors('token');
    }

    public function test_acceptInvitation_6日後のトークンの場合_パスワードを設定できること(): void
    {
        $this->travel(6)->days();

        $this->accept($this->token)->assertNoContent();
    }

    public function test_acceptInvitation_パスワード再設定のトークンの場合_422を返すこと(): void
    {
        $resetToken = Password::broker()->createToken($this->resident);

        $this->accept($resetToken)->assertJsonValidationErrors('token');
    }

    public function test_reset_招待のトークンの場合_422を返すこと(): void
    {
        $this->postJson('/api/reset-password', [
            'token' => $this->token,
            'email' => 'hanako@example.com',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertJsonValidationErrors('token');
    }

    public function test_reset_招待中の住人がパスワードを再設定した場合_招待を消すこと(): void
    {
        $resetToken = Password::broker()->createToken($this->resident);

        $this->postJson('/api/reset-password', [
            'token' => $resetToken,
            'email' => 'hanako@example.com',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertNoContent();

        $this->assertDatabaseMissing('invitation_tokens', ['email' => 'hanako@example.com']);
    }

    public function test_send_招待メールの場合_リンクがAPP_URLの住人のパスワード設定画面を指すこと(): void
    {
        config(['app.url' => 'https://share-house.example']);

        $mail = (new QueuedInvitation('the-token'))->toMail($this->resident);

        $this->assertSame(
            'https://share-house.example/resident/set-password?token=the-token&email=hanako%40example.com',
            $mail->actionUrl,
        );
    }

    private function accept(string $token): TestResponse
    {
        return $this->postJson('/api/accept-invitation', [
            'token' => $token,
            'email' => 'hanako@example.com',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);
    }
}

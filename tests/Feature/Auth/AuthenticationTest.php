<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

    public function test_current_resident_can_log_in_with_a_normalized_email(): void
    {
        $user = $this->createResident([
            'email' => 'resident@example.com',
        ]);

        $this->postJson('/api/login', [
            'email' => ' RESIDENT@EXAMPLE.COM ',
            'password' => self::PASSWORD,
        ])->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_failures_use_the_same_generic_response(): void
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
        ]);
        $wrongPasswordResponse = $this->postJson('/api/login', [
            'email' => $currentUser->email,
            'password' => 'wrong-password',
        ]);
        $retiredResponse = $this->postJson('/api/login', [
            'email' => $retiredUser->email,
            'password' => self::PASSWORD,
        ]);
        $futureResponse = $this->postJson('/api/login', [
            'email' => $futureUser->email,
            'password' => self::PASSWORD,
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

    public function test_move_out_date_is_inclusive_for_login(): void
    {
        $user = $this->createResident([
            'move_out_date' => '2026-12-01',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    public function test_unauthenticated_user_cannot_get_current_user(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_authenticated_user_can_get_only_the_public_user_fields(): void
    {
        $user = $this->createResident([
            'role' => UserRole::Admin,
            'move_in_date' => '2026-01-05',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertNoContent();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'admin',
                    'move_in_date' => '2026-01-05',
                    'move_out_date' => null,
                ],
            ]);
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertNoContent();

        $this->postJson('/api/logout')->assertNoContent();

        Auth::forgetGuards();

        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_existing_session_is_invalidated_after_the_user_moves_out(): void
    {
        $user = $this->createResident();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertNoContent();

        $user->move_out_date = '2026-11-30';
        $user->save();

        Auth::forgetGuards();

        $this->getJson('/api/me')->assertUnauthorized();

        Auth::forgetGuards();

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => ' UNKNOWN@EXAMPLE.COM ',
                'password' => self::PASSWORD,
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => self::PASSWORD,
        ])->assertTooManyRequests();
    }

    public function test_sanctum_exposes_the_csrf_cookie_endpoint(): void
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

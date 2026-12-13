<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RoleAccessTest extends TestCase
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

        // Probe routes use the same middleware groups as the real resident and admin APIs.
        Route::middleware(['api', 'resident'])->get('/api/resident/probe', fn () => response()->noContent());
        Route::middleware(['api', 'admin'])->get('/api/admin/probe', fn () => response()->noContent());
    }

    public function test_resident_入居中の住人の場合_利用できること(): void
    {
        $this->logIn($this->createResident());

        $this->getJson('/api/resident/probe')->assertNoContent();
    }

    public function test_resident_管理者の場合_403を返しログアウトしないこと(): void
    {
        $admin = $this->createAdmin();
        $this->logIn($admin);

        $this->getJson('/api/resident/probe')->assertForbidden();

        Auth::forgetGuards();

        $this->getJson('/api/me')->assertOk();
    }

    public function test_resident_未ログインの場合_401を返すこと(): void
    {
        $this->getJson('/api/resident/probe')->assertUnauthorized();
    }

    public function test_resident_ログイン中に退去日が過ぎた場合_401を返すこと(): void
    {
        $user = $this->createResident();
        $this->logIn($user);

        $user->move_out_date = '2026-11-30';
        $user->save();

        Auth::forgetGuards();

        $this->getJson('/api/resident/probe')->assertUnauthorized();
    }

    public function test_admin_管理者の場合_利用できること(): void
    {
        $this->logIn($this->createAdmin());

        $this->getJson('/api/admin/probe')->assertNoContent();
    }

    public function test_admin_マスターの場合_利用できること(): void
    {
        $this->logIn(User::factory()->master()->create(['password' => self::PASSWORD]));

        $this->getJson('/api/admin/probe')->assertNoContent();
    }

    public function test_resident_マスターの場合_403を返すこと(): void
    {
        $this->logIn(User::factory()->master()->create(['password' => self::PASSWORD]));

        $this->getJson('/api/resident/probe')->assertForbidden();
    }

    public function test_masterGate_マスターの場合_許可すること(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->master()->make())->allows('master'));
    }

    public function test_masterGate_管理者の場合_拒否すること(): void
    {
        $this->assertFalse(Gate::forUser(User::factory()->admin()->make())->allows('master'));
    }

    public function test_admin_住人の場合_403を返すこと(): void
    {
        $this->logIn($this->createResident());

        $this->getJson('/api/admin/probe')->assertForbidden();
    }

    public function test_admin_未ログインの場合_401を返すこと(): void
    {
        $this->getJson('/api/admin/probe')->assertUnauthorized();
    }

    public function test_residentGate_退去日を過ぎた住人の場合_許可しないこと(): void
    {
        $user = User::factory()->create([
            'move_in_date' => '2026-01-01',
            'move_out_date' => '2026-11-30',
        ]);

        $this->assertFalse(Gate::forUser($user)->allows('resident'));
    }

    public function test_residentGate_入居中の住人の場合_許可すること(): void
    {
        $this->assertTrue(Gate::forUser($this->createResident())->allows('resident'));
    }

    public function test_residentGate_管理者の場合_許可しないこと(): void
    {
        $this->assertFalse(Gate::forUser($this->createAdmin())->allows('resident'));
    }

    private function logIn(User $user): void
    {
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'portal' => $user->isAdmin() ? 'admin' : 'resident',
        ])->assertNoContent();
    }

    private function createResident(): User
    {
        return User::factory()->create([
            'password' => self::PASSWORD,
            'move_in_date' => '2026-01-01',
            'move_out_date' => null,
        ]);
    }

    private function createAdmin(): User
    {
        return User::factory()->admin()->create([
            'password' => self::PASSWORD,
        ]);
    }
}

<?php

namespace Tests\Feature\Models;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_役割と入居日・退去日を設定した場合_期待する型で保存されること(): void
    {
        $user = new User([
            'name' => 'Resident',
            'email' => 'resident@example.com',
            'password' => 'a-secure-password',
        ]);
        $user->role = UserRole::Resident;
        $user->move_in_date = '2026-01-05';
        $user->move_out_date = null;
        $user->save();

        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertSame('2026-01-05', $user->move_in_date->toDateString());
        $this->assertNull($user->move_out_date);
        $this->assertTrue(Hash::check('a-secure-password', $user->password));
    }

    public function test_role_指定しない場合_residentになること(): void
    {
        $attributes = $this->userAttributes([
            'email' => 'existing@example.com',
        ]);
        unset($attributes['role']);

        DB::table('users')->insert($attributes);

        $user = User::query()->where('email', 'existing@example.com')->firstOrFail();

        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertSame('2026-01-05', $user->move_in_date->toDateString());
        $this->assertNull($user->move_out_date);
    }

    public function test_create_権限に関わる項目を一括代入した場合_例外になること(): void
    {
        $this->expectException(MassAssignmentException::class);

        User::create([
            'name' => 'Resident',
            'email' => 'resident@example.com',
            'password' => 'a-secure-password',
            'role' => UserRole::Admin,
            'move_in_date' => '2026-01-05',
        ]);
    }

    public function test_factory_admin状態を使った場合_入居日と退去日を持たない管理者を作成すること(): void
    {
        $user = User::factory()->admin()->create();

        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertNull($user->move_in_date);
        $this->assertNull($user->move_out_date);
    }

    public function test_role_定義にない値を保存した場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert($this->userAttributes([
            'email' => 'unknown-role@example.com',
            'role' => 'owner',
        ]));
    }

    public function test_moveOutDate_入居日より前の場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert($this->userAttributes([
            'email' => 'invalid-dates@example.com',
            'move_in_date' => '2026-04-10',
            'move_out_date' => '2026-04-09',
        ]));
    }

    public function test_moveInDate_住人で指定しない場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert($this->userAttributes([
            'email' => 'missing-move-in@example.com',
            'move_in_date' => null,
        ]));
    }

    public function test_moveInDate_管理者で指定しない場合_保存できること(): void
    {
        DB::table('users')->insert($this->userAttributes([
            'email' => 'admin@example.com',
            'role' => 'admin',
            'move_in_date' => null,
        ]));

        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.com',
            'move_in_date' => null,
            'move_out_date' => null,
        ]);
    }

    public function test_moveInDate_管理者に指定した場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert($this->userAttributes([
            'email' => 'admin@example.com',
            'role' => 'admin',
            'move_in_date' => '2026-01-05',
        ]));
    }

    public function test_moveOutDate_管理者に指定した場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert($this->userAttributes([
            'email' => 'admin@example.com',
            'role' => 'admin',
            'move_in_date' => null,
            'move_out_date' => '2026-01-31',
        ]));
    }

    public function test_lineUserId_別のユーザーと同じ値を保存した場合_DBが拒否すること(): void
    {
        $lineUserId = 'U'.str_repeat('a', 32);
        User::factory()->create(['line_user_id' => $lineUserId]);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['line_user_id' => $lineUserId]);
    }

    public function test_lineUserId_未連携のユーザーが複数いる場合_保存できること(): void
    {
        User::factory()->count(2)->create(['line_user_id' => null]);

        $this->assertSame(2, User::query()->whereNull('line_user_id')->count());
    }

    public function test_lineUserId_LINEのユーザーIDの形式でない場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create(['line_user_id' => 'U'.str_repeat('A', 32)]);
    }

    public function test_factory_lineLinked状態を使った場合_LINEのユーザーIDの形式で保存されること(): void
    {
        $user = User::factory()->lineLinked()->create();

        $this->assertMatchesRegularExpression('/^U[0-9a-f]{32}$/', $user->line_user_id);
    }

    public function test_role_2つ目のマスターを保存した場合_DBが拒否すること(): void
    {
        User::factory()->master()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->master()->create();
    }

    public function test_moveInDate_マスターに指定した場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->master()->create(['move_in_date' => '2026-01-05']);
    }

    public function test_isAdmin_マスターの場合_trueを返すこと(): void
    {
        $this->assertTrue(User::factory()->master()->make()->isAdmin());
    }

    public function test_isMaster_管理者の場合_falseを返すこと(): void
    {
        $this->assertFalse(User::factory()->admin()->make()->isMaster());
    }

    public function test_canSignInOn_マスターの場合_trueを返すこと(): void
    {
        $this->assertTrue(User::factory()->master()->make()->canSignInOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
    }

    public function test_isResidentOn_マスターの場合_falseを返すこと(): void
    {
        $this->assertFalse(User::factory()->master()->make()->isResidentOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
    }

    public function test_role_PHPとMySQLの定義を比べた場合_値が一致すること(): void
    {
        $column = DB::selectOne(
            <<<'SQL'
                SELECT COLUMN_TYPE AS column_type
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'users'
                  AND COLUMN_NAME = 'role'
            SQL,
        );
        $expectedValues = implode("','", array_column(UserRole::cases(), 'value'));

        $this->assertNotNull($column);
        $this->assertSame("enum('{$expectedValues}')", $column->column_type);
    }

    public function test_isResidentOn_入居日と退去日の当日を含む場合_期間内だけtrueを返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => '2026-01-05',
            'move_out_date' => '2026-01-31',
        ]);

        $this->assertFalse($user->isResidentOn(CarbonImmutable::parse('2026-01-04', 'Asia/Tokyo')));
        $this->assertTrue($user->isResidentOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
        $this->assertTrue($user->isResidentOn(CarbonImmutable::parse('2026-01-31', 'Asia/Tokyo')));
        $this->assertFalse($user->isResidentOn(CarbonImmutable::parse('2026-02-01', 'Asia/Tokyo')));
    }

    public function test_isResidentOn_退去日がない場合_将来の日付でもtrueを返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => '2026-01-05',
            'move_out_date' => null,
        ]);

        $this->assertTrue($user->isResidentOn(CarbonImmutable::parse('2030-01-01', 'Asia/Tokyo')));
    }

    public function test_isResidentOn_管理者の場合_falseを返すこと(): void
    {
        $user = User::factory()->admin()->make();

        $this->assertFalse($user->isResidentOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
    }

    public function test_isResidentOn_入居日がない場合_例外にならずfalseを返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => null,
            'move_out_date' => null,
        ]);

        $this->assertFalse($user->isResidentOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
    }

    public function test_canSignInOn_管理者の場合_trueを返すこと(): void
    {
        $user = User::factory()->admin()->make();

        $this->assertTrue($user->canSignInOn(CarbonImmutable::parse('2026-01-05', 'Asia/Tokyo')));
    }

    public function test_canSignInOn_入居期間中の住人の場合_trueを返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => '2026-01-05',
            'move_out_date' => '2026-01-31',
        ]);

        $this->assertTrue($user->canSignInOn(CarbonImmutable::parse('2026-01-31', 'Asia/Tokyo')));
    }

    public function test_canSignInOn_退去日を過ぎた住人の場合_falseを返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => '2026-01-05',
            'move_out_date' => '2026-01-31',
        ]);

        $this->assertFalse($user->canSignInOn(CarbonImmutable::parse('2026-02-01', 'Asia/Tokyo')));
    }

    public function test_seed_DatabaseSeederを実行した場合_ユーザーを作成しないこと(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function userAttributes(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Resident',
            'email' => 'resident@example.com',
            'password' => Hash::make('a-secure-password'),
            'role' => 'resident',
            'move_in_date' => '2026-01-05',
            'move_out_date' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}

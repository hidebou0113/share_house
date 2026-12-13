<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_createUser_住人の情報を入力した場合_パスワードを伏せて入力し入居日を含めて作成すること(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Resident')
            ->expectsQuestion('Email', 'RESIDENT@EXAMPLE.COM')
            ->expectsChoice('Role', 'resident', ['master', 'admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-01-05')
            ->expectsQuestion('Password', 'a-secure-password-2026')
            ->expectsQuestion('Confirm password', 'a-secure-password-2026')
            ->expectsOutputToContain('User created successfully.')
            ->assertSuccessful();

        $user = User::query()->sole();

        $this->assertSame('Resident', $user->name);
        $this->assertSame('resident@example.com', $user->email);
        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertSame('2026-01-05', $user->move_in_date->toDateString());
        $this->assertNull($user->move_out_date);
        $this->assertTrue(Hash::check('a-secure-password-2026', $user->password));
        $this->assertNotSame('a-secure-password-2026', $user->password);
    }

    public function test_createUser_管理者の情報を入力した場合_入居日を聞かずに作成すること(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Admin')
            ->expectsQuestion('Email', 'admin@example.com')
            ->expectsChoice('Role', 'admin', ['master', 'admin', 'resident'])
            ->doesntExpectOutputToContain('Move-in date')
            ->expectsQuestion('Password', 'a-secure-password-2026')
            ->expectsQuestion('Confirm password', 'a-secure-password-2026')
            ->expectsOutputToContain('User created successfully.')
            ->assertSuccessful();

        $user = User::query()->sole();

        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertNull($user->move_in_date);
        $this->assertNull($user->move_out_date);
    }

    public function test_createUser_マスターの情報を入力した場合_入居日を聞かずにマスターを作成すること(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Master')
            ->expectsQuestion('Email', 'master@example.com')
            ->expectsChoice('Role', 'master', ['master', 'admin', 'resident'])
            ->doesntExpectOutputToContain('Move-in date')
            ->expectsQuestion('Password', 'a-secure-password-2026')
            ->expectsQuestion('Confirm password', 'a-secure-password-2026')
            ->expectsOutputToContain('User created successfully.')
            ->assertSuccessful();

        $this->assertSame(UserRole::Master, User::query()->sole()->role);
    }

    public function test_createUser_マスターがすでにいる場合_2つ目のマスターを作成しないこと(): void
    {
        User::factory()->master()->create();

        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Second master')
            ->expectsQuestion('Email', 'second-master@example.com')
            ->expectsChoice('Role', 'master', ['master', 'admin', 'resident'])
            ->expectsOutputToContain('A master account already exists.')
            ->assertFailed();

        $this->assertSame(1, User::query()->where('role', 'master')->count());
    }

    public function test_createUser_住人で入居日が空の場合_ユーザーを作成しないこと(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Resident')
            ->expectsQuestion('Email', 'resident@example.com')
            ->expectsChoice('Role', 'resident', ['master', 'admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '')
            ->expectsQuestion('Password', 'a-secure-password-2026')
            ->expectsQuestion('Confirm password', 'a-secure-password-2026')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_createUser_登録済みのメールアドレスの場合_ユーザーを作成しないこと(): void
    {
        User::factory()->create([
            'email' => 'resident@example.com',
        ]);

        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Another Resident')
            ->expectsQuestion('Email', 'RESIDENT@EXAMPLE.COM')
            ->expectsChoice('Role', 'resident', ['master', 'admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-02-02')
            ->expectsQuestion('Password', 'another-password')
            ->expectsQuestion('Confirm password', 'another-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_createUser_存在しない入居日の場合_ユーザーを作成しないこと(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Resident')
            ->expectsQuestion('Email', 'resident@example.com')
            ->expectsChoice('Role', 'resident', ['master', 'admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-02-30')
            ->expectsQuestion('Password', 'a-secure-password-2026')
            ->expectsQuestion('Confirm password', 'a-secure-password-2026')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_createUser_短いパスワードや確認と一致しないパスワードの場合_ユーザーを作成しないこと(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Resident')
            ->expectsQuestion('Email', 'resident@example.com')
            ->expectsChoice('Role', 'resident', ['master', 'admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-02-02')
            ->expectsQuestion('Password', 'short')
            ->expectsQuestion('Confirm password', 'different')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_createUser_数字を含まないパスワードの場合_ユーザーを作成しないこと(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Admin')
            ->expectsQuestion('Email', 'admin@example.com')
            ->expectsChoice('Role', 'admin', ['master', 'admin', 'resident'])
            ->expectsQuestion('Password', 'only-letters-password')
            ->expectsQuestion('Confirm password', 'only-letters-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_createUser_コマンドの定義を確認した場合_パスワードを引数やオプションで受け取らないこと(): void
    {
        $definition = Artisan::all()['app:create-user']->getDefinition();

        $this->assertFalse($definition->hasArgument('password'));
        $this->assertFalse($definition->hasOption('password'));
    }
}

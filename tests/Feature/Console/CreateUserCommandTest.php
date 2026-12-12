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

    public function test_createUser_正しい入力の場合_パスワードを伏せて入力しユーザーを作成すること(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Admin Resident')
            ->expectsQuestion('Email', 'ADMIN@EXAMPLE.COM')
            ->expectsChoice('Role', 'admin', ['admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-01-05')
            ->expectsQuestion('Password', 'a-secure-password')
            ->expectsQuestion('Confirm password', 'a-secure-password')
            ->expectsOutputToContain('User created successfully.')
            ->assertSuccessful();

        $user = User::query()->sole();

        $this->assertSame('Admin Resident', $user->name);
        $this->assertSame('admin@example.com', $user->email);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame('2026-01-05', $user->move_in_date->toDateString());
        $this->assertNull($user->move_out_date);
        $this->assertTrue(Hash::check('a-secure-password', $user->password));
        $this->assertNotSame('a-secure-password', $user->password);
    }

    public function test_createUser_登録済みのメールアドレスの場合_ユーザーを作成しないこと(): void
    {
        User::factory()->create([
            'email' => 'resident@example.com',
        ]);

        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Another Resident')
            ->expectsQuestion('Email', 'RESIDENT@EXAMPLE.COM')
            ->expectsChoice('Role', 'resident', ['admin', 'resident'])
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
            ->expectsChoice('Role', 'resident', ['admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-02-30')
            ->expectsQuestion('Password', 'a-secure-password')
            ->expectsQuestion('Confirm password', 'a-secure-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_createUser_短いパスワードや確認と一致しないパスワードの場合_ユーザーを作成しないこと(): void
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Resident')
            ->expectsQuestion('Email', 'resident@example.com')
            ->expectsChoice('Role', 'resident', ['admin', 'resident'])
            ->expectsQuestion('Move-in date (YYYY-MM-DD)', '2026-02-02')
            ->expectsQuestion('Password', 'short')
            ->expectsQuestion('Confirm password', 'different')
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

<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\LocalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class LocalDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2026-01-05 in Japan; tomorrow is a burnable-garbage day.
        $this->travelTo(CarbonImmutable::parse('2026-01-05 12:00:00', 'Asia/Tokyo'));
        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => config('app.url').'/',
        ]);
    }

    public function test_run_local以外の環境の場合_何も作らずに失敗すること(): void
    {
        try {
            $this->runSeederIn('production');
            $this->fail('The seeder ran outside the local environment.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('only runs when APP_ENV is local', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_run_アカウントがすでにある場合_何も作らずに失敗すること(): void
    {
        User::factory()->admin()->create();

        $this->expectException(RuntimeException::class);

        try {
            $this->runSeederIn('local');
        } finally {
            $this->assertDatabaseCount('users', 1);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function accounts(): array
    {
        return [
            'マスター' => ['master@example.test', 'master'],
            '管理者' => ['admin@example.test', 'admin'],
            '住人' => ['resident1@example.test', 'resident'],
        ];
    }

    #[DataProvider('accounts')]
    public function test_run_localの場合_作成したアカウントでログインできること(string $email, string $role): void
    {
        $this->runSeederIn('local');

        $portal = $role === 'resident' ? 'resident' : 'admin';

        $this->postJson('/api/login', ['email' => $email, 'password' => LocalDemoSeeder::PASSWORD, 'portal' => $portal])
            ->assertNoContent();

        $this->getJson('/api/me')->assertJsonPath('data.role', $role);
    }

    public function test_run_localの場合_明日の通知の確認に今週の担当者が表示されること(): void
    {
        $this->runSeederIn('local');

        $this->artisan('duty:notify', ['--dry-run' => true])
            ->expectsOutputToContain('住人1（LINE 連携済み）')
            ->assertSuccessful();
    }

    public function test_run_localの場合_LINE連携済みと未連携の住人を作ること(): void
    {
        $this->runSeederIn('local');

        $this->assertSame(2, User::query()->whereNotNull('line_user_id')->count());
        $this->assertSame(2, User::query()->where('role', 'resident')->whereNull('line_user_id')->count());
    }

    public function test_run_localの場合_来週の最初の収集日の通知を止めること(): void
    {
        $this->runSeederIn('local');

        $this->assertDatabaseHas('notification_skips', ['collection_date' => '2026-01-13']);
    }

    /**
     * Run the seeder as if APP_ENV were the given environment, then return to the testing environment.
     */
    private function runSeederIn(string $environment): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);

        try {
            (new LocalDemoSeeder)->setContainer($this->app)->__invoke();
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }
    }
}

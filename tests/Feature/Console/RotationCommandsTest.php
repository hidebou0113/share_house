<?php

namespace Tests\Feature\Console;

use App\Models\RotationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotationCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotationJoin_住人と月曜を指定した場合_参加させること(): void
    {
        $user = $this->createResident('resident@example.com');

        $this->artisan('rotation:join', ['email' => 'RESIDENT@example.com', '--week' => '2026-01-12'])
            ->expectsOutputToContain('Joined the rotation at position 1 from the week of 2026-01-12.')
            ->assertSuccessful();

        $this->assertSame(1, $user->rotationMemberships()->count());
    }

    public function test_rotationJoin_週を指定しない場合_失敗すること(): void
    {
        $this->createResident('resident@example.com');

        $this->artisan('rotation:join', ['email' => 'resident@example.com'])->assertFailed();

        $this->assertDatabaseCount('rotation_memberships', 0);
    }

    public function test_rotationJoin_存在しないメールアドレスの場合_失敗すること(): void
    {
        $this->artisan('rotation:join', ['email' => 'nobody@example.com', '--week' => '2026-01-12'])->assertFailed();
    }

    public function test_rotationJoin_規則に反する場合_理由を表示して失敗すること(): void
    {
        $this->createResident('resident@example.com');

        $this->artisan('rotation:join', ['email' => 'resident@example.com', '--week' => '2026-01-13'])
            ->expectsOutputToContain('The rotation week must start on a Monday.')
            ->assertFailed();
    }

    public function test_rotationLeave_参加中の住人の場合_退去日と参加期間の終了を記録すること(): void
    {
        $user = $this->createResident('resident@example.com');
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->artisan('rotation:leave', ['email' => 'resident@example.com', '--date' => '2026-01-21'])
            ->expectsOutputToContain('Recorded the move-out and ended the rotation period.')
            ->assertSuccessful();

        $this->assertSame('2026-01-21', $user->fresh()->move_out_date->toDateString());
        $this->assertSame('2026-01-26', $membership->fresh()->ends_on->toDateString());
    }

    public function test_rotationLeave_存在しない日付の場合_失敗すること(): void
    {
        $user = $this->createResident('resident@example.com');

        $this->artisan('rotation:leave', ['email' => 'resident@example.com', '--date' => '2026-02-30'])->assertFailed();

        $this->assertNull($user->fresh()->move_out_date);
    }

    private function createResident(string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'move_in_date' => '2026-01-01',
            'move_out_date' => null,
        ]);
    }
}

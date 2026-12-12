<?php

namespace Tests\Feature\Console;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotationStartCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-14 09:00:00', 'Asia/Tokyo'));
    }

    public function test_rotationStart_参加中の住人と月曜を指定した場合_起点の担当を登録すること(): void
    {
        $user = User::factory()->create([
            'name' => 'Resident',
            'email' => 'resident@example.com',
            'move_in_date' => '2026-01-01',
        ]);
        RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->artisan('rotation:start', ['--week' => '2026-01-12', '--user' => 'RESIDENT@example.com'])
            ->expectsOutputToContain('Started the rotation: Resident is on duty in the week of 2026-01-12.')
            ->assertSuccessful();

        $this->assertSame('2026-01-12', DutyAssignment::query()->sole()->week_start_date->toDateString());
    }

    public function test_rotationStart_担当者を指定しない場合_失敗すること(): void
    {
        $this->artisan('rotation:start', ['--week' => '2026-01-12'])->assertFailed();

        $this->assertDatabaseCount('duty_assignments', 0);
    }

    public function test_rotationStart_規則に反する場合_理由を表示して失敗すること(): void
    {
        User::factory()->create([
            'email' => 'resident@example.com',
            'move_in_date' => '2026-01-01',
        ]);

        $this->artisan('rotation:start', ['--week' => '2026-01-12', '--user' => 'resident@example.com'])
            ->expectsOutputToContain('The resident is not in the rotation in that week.')
            ->assertFailed();
    }
}

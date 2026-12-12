<?php

namespace Tests\Feature\Support;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use App\Support\DutyAssignmentException;
use App\Support\DutyRotation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyRotationTest extends TestCase
{
    use RefreshDatabase;

    private DutyRotation $rotation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-14 09:00:00', 'Asia/Tokyo'));
        $this->rotation = $this->app->make(DutyRotation::class);
    }

    public function test_start_参加中の住人と月曜を指定した場合_起点の担当を登録すること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-05']);

        $assignment = $this->rotation->start($membership->user, CarbonImmutable::parse('2026-01-12'));

        $this->assertSame('2026-01-12', $assignment->fresh()->week_start_date->toDateString());
        $this->assertTrue($assignment->rotationMembership->is($membership));
    }

    public function test_start_月曜以外の場合_拒否すること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-05']);

        $this->expectException(DutyAssignmentException::class);

        $this->rotation->start($membership->user, CarbonImmutable::parse('2026-01-13'));
    }

    public function test_start_来週を指定した場合_拒否すること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-05']);

        $this->expectException(DutyAssignmentException::class);

        $this->rotation->start($membership->user, CarbonImmutable::parse('2026-01-19'));
    }

    public function test_start_その週に参加していない住人の場合_拒否すること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-19']);

        $this->expectException(DutyAssignmentException::class);

        $this->rotation->start($membership->user, CarbonImmutable::parse('2026-01-12'));
    }

    public function test_start_参加期間がない住人の場合_拒否すること(): void
    {
        $user = User::factory()->create(['move_in_date' => '2026-01-01']);

        $this->expectException(DutyAssignmentException::class);

        $this->rotation->start($user, CarbonImmutable::parse('2026-01-12'));
    }

    public function test_start_すでに担当がある場合_拒否すること(): void
    {
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-05']);
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-05']);

        $this->expectException(DutyAssignmentException::class);

        $this->rotation->start($membership->user, CarbonImmutable::parse('2026-01-12'));
    }
}

<?php

namespace Tests\Feature\Models;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyAssignmentModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_casts_取得した場合_週の開始日が日付になること(): void
    {
        $assignment = DutyAssignment::factory()->create(['week_start_date' => '2026-01-12'])->fresh();

        $this->assertSame('2026-01-12', $assignment->week_start_date->toDateString());
    }

    public function test_rotationMembership_取得した場合_担当した参加期間を返すこと(): void
    {
        $membership = RotationMembership::factory()->create();
        $assignment = DutyAssignment::factory()->for($membership)->create();

        $this->assertTrue($assignment->rotationMembership->is($membership));
        $this->assertTrue($membership->dutyAssignments->first()->is($assignment));
    }

    public function test_factory_複数件をまとめて作成した場合_週が重複せず月曜になること(): void
    {
        $assignments = DutyAssignment::factory()->count(3)->create();

        $this->assertCount(3, $assignments->map(fn (DutyAssignment $assignment): string => $assignment->fresh()->week_start_date->toDateString())->unique());
    }

    public function test_weekStartDate_月曜以外の場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        DutyAssignment::factory()->create(['week_start_date' => '2026-01-07']);
    }

    public function test_weekStartDate_同じ週に2件登録した場合_DBが拒否すること(): void
    {
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-05']);

        $this->expectException(QueryException::class);

        DutyAssignment::factory()->create(['week_start_date' => '2026-01-05']);
    }

    public function test_rotationMembership_担当がある参加期間を削除した場合_DBが拒否すること(): void
    {
        $assignment = DutyAssignment::factory()->create();

        $this->expectException(QueryException::class);

        $assignment->rotationMembership->delete();
    }
}

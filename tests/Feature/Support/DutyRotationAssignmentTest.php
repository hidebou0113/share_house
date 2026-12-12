<?php

namespace Tests\Feature\Support;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Support\DutyAssignmentException;
use App\Support\DutyRotation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DutyRotationAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private DutyRotation $rotation;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday of the week starting on 2026-02-02.
        $this->travelTo(CarbonImmutable::parse('2026-02-04 09:00:00', 'Asia/Tokyo'));
        $this->rotation = $this->app->make(DutyRotation::class);
    }

    public function test_ensureAssignmentFor_前の週の次の順番がいる場合_その人を担当にすること(): void
    {
        [$first, $second] = $this->createMembers(3);
        $this->confirm('2026-01-26', $first);

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($assignment->rotationMembership->is($second));
    }

    public function test_ensureAssignmentFor_前の週が最後の順番の場合_先頭に戻ること(): void
    {
        [$first, , $third] = $this->createMembers(3);
        $this->confirm('2026-01-26', $third);

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($assignment->rotationMembership->is($first));
    }

    public function test_ensureAssignmentFor_前の週の担当が退去していた場合_その人の順番の次にすること(): void
    {
        [$first, $second, $third] = $this->createMembers(3);
        $second->ends_on = '2026-02-02';
        $second->save();
        $this->confirm('2026-01-26', $second);

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($assignment->rotationMembership->is($third));
    }

    public function test_ensureAssignmentFor_新しい人が今週から参加した場合_今週すぐ担当になること(): void
    {
        [$first, $second] = $this->createMembers(2);
        $newcomer = RotationMembership::factory()->create(['position' => 3, 'starts_on' => '2026-02-02']);
        $this->confirm('2026-01-26', $second);

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($assignment->rotationMembership->is($newcomer));
    }

    public function test_ensureAssignmentFor_参加者が0人の場合_担当を作らず警告を記録すること(): void
    {
        $member = RotationMembership::factory()->endedOn('2026-02-02')->create(['position' => 1, 'starts_on' => '2026-01-05']);
        $this->confirm('2026-01-26', $member);
        Log::spy();

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertNull($assignment);
        $this->assertDatabaseCount('duty_assignments', 1);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_ensureAssignmentFor_抜けた週がある場合_1週ずつ順番に埋めること(): void
    {
        [$first, $second, $third] = $this->createMembers(3);
        $this->confirm('2026-01-12', $first);

        $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertSame([
            '2026-01-12' => $first->id,
            '2026-01-19' => $second->id,
            '2026-01-26' => $third->id,
            '2026-02-02' => $first->id,
        ], $this->assignmentsByWeek());
    }

    public function test_ensureAssignmentFor_同じ週に2回実行した場合_担当は1件だけであること(): void
    {
        [$first] = $this->createMembers(2);
        $this->confirm('2026-01-26', $first);

        $once = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));
        $twice = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($once->is($twice));
        $this->assertDatabaseCount('duty_assignments', 2);
    }

    public function test_ensureAssignmentFor_途中の週でUNIQUE違反になった場合_やり直して今週を確定すること(): void
    {
        [$first, $second, $third] = $this->createMembers(3);
        $this->confirm('2026-01-19', $first);
        $interrupted = false;
        DutyAssignment::creating(function (DutyAssignment $assignment) use (&$interrupted, $third): void {
            if (! $interrupted && $assignment->week_start_date->toDateString() === '2026-01-26') {
                $interrupted = true;
                // Make the insert of 2026-01-26 hit the unique index once, as if another process confirmed it.
                DB::connection()->getPdo()->exec(sprintf(
                    "INSERT INTO duty_assignments (week_start_date, rotation_membership_id, created_at, updated_at) VALUES ('2026-01-26', %d, NOW(), NOW())",
                    $third->id,
                ));
            }
        });

        $assignment = $this->rotation->ensureAssignmentFor($this->week('2026-02-02'));

        $this->assertTrue($interrupted);
        $this->assertSame('2026-02-02', $assignment->week_start_date->toDateString());
    }

    public function test_ensureAssignmentFor_来週を指定した場合_拒否して保存しないこと(): void
    {
        [$first] = $this->createMembers(2);
        $this->confirm('2026-01-26', $first);

        try {
            $this->rotation->ensureAssignmentFor($this->week('2026-02-09'));
            $this->fail('A future week was decided.');
        } catch (DutyAssignmentException) {
            $this->assertDatabaseCount('duty_assignments', 1);
        }
    }

    public function test_ensureAssignmentFor_起点が登録されていない場合_担当を作らないこと(): void
    {
        $this->createMembers(2);

        $this->assertNull($this->rotation->ensureAssignmentFor($this->week('2026-02-02')));
        $this->assertDatabaseCount('duty_assignments', 0);
    }

    /**
     * @return list<RotationMembership>
     */
    private function createMembers(int $count): array
    {
        $members = [];

        for ($position = 1; $position <= $count; $position++) {
            $members[] = RotationMembership::factory()->create([
                'position' => $position,
                'starts_on' => '2026-01-05',
            ]);
        }

        return $members;
    }

    private function confirm(string $week, RotationMembership $membership): void
    {
        DutyAssignment::factory()->for($membership)->create(['week_start_date' => $week]);
    }

    /**
     * @return array<string, int>
     */
    private function assignmentsByWeek(): array
    {
        return DutyAssignment::query()
            ->orderBy('week_start_date')
            ->get()
            ->mapWithKeys(fn (DutyAssignment $assignment): array => [
                $assignment->week_start_date->toDateString() => $assignment->rotation_membership_id,
            ])
            ->all();
    }

    private function week(string $monday): CarbonImmutable
    {
        return CarbonImmutable::parse($monday);
    }
}

<?php

namespace Tests\Feature\Support;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use App\Support\RotationMembershipException;
use App\Support\RotationMembershipService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotationMembershipServiceTest extends TestCase
{
    use RefreshDatabase;

    private RotationMembershipService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(RotationMembershipService::class);
    }

    public function test_join_入居中の住人の場合_順番の最後に参加すること(): void
    {
        RotationMembership::factory()->create(['position' => 4]);
        $user = $this->createResident();

        $membership = $this->service->join($user, $this->date('2026-01-12'));

        $this->assertSame(5, $membership->position);
        $this->assertSame('2026-01-12', $membership->fresh()->starts_on->toDateString());
        $this->assertNull($membership->ends_on);
    }

    public function test_join_再参加の場合_以前の順番ではなく最後に入ること(): void
    {
        $user = $this->createResident();
        RotationMembership::factory()->for($user)->endedOn('2026-02-02')->create(['position' => 1, 'starts_on' => '2026-01-05']);
        RotationMembership::factory()->create(['position' => 2]);

        $membership = $this->service->join($user, $this->date('2026-03-02'));

        $this->assertSame(3, $membership->position);
    }

    public function test_join_管理者の場合_拒否すること(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(RotationMembershipException::class);

        $this->service->join($admin, $this->date('2026-01-12'));
    }

    public function test_join_月曜以外の場合_拒否すること(): void
    {
        $this->expectException(RotationMembershipException::class);

        $this->service->join($this->createResident(), $this->date('2026-01-13'));
    }

    public function test_join_入居日より前の週の場合_拒否すること(): void
    {
        $user = $this->createResident(moveInDate: '2026-01-07');

        $this->expectException(RotationMembershipException::class);

        $this->service->join($user, $this->date('2026-01-05'));
    }

    public function test_join_退去日が記録済みの場合_拒否すること(): void
    {
        $user = $this->createResident();
        $user->move_out_date = '2026-01-31';
        $user->save();

        $this->expectException(RotationMembershipException::class);

        $this->service->join($user, $this->date('2026-01-12'));
    }

    public function test_join_参加中の場合_拒否すること(): void
    {
        $user = $this->createResident();
        RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->expectException(RotationMembershipException::class);

        $this->service->join($user, $this->date('2026-02-02'));
    }

    public function test_join_前の期間の終了より前に始まる場合_拒否すること(): void
    {
        $user = $this->createResident();
        RotationMembership::factory()->for($user)->endedOn('2026-02-02')->create(['starts_on' => '2026-01-05']);

        $this->expectException(RotationMembershipException::class);

        $this->service->join($user, $this->date('2026-01-26'));
    }

    public function test_join_担当が確定した週から始める場合_拒否すること(): void
    {
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-12']);
        $user = $this->createResident();

        $this->expectException(RotationMembershipException::class);

        $this->service->join($user, $this->date('2026-01-12'));
    }

    public function test_join_担当が確定した週の翌週から始める場合_参加できること(): void
    {
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-12']);
        $user = $this->createResident();

        $membership = $this->service->join($user, $this->date('2026-01-19'));

        $this->assertTrue($membership->exists);
    }

    public function test_leave_参加中の住人の場合_退去日と参加期間の終了を記録すること(): void
    {
        $user = $this->createResident();
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->service->leave($user, $this->date('2026-01-21'));

        $this->assertSame('2026-01-21', $user->fresh()->move_out_date->toDateString());
        $this->assertSame('2026-01-26', $membership->fresh()->ends_on->toDateString());
    }

    public function test_leave_退去日が月曜の場合_翌週の月曜で参加期間を終えること(): void
    {
        $user = $this->createResident();
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->service->leave($user, $this->date('2026-01-19'));

        $this->assertSame('2026-01-26', $membership->fresh()->ends_on->toDateString());
    }

    public function test_leave_参加していない住人の場合_退去日だけを記録すること(): void
    {
        $user = $this->createResident();

        $this->service->leave($user, $this->date('2026-01-21'));

        $this->assertSame('2026-01-21', $user->fresh()->move_out_date->toDateString());
    }

    public function test_leave_担当が確定した週にかかる場合_何も記録しないこと(): void
    {
        $user = $this->createResident();
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-26']);

        try {
            $this->service->leave($user, $this->date('2026-01-21'));
            $this->fail('The move-out was not rejected.');
        } catch (RotationMembershipException) {
            $this->assertNull($user->fresh()->move_out_date);
            $this->assertNull($membership->fresh()->ends_on);
        }
    }

    public function test_leave_参加期間が始まる前に退去する場合_その期間を削除して退去日を記録すること(): void
    {
        $user = $this->createResident();
        $membership = RotationMembership::factory()->for($user)->create(['starts_on' => '2026-02-02']);

        $this->service->leave($user, $this->date('2026-01-21'));

        $this->assertModelMissing($membership);
        $this->assertSame('2026-01-21', $user->fresh()->move_out_date->toDateString());
    }

    public function test_join_同時に同じ順番が保存された場合_読める例外にすること(): void
    {
        RotationMembership::saving(function (RotationMembership $membership): void {
            if ($membership->position === 2) {
                // Simulate another join that took position 2 between reading MAX and inserting.
                RotationMembership::withoutEvents(fn () => RotationMembership::factory()->create(['position' => 2]));
            }
        });
        RotationMembership::factory()->create(['position' => 1]);

        $this->expectException(RotationMembershipException::class);

        $this->service->join($this->createResident(), $this->date('2026-01-12'));
    }

    public function test_leave_退去日が記録済みの場合_拒否すること(): void
    {
        $user = $this->createResident();
        $user->move_out_date = '2026-01-21';
        $user->save();

        $this->expectException(RotationMembershipException::class);

        $this->service->leave($user, $this->date('2026-01-28'));
    }

    public function test_leave_入居日より前の場合_拒否すること(): void
    {
        $user = $this->createResident(moveInDate: '2026-01-07');

        $this->expectException(RotationMembershipException::class);

        $this->service->leave($user, $this->date('2026-01-06'));
    }

    public function test_leave_管理者の場合_拒否すること(): void
    {
        $this->expectException(RotationMembershipException::class);

        $this->service->leave(User::factory()->admin()->create(), $this->date('2026-01-21'));
    }

    private function createResident(string $moveInDate = '2026-01-01'): User
    {
        return User::factory()->create([
            'move_in_date' => $moveInDate,
            'move_out_date' => null,
        ]);
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }
}

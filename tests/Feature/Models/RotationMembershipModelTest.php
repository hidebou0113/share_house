<?php

namespace Tests\Feature\Models;

use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotationMembershipModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_casts_取得した場合_順番は整数で期間は日付になること(): void
    {
        $membership = RotationMembership::factory()->endedOn('2026-02-02')->create([
            'position' => 3,
            'starts_on' => '2026-01-05',
        ])->fresh();

        $this->assertSame(3, $membership->position);
        $this->assertSame('2026-01-05', $membership->starts_on->toDateString());
        $this->assertSame('2026-02-02', $membership->ends_on->toDateString());
    }

    public function test_user_取得した場合_参加している住人を返すこと(): void
    {
        $user = User::factory()->create();
        $membership = RotationMembership::factory()->for($user)->create();

        $this->assertTrue($membership->user->is($user));
        $this->assertTrue($user->rotationMemberships->first()->is($membership));
    }

    public function test_factory_複数件をまとめて作成した場合_順番が重複しないこと(): void
    {
        $memberships = RotationMembership::factory()->count(3)->create();

        $this->assertCount(3, $memberships->pluck('position')->unique());
    }

    public function test_startsOn_月曜以外の場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        RotationMembership::factory()->create(['starts_on' => '2026-01-06']);
    }

    public function test_endsOn_月曜以外の場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        RotationMembership::factory()->create([
            'starts_on' => '2026-01-05',
            'ends_on' => '2026-01-13',
        ]);
    }

    public function test_endsOn_開始日と同じ場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        RotationMembership::factory()->create([
            'starts_on' => '2026-01-05',
            'ends_on' => '2026-01-05',
        ]);
    }

    public function test_endsOn_同じ住人に終了日のない期間が2件ある場合_DBが拒否すること(): void
    {
        $user = User::factory()->create();
        RotationMembership::factory()->for($user)->create(['starts_on' => '2026-01-05']);

        $this->expectException(QueryException::class);

        RotationMembership::factory()->for($user)->create(['starts_on' => '2026-02-02']);
    }

    public function test_endsOn_同じ住人に終了した期間と終了日のない期間がある場合_保存できること(): void
    {
        $user = User::factory()->create();
        RotationMembership::factory()->for($user)->endedOn('2026-02-02')->create(['starts_on' => '2026-01-05']);
        RotationMembership::factory()->for($user)->create(['starts_on' => '2026-03-02']);

        $this->assertSame(2, $user->rotationMemberships()->count());
    }

    public function test_position_重複する場合_DBが拒否すること(): void
    {
        RotationMembership::factory()->create(['position' => 1]);

        $this->expectException(QueryException::class);

        RotationMembership::factory()->create(['position' => 1]);
    }

    public function test_user_参加期間がある住人を削除した場合_DBが拒否すること(): void
    {
        $membership = RotationMembership::factory()->create();

        $this->expectException(QueryException::class);

        $membership->user->delete();
    }

    public function test_activeInWeek_開始日の週の場合_含まれること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-12']);

        $this->assertActiveIn($membership, '2026-01-12');
    }

    public function test_activeInWeek_開始日より前の週の場合_含まれないこと(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-12']);

        $this->assertNotActiveIn($membership, '2026-01-05');
    }

    public function test_activeInWeek_終了日の前の週の場合_含まれること(): void
    {
        $membership = RotationMembership::factory()->endedOn('2026-02-02')->create(['starts_on' => '2026-01-05']);

        $this->assertActiveIn($membership, '2026-01-26');
    }

    public function test_activeInWeek_終了日の週の場合_含まれないこと(): void
    {
        $membership = RotationMembership::factory()->endedOn('2026-02-02')->create(['starts_on' => '2026-01-05']);

        $this->assertNotActiveIn($membership, '2026-02-02');
    }

    public function test_activeInWeek_終了日がない場合_将来の週でも含まれること(): void
    {
        $membership = RotationMembership::factory()->create(['starts_on' => '2026-01-05']);

        $this->assertActiveIn($membership, '2030-01-07');
    }

    private function assertActiveIn(RotationMembership $membership, string $monday): void
    {
        $this->assertTrue(
            RotationMembership::query()->activeInWeek(CarbonImmutable::parse($monday))->whereKey($membership->id)->exists(),
        );
    }

    private function assertNotActiveIn(RotationMembership $membership, string $monday): void
    {
        $this->assertFalse(
            RotationMembership::query()->activeInWeek(CarbonImmutable::parse($monday))->whereKey($membership->id)->exists(),
        );
    }
}

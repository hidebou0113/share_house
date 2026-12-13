<?php

namespace Tests\Feature\Resident;

use App\Models\DutyAssignment;
use App\Models\NotificationSkip;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResidentDashboardTest extends TestCase
{
    use RefreshDatabase;

    private RotationMembership $first;

    private RotationMembership $second;

    private RotationMembership $third;

    protected function setUp(): void
    {
        parent::setUp();

        // Sunday 2026-01-11 in Japan: the current week starts on Monday 2026-01-05.
        $this->travelTo(CarbonImmutable::parse('2026-01-11 12:00:00', 'Asia/Tokyo'));

        $this->first = $this->member('一郎', 1);
        $this->second = $this->member('二郎', 2);
        $this->third = $this->member('三郎', 3);
    }

    public function test_dashboard_今週の担当が確定している場合_確定した担当者を返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $this->dashboardAs($this->second->user)
            ->assertOk()
            ->assertJsonPath('data.current_week.week_start', '2026-01-05')
            ->assertJsonPath('data.current_week.assignee', ['name' => '一郎', 'is_me' => false, 'color' => 0])
            ->assertJsonPath('data.current_week.confirmed', true);
    }

    public function test_dashboard_来週以降の担当が未確定の場合_順番どおりの見込みを返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $weeks = $this->dashboardAs($this->first->user)->json('data.upcoming_weeks');

        $this->assertSame(['一郎', '二郎', '三郎', '一郎'], array_column(array_column($weeks, 'assignee'), 'name'));
        $this->assertSame([true, false, false, false], array_column($weeks, 'confirmed'));
    }

    public function test_dashboard_自分が今週の担当の場合_今週を自分の週として返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $this->dashboardAs($this->first->user)->assertJsonPath('data.current_week.assignee.is_me', true);
    }

    public function test_dashboard_自分の担当が先の週の場合_次の担当の週と何週間後かを返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $this->dashboardAs($this->third->user)->assertJsonPath('data.my_next_duty', [
            'week_start' => '2026-01-19',
            'weeks_until' => 2,
            'confirmed' => false,
        ]);
    }

    public function test_dashboard_先週の担当が未確定の場合_先週の見込みに続けて今週の見込みを返すこと(): void
    {
        // The week of 2026-01-12 was never confirmed; the current week starts on 2026-01-19.
        $this->confirm('2026-01-05', $this->first);
        $this->travelTo(CarbonImmutable::parse('2026-01-25 12:00:00', 'Asia/Tokyo'));

        $this->dashboardAs($this->first->user)->assertJsonPath('data.current_week.assignee.name', '三郎');
    }

    public function test_dashboard_途中で退去する住人がいる場合_その週から順番を飛ばした見込みを返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);
        $this->third->forceFill(['ends_on' => '2026-01-19'])->save();

        $weeks = $this->dashboardAs($this->first->user)->json('data.upcoming_weeks');

        $this->assertSame(['一郎', '二郎', '一郎', '二郎'], array_column(array_column($weeks, 'assignee'), 'name'));
    }

    public function test_dashboard_日曜日の場合_次の収集として火曜日の燃えるゴミを返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $this->dashboardAs($this->first->user)->assertJsonPath('data.next_collection', [
            'date' => '2026-01-13',
            'garbage_type' => 'burnable',
            'garbage_label' => '燃えるゴミ',
            'skipped' => false,
            'skip_reason' => null,
            'reported' => false,
        ]);
    }

    public function test_dashboard_通知を止めた収集日の場合_止めたことと理由を返すこと(): void
    {
        $this->confirm('2026-01-05', $this->first);
        $skip = new NotificationSkip;
        $skip->collection_date = CarbonImmutable::parse('2026-01-13');
        $skip->reason = '祝日の振替';
        $skip->save();

        $this->dashboardAs($this->first->user)
            ->assertJsonPath('data.next_collection.skipped', true)
            ->assertJsonPath('data.next_collection.skip_reason', '祝日の振替');
    }

    public function test_dashboard_当番が始まっていない場合_担当者をnullで返すこと(): void
    {
        $this->dashboardAs($this->first->user)
            ->assertOk()
            ->assertJsonPath('data.current_week.assignee', null)
            ->assertJsonPath('data.my_next_duty', null);
    }

    public function test_dashboard_他の住人の情報を返す場合_名前だけでメールアドレスを含めないこと(): void
    {
        $this->confirm('2026-01-05', $this->first);

        $this->dashboardAs($this->second->user)->assertDontSee($this->first->user->email);
    }

    public function test_dashboard_管理者の場合_403を返すこと(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/resident/dashboard')
            ->assertForbidden();
    }

    public function test_dashboard_未ログインの場合_401を返すこと(): void
    {
        $this->getJson('/api/resident/dashboard')->assertUnauthorized();
    }

    private function member(string $name, int $position): RotationMembership
    {
        return RotationMembership::factory()->create([
            'user_id' => User::factory()->create(['name' => $name, 'move_in_date' => '2026-01-01']),
            'position' => $position,
            'starts_on' => '2026-01-05',
        ]);
    }

    private function confirm(string $week, RotationMembership $membership): void
    {
        DutyAssignment::factory()->create([
            'week_start_date' => $week,
            'rotation_membership_id' => $membership->id,
        ]);
    }

    private function dashboardAs(User $user): TestResponse
    {
        return $this->actingAs($user)->getJson('/api/resident/dashboard');
    }
}

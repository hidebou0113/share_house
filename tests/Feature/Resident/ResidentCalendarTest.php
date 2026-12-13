<?php

namespace Tests\Feature\Resident;

use App\Models\DutyAssignment;
use App\Models\DutyReport;
use App\Models\RotationMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResidentCalendarTest extends TestCase
{
    use RefreshDatabase;

    private RotationMembership $first;

    private RotationMembership $second;

    protected function setUp(): void
    {
        parent::setUp();

        // Sunday 2026-01-11 in Japan.
        $this->travelTo(CarbonImmutable::parse('2026-01-11 12:00:00', 'Asia/Tokyo'));

        $this->first = $this->member('一郎', 1);
        $this->second = $this->member('二郎', 2);
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-05', 'rotation_membership_id' => $this->first->id]);
    }

    public function test_calendar_今月の場合_日曜始まりの行に合わせて月をまたぐ週も返すこと(): void
    {
        $weeks = $this->calendarAs($this->first->user, '2026-01')->assertOk()->json('data.weeks');

        $this->assertSame(
            ['2025-12-29', '2026-01-05', '2026-01-12', '2026-01-19', '2026-01-26'],
            array_column($weeks, 'week_start'),
        );
    }

    public function test_calendar_今月の場合_確定した週と見込みの週の担当者を返すこと(): void
    {
        $weeks = $this->calendarAs($this->first->user, '2026-01')->json('data.weeks');

        $this->assertSame([null, '一郎', '二郎', '一郎', '二郎'], array_map(fn (array $week): ?string => $week['assignee']['name'] ?? null, $weeks));
        $this->assertSame([false, true, false, false, false], array_column($weeks, 'confirmed'));
    }

    public function test_calendar_出しましたの報告がある場合_その収集日をreportedで返すこと(): void
    {
        DutyReport::factory()->create([
            'collection_date' => '2026-01-06',
            'duty_assignment_id' => DutyAssignment::query()->sole()->id,
        ]);

        $collections = $this->calendarAs($this->first->user, '2026-01')->json('data.weeks.1.collections');

        $this->assertSame([true, false, false], array_column($collections, 'reported'));
    }

    public function test_calendar_来月の場合_見込みの担当者を返すこと(): void
    {
        $this->calendarAs($this->first->user, '2026-02')
            ->assertOk()
            ->assertJsonPath('data.weeks.0.week_start', '2026-02-02')
            ->assertJsonPath('data.weeks.0.assignee.name', '一郎');
    }

    public function test_calendar_1日が日曜の月の場合_前の月の最後の週を返さないこと(): void
    {
        $weeks = $this->calendarAs($this->first->user, '2026-02')->json('data.weeks');

        $this->assertSame(['2026-02-02', '2026-02-09', '2026-02-16', '2026-02-23'], array_column($weeks, 'week_start'));
    }

    public function test_calendar_末日が日曜の月の場合_翌月の最初の週も返すこと(): void
    {
        $weeks = $this->calendarAs($this->first->user, '2026-05')->json('data.weeks');

        $this->assertSame('2026-06-01', end($weeks)['week_start']);
    }

    public function test_calendar_順番の番号が飛んでいる場合_住人ごとに違う色を返すこと(): void
    {
        $this->member('七郎', 7);

        $weeks = $this->calendarAs($this->first->user, '2026-01')->json('data.weeks');
        $colors = collect($weeks)->pluck('assignee')->filter()->mapWithKeys(fn (array $assignee): array => [$assignee['name'] => $assignee['color']]);

        $this->assertSame(['一郎' => 0, '二郎' => 1, '七郎' => 2], $colors->sortKeys()->sortBy(fn (int $color): int => $color)->all());
    }

    public function test_calendar_同じ住人が当番に入り直した場合_同じ色を返すこと(): void
    {
        $this->first->forceFill(['ends_on' => '2026-01-19'])->save();
        RotationMembership::factory()->create([
            'user_id' => $this->first->user_id,
            'position' => 9,
            'starts_on' => '2026-01-26',
        ]);

        $weeks = $this->calendarAs($this->first->user, '2026-01')->json('data.weeks');
        $firstColors = collect($weeks)->pluck('assignee')->filter()->where('name', '一郎')->pluck('color')->unique()->values()->all();

        $this->assertSame([0], $firstColors);
    }

    public function test_calendar_表示できる範囲の外の月の場合_422を返すこと(): void
    {
        $this->calendarAs($this->first->user, '2026-08')->assertJsonValidationErrors('month');
    }

    public function test_calendar_表示できる最後の月の場合_200を返すこと(): void
    {
        $this->calendarAs($this->first->user, '2026-07')->assertOk()->assertJsonPath('data.max_month', '2026-07');
    }

    public function test_calendar_表示できる最初の月の場合_200を返すこと(): void
    {
        $this->calendarAs($this->first->user, '2025-01')->assertOk()->assertJsonPath('data.min_month', '2025-01');
    }

    public function test_calendar_月の形式が正しくない場合_422を返すこと(): void
    {
        $this->calendarAs($this->first->user, '2026-13')->assertJsonValidationErrors('month');
    }

    public function test_calendar_管理者の場合_403を返すこと(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/resident/calendar?month=2026-01')
            ->assertForbidden();
    }

    private function member(string $name, int $position): RotationMembership
    {
        return RotationMembership::factory()->create([
            'user_id' => User::factory()->create(['name' => $name, 'move_in_date' => '2026-01-01']),
            'position' => $position,
            'starts_on' => '2026-01-05',
        ]);
    }

    private function calendarAs(User $user, string $month): TestResponse
    {
        return $this->actingAs($user)->getJson('/api/resident/calendar?month='.$month);
    }
}

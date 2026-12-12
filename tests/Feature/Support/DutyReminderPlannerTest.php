<?php

namespace Tests\Feature\Support;

use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\NotificationSkip;
use App\Models\RotationMembership;
use App\Support\DutyReminderPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyReminderPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_planFor_金曜の場合_その週の月曜の担当を返すこと(): void
    {
        $assignment = DutyAssignment::factory()
            ->for(RotationMembership::factory()->state(['starts_on' => '2026-01-05']))
            ->create(['week_start_date' => '2026-01-05']);

        $plan = $this->app->make(DutyReminderPlanner::class)->planFor(CarbonImmutable::parse('2026-01-09'));

        $this->assertSame(GarbageType::Burnable, $plan->garbageType);
        $this->assertTrue($plan->assignment->is($assignment));
        $this->assertTrue($plan->shouldSend());
    }

    public function test_planFor_止める日の場合_送らないと判定すること(): void
    {
        DutyAssignment::factory()
            ->for(RotationMembership::factory()->state(['starts_on' => '2026-01-05']))
            ->create(['week_start_date' => '2026-01-05']);
        NotificationSkip::factory()->create(['collection_date' => '2026-01-09']);

        $plan = $this->app->make(DutyReminderPlanner::class)->planFor(CarbonImmutable::parse('2026-01-09'));

        $this->assertFalse($plan->shouldSend());
    }
}

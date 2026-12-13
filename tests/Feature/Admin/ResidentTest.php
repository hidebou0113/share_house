<?php

namespace Tests\Feature\Admin;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use App\Models\User;
use App\Notifications\QueuedInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResidentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Sunday 2026-01-11 in Japan.
        $this->travelTo(CarbonImmutable::parse('2026-01-11 12:00:00', 'Asia/Tokyo'));
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_store_正しい内容の場合_住人を作り当番の最後に加えること(): void
    {
        RotationMembership::factory()->create(['position' => 4]);

        $this->storeResident()->assertCreated()->assertJsonPath('data.rotation', [
            'position' => 5,
            'starts_on' => '2026-01-19',
            'ends_on' => null,
        ]);

        $resident = User::query()->where('email', 'hanako@example.com')->sole();
        $this->assertSame('2026-01-15', $resident->move_in_date->toDateString());
    }

    public function test_store_正しい内容の場合_招待メールを送ること(): void
    {
        $this->storeResident();

        $resident = User::query()->where('email', 'hanako@example.com')->sole();
        Notification::assertSentTo($resident, QueuedInvitation::class);
    }

    public function test_store_作った住人の場合_仮のパスワードでログインできないこと(): void
    {
        $this->storeResident();

        $resident = User::query()->where('email', 'hanako@example.com')->sole();
        $this->assertFalse(Hash::check('password', $resident->password));
    }

    public function test_store_担当が決まった週を指定した場合_住人を作らず422を返すこと(): void
    {
        DutyAssignment::factory()->create(['week_start_date' => '2026-01-19']);

        $this->storeResident(['rotation_starts_on' => '2026-01-19'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rotation_starts_on');

        $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);
        Notification::assertNothingSent();
    }

    public function test_store_招待メールの送信に失敗した場合_招待中として残り送り直せること(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('mail queue is down'));

        $this->withoutExceptionHandling();

        try {
            $this->storeResident();
        } catch (\RuntimeException) {
            // The account was committed before emailing failed.
        }

        $resident = User::query()->where('email', 'hanako@example.com')->sole();
        $this->assertDatabaseHas('invitation_tokens', ['email' => $resident->email]);
    }

    public function test_index_当番から外れた住人の場合_当番をnullで返すこと(): void
    {
        $membership = RotationMembership::factory()->endedOn('2026-01-05')->create(['starts_on' => '2025-12-29']);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/residents')
            ->assertJsonPath('data.0.id', $membership->user_id)
            ->assertJsonPath('data.0.rotation', null);
    }

    public function test_store_入居日より前の週を指定した場合_422を返すこと(): void
    {
        $this->storeResident(['move_in_date' => '2026-01-20'])
            ->assertJsonValidationErrors('rotation_starts_on');
    }

    public function test_store_登録済みのメールアドレスの場合_422を返すこと(): void
    {
        User::factory()->create(['email' => 'hanako@example.com']);

        $this->storeResident(['email' => 'Hanako@Example.com'])->assertJsonValidationErrors('email');
    }

    public function test_store_住人の場合_403を返すこと(): void
    {
        $this->actingAs(User::factory()->create(['move_in_date' => '2026-01-01']))
            ->postJson('/api/admin/residents', $this->validInput())
            ->assertForbidden();
    }

    public function test_store_未ログインの場合_401を返すこと(): void
    {
        $this->postJson('/api/admin/residents', $this->validInput())->assertUnauthorized();
    }

    public function test_index_招待中の住人がいる場合_招待の状態をpendingで返すこと(): void
    {
        $this->storeResident();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/residents')
            ->assertOk()
            ->assertJsonPath('data.0.email', 'hanako@example.com')
            ->assertJsonPath('data.0.invitation', 'pending');
    }

    public function test_index_招待から7日を過ぎた場合_招待の状態をexpiredで返すこと(): void
    {
        $this->storeResident();
        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->actingAs($this->admin)->getJson('/api/admin/residents')->assertJsonPath('data.0.invitation', 'expired');
    }

    public function test_index_住人の場合_403を返すこと(): void
    {
        $this->actingAs(User::factory()->create(['move_in_date' => '2026-01-01']))
            ->getJson('/api/admin/residents')
            ->assertForbidden();
    }

    public function test_resendInvitation_招待中の住人の場合_招待メールを送り直すこと(): void
    {
        $this->storeResident();
        $resident = User::query()->where('email', 'hanako@example.com')->sole();
        $this->travel(2)->minutes();

        $this->actingAs($this->admin)->postJson("/api/admin/residents/{$resident->id}/invitation")->assertNoContent();

        Notification::assertSentToTimes($resident, QueuedInvitation::class, 2);
    }

    public function test_resendInvitation_パスワードを設定済みの住人の場合_422を返すこと(): void
    {
        $resident = User::factory()->create(['move_in_date' => '2026-01-01']);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/residents/{$resident->id}/invitation")
            ->assertJsonValidationErrors('invitation');
    }

    public function test_resendInvitation_管理者のアカウントの場合_404を返すこと(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)->postJson("/api/admin/residents/{$other->id}/invitation")->assertNotFound();
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function storeResident(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/api/admin/residents', [...$this->validInput(), ...$overrides]);
    }

    /**
     * @return array<string, string>
     */
    private function validInput(): array
    {
        return [
            'name' => '花子',
            'email' => 'hanako@example.com',
            'move_in_date' => '2026-01-15',
            'rotation_starts_on' => '2026-01-19',
        ];
    }
}

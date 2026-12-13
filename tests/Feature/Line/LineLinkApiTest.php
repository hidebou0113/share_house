<?php

namespace Tests\Feature\Line;

use App\Models\LineAccountLinkNonce;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineLinkApiTest extends TestCase
{
    use RefreshDatabase;

    private const LINK_TOKEN = 'NMZTNuVrPTqlr2IF8Bnymkb7rXfYv5EY';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00'));
    }

    public function test_store_入居中の住人の場合_連携トークンとnonceを付けたLINEのURLを返すこと(): void
    {
        $user = $this->resident();

        $url = $this->actingAs($user)
            ->postJson('/api/resident/line-link', ['link_token' => self::LINK_TOKEN])
            ->assertOk()
            ->json('data.redirect_url');

        $this->assertStringStartsWith('https://access.line.me/dialog/bot/accountLink?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(self::LINK_TOKEN, $query['linkToken']);
        $this->assertTrue(LineAccountLinkNonce::findUsable($query['nonce'], now())->user->is($user));
    }

    public function test_store_連携トークンにURLで使えない文字がある場合_422を返しnonceを発行しないこと(): void
    {
        $this->actingAs($this->resident())
            ->postJson('/api/resident/line-link', ['link_token' => 'abc&nonce=attacker'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('link_token');

        $this->assertDatabaseCount('line_account_link_nonces', 0);
    }

    public function test_store_連携トークンがない場合_422を返すこと(): void
    {
        $this->actingAs($this->resident())
            ->postJson('/api/resident/line-link')
            ->assertUnprocessable();
    }

    public function test_store_管理者の場合_403を返すこと(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/api/resident/line-link', ['link_token' => self::LINK_TOKEN])
            ->assertForbidden();
    }

    public function test_store_未ログインの場合_401を返すこと(): void
    {
        $this->postJson('/api/resident/line-link', ['link_token' => self::LINK_TOKEN])->assertUnauthorized();
    }

    public function test_destroy_連携済みの住人の場合_LINEのユーザーIDを空にすること(): void
    {
        $user = User::factory()->lineLinked()->create(['move_in_date' => '2026-01-05']);

        $this->actingAs($user)->deleteJson('/api/resident/line-link')->assertNoContent();

        $this->assertNull($user->refresh()->line_user_id);
    }

    private function resident(): User
    {
        return User::factory()->create(['move_in_date' => '2026-01-05', 'move_out_date' => null]);
    }
}

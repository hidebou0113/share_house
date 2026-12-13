<?php

namespace Tests\Feature\Models;

use App\Models\LineAccountLinkNonce;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineAccountLinkNonceModelTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = CarbonImmutable::parse('2026-12-13 10:00:00');
        $this->travelTo($this->now);
    }

    public function test_issueFor_発行した場合_生のnonceをDBに保存しないこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);

        $stored = LineAccountLinkNonce::query()->sole();
        $this->assertNotSame($nonce, $stored->nonce_hash);
        $this->assertSame(hash('sha256', $nonce), $stored->nonce_hash);
        $this->assertDatabaseMissing('line_account_link_nonces', ['nonce_hash' => $nonce]);
    }

    public function test_issueFor_発行した場合_LINEの条件を満たすURLで安全な文字列を返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);

        // LINE requires 10 to 255 characters; 32 random bytes are 256 bits, above the recommended 128.
        $this->assertSame(43, strlen($nonce));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $nonce);
    }

    public function test_issueFor_2回発行した場合_異なるnonceを返すこと(): void
    {
        $user = User::factory()->create();

        $this->assertNotSame(
            LineAccountLinkNonce::issueFor($user, $this->now),
            LineAccountLinkNonce::issueFor($user, $this->now),
        );
    }

    public function test_issueFor_発行した場合_10分後に期限が切れること(): void
    {
        $user = User::factory()->create();

        LineAccountLinkNonce::issueFor($user, $this->now);

        $stored = LineAccountLinkNonce::query()->sole();
        $this->assertTrue($stored->user->is($user));
        $this->assertSame('2026-12-13 10:10:00', $stored->expires_at->toDateTimeString());
        $this->assertNull($stored->used_at);
    }

    public function test_issueFor_日本時間を渡した場合_同じ時刻の10分後に期限が切れること(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now->setTimezone('Asia/Tokyo'));

        $this->assertSame('2026-12-13 10:10:00', LineAccountLinkNonce::query()->sole()->expires_at->toDateTimeString());
        $this->assertNull(LineAccountLinkNonce::findUsable($nonce, $this->now->addMinutes(10)));
    }

    public function test_issueFor_変更できる日時を渡した場合_呼び出し側の日時を変えないこと(): void
    {
        $now = Carbon::parse('2026-12-13 10:00:00');

        LineAccountLinkNonce::issueFor(User::factory()->create(), $now);

        $this->assertSame('2026-12-13 10:00:00', $now->toDateTimeString());
    }

    public function test_claim_未使用の場合_使用済みにしてtrueを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);
        $usable = LineAccountLinkNonce::findUsable($nonce, $this->now);

        $this->assertTrue($usable->claim($this->now));
        $this->assertSame('2026-12-13 10:00:00', $usable->used_at->toDateTimeString());
    }

    public function test_claim_別のリクエストが先に使用済みにした場合_falseを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);
        $first = LineAccountLinkNonce::findUsable($nonce, $this->now);
        $second = LineAccountLinkNonce::findUsable($nonce, $this->now);

        $first->claim($this->now);

        $this->assertFalse($second->claim($this->now));
    }

    public function test_claim_期限が切れている場合_falseを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);
        $usable = LineAccountLinkNonce::findUsable($nonce, $this->now);

        $this->assertFalse($usable->claim($this->now->addMinutes(10)));
    }

    public function test_findUsable_期限内で未使用の場合_そのnonceを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);

        $this->assertNotNull(LineAccountLinkNonce::findUsable($nonce, $this->now->addMinutes(9)));
    }

    public function test_findUsable_使用済みの場合_nullを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);
        LineAccountLinkNonce::query()->update(['used_at' => $this->now]);

        $this->assertNull(LineAccountLinkNonce::findUsable($nonce, $this->now));
    }

    public function test_findUsable_期限の時刻ちょうどの場合_nullを返すこと(): void
    {
        $nonce = LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);

        $this->assertNull(LineAccountLinkNonce::findUsable($nonce, $this->now->addMinutes(10)));
    }

    public function test_findUsable_発行していない値の場合_nullを返すこと(): void
    {
        LineAccountLinkNonce::issueFor(User::factory()->create(), $this->now);

        $this->assertNull(LineAccountLinkNonce::findUsable('not-issued', $this->now));
    }

    public function test_usableAt_期限切れと使用済みがある場合_有効なnonceだけを返すこと(): void
    {
        $usable = LineAccountLinkNonce::factory()->create();
        LineAccountLinkNonce::factory()->used()->create();
        LineAccountLinkNonce::factory()->expired()->create();

        $this->assertEquals([$usable->id], LineAccountLinkNonce::query()->usableAt($this->now)->pluck('id')->all());
    }

    public function test_nonceHash_同じ値を保存した場合_DBが拒否すること(): void
    {
        $existing = LineAccountLinkNonce::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        LineAccountLinkNonce::factory()->create(['nonce_hash' => $existing->nonce_hash]);
    }
}

<?php

namespace Tests\Feature\Models;

use App\Models\NotificationSkip;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationSkipModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_casts_取得した場合_収集日が日付になること(): void
    {
        $skip = NotificationSkip::factory()->create(['collection_date' => '2026-01-07'])->fresh();

        $this->assertSame('2026-01-07', $skip->collection_date->toDateString());
    }

    public function test_collectionDate_同じ日に2件登録した場合_DBが拒否すること(): void
    {
        NotificationSkip::factory()->create(['collection_date' => '2026-01-06']);

        $this->expectException(QueryException::class);

        NotificationSkip::factory()->create(['collection_date' => '2026-01-06']);
    }

    public function test_collectionDate_収集日でない場合_DBが拒否すること(): void
    {
        $this->expectException(QueryException::class);

        NotificationSkip::factory()->create(['collection_date' => '2026-01-08']);
    }

    public function test_factory_複数件をまとめて作成した場合_日付が重複しないこと(): void
    {
        $skips = NotificationSkip::factory()->count(3)->create();

        $this->assertCount(3, $skips->pluck('collection_date')->map->toDateString()->unique());
    }
}

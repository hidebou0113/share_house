<?php

namespace Tests\Unit\Enums;

use App\Enums\GarbageType;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GarbageTypeTest extends TestCase
{
    /**
     * @return array<string, array{string, ?GarbageType}>
     */
    public static function datesInOneWeek(): array
    {
        return [
            '月曜' => ['2026-01-05', null],
            '火曜' => ['2026-01-06', GarbageType::Burnable],
            '水曜' => ['2026-01-07', GarbageType::Plastic],
            '木曜' => ['2026-01-08', null],
            '金曜' => ['2026-01-09', GarbageType::Burnable],
            '土曜' => ['2026-01-10', null],
            '日曜' => ['2026-01-11', null],
        ];
    }

    #[DataProvider('datesInOneWeek')]
    public function test_collectedOn_曜日ごとの場合_その曜日のゴミの種類を返すこと(string $date, ?GarbageType $expected): void
    {
        $this->assertSame($expected, GarbageType::collectedOn(CarbonImmutable::parse($date, 'Asia/Tokyo')));
    }

    public function test_label_燃えるゴミの場合_日本語の名前を返すこと(): void
    {
        $this->assertSame('燃えるゴミ', GarbageType::Burnable->label());
    }

    public function test_label_プラスチックの日の場合_出せるものを並べた名前を返すこと(): void
    {
        $this->assertSame('プラ・ペット・缶・瓶・ダンボール', GarbageType::Plastic->label());
    }
}

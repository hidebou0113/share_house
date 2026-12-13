<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SpaPageTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function spaPaths(): array
    {
        return [
            'トップ' => ['/'],
            'ログイン' => ['/login'],
            '住人のホーム' => ['/resident'],
            '住人の下の階層' => ['/resident/schedule'],
            '管理者のホーム' => ['/admin'],
            '管理者の深い階層' => ['/admin/residents/1'],
            'LINEの連携' => ['/line/link?linkToken=abc'],
        ];
    }

    #[DataProvider('spaPaths')]
    public function test_get_Reactに任せるパスの場合_Reactの描画先を含むBladeを返すこと(string $path): void
    {
        $this->get($path)
            ->assertOk()
            ->assertViewIs('app')
            ->assertSee('id="app"', false);
    }

    public function test_get_Reactに任せないパスの場合_404を返すこと(): void
    {
        $this->get('/unknown')->assertNotFound();
    }
}

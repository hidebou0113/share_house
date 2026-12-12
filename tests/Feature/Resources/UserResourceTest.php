<?php

namespace Tests\Feature\Resources;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    public function test_toArray_管理者の場合_入居日と退去日をnullで返すこと(): void
    {
        $user = User::factory()->admin()->make();

        $data = UserResource::make($user)->toArray(Request::create('/api/me'));

        $this->assertSame('admin', $data['role']);
        $this->assertNull($data['move_in_date']);
        $this->assertNull($data['move_out_date']);
    }

    public function test_toArray_住人の場合_入居日と退去日を日付の文字列で返すこと(): void
    {
        $user = User::factory()->make([
            'move_in_date' => '2026-01-05',
            'move_out_date' => '2026-03-31',
        ]);

        $data = UserResource::make($user)->toArray(Request::create('/api/me'));

        $this->assertSame('resident', $data['role']);
        $this->assertSame('2026-01-05', $data['move_in_date']);
        $this->assertSame('2026-03-31', $data['move_out_date']);
    }
}

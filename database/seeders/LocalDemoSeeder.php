<?php

namespace Database\Seeders;

use App\Enums\GarbageType;
use App\Enums\UserRole;
use App\Models\NotificationSkip;
use App\Models\User;
use App\Support\DutyRotation;
use App\Support\JapanClock;
use App\Support\RotationMembershipService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Accounts and a running rotation for trying the application in a local browser.
 *
 * Run it explicitly with `db:seed --class=LocalDemoSeeder`. Every account shares a publicly known
 * password, so it refuses to run outside the local environment and is never called by DatabaseSeeder.
 */
class LocalDemoSeeder extends Seeder
{
    public const PASSWORD = 'local-demo-password-1';

    /**
     * Residents in rotation order: email local part, name, and whether a LINE account is linked.
     *
     * @var list<array{string, string, bool}>
     */
    private const RESIDENTS = [
        ['resident1', '住人1（LINE 連携済み）', true],
        ['resident2', '住人2（LINE 連携済み）', true],
        ['resident3', '住人3（LINE 未連携）', false],
        ['resident4', '住人4（LINE 未連携）', false],
    ];

    /**
     * Run the database seeds.
     */
    public function run(
        JapanClock $clock,
        RotationMembershipService $memberships,
        DutyRotation $rotation,
    ): void {
        if (! app()->environment('local')) {
            throw new RuntimeException('LocalDemoSeeder only runs when APP_ENV is local.');
        }

        if (User::query()->exists()) {
            throw new RuntimeException('Accounts already exist. Run `migrate:fresh` first to start from an empty database.');
        }

        $today = $clock->today();
        $currentWeek = $today->startOfWeek(CarbonInterface::MONDAY);

        $this->createOperator(UserRole::Master, 'master', 'マスター');
        $this->createOperator(UserRole::Admin, 'admin', '管理者');

        $residents = [];

        foreach (self::RESIDENTS as $index => [$localPart, $name, $lineLinked]) {
            $resident = $this->newUser(UserRole::Resident, $localPart, $name);
            $resident->move_in_date = $currentWeek->subMonths(3);
            // A fake ID in LINE's format: the screens show it as linked, but nothing can be sent to it.
            $resident->line_user_id = $lineLinked ? sprintf('U%032x', $index + 1) : null;
            $resident->save();

            $memberships->join($resident, $currentWeek);
            $residents[] = $resident;
        }

        $rotation->start($residents[0], $currentWeek);

        $skip = new NotificationSkip;
        $skip->collection_date = $this->firstCollectionDayOf($currentWeek->addWeek());
        $skip->reason = 'ローカル確認用の停止日';
        $skip->save();
    }

    private function createOperator(UserRole $role, string $localPart, string $name): void
    {
        $user = $this->newUser($role, $localPart, $name);
        $user->move_in_date = null;
        $user->save();
    }

    private function newUser(UserRole $role, string $localPart, string $name): User
    {
        $user = new User([
            'name' => $name,
            'email' => $localPart.'@example.test',
            'password' => self::PASSWORD,
        ]);
        $user->role = $role;
        $user->move_out_date = null;

        return $user;
    }

    private function firstCollectionDayOf(CarbonImmutable $weekStart): CarbonImmutable
    {
        $date = $weekStart;

        while (GarbageType::collectedOn($date) === null) {
            $date = $date->addDay();
        }

        return $date;
    }
}

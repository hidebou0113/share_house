<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DutyAssignmentException;
use App\Support\DutyRotation;
use App\Support\RotationBusyException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class RotationStartCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rotation:start
        {--week= : The Monday of the first week with a duty (YYYY-MM-DD)}
        {--user= : The email address of the resident on duty in that week}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Register the first week of the garbage duty rotation and its assignee';

    /**
     * Execute the console command.
     */
    public function handle(DutyRotation $rotation): int
    {
        $validator = Validator::make([
            'week' => (string) $this->option('week'),
            'user' => Str::lower(trim((string) $this->option('user'))),
        ], [
            'week' => ['required', 'date_format:Y-m-d'],
            'user' => ['required', 'email', 'exists:users,email'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $validated = $validator->validated();
        $user = User::query()->where('email', $validated['user'])->sole();

        try {
            $assignment = $rotation->start($user, CarbonImmutable::createFromFormat('!Y-m-d', $validated['week']));
        } catch (DutyAssignmentException|RotationBusyException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Started the rotation: %s is on duty in the week of %s.',
            $user->name,
            $assignment->week_start_date->toDateString(),
        ));

        return self::SUCCESS;
    }
}

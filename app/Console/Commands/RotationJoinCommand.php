<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\RotationBusyException;
use App\Support\RotationMembershipException;
use App\Support\RotationMembershipService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class RotationJoinCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rotation:join
        {email : The email address of the resident}
        {--week= : The Monday of the first week in the rotation (YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Add a resident to the end of the garbage duty rotation';

    /**
     * Execute the console command.
     */
    public function handle(RotationMembershipService $service): int
    {
        $validator = Validator::make([
            'email' => Str::lower(trim((string) $this->argument('email'))),
            'week' => (string) $this->option('week'),
        ], [
            'email' => ['required', 'email', 'exists:users,email'],
            'week' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $validated = $validator->validated();
        $user = User::query()->where('email', $validated['email'])->sole();

        try {
            $membership = $service->join($user, CarbonImmutable::createFromFormat('!Y-m-d', $validated['week']));
        } catch (RotationMembershipException|RotationBusyException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Joined the rotation at position %d from the week of %s.',
            $membership->position,
            $membership->starts_on->toDateString(),
        ));

        return self::SUCCESS;
    }
}

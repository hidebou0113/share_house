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

class RotationLeaveCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rotation:leave
        {email : The email address of the resident}
        {--date= : The move-out date, the last day in the house (YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Record a move-out date and end the resident\'s garbage duty rotation';

    /**
     * Execute the console command.
     */
    public function handle(RotationMembershipService $service): int
    {
        $validator = Validator::make([
            'email' => Str::lower(trim((string) $this->argument('email'))),
            'date' => (string) $this->option('date'),
        ], [
            'email' => ['required', 'email', 'exists:users,email'],
            'date' => ['required', 'date_format:Y-m-d'],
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
            $service->leave($user, CarbonImmutable::createFromFormat('!Y-m-d', $validated['date']));
        } catch (RotationMembershipException|RotationBusyException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Recorded the move-out and ended the rotation period.');

        return self::SUCCESS;
    }
}

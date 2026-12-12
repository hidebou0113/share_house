<?php

namespace App\Console\Commands;

use App\Enums\GarbageType;
use App\Models\NotificationSkip;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;

class DutySkipCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'duty:skip
        {date : The collection day on which no reminder is sent (YYYY-MM-DD)}
        {--reason= : Why the reminder is not sent, such as a holiday}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Stop the garbage duty reminder for one collection day';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $validator = Validator::make([
            'date' => (string) $this->argument('date'),
            'reason' => $this->option('reason'),
        ], [
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $validated = $validator->validated();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $validated['date']);

        if (GarbageType::collectedOn($date) === null) {
            $this->components->error('The date is not a collection day.');

            return self::FAILURE;
        }

        $skip = new NotificationSkip;
        $skip->collection_date = $date;
        $skip->reason = $validated['reason'] ?? null;

        try {
            $skip->save();
        } catch (UniqueConstraintViolationException) {
            $this->components->error('The reminder for that day is already stopped.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('The reminder for %s will not be sent.', $date->toDateString()));

        return self::SUCCESS;
    }
}

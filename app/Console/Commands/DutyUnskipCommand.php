<?php

namespace App\Console\Commands;

use App\Models\NotificationSkip;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class DutyUnskipCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'duty:unskip
        {date : The collection day whose reminder is sent again (YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send the garbage duty reminder again for a stopped collection day';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $validator = Validator::make([
            'date' => (string) $this->argument('date'),
        ], [
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $date = $validator->validated()['date'];
        $deleted = NotificationSkip::query()->where('collection_date', $date)->delete();

        if ($deleted === 0) {
            $this->components->error('The reminder for that day is not stopped.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('The reminder for %s will be sent again.', $date));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\LineAccountLinker;
use Illuminate\Console\Command;

class LineUnlinkMovedOutCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'line:unlink-moved-out';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Unlink the LINE accounts of residents whose move-out date has passed';

    /**
     * Execute the console command.
     */
    public function handle(LineAccountLinker $linker): int
    {
        $count = $linker->unlinkMovedOut();

        $this->components->info(sprintf('Unlinked %d LINE account(s) of moved-out residents.', $count));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Work\RunTurns;
use Illuminate\Console\Command;

final class CallForWorkforceRuns extends Command
{
    protected $signature = 'premier:workforce-turns';

    protected $description = 'Take up work of employees that is due once more, was left lying, or stands in the queue with nobody at it';

    public function handle(RunTurns $turns): int
    {
        $this->info($turns->goOver().' runs called for.');

        return self::SUCCESS;
    }
}

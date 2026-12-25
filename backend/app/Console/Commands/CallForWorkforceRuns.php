<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Rhythm\ScheduleTurns;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Domain\Workforce\Tower\HealthOfRunning;
use App\Domain\Workforce\Work\RunTurns;
use Illuminate\Console\Command;
use Throwable;

final class CallForWorkforceRuns extends Command
{
    protected $signature = 'premier:workforce-turns';

    protected $description = 'Give what a schedule or a change asks for, and take up work of employees that is due once more, was left lying, or stands in the queue with nobody at it';

    public function handle(RunTurns $turns, ScheduleTurns $schedules, Triggers $heard): int
    {
        // First what is due and what was heard, so that it stands in the queue with all the rest.
        foreach ([$schedules->goOver(...), $heard->goOver(...)] as $look) {
            try {
                $look();
            } catch (Throwable $broken) {
                report($broken);
            }
        }

        $this->info($turns->goOver().' runs called for.');
        HealthOfRunning::looked('premier:workforce-turns');

        return self::SUCCESS;
    }
}

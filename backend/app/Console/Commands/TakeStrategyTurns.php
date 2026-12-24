<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Officer\Pausing;
use App\Domain\Strategy\Officer\Rounds;
use App\Jobs\Strategy\TakeATurn;
use Illuminate\Console\Command;
use Throwable;

/**
 * Queue what the strategic center does by itself, for each company it is on for and not paused.
 *
 * It only chooses. Whether the center is still on is asked again by the job, and so is whether somebody else
 * already has the turn.
 */
final class TakeStrategyTurns extends Command
{
    protected $signature = 'premier:strategy-turns';

    protected $description = 'Queue the unattended work of the strategic center that is due';

    public function handle(Turns $turns, Rounds $rounds, Pausing $pausing): int
    {
        $queued = 0;

        foreach ($turns->companies() as $company) {
            // What is wrong with one company keeps no other from its turn.
            try {
                $pausing->endWhereItsDayHasCome((int) $company->id);
                $turns->tellOfSync($company);
                $queued += (int) TakeATurn::go((int) $company->id, $rounds->plan((int) $company->id));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($queued.' companies of the strategic center have work queued.');

        return self::SUCCESS;
    }
}

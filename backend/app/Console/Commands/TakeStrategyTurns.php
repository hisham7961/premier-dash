<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Strategy\Center\Turns;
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

    public function handle(Turns $turns): int
    {
        $queued = 0;

        foreach ($turns->companies() as $company) {
            // What is wrong with one company keeps no other from its turn.
            try {
                $turns->tellOfSync($company);

                foreach ($turns->due($company) as ['part' => $part, 'slot' => $slot]) {
                    TakeATurn::dispatch((int) $company->id, $part->name(), $slot, $part->queue());
                    $queued++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($queued.' turns of the strategic center queued.');

        return self::SUCCESS;
    }
}

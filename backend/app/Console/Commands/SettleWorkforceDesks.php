<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Office\Seats;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use Illuminate\Console\Command;

/** Brings the houses of the offices in line with who works there, where that failed or a day has come. */
final class SettleWorkforceDesks extends Command
{
    protected $signature = 'premier:workforce-desks';

    protected $description = 'Give everybody who works in an office a desk, where the registry changed and the house did not follow';

    public function handle(WorkforceSwitch $switch, Seats $seats): int
    {
        if ($switch->isOn()) {
            $this->info($seats->makeUp().' offices were brought up to date.');
        }

        return self::SUCCESS;
    }
}

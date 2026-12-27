<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Connect\Life\EndingRights;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use Illuminate\Console\Command;

/** Every hour: a right that will end is told in time, and an account whose right ended stops. */
final class LookAtRightsThatEnd extends Command
{
    protected $signature = 'premier:connect-rights';

    protected $description = 'Tell of rights that end soon and stop the accounts of those that ended';

    public function handle(EndingRights $rights, EnterpriseSwitch $switch): int
    {
        if ($switch->isOn()) {
            $done = $rights->work();
            $this->info("ended {$done['ended']}, ending {$done['ending']}");
        }

        return self::SUCCESS;
    }
}

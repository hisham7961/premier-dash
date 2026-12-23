<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\Recovery\Recoveries;
use App\Jobs\ExpireAccountRecovery;
use Illuminate\Console\Command;

/**
 * Find the account recoveries whose time is up, and queue the end of each.
 *
 * While one is open nobody can sign in to the account, so one that was forgotten is ended for its
 * holder. It ends them and does nothing else: there is no way to open or to finish one from here.
 */
final class ExpireAccountRecoveries extends Command
{
    protected $signature = 'premier:expire-account-recoveries {--dry-run : Count them and queue nothing}';

    protected $description = 'End the account recoveries nobody finished in time, so that the person can sign in as before';

    public function handle(Recoveries $recoveries): int
    {
        $due = $recoveries->due();

        if (! $this->option('dry-run')) {
            foreach ($due as $id) {
                ExpireAccountRecovery::dispatch($id);
            }
        }

        $this->info(sprintf($this->option('dry-run') ? '%d recoveries have run out.' : '%d recoveries queued to be ended.', count($due)));

        return self::SUCCESS;
    }
}

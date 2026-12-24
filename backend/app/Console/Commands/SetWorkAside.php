<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Platform\Restore\WaitingWork;
use App\Domain\Platform\Upgrade\WorkSetAside;
use Illuminate\Console\Command;

/**
 * The last thing this release does before an older one runs on its schema.
 *
 * Without `--write` it says what there is and changes nothing. `premier:upgrade` brings the work back, and
 * needs no word for it.
 */
final class SetWorkAside extends Command
{
    public const DONE = 'platform_installation.work_set_aside';

    protected $signature = 'premier:before-older-release {--write : Set it aside. Without this nothing is changed}';

    protected $description = 'Set aside the pieces of work an older release cannot open, until this one comes back';

    public function handle(WorkSetAside $work, WaitingWork $waiting, AuditLogger $audit): int
    {
        if ($this->option('write') !== true) {
            $this->line("Pieces of work about something the older release does not have: {$work->found()}.");
            $this->info('Nothing was changed. Run it again with --write to set them aside.');

            return self::SUCCESS;
        }

        if ($waiting->workersAreRunning()) {
            $this->error('The workers are running and may give out more of it. Stop them first. Nothing was changed.');

            return self::FAILURE;
        }

        $count = $work->setAside();

        if ($count > 0) {
            $audit->log(self::DONE, context: ['tasks' => $count]);
        }

        $this->info("Set aside: {$count}. The older release can be started. premier:upgrade brings them back when this one returns.");

        return self::SUCCESS;
    }
}

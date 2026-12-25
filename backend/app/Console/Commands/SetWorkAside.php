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

    protected $signature = 'premier:before-older-release {--to=v5 : Which release comes back: v5 or v4} {--write : Set it aside. Without this nothing is changed}';

    protected $description = 'Set aside the pieces of work an older release cannot open, until this one comes back';

    public function handle(WorkSetAside $work, WaitingWork $waiting, AuditLogger $audit): int
    {
        $to = (string) $this->option('to');

        if (! in_array($to, [WorkSetAside::TO_V5, WorkSetAside::TO_V4], true)) {
            $this->error('Say which release comes back: --to=v5 or --to=v4. Nothing was changed.');

            return self::INVALID;
        }

        if ($this->option('write') !== true) {
            $this->line("Pieces of work about something the older release does not have: {$work->found($to)}.");
            $this->line("Pieces of its own work an AI employee has, which go to the person who answers for them: {$work->handedOver($to)}.");
            $this->info('Nothing was changed. Run it again with --write to set them aside.');

            return self::SUCCESS;
        }

        if ($waiting->workersAreRunning()) {
            $this->error('The workers are running and may give out more of it. Stop them first. Nothing was changed.');

            return self::FAILURE;
        }

        $handed = $work->handedOver($to);
        $count = $work->setAside($to);

        if ($count + $handed > 0) {
            $audit->log(self::DONE, context: ['tasks' => $count, 'handed_to_a_person' => $handed, 'to' => $to]);
        }

        $this->info("Set aside: {$count}. The older release can be started. premier:upgrade brings them back when this one returns.");

        return self::SUCCESS;
    }
}

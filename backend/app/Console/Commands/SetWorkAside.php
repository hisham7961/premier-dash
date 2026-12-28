<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Platform\Restore\KeptInRedis;
use App\Domain\Platform\Restore\WaitingWork;
use App\Domain\Platform\Upgrade\JobsSetAside;
use App\Domain\Platform\Upgrade\WordsOfThisRelease;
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

    protected $signature = 'premier:before-older-release {--to=v6 : Which release comes back: v6, v5 or v4} {--write : Set it aside. Without this nothing is changed}';

    protected $description = 'Set aside what an older release has no word for, until this one comes back';

    public function handle(WorkSetAside $work, JobsSetAside $jobs, WaitingWork $waiting, KeptInRedis $kept, AuditLogger $audit): int
    {
        $to = (string) $this->option('to');

        if (! in_array($to, [WorkSetAside::TO_V6, WorkSetAside::TO_V5, WorkSetAside::TO_V4], true)) {
            $this->error('Say which release comes back: --to=v6, --to=v5 or --to=v4. Nothing was changed.');

            return self::INVALID;
        }

        if ($this->option('write') !== true) {
            $this->line("Pieces of work about something the older release does not have: {$work->found($to)}.");
            $this->line("Pieces of its own work an AI employee has, which go to the person who answers for them: {$work->handedOver($to)}.");
            $this->told($work->counts($to), $jobs->found($to));
            $this->info('Nothing was changed. Run it again with --write to set them aside.');

            return self::SUCCESS;
        }

        if ($waiting->workersAreRunning()) {
            $this->error('The workers are running and may give out more of it. Stop them first. Nothing was changed.');

            return self::FAILURE;
        }

        $handed = $work->handedOver($to);
        $moved = $work->setAside($to);
        $waited = $jobs->setAside($to);
        $count = $moved['tasks'];

        if (array_sum($moved) + $handed + $waited > 0) {
            $audit->log(self::DONE, context: ['tasks' => $count, 'handed_to_a_person' => $handed, 'to' => $to, 'records' => array_filter($moved), 'jobs' => $waited]);
        }

        // Answers that were kept may hold what the older release cannot read.
        $kept->emptyCache();
        $this->info("Set aside: {$count}. The older release can be started. premier:upgrade brings them back when this one returns.");
        $this->told($moved, $waited);

        return self::SUCCESS;
    }

    /** @param  array<string, int>  $counts */
    private function told(array $counts, int $jobs): void
    {
        foreach (array_filter(array_diff_key($counts, ['tasks' => true])) as $table => $count) {
            $this->line(sprintf('  %-44s %d', WordsOfThisRelease::called()[$table], $count));
        }

        $jobs > 0 && $this->line(sprintf('  %-44s %d', 'jobs in the lanes', $jobs));
    }
}

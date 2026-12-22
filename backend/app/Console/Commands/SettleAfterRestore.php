<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Platform\Restore\CutOffWork;
use App\Domain\Platform\Restore\KeptInRedis;
use App\Domain\Platform\Restore\NamedFiles;
use App\Domain\Platform\Restore\WaitingWork;
use App\Models\DeviceToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Put away what belongs to the database that a restore replaced.
 *
 * Without `--write` it says what there is and changes nothing. The workers have to be stopped, and
 * everybody signs in again afterwards: a session or a telephone that was signed out after the backup
 * was taken would otherwise be signed in again, because the backup does not know that it was.
 */
final class SettleAfterRestore extends Command
{
    public const DONE = 'platform_installation.settled_after_restore';

    protected $signature = 'premier:after-restore {--write : Put it away. Without this nothing is changed}';

    protected $description = 'Put away queued work, held places and sign-ins that belong to the database a restore replaced';

    public function handle(WaitingWork $waiting, KeptInRedis $kept, CutOffWork $cutOff, NamedFiles $files, AuditLogger $audit): int
    {
        $write = $this->option('write') === true;

        if ($write && $waiting->workersAreRunning()) {
            $this->error('The workers are running, with work of the old database in their hands. Stop them first. Nothing was changed.');

            return self::FAILURE;
        }

        // The work before the places it holds, or a place let go is taken again by what is left.
        $lanes = $write ? $waiting->clear() : $waiting->lanes();
        $places = $kept->places();
        $let = $write ? $kept->letGo() : array_sum($places);
        $sessions = $write ? $kept->endSessions() : $kept->sessions();
        $phones = $write ? DB::table('personal_access_tokens')->delete() : DB::table('personal_access_tokens')->count();
        $toNotify = DeviceToken::query()->whereNull('revoked_at');
        $devices = $write ? $toNotify->update(['revoked_at' => now()]) : $toNotify->count();
        $stopped = $write ? $cutOff->close() : $cutOff->counts();

        $this->section($write ? 'Waiting work, thrown away' : 'Waiting work', $lanes);
        $this->section($write ? 'Held places, let go' : 'Held places', $places);
        $this->section($write ? 'Signed out' : 'Signed in', ['in a browser' => $sessions, 'on a telephone' => $phones, 'telephones that get notices' => $devices]);
        $this->section($write ? 'Under way when the backup was taken, closed' : 'Under way when the backup was taken', $stopped);

        $found = $files->counts();
        $this->line(sprintf('Stored files: %d named, %d of them missing.', $found['named'], $found['missing']));

        if ($found['missing'] > 0) {
            $this->warn('Each of those reads as missing where it is opened. They come back from a backup that has them, with scripts/restore.sh.');
        }

        if (($failed = DB::table('failed_jobs')->count()) > 0) {
            $this->line("Failed work kept from before the backup: {$failed}. It is not run again unless somebody asks for it; php artisan queue:flush forgets it.");
        }

        $this->newLine();

        if (! $write) {
            $this->info('Nothing was changed. Run it again with --write to put all of it away.');

            return self::SUCCESS;
        }

        $kept->emptyCache();
        $audit->log(self::DONE, context: [
            'jobs' => array_sum($lanes), 'places' => $let, 'sessions' => $sessions, 'tokens' => $phones,
            'devices' => $devices, 'closed' => array_sum($stopped), 'files_missing' => $found['missing'],
        ]);

        $this->info('Done, and every kept answer was forgotten. Everybody signs in again.');

        return self::SUCCESS;
    }

    /** @param  array<string, int>  $counts */
    private function section(string $title, array $counts): void
    {
        $this->line($title);

        foreach ($counts as $what => $count) {
            $this->line(sprintf('  %-38s %d', $what, $count));
        }
    }
}

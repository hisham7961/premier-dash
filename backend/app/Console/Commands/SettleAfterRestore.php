<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Platform\Restore\CutOffWork;
use App\Domain\Platform\Restore\KeptInRedis;
use App\Domain\Platform\Restore\NamedFiles;
use App\Domain\Platform\Restore\WaitingWork;
use App\Domain\Platform\Upgrade\ReleaseMigrations;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\ConnectStop;
use App\Models\DeviceToken;
use App\Models\WorkforceHold;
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

    public function handle(WaitingWork $waiting, KeptInRedis $kept, CutOffWork $cutOff, NamedFiles $files, AuditLogger $audit, ReleaseMigrations $migrations, WorkforceSwitch $workforce, OfficeContext $offices, EnterpriseSwitch $connected, LegalEntityContext $entities): int
    {
        $write = $this->option('write') === true;

        // A backup from before an upgrade brings its own schema, and this reads tables it does not have.
        if (($missing = count($migrations->pending())) > 0) {
            $this->error("This database is of an earlier release: {$missing} migrations of this one have not run on it. Nothing was changed.");
            $this->line('To stay on this release, run premier:upgrade first and then this again. To go back to the earlier release, docs/v7/PERFORMANCE_AND_MIGRATION.md has the order.');

            return self::FAILURE;
        }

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

        if ($workforce->isOn()) {
            $stops = $offices->upkeep(static fn (): int => WorkforceHold::query()->standing()->count());
            $this->warn("The AI workforce center is on, with {$stops} stops in force. Whatever was stopped, paused, retired or turned off after the backup was taken works again: look at its emergency page before the workers start.");
        }

        if ($connected->isOn()) {
            $stops = $this->stopsOfReading($entities);
            $this->warn("The connectivity center is on, with {$stops} stops in force. Whatever was stopped, turned off or ended there after the backup was taken reads again, with the key it had then: look at its page of accounts before the workers start.");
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

    /** In every company together. Only how many come out. */
    private function stopsOfReading(LegalEntityContext $entities): int
    {
        return $entities->runUnscoped(static fn (): int => ConnectStop::query()->standing()->count());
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

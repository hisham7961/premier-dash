<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Sync\MirrorRepair;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Illuminate\Console\Command;

/**
 * Look at what a reconciliation retired, and put one pass back.
 *
 * A reconciliation pass marks every mirrored record Odoo did not return. It is right when the
 * records were deleted and wrong when the *read* was narrowed instead, and the two look identical
 * from inside the synchroniser. `SyncRunner` now refuses a removal too large to believe without
 * authorisation; this is the other half — the way back when one got through, or when the owner
 * authorised one and then found the cause was a permission after all.
 *
 * Three things this command is careful about, because a repair command on a production mirror is
 * exactly where a careless tool does its damage:
 *
 *  - **It is a dry run unless told otherwise.** `--apply` is the whole difference between a report
 *    and a write, and the report and the write answer in the same words, so what you read is what
 *    would happen.
 *  - **It restores and never retires.** There is no option here that marks a record as gone or
 *    deletes one. The reverse direction belongs to a synchronisation, which has the source in front
 *    of it; this command does not.
 *  - **It names one pass.** Not a table, not a date range, not "everything since Tuesday" — one
 *    `removed_at` to the microsecond, which is one pass's own work. A repair that cannot be aimed
 *    is a repair nobody should run.
 *
 * It never contacts Odoo at all, so it cannot write there and does not need to be trusted not to.
 */
final class MirrorRepairCommand extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:mirror-repair
                            {--connection= : The Odoo account this is about (id or name)}
                            {--all : Every active Odoo account}
                            {--table= : Only this mirror table}
                            {--undo= : Restore the pass that retired records at this exact moment}
                            {--apply : Actually restore. Without it this reports and changes nothing}';

    protected $description = 'Report what a reconciliation retired from the local mirror, and restore one pass of it';

    public function handle(): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->runFor($connection));
        }

        return $worst;
    }

    private function runFor(OdooConnection $connection): int
    {
        $table = $this->option('table');
        $table = $table === null || $table === '' ? null : (string) $table;

        // Checked here rather than caught from the service, and the sentence is this command's own.
        // `MirrorRepair` throws for a table a reconciliation could never have retired rows in, which
        // from a console argument is a typo rather than a bug — and printing a thrown message is how
        // a credential in one reaches a terminal, which `ReadOnlyGuaranteeTest` exists to prevent.
        if ($table !== null && ! in_array($table, MirrorRepair::tables(), true)) {
            $this->error("'{$table}' is not a mirror table that records an absence, so a "
                .'reconciliation cannot have retired anything in it.');
            $this->newLine();
            $this->line('Repairable tables: <fg=cyan>'.implode(', ', MirrorRepair::tables()).'</>');

            return self::FAILURE;
        }

        return $this->option('undo') !== null && $this->option('undo') !== ''
            ? $this->undo($connection, $table, (string) $this->option('undo'))
            : $this->report($connection, $table);
    }

    /** What this connection's mirror currently holds as retired, and what refused to be. */
    private function report(OdooConnection $connection, ?string $table): int
    {
        $passes = MirrorRepair::passes($connection, $table);

        if ($passes === []) {
            $this->info('Nothing in this mirror is marked as gone from Odoo.');
        } else {
            $this->line('Retirement passes still held in the mirror, newest first:');
            $this->newLine();
            $this->table(
                ['table', 'marked at', 'records', 'companies', 'sync job'],
                array_map(static fn (array $pass): array => [
                    $pass['table'],
                    $pass['marked_at'],
                    (string) $pass['records'],
                    $pass['companies'] === null ? '—' : (string) $pass['companies'],
                    $pass['sync_job_id'] === null ? '—' : '#'.$pass['sync_job_id'],
                ], $passes),
            );
            $this->newLine();
            $this->line('To put one back: <fg=cyan>odoo:mirror-repair --connection='.$connection->id
                .' --table=<table> --undo="<marked at>"</> — add --apply to perform it.');
        }

        $this->reportRefusals($connection);

        return self::SUCCESS;
    }

    /**
     * What a pass declined to retire for want of authorisation, and nothing has settled since.
     *
     * Reported here rather than left in the log, because this is the command an owner runs when
     * figures look wrong, and "a pass wanted to retire 40,000 records and did not" is the most
     * useful sentence this command can say. The mirror still holds them and every figure still
     * counts them, so nothing is broken — but nobody has decided whether they should be. A later
     * whole pass of the same step that declined nothing has: either they went, or Odoo has them.
     */
    private function reportRefusals(OdooConnection $connection): void
    {
        $wholePasses = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('mode', 'reconcile')
            ->where('status', 'succeeded')
            ->whereNull('page_limit')
            ->selectRaw('max(id)')
            ->groupBy('step_key');

        $refused = SyncJob::query()
            ->whereIn('id', $wholePasses)
            ->where('records_removal_refused', '>', 0)
            ->orderByDesc('started_at')
            ->limit(10)
            ->get(['id', 'step_key', 'started_at', 'records_removal_refused']);

        if ($refused->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->warn('Passes that declined to retire records, because the removal was too large to '
            .'believe without authorisation. The mirror still holds them.');
        $this->newLine();
        $this->table(
            ['sync job', 'step', 'started at', 'would have retired'],
            $refused->map(static fn (SyncJob $job): array => [
                '#'.$job->id,
                (string) $job->step_key,
                (string) $job->started_at,
                (string) $job->records_removal_refused,
            ])->all(),
        );
        $this->newLine();
        $this->line('If those records really are gone from Odoo, authorise that removal with '
            .'<fg=cyan>odoo:sync --connection='.$connection->id.' --step=<step> --mode=reconcile '
            .'--allow-large-removal --at-most=<would have retired></>.');
    }

    private function undo(OdooConnection $connection, ?string $table, string $markedAt): int
    {
        if ($table === null) {
            $this->error('Which table? A moment in time names one pass per table, and restoring '
                .'every table that happens to share it is not a repair anybody asked for. '
                .'Pass --table=<table>.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $result = MirrorRepair::undo($connection, $table, $markedAt, $apply);

        if ($result['records'] === 0) {
            $this->warn('No record in '.$result['table'].' was retired at exactly '.$markedAt
                .' on this connection. Run without --undo to see the passes this mirror holds.');

            // Nothing was put back, which is not what was asked for.
            return self::FAILURE;
        }

        $this->info(($apply ? 'Restored ' : 'Would restore ').$result['records'].' record'
            .($result['records'] === 1 ? '' : 's').' in '.$result['table']
            .' retired at '.$markedAt.'.');

        if (! $apply) {
            $this->line('Nothing was changed. Add <fg=cyan>--apply</> to perform it.');
        } else {
            $this->line('Those records count towards every figure again. A later reconciliation '
                .'will retire them once more if Odoo still does not return them.');
        }

        return self::SUCCESS;
    }
}

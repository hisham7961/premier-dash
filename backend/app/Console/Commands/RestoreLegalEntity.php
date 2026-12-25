<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legal\Restore\EntityRestore;
use App\Domain\Legal\Restore\RestoredCopy;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Put back what one legal entity has lost, from a backup restored beside the database in use, and
 * leave every other company exactly as it is.
 *
 * `docs/RUNBOOK.md` has the whole procedure. Without `--write` it does the work and undoes it, so
 * what it prints is what would happen.
 */
final class RestoreLegalEntity extends Command
{
    protected $signature = 'premier:restore-legal-entity
        {entity : The number of the legal entity}
        {--from= : The database the backup was restored into}
        {--schema=public : The schema it is in there}
        {--files= : The folder the stored files were restored into}
        {--by= : The owner who answers for it, by the name they sign in with}
        {--write : Put it back. Without this, nothing is changed}';

    protected $description = 'Put back the records one legal entity has lost, from a restored backup, without touching any other';

    public function handle(EntityRestore $restore): int
    {
        $write = (bool) $this->option('write');
        $by = $this->option('by') === null ? null : User::findBySignInIdentifier((string) $this->option('by'));

        if ($write && ! $by?->actsAsOwner()) {
            $this->error('Name the owner who answers for this with --by. Nothing was changed.');

            return self::INVALID;
        }

        $copy = blank($this->option('from')) ? null : RestoredCopy::in((string) $this->option('from'), (string) $this->option('schema'));

        if ($copy === null) {
            $this->error('Name the database the backup was restored into with --from. It cannot be the one in use.');

            return self::INVALID;
        }

        $report = $restore->run($copy, (int) $this->argument('entity'), $write, $by, $this->option('files') ?: null);

        $this->table(['Table', 'In the copy', 'Here already', $write ? 'Put back' : 'Would be put back', 'Left out'], array_map(
            static fn (string $table, array $rows): array => [$table, ...array_values($rows)],
            array_keys($tables = array_filter($report->tables, static fn (array $rows): bool => $rows['in_the_copy'] > 0)),
            $tables,
        ));

        foreach ($report->notes as $note => $rows) {
            $this->line("{$note} ({$rows})");
        }

        foreach (EntityRestore::LEFT_ALONE as $table => $why) {
            $this->line("{$table}: not taken from the copy; {$why}");
        }

        if ($report->refused !== []) {
            array_map($this->error(...), $report->refused);
            $this->error('Nothing was changed.');

            return self::FAILURE;
        }

        $files = $report->files;
        $this->line(sprintf(
            'Files: %d named by its records, %d here already, %d %s, %d missing, %d that were not the file recorded and were taken away again.',
            $files['named'], $files['here_already'], $files['copied'], $write ? 'copied' : 'to copy', $files['missing'], $files['not_the_file_recorded'],
        ));
        $this->info($write
            ? $report->total('put_back').' row(s) put back. Match its companies and give people access again before anybody opens it.'
            : $report->total('put_back').' row(s) would be put back. Nothing was changed.');

        return self::SUCCESS;
    }
}

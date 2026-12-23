<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Platform\UnsealedFiles;
use Illuminate\Console\Command;

/**
 * Seal the files that were stored before everything stored was sealed.
 *
 * Everything new is sealed without this. It is run once after the upgrade that brought it, and can be
 * run again at any time: what is done already is not done twice. `docs/RUNBOOK.md` has the steps.
 */
final class SealFiles extends Command
{
    public const DONE = 'platform_files.sealed';

    protected $signature = 'premier:seal-files {--check : Only say how many are left, and change nothing}';

    protected $description = 'Encrypt the stored files that are from before every stored file was encrypted';

    public function handle(UnsealedFiles $files, AuditLogger $audit): int
    {
        if ($this->option('check')) {
            [$left, $unnamed] = [$files->left(), $files->inNoRecord(false)];
            $this->line("Not encrypted: {$left} files on record, and {$unnamed} that no record names.");

            if ($left + $unnamed > 0) {
                $this->warn('Take a backup, and then run this without --check.');

                return self::FAILURE;
            }

            $this->info('Every stored file is encrypted.');

            return self::SUCCESS;
        }

        $became = $files->seal();
        $unnamed = $files->inNoRecord(true);

        $this->table(
            ['Encrypted', 'Encrypted, in no record', 'Not on the disk', 'Not the file on record', 'Could not be written'],
            [[$became[UnsealedFiles::SEALED], $unnamed, $became[UnsealedFiles::MISSING], $became[UnsealedFiles::CHANGED], $became[UnsealedFiles::UNWRITTEN]]],
        );

        if (array_sum($became) + $unnamed > 0) {
            $audit->log(self::DONE, context: [
                'encrypted' => $became[UnsealedFiles::SEALED],
                'encrypted_in_no_record' => $unnamed,
                'not_on_the_disk' => $became[UnsealedFiles::MISSING],
                'not_the_file_on_record' => $became[UnsealedFiles::CHANGED],
                'could_not_be_written' => $became[UnsealedFiles::UNWRITTEN],
            ]);
        }

        if ($became[UnsealedFiles::CHANGED] + $became[UnsealedFiles::UNWRITTEN] > 0) {
            $this->error('Some were left as they are. One that is not the file on record was changed on the disk, and nobody is given it. One that could not be written needs room on the disk: run this again when there is some.');

            return self::FAILURE;
        }

        $this->info('Every stored file is encrypted.');

        return self::SUCCESS;
    }
}

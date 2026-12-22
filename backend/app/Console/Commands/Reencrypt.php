<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Platform\EncryptedAtRest;
use Illuminate\Console\Command;

/**
 * Encrypt again, with the key in use, whatever was stored under an older one.
 *
 * The last step of replacing `APP_KEY`, and the one after which the old key can be taken off the
 * server. `docs/RUNBOOK.md` has the whole procedure.
 */
final class Reencrypt extends Command
{
    public const DONE = 'platform_encryption.renewed';

    protected $signature = 'premier:reencrypt {--check : Only say what is under which key, and change nothing}';

    protected $description = 'Encrypt again, with the key in use, whatever was stored under an older key';

    public function handle(EncryptedAtRest $stored, AuditLogger $audit): int
    {
        $write = ! $this->option('check');
        $found = $stored->run($write);
        $total = static fn (string $outcome): int => array_sum(array_column($found, $outcome));

        $this->table(
            ['Table', 'Under the key in use', $write ? 'Encrypted again' : 'Under an older key', 'Opened by no key', 'Could not be written'],
            array_map(
                static fn (string $table, array $counts): array => [$table, ...array_values($counts)],
                array_keys($some = array_filter($found, static fn (array $counts): bool => array_sum($counts) > 0)),
                $some,
            ),
        );

        $older = $total(EncryptedAtRest::OLDER);
        $unopened = $total(EncryptedAtRest::UNREADABLE);
        $unwritten = $total(EncryptedAtRest::UNWRITTEN);
        $kept = 0;

        foreach ($stored->keptAsWritten() as $table => $counts) {
            $kept += $counts[EncryptedAtRest::OLDER];

            if ($counts[EncryptedAtRest::OLDER] > 0) {
                $this->line("{$table}: {$counts[EncryptedAtRest::OLDER]} stay under an older key, because what was decided is never changed. Without that key the decisions stand, and can no longer be worked out again.");
            }
        }

        if ($write && $older + $unopened + $unwritten > 0) {
            $audit->log(self::DONE, context: [
                'encrypted_again' => $older,
                'opened_by_no_key' => $unopened,
                'could_not_be_written' => $unwritten,
                'kept_as_written' => $kept,
            ]);
        }

        if ($unopened + $unwritten > 0) {
            $this->error(($unopened + $unwritten).' could not be brought under the key in use and were left as they are. Keep the older keys listed until you know why.');

            return self::FAILURE;
        }

        if (! $write && $older > 0) {
            $this->warn("{$older} are still under an older key. Run this without --check before that key is taken away.");

            return self::FAILURE;
        }

        $this->info('Everything stored encrypted is under the key in use.');

        return self::SUCCESS;
    }
}

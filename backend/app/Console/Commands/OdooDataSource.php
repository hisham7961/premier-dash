<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Sync\DataSource;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

/**
 * Reports where the mirrored data came from. Read-only: it changes nothing, locally or in Odoo.
 *
 * After a switch from the demo provider to a live Odoo without clearing the mirror, demo rows
 * whose ids the live Odoo never returned stay in the tables. This command counts, per table,
 * the rows no live read has confirmed since the connection went live, so the owner can decide
 * — with a backup in hand — whether to rebuild the mirror. It never deletes anything itself.
 */
class OdooDataSource extends Command
{
    protected $signature = 'odoo:data-source {--json : Output machine-readable JSON}';

    protected $description = 'Report whether the mirror holds demo data, live data, or a mixture (read-only)';

    public function handle(): int
    {
        $connections = OdooConnection::activeConnections();

        if ($connections->isEmpty()) {
            $this->error('No active Odoo connection.');

            return self::FAILURE;
        }

        $source = DataSource::describe();

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'source' => $source,
                'unconfirmed_rows' => $connections
                    ->mapWithKeys(fn (OdooConnection $c): array => [
                        $c->id => $c->isMock() ? [] : DataSource::residue($c),
                    ])->all(),
            ], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        // The whole mirror first, then each account, because the badge on screen is the
        // folded answer and an owner reading this needs to see which account made it that.
        $this->info('Mirror: '.$source['state'].' (provider '.($source['provider'] ?? 'none').')');
        $this->newLine();

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $worst = max($worst, $this->reportOne(
                $connection,
                collect($source['connections'])->firstWhere('id', $connection->id)
                    ?? ['state' => 'unknown', 'live_since' => null],
            ));
        }

        return $worst;
    }

    /**
     * @param  array{state:string, live_since:?string}  $source  this account's own entry from the folded answer
     */
    private function reportOne(OdooConnection $connection, array $source): int
    {

        $residue = $connection->isMock() ? [] : DataSource::residue($connection);
        $total = array_sum($residue);

        $this->info("Connection #{$connection->id}: {$connection->name} — provider {$connection->provider}");
        $this->line('State: '.$source['state'].($source['live_since'] !== null ? " (live since {$source['live_since']})" : ''));

        if ($connection->isMock()) {
            $this->warn('This connection serves the DEMO dataset. Nothing shown is real.');
            $this->newLine();

            return self::SUCCESS;
        }

        if ($source['live_since'] === null) {
            $this->warn('No record of when this connection went live, so leftovers cannot be dated. Nothing to compare against.');
            $this->newLine();

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($residue as $table => $count) {
            if ($count > 0) {
                $rows[] = [$table, number_format($count)];
            }
        }

        if ($rows === []) {
            $this->info('Every mirrored row has been confirmed by the live Odoo since it went live. No demo leftovers.');
            $this->newLine();

            return self::SUCCESS;
        }

        $this->table(['Table', 'Rows not confirmed by live Odoo'], $rows);
        $this->newLine();
        $this->warn("{$total} row(s) were last written before the connection went live and have not been read from the live Odoo since.");
        $this->line('They are either demo records or records the live sync has not reached yet (for example, a model that failed).');
        $this->line('Run the failed-model retry first. If rows remain, see DEPLOYMENT.md, "Demo leftovers after going live",');
        $this->line('for the backed-up, owner-authorised rebuild. This command has changed nothing.');
        $this->newLine();

        return self::SUCCESS;
    }
}

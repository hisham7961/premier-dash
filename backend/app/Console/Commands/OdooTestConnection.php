<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\KeyLife;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\SyncFailure;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

/**
 * The owner-authorised connection test.
 *
 * Nothing in the platform opens a socket to the real Odoo server on its own. This command
 * (and its admin-panel equivalent) is the only place a live connection is attempted, and it
 * only ever reads.
 */
class OdooTestConnection extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:test-connection
                            {--connection= : The Odoo account to test (id or name)}
                            {--all : Test every active Odoo account}';

    protected $description = 'Test the Odoo connection (read-only) and record its health';

    public function handle(AccountCheck $check): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->runFor($check, $connection));
        }

        return $worst;
    }

    /**
     * The command's work, for ONE named account.
     */
    private function runFor(AccountCheck $check, OdooConnection $connection): int
    {
        $this->line("Endpoint:  {$connection->base_url}");
        $this->line('Protocol:  '.$connection->protocol);
        $this->line('Database:  '.($connection->database_name ?: '(not sent)'));
        $this->line('API key:   '.($connection->api_key_last_four ? "…{$connection->api_key_last_four}" : 'none installed'));
        $this->newLine();

        ['ladder' => $ladder, 'result' => $result, 'demo' => $demo, 'moved_from' => $movedFrom] = $check->run($connection);

        if ($demo) {
            $this->warn(__('odoo.test.answered_by_the_demo', [], 'en'));
        }

        if ($movedFrom !== null) {
            $this->warn(__('odoo.test.moved', ['from' => OdooProtocol::NAMES[$movedFrom], 'to' => OdooProtocol::NAMES[$connection->protocol]], 'en'));
        }

        $this->table(['Asked', 'Answer', 'Said'], array_map(static fn (array $rung): array => [
            $rung['title']['en'].($rung['required'] ? '' : ' (not required)'),
            match ($rung['state']) {
                CapabilityLadder::PASSED => 'yes',
                CapabilityLadder::FAILED => 'NO',
                default => 'not asked',
            },
            wordwrap((string) $rung['detail'], 90),
        ], $ladder->toArray()));

        if (! $ladder->verified()) {
            $failure = SyncFailure::describe($ladder->category());
            $this->error($result === null ? 'Connection failed.' : 'Connected, and not everything a synchronisation needs may be read.');

            if ($ladder->category() !== null) {
                $this->line($failure['title']['en'].'. '.wordwrap($failure['fix']['en'], 100));
            }

            return self::FAILURE;
        }

        $this->info('Connected.');

        if ($connection->server_series !== null) {
            $this->line('Server version: '.$connection->server_series);
        }

        if (($end = KeyLife::endsAt($connection)) !== null) {
            $this->line('API key expires in '.KeyLife::daysLeft($connection).' day(s) — '.$end->toDateString());
        }

        if (AccountCheck::progress($connection) === AccountCheck::READING) {
            $this->line(__('odoo.test.reading', [], 'en').' Queued for a worker; php artisan odoo:status says when it is done.');
        }

        return self::SUCCESS;
    }
}

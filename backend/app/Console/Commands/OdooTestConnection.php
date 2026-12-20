<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\ProviderFactory;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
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

    public function handle(ProviderFactory $providers): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->runFor($providers->for($connection), $connection));
        }

        return $worst;
    }

    /**
     * The command's work, for ONE named account.
     */
    private function runFor(OdooProvider $provider, OdooConnection $connection): int
    {
        $this->line("Provider:  {$provider->name()}");
        $this->line("Endpoint:  {$connection->base_url}");
        $this->line('Database:  '.($connection->database_name ?: '(not sent)'));
        $this->line('API key:   '.($connection->api_key_last_four ? "…{$connection->api_key_last_four}" : 'none installed'));
        $this->newLine();

        $result = $provider->testConnection();

        $connection->forceFill([
            'last_health_check_at' => CarbonImmutable::now(),
            'health_state' => $result['ok'] ? 'healthy' : 'down',
            'last_error' => $result['ok'] ? null : $result['message'],
            'version_info' => $result['version'],
        ])->save();

        if (! $result['ok']) {
            $this->error('Connection failed: '.$result['message']);

            return self::FAILURE;
        }

        $this->info('Connected.');

        if ($result['version'] !== null) {
            $this->line('Server version: '.($result['version']['server_version'] ?? 'unknown'));
        }

        if ($result['database'] !== null) {
            $this->line('Database: '.$result['database']);
        }

        if ($result['user'] !== null) {
            $this->line('Authenticated as: '.($result['user']['name'] ?? '?').' (uid '.($result['user']['id'] ?? '?').')');
        }

        if ($connection->api_key_expires_at !== null) {
            $days = $connection->keyDaysRemaining();
            $this->line("API key expires in {$days} day(s) — ".$connection->api_key_expires_at->toDateString());
        }

        $this->newLine();

        if ($connection->verified_at === null) {
            $this->warn('This connection has NOT been verified as read-only. Run: php artisan odoo:verify-readonly --mark');
        }

        return self::SUCCESS;
    }
}

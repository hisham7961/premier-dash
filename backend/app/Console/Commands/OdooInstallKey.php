<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\SyncCursors;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Installs an Odoo API key on the connection.
 *
 * The key is never accepted as a command-line argument: arguments land in shell history and
 * in the process list. It is read from a hidden prompt, encrypted immediately, and only the
 * last four characters are kept in readable form.
 */
class OdooInstallKey extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:install-key
                            {--connection= : The Odoo account the key belongs to (id or name)}
                            {--expires= : The key\'s expiry date (YYYY-MM-DD). Odoo 19 keys last at most three months.}
                            {--activate-json2 : Also switch this connection from the mock provider to the live JSON-2 API}';

    protected $description = 'Install an Odoo API key (entered at a hidden prompt, never on the command line)';

    public function handle(): int
    {
        /** @var OdooConnection|null $connection */
        $connection = $this->selectedConnections()?->first();

        if ($connection === null) {
            return self::FAILURE;
        }

        $this->line("Connection: {$connection->name} — {$connection->base_url}");
        $this->line('Database:   '.($connection->database_name ?: '(not set)'));
        $this->newLine();

        $this->line('The key must belong to a DEDICATED read-only integration user, not to your own');
        $this->line('administrator account. Generate it in Odoo under: that user → Account Security →');
        $this->line('New API Key.');
        $this->newLine();

        $plain = (string) $this->secret('Paste the API key (input is hidden)');

        if (trim($plain) === '') {
            $this->error('No key entered. Nothing was changed.');

            return self::FAILURE;
        }

        $expires = null;

        if ($this->option('expires')) {
            try {
                $expires = CarbonImmutable::parse((string) $this->option('expires'))->endOfDay();
            } catch (\Throwable) {
                $this->error('Could not read --expires. Use YYYY-MM-DD.');

                return self::FAILURE;
            }

            if ($expires->isPast()) {
                $this->error('That expiry date has already passed.');

                return self::FAILURE;
            }

            $maxLifetime = (int) config('odoo.key_max_lifetime_days', 90);

            if (CarbonImmutable::now()->diffInDays($expires) > $maxLifetime) {
                $this->warn("That is more than {$maxLifetime} days away. Odoo 19 caps API key lifetime at three months — check the date shown in Odoo.");
            }
        }

        $connection->setApiKey($plain, $expires);
        // It may belong to another user of Odoo, who may see and do other things.
        AccountCheck::forget($connection);

        $goesLive = $this->option('activate-json2') && $connection->provider !== 'json2';

        if ($goesLive) {
            $connection->provider = 'json2';
        }

        $connection->save();

        if ($goesLive) {
            // A cursor from the demo data says everything up to that day was read. The first live run
            // would ask only for what has changed since, and report success.
            SyncCursors::reset($connection);
        }

        // Wipe our own copy as soon as it is stored.
        $plain = str_repeat("\0", strlen($plain));
        unset($plain);

        Log::channel('security')->info('odoo.api_key_installed', [
            'connection_id' => $connection->id,
            'last_four' => $connection->api_key_last_four,
            'expires_at' => $connection->api_key_expires_at?->toDateString(),
            'provider' => $connection->provider,
        ]);

        $this->newLine();
        $this->info("Key installed (…{$connection->api_key_last_four}), encrypted at rest.");
        $this->line('Expires: '.($connection->api_key_expires_at?->toDateString() ?? 'not recorded'));
        $this->line("Provider: {$connection->provider}");
        $this->newLine();
        $this->line('Nothing has been asked with this key yet. Next: php artisan odoo:test-connection --connection='.$connection->id);
        $this->line('Then: php artisan odoo:status --connection='.$connection->id.' says what is left before the first synchronisation.');

        return self::SUCCESS;
    }
}

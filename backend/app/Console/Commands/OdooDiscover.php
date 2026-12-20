<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Support\Redactor;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

/**
 * Probes the connected Odoo database: which models exist, which fields they expose, and
 * which of them the integration user can actually read.
 *
 * Everything the platform does afterwards is driven by this map. A feature whose model or
 * field is missing is disabled, not faked.
 */
class OdooDiscover extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:discover
                            {--connection= : The Odoo account to probe (id or name)}
                            {--all : Probe every active Odoo account}
                            {--json : Output machine-readable JSON}';

    protected $description = 'Discover which Odoo models and fields this database exposes to the integration user';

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
        $this->info("Probing {$connection->base_url} via the '{$provider->name()}' provider…");
        $this->newLine();

        $results = [];
        $required = (array) config('odoo.models.required', []);

        $discovery = new CapabilityDiscovery($provider, $connection);

        foreach (array_keys(ModelRegistry::all()) as $model) {
            $spec = ModelRegistry::get($model);
            $isRequired = in_array($model, $required, true);

            try {
                $capability = $discovery->discover($model);
            } catch (OdooException $e) {
                // Nothing is stored for a model Odoo could not be asked about: the previous
                // map, if any, stays as it was, and the sync step for it fails rather than
                // guessing.
                $results[] = [$model, $isRequired ? 'REQUIRED' : 'optional', 'error: '.$e->errorCode, '-', Redactor::string(mb_substr($e->getMessage(), 0, 80))];

                continue;
            }

            if (! $capability->available || ! $capability->readable) {
                $results[] = [$model, $isRequired ? 'REQUIRED' : 'optional', $capability->available ? 'not readable' : 'unavailable', '-', '-'];

                continue;
            }

            $fields = $capability->fields ?? [];
            $missingRequired = array_values(array_diff($spec['required'], array_keys($fields)));
            $missingOptional = array_values(array_diff($spec['optional'], array_keys($fields)));

            $results[] = [
                $model,
                $isRequired ? 'REQUIRED' : 'optional',
                $missingRequired === [] ? 'ok' : 'missing required: '.implode(', ', $missingRequired),
                count($fields),
                $missingOptional === [] ? '-' : implode(', ', array_slice($missingOptional, 0, 3)).(count($missingOptional) > 3 ? ' …' : ''),
            ];
        }

        if ($this->option('json')) {
            $this->line(json_encode($results, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(['Odoo model', 'Need', 'Status', 'Fields', 'Missing optional fields'], $results);

        $broken = array_filter($results, fn (array $r) => $r[1] === 'REQUIRED' && $r[2] !== 'ok');

        if ($broken !== []) {
            $this->newLine();
            $this->error(count($broken).' required model(s) are unavailable or incomplete. '
                .'Check the integration user\'s access rights before enabling production sync.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All required models are readable.');

        return self::SUCCESS;
    }
}

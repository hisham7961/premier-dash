<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Support\Redactor;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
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
    protected $signature = 'odoo:discover {--json : Output machine-readable JSON}';

    protected $description = 'Discover which Odoo models and fields this database exposes to the integration user';

    public function handle(OdooProvider $provider, OdooConnection $connection): int
    {
        $this->info("Probing {$connection->base_url} via the '{$provider->name()}' provider…");
        $this->newLine();

        $results = [];
        $required = (array) config('odoo.models.required', []);

        foreach (array_keys(ModelRegistry::all()) as $model) {
            $spec = ModelRegistry::get($model);
            $isRequired = in_array($model, $required, true);

            try {
                $available = $provider->modelIsAvailable($model);

                if (! $available) {
                    $this->storeCapability($connection, $model, false, false, [], $spec['required'], 'Model not available or not readable.');
                    $results[] = [$model, $isRequired ? 'REQUIRED' : 'optional', 'unavailable', '-', '-'];

                    continue;
                }

                $fields = $provider->fieldsGet($model);
                $missingRequired = array_values(array_diff($spec['required'], array_keys($fields)));
                $missingOptional = array_values(array_diff($spec['optional'], array_keys($fields)));

                $this->storeCapability(
                    $connection,
                    $model,
                    true,
                    true,
                    $fields,
                    [...$missingRequired, ...$missingOptional],
                    $missingRequired === [] ? null : 'Missing required fields: '.implode(', ', $missingRequired),
                );

                $results[] = [
                    $model,
                    $isRequired ? 'REQUIRED' : 'optional',
                    $missingRequired === [] ? 'ok' : 'incomplete',
                    count($fields),
                    $missingOptional === [] ? '-' : implode(', ', array_slice($missingOptional, 0, 3)).(count($missingOptional) > 3 ? ' …' : ''),
                ];
            } catch (OdooException $e) {
                $this->storeCapability(
                    $connection,
                    $model,
                    false,
                    false,
                    [],
                    $spec['required'],
                    Redactor::string($e->getMessage()),
                );
                $results[] = [$model, $isRequired ? 'REQUIRED' : 'optional', 'error: '.$e->errorCode, '-', '-'];
            }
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

    private function storeCapability(
        OdooConnection $connection,
        string $model,
        bool $available,
        bool $readable,
        array $fields,
        array $missing,
        ?string $notes,
    ): void {
        OdooCapability::updateOrCreate(
            ['odoo_connection_id' => $connection->id, 'model' => $model],
            [
                'available' => $available,
                'readable' => $readable,
                'fields' => $fields,
                'missing_fields' => array_values($missing),
                'notes' => $notes,
                'probed_at' => CarbonImmutable::now(),
            ],
        );
    }
}

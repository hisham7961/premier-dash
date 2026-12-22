<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Jobs\WatchLegalEntity;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queue one look at each legal entity, at the subjects whose turn this is.
 *
 * It decides nothing about what is found. A subject moved to another rhythm in the settings is
 * picked up by that rhythm's next run, and a turn already taken is not taken twice.
 */
final class WatchLegalEntities extends Command
{
    protected $signature = 'premier:watch-legal-entities
        {--cadence=daily : daily, weekly, monthly, quarterly or annual}
        {--entity= : Look at one legal entity by id}';

    protected $description = 'Look at each legal entity on schedule, and record what was seen and what could not be looked at';

    public function handle(LegalEntityContext $context, CapabilityStates $parts): int
    {
        $cadence = (string) $this->option('cadence');

        if (! Recurrence::exists($cadence)) {
            $this->error("There is no '{$cadence}' rhythm. Choose one of: ".implode(', ', Recurrence::ALL).'.');

            return self::FAILURE;
        }

        if (MonitoringSubjects::on($cadence) === []) {
            $this->info('Nothing is looked at '.$cadence.'.');

            return self::SUCCESS;
        }

        $only = $this->option('entity');

        /** @var array<int, list<int>> $entities the companies of each entity, by its id */
        $entities = $context->runUnscoped(static fn (): array => LegalEntity::query()->registered()->live()
            ->when($only !== null, fn ($q) => $q->whereKey((int) $only))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (LegalEntity $entity): array => [(int) $entity->id => EntityBooks::verifiedCompanies($entity)])
            ->all());

        $entities = array_intersect_key($entities, array_flip($parts->awake(CapabilityRegister::MONITORING, array_keys($entities))));
        $now = CarbonImmutable::now()->toIso8601String();

        foreach ($entities as $id => $companyIds) {
            WatchLegalEntity::dispatch($id, $cadence, $now, $companyIds);
        }

        $this->info(count($entities).' legal entities queued.');

        return self::SUCCESS;
    }
}

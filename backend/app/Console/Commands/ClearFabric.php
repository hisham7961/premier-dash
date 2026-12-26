<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Keep\Retention;
use App\Models\FabricKeepRule;
use App\Models\LegalEntity;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes away what the sources told once it is past what its company chose to keep. Without a rule nothing goes, and
 * nothing goes of a company the center is off for: every record of it waits until the center is on again.
 */
final class ClearFabric extends Command
{
    protected $signature = 'premier:fabric-clear {--company= : Only this legal entity, by its number}';

    protected $description = 'Take away what sources told once a company no longer keeps it, and write down what went and why';

    public function handle(LegalEntityContext $entities, Retention $retention, EnterpriseSwitch $switch): int
    {
        if (! $switch->isOn()) {
            $this->info('The center is off, and every record is kept.');

            return self::SUCCESS;
        }

        $only = $this->option('company');
        // Only which companies chose a limit is read here. What goes is settled below, one company in view.
        $companies = $entities->runUnscoped(static fn (): array => FabricKeepRule::query()
            ->when($only !== null, static fn ($query) => $query->where('legal_entity_id', (int) $only))
            ->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->all());
        [$facts, $records, $failed] = [0, 0, false];

        foreach ($switch->among(array_map(intval(...), $companies)) as $company) {
            // What is wrong with one company keeps no other from its turn.
            try {
                $went = $this->clearOf($entities, $retention, $company);
                [$facts, $records] = [$facts + array_sum(array_column($went, 'facts')), $records + array_sum(array_column($went, 'records'))];
            } catch (Throwable $e) {
                report($e);
                $failed = true;
            }
        }

        $this->info($facts.' facts and '.$records.' states of them were taken away.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, array{facts: int, records: int, held: int}> */
    private function clearOf(LegalEntityContext $entities, Retention $retention, int $company): array
    {
        return $entities->runOnly($company, static fn (): array => $retention->clear(LegalEntity::query()->findOrFail($company)));
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Fabric\Keep\Retention;
use App\Models\FabricKeepRule;
use App\Models\LegalEntity;
use Illuminate\Console\Command;
use Throwable;

/** Takes away what the sources told once it is past what its company chose to keep. Without a rule nothing goes. */
final class ClearFabric extends Command
{
    protected $signature = 'premier:fabric-clear {--company= : Only this legal entity, by its number}';

    protected $description = 'Take away what sources told once a company no longer keeps it, and write down what went and why';

    public function handle(LegalEntityContext $entities, Retention $retention): int
    {
        $only = $this->option('company');
        $companies = $entities->runUnscoped(static fn () => LegalEntity::query()
            ->whereIn('id', FabricKeepRule::query()->select('legal_entity_id'))
            ->when($only !== null, static fn ($query) => $query->whereKey((int) $only))->orderBy('id')->get());
        [$facts, $records, $failed] = [0, 0, false];

        foreach ($companies as $company) {
            // What is wrong with one company keeps no other from its turn.
            try {
                $went = $retention->clear($company);
                [$facts, $records] = [$facts + array_sum(array_column($went, 'facts')), $records + array_sum(array_column($went, 'records'))];
            } catch (Throwable $e) {
                report($e);
                $failed = true;
            }
        }

        $this->info($facts.' facts and '.$records.' states of them were taken away.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

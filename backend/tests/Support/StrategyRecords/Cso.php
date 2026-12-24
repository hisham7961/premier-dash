<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Officer\Terms;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;

/** One of each record of the strategy officer. */
final class Cso implements OneOfEach
{
    public function models(): array
    {
        return [
            'mandate of the strategy officer' => StrategyOfficerMandate::class,
            'day of the strategy officer' => StrategyOfficerRun::class,
            'piece of work of the strategy officer' => StrategyOfficerStep::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            StrategyOfficerMandate::query()->create($its + [
                'version' => 9001, 'state' => 'withdrawn', 'terms' => Terms::usual()->toKept(), 'because' => 'Invented', 'responsible_id' => $by->id, 'proposed_by' => $by->id,
            ]);
            $run = StrategyOfficerRun::query()->create($its + ['on_day' => '2027-01-01', 'state' => 'ended', 'ended_at' => now()]);
            StrategyOfficerStep::query()->create($its + [
                'run_id' => $run->id, 'part' => 'strategy.guard.look', 'slot' => 'invented', 'duty' => 'monitoring', 'queue' => 'strategy', 'state' => 'done', 'due_on' => '2027-01-01', 'weight' => 1,
            ]);
        });
    }
}

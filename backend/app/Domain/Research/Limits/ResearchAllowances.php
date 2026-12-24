<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\LegalEntityContext;
use App\Models\ResearchBudget;

/**
 * Where every run of research gets its allowance: `open(Errand::for(…))`. The reader, the search and the
 * follower of links then ask that one for each thing they take.
 */
final readonly class ResearchAllowances
{
    public function __construct(
        private Consumption $consumption,
        private BudgetsInForce $budgets,
        private ResearchPauses $pauses,
        private PaysForResearch $ledger,
        private LegalEntityContext $entities,
    ) {}

    public function open(Errand $errand): RunAllowance
    {
        return $this->entities->runOnly($errand->companyId, function () use ($errand): RunAllowance {
            $binding = $this->budgets->binding($errand);
            $said = static fn (string $what): mixed => $binding->first(static fn (ResearchBudget $one): bool => $one->getAttribute($what) !== null)?->getAttribute($what);

            return new RunAllowance(
                $errand, $this->consumption, $this->pauses, $this->ledger, $this->entities, $this->budgets,
                opening: $this->budgets->outsideTheHours($errand),
                maxAge: $said('max_age_seconds'),
                priority: (int) ($said('priority') ?? 5),
            );
        });
    }
}

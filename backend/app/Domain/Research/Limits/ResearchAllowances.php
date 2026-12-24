<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;

/**
 * Where every run of research gets its allowance: `open(Errand::for(…))`. The reader, the search and the
 * follower of links then ask that one for each thing they take.
 */
final readonly class ResearchAllowances
{
    public function __construct(
        private Consumption $consumption,
        private ResearchBudgets $budgets,
        private ResearchPauses $pauses,
        private PaysForResearch $ledger,
        private LegalEntityContext $entities,
        private EntityClock $clock,
    ) {}

    public function open(Errand $errand): RunAllowance
    {
        return $this->entities->runOnly($errand->companyId, function () use ($errand): RunAllowance {
            $binding = $this->budgets->binding($errand);
            $said = static fn (string $what): mixed => $binding->first(static fn (ResearchBudget $one): bool => $one->getAttribute($what) !== null)?->getAttribute($what);

            return new RunAllowance(
                $errand, $this->consumption, $this->pauses, $this->ledger, $this->entities,
                opening: $this->outsideTheHours($errand, $binding->first(static fn (ResearchBudget $one): bool => $one->from_hour !== null)),
                maxAge: $said('max_age_seconds'),
                priority: (int) ($said('priority') ?? 5),
            );
        });
    }

    /** Hours are for work nobody is waiting for. Whoever asks is given an answer at any time. */
    private function outsideTheHours(Errand $errand, ?ResearchBudget $budget): ?UsedUp
    {
        if ($budget === null || $errand->askedBy !== null) {
            return null;
        }

        $zone = $this->clock->zoneOf(LegalEntity::query()->findOrFail($errand->companyId))['zone'];
        $now = now()->toImmutable()->setTimezone($zone);
        [$from, $until, $hour] = [(int) $budget->from_hour, (int) $budget->until_hour, $now->hour];

        if ($from < $until ? $hour >= $from && $hour < $until : $hour >= $from || $hour < $until) {
            return null;
        }

        $again = $now->setTime($from, 0);

        return new UsedUp(Unit::DAY, UsedUp::OUTSIDE_HOURS, null, (int) $budget->id, ResearchBudget::QUEUE, $again->isAfter($now) ? $again : $again->addDay());
    }
}

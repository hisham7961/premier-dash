<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Models\Approval;
use App\Models\User;

/**
 * What a decision about a tax liability does, on whichever page it is taken.
 *
 * What is owed is worked out again before a yes, because a payment recorded since may have left less
 * than the event would take off.
 */
final class TaxLiabilityDecision implements DecisionRule, HearsWhenDropped
{
    public function __construct(private readonly TaxLiabilityEvents $events) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $event = TaxLiabilityEvents::behind($request);

        return match (true) {
            $event === null => ['unknown:event'],
            $decision !== Approval::APPROVED => [],
            default => $this->events->objections($event, $request, $by),
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $event = TaxLiabilityEvents::behind($decided);

        if ($event !== null) {
            $this->events->decided($event, $decided, $by);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $event = TaxLiabilityEvents::behind($request);

        if ($event !== null && $by !== null) {
            $this->events->dropped($event, $request, $by);
        }
    }
}

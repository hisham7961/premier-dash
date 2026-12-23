<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Models\Approval;
use App\Models\LegalRiskFine;
use App\Models\User;

/**
 * What a decision about asking for less of a fine does, on whichever page it is taken.
 *
 * Nobody agrees to an amount they may not see. Saying no to it takes nothing off, so whoever may
 * decide may say that.
 */
final class RiskFineDecision implements DecisionRule, HearsWhenDropped
{
    public function __construct(private readonly RiskFines $fines) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $fine = RiskFines::behind($request);

        return match (true) {
            $fine === null => ['unknown:fine'],
            $fine->state !== LegalRiskFine::WAITING => ['already_over'],
            $decision === Approval::APPROVED && ! RiskDisclosure::visibleTo($by)->exposure => ['may_not_see_what_is_asked_for'],
            default => [],
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $fine = RiskFines::behind($decided);

        if ($fine !== null) {
            $this->fines->answered($fine, $decided, $by);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $fine = RiskFines::behind($request);

        if ($fine !== null) {
            $this->fines->dropped($fine, $by);
        }
    }
}

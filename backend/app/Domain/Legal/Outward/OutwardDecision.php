<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Legal\Work\RequestsOutOfReach;
use App\Models\Approval;
use App\Models\User;

/**
 * Who answers it when somebody asks to pay, to sign a contract or to act for the company outside.
 *
 * Whoever holds the operation's permission and could open what it is about. A yes carries nothing out
 * here: a person does it outside, and it counts once the paper that shows it is on file.
 */
final readonly class OutwardDecision implements DecisionRule
{
    public const OPERATIONS = [ApprovalOperation::PAYMENT_AUTHORISE, ApprovalOperation::CONTRACT_SIGN, ApprovalOperation::PROCEDURE_PERFORM];

    public function __construct(private RequestsOutOfReach $elsewhere) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        return $this->elsewhere->among([$request]) === [] ? [] : ['not_permitted'];
    }

    public function decided(Approval $decided, User $by): void {}
}

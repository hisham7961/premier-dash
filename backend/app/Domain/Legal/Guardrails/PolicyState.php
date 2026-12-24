<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;

/**
 * Where a policy stands, in one word.
 *
 * Derived every time from its versions and the approval of the newest one, because the word that
 * matters most is the one a column would get wrong: approved, and still not in force. Somebody who
 * agreed to a refusal last week and believes it is on has to be able to see that it is not.
 */
final class PolicyState
{
    public const IN_FORCE = 'in_force';

    /** Nothing governs yet, or what did still does; a change is waiting for somebody to agree. */
    public const WAITING = 'waiting_for_approval';

    /** Agreed, and nobody has put it in force. */
    public const AGREED = 'approved_not_in_force';

    /** The change was turned down, withdrawn, or its approval ran out. Nothing governs. */
    public const NOT_AGREED = 'not_agreed';

    public const ENDED = 'ended';

    /** In force and not applied, because it uses words that no longer mean what they meant. */
    public const CANNOT_RUN = 'cannot_run';

    /** @var list<string> */
    public const ALL = [self::IN_FORCE, self::WAITING, self::AGREED, self::NOT_AGREED, self::ENDED, self::CANNOT_RUN];

    /** What governs now, whatever is waiting. */
    public static function governing(LegalGuardrailPolicy $policy, ?LegalGuardrailPolicyVersion $live): ?string
    {
        return match (true) {
            $live === null => null,
            (bool) $live->ends_policy => self::ENDED,
            PolicyDefinition::unrunnable($policy, $live) !== null => self::CANNOT_RUN,
            default => self::IN_FORCE,
        };
    }

    /** Where a proposed version stands. */
    public static function ofProposal(?Approval $approval): string
    {
        return match (true) {
            $approval === null => self::NOT_AGREED,
            $approval->hasExpired() => self::NOT_AGREED,
            $approval->isPending() => self::WAITING,
            $approval->isUsable() && app(ApprovalGate::class)->stillGivenBy($approval) => self::AGREED,
            default => self::NOT_AGREED,
        };
    }
}

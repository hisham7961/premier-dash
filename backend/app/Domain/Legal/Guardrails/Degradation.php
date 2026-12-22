<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * What a policy does when it cannot be applied as written.
 *
 * Four situations, and each policy says what follows in every one of them. There is no fallback in
 * code: a policy that leaves one out is refused when it is written, because "nobody decided" is how
 * an outage quietly becomes either an open door or a stopped business.
 *
 * Two limits hold whatever a policy says. A behaviour may never be firmer than the mode the policy
 * was approved at, so an advisory policy cannot start refusing things on the day a source goes down.
 * And missing evidence may never refuse: an absence proves nothing, so the most it can do is ask for
 * a person.
 */
final class Degradation
{
    /** The check itself failed to run. */
    public const OUTAGE = 'outage';

    /** The rule version the policy rests on is superseded, out of force, or its source has gone quiet. */
    public const STALE_RULE = 'stale_rule';

    /** The accounts the operation draws on have stopped arriving. */
    public const INTEGRATION_UNAVAILABLE = 'integration_unavailable';

    /** The duty applies and nothing on record shows it was met. */
    public const MISSING_EVIDENCE = 'missing_evidence';

    /** @var list<string> */
    public const SITUATIONS = [
        self::OUTAGE, self::STALE_RULE, self::INTEGRATION_UNAVAILABLE, self::MISSING_EVIDENCE,
    ];

    /** The operation goes ahead and the gap is recorded. */
    public const PROCEED = 'proceed';

    /** The operation waits for a person. */
    public const HOLD = 'hold';

    /** The operation is refused. */
    public const BLOCK = 'block';

    /** @var list<string> Gentlest first. */
    public const BEHAVIOURS = [self::PROCEED, self::HOLD, self::BLOCK];

    /** @return list<string> */
    public static function allowedFor(string $mode, string $situation): array
    {
        $byMode = match ($mode) {
            GuardrailMode::ENFORCEMENT => self::BEHAVIOURS,
            GuardrailMode::APPROVAL => [self::PROCEED, self::HOLD],
            default => [self::PROCEED],
        };

        return $situation === self::MISSING_EVIDENCE
            ? array_values(array_diff($byMode, [self::BLOCK]))
            : $byMode;
    }
}

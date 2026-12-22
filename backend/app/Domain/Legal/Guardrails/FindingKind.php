<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Legal\Risk\RiskVocabulary;

/**
 * What the registers say, sorted by how far it may be relied on.
 *
 * The order matters less than the walls between them. A person's determination is a violation; a
 * possibility nobody has settled is not; a duty with nothing on file to show it was met is a gap in
 * the file; a rule nobody can say applies is unknown; and what the assistant suggested is a
 * suggestion. Four of the five may never refuse anything.
 */
final class FindingKind
{
    /** Somebody with the authority established it, or an authority rejected what was filed. */
    public const VIOLATION = 'violation';

    /** On the register as possible, and not settled. */
    public const SUSPECTED = 'suspected';

    /** The duty applies, its date has passed, and nothing on record shows it was met. */
    public const EVIDENCE_MISSING = 'evidence_missing';

    /** Whether the rule applies could not be determined. */
    public const UNKNOWN = 'unknown';

    /** Suggested by the assistant and confirmed by nobody. */
    public const PROPOSED = 'proposed';

    /** Nothing was found. */
    public const NONE = 'none';

    /** The rule the policy rests on is out of force, or its source has gone quiet. */
    public const RULE_STALE = 'rule_stale';

    /** The check itself did not run. */
    public const ENGINE_UNAVAILABLE = 'engine_unavailable';

    /** The accounts behind the operation have stopped arriving. */
    public const INTEGRATION_UNAVAILABLE = 'integration_unavailable';

    /** @var list<string> What a decision may say it found. */
    public const DECIDED = [
        self::VIOLATION, self::SUSPECTED, self::EVIDENCE_MISSING, self::UNKNOWN, self::NONE,
        self::RULE_STALE, self::ENGINE_UNAVAILABLE, self::INTEGRATION_UNAVAILABLE,
    ];

    /** @var list<string> What somebody can do something about, whether or not a policy stopped anything. */
    public const ACTIONABLE = [
        self::VIOLATION, self::SUSPECTED, self::EVIDENCE_MISSING, self::UNKNOWN,
        self::RULE_STALE, self::ENGINE_UNAVAILABLE, self::INTEGRATION_UNAVAILABLE,
    ];

    /**
     * How much a finding weighs when several lead to the same answer: which one the sentence is about.
     */
    public static function weight(string $kind): int
    {
        return match ($kind) {
            self::VIOLATION => 6,
            self::RULE_STALE => 5,
            self::SUSPECTED => 4,
            self::EVIDENCE_MISSING => 3,
            self::ENGINE_UNAVAILABLE, self::INTEGRATION_UNAVAILABLE => 2,
            self::UNKNOWN => 1,
            default => 0,
        };
    }

    /**
     * How severe, worst highest. Nothing where nobody said, so that an unstated severity never
     * outranks a stated one and never meets a policy's threshold.
     */
    public static function severityWeight(?string $severity): int
    {
        return $severity === null
            ? 0
            : count(RiskVocabulary::SEVERITIES) - RiskVocabulary::severityRank($severity);
    }
}

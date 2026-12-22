<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Legal\Rules\RuleOutcome;

/**
 * What kind of breach a record describes, read from the rule it rests on.
 *
 * The registers hold no such column, and asking somebody to type one would put the same breach under
 * two names. The kind of rule that was breached already says it: a filing requirement not met is a
 * late or missing filing, a crossed threshold with no registration is a missing registration. So the
 * word is derived, and a record that cites no rule is `unclassified` rather than guessed at.
 *
 * A policy that names a type therefore never matches an unclassified record. That is deliberate: a
 * control written for missing registrations must not hold an operation over a finding nobody has said
 * is one.
 */
final class ViolationType
{
    public const LATE_OR_MISSING_FILING = 'late_or_missing_filing';

    public const MISSING_REGISTRATION = 'missing_registration';

    public const INCOMPLETE_RECORDS = 'incomplete_records';

    public const WRONG_TAX_TREATMENT = 'wrong_tax_treatment';

    public const PENALISED_CONDUCT = 'penalised_conduct';

    public const UNCLASSIFIED = 'unclassified';

    /** @var list<string> */
    public const ALL = [
        self::LATE_OR_MISSING_FILING, self::MISSING_REGISTRATION, self::INCOMPLETE_RECORDS,
        self::WRONG_TAX_TREATMENT, self::PENALISED_CONDUCT, self::UNCLASSIFIED,
    ];

    /** The types a policy may name. Selecting on "nobody said" would be selecting on nothing. */
    public const SELECTABLE = [
        self::LATE_OR_MISSING_FILING, self::MISSING_REGISTRATION, self::INCOMPLETE_RECORDS,
        self::WRONG_TAX_TREATMENT, self::PENALISED_CONDUCT,
    ];

    public static function ofRuleKind(?string $kind): string
    {
        return match ($kind) {
            RuleOutcome::FILING_REQUIREMENT, RuleOutcome::DUE_DATE => self::LATE_OR_MISSING_FILING,
            RuleOutcome::REGISTRATION_THRESHOLD, RuleOutcome::APPLICABILITY => self::MISSING_REGISTRATION,
            RuleOutcome::RECORD_KEEPING => self::INCOMPLETE_RECORDS,
            RuleOutcome::RATE, RuleOutcome::EXEMPTION => self::WRONG_TAX_TREATMENT,
            RuleOutcome::PENALTY => self::PENALISED_CONDUCT,
            default => self::UNCLASSIFIED,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Legal\Rules\RuleName;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalRuleVersion;

/**
 * The one sentence a person gets, in both languages.
 *
 * Written when the decision is made and stored with it. A sentence rebuilt later would describe the
 * policy as it reads then, and the person who was held was told something else.
 *
 * It names the policy and the rule version, because somebody who is stopped is owed the ground. It
 * never names the record: a breach can be the business of very few people, and the person exporting
 * a report is not always one of them.
 */
final class GuardrailWords
{
    /** @return array{en: string, ar: string} */
    public static function reason(Assessment $assessment): array
    {
        return self::both(sprintf('guardrails.reason.%s.%s', $assessment->effect, self::ending($assessment)), $assessment);
    }

    /** @return array{en: string, ar: string} */
    public static function released(Assessment $assessment, string $how): array
    {
        return self::both('guardrails.reason.released.'.$how, $assessment);
    }

    private static function ending(Assessment $assessment): string
    {
        return match (true) {
            $assessment->finding === FindingKind::NONE && $assessment->mode->policy !== null => 'every_time',
            // The platform's own advice, where nobody wrote a policy to name.
            $assessment->effect === LegalGuardrailDecision::WARNED && $assessment->mode->policy === null => 'violation_with_no_policy',
            // A breach can be on record with nobody having said which rule it is a breach of. That
            // may hold an operation, and never refuses one.
            $assessment->finding === FindingKind::VIOLATION && $assessment->effect === LegalGuardrailDecision::HELD
                && $assessment->ruleVersionLabel === null => 'violation_of_no_named_rule',
            default => $assessment->finding,
        };
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $key, Assessment $assessment): array
    {
        $policy = $assessment->mode->policy;
        [$rule, $ruleAr] = str_contains((string) __($key, [], 'en'), ':rule') ? self::ruleOf($assessment) : ['', ''];

        return [
            'en' => (string) __($key, ['policy' => self::whole($policy?->title ?? ''), 'rule' => $rule], 'en'),
            'ar' => (string) __($key, ['policy' => self::whole($policy?->titleAr ?? ''), 'rule' => $ruleAr], 'ar'),
        ];
    }

    /**
     * Read only for a sentence that names it: the ones about registers nobody could read do not, and
     * are written while nothing can be read.
     *
     * @return array{0: string, 1: string}
     */
    private static function ruleOf(Assessment $assessment): array
    {
        $version = LegalRuleVersion::query()->with('rule')->find($assessment->ruleVersionId);

        return RuleName::of($version?->rule ?? ['title' => $assessment->ruleVersionLabel], $version?->version_label);
    }

    /** A name inside a sentence of ours, kept in the direction it is written in. */
    private static function whole(string $name): string
    {
        return $name === '' ? '' : "\u{2068}{$name}\u{2069}";
    }
}

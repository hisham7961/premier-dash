<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Jurisdiction;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRuleVersion;

/**
 * What a policy may say, and the exact words an approval is given to.
 *
 * ## The vocabulary has a number
 *
 * A stored version carries the number of the vocabulary it was written in. When a word here changes
 * its meaning the number goes up, and every version written before it stops running and says so. The
 * alternative is reading an old policy with new eyes and applying something nobody approved.
 */
final class PolicyDefinition
{
    /** Raise this when a mode, a trigger, a behaviour or a selector changes what it means. */
    public const VERSION = 1;

    public const OLDER_VOCABULARY = 'policy_was_written_in_an_older_vocabulary';

    public const UNKNOWN_OPERATION = 'policy_names_an_operation_that_no_longer_exists';

    public const UNKNOWN_WORD = 'policy_uses_a_word_this_version_does_not_know';

    /** The severities a policy may name. "Not graded" is not a threshold. */
    public const SEVERITIES = [
        RiskVocabulary::CRITICAL, RiskVocabulary::HIGH, RiskVocabulary::MEDIUM, RiskVocabulary::LOW,
    ];

    /** @var array<string, string> column => situation */
    public const BEHAVIOUR_COLUMNS = [
        'on_outage' => Degradation::OUTAGE,
        'on_stale_rule' => Degradation::STALE_RULE,
        'on_integration_unavailable' => Degradation::INTEGRATION_UNAVAILABLE,
        'on_missing_evidence' => Degradation::MISSING_EVIDENCE,
    ];

    /** The four selectors that describe a finding, so mean nothing to a policy that needs none. */
    private const FINDING_SELECTORS = ['violation_type', 'severity', 'legal_rule_version_id'];

    /**
     * Everything wrong with what somebody wants a policy to say.
     *
     * @param  array<string, mixed>  $selectors
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public static function problems(array $selectors, array $content): array
    {
        $problems = [...self::selectorProblems($selectors), ...self::contentProblems($content)];

        $mode = $content['mode'] ?? GuardrailMode::ADVISORY;
        $trigger = $content['trigger'] ?? LegalGuardrailPolicyVersion::ON_FINDING;

        if ($mode !== GuardrailMode::ADVISORY && ($selectors['operation'] ?? null) === null) {
            // A policy that could stop everything has not been thought through for anything.
            $problems[] = 'a_policy_that_stops_names_its_operation';
        }

        if ($trigger === LegalGuardrailPolicyVersion::EVERY_TIME) {
            if ($mode === GuardrailMode::ENFORCEMENT) {
                $problems[] = 'refusing_needs_a_finding';
            }

            foreach (self::FINDING_SELECTORS as $selector) {
                if (($selectors[$selector] ?? null) !== null) {
                    $problems[] = 'every_time_does_not_look_at:'.$selector;
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param  array<string, mixed>  $selectors
     * @return list<string>
     */
    private static function selectorProblems(array $selectors): array
    {
        $problems = [];
        $kind = $selectors['scope_kind'] ?? null;

        if (! in_array($kind, LegalGuardrailPolicy::SCOPE_KINDS, true)) {
            $problems[] = 'unknown:scope_kind';
        }

        if (($kind === LegalGuardrailPolicy::SCOPE_COMPANY) !== (($selectors['company_id'] ?? null) !== null)) {
            $problems[] = 'scope_mismatch:company_id';
        }

        if (($kind === LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY) !== (($selectors['legal_entity_id'] ?? null) !== null)) {
            $problems[] = 'scope_mismatch:legal_entity_id';
        }

        $operation = $selectors['operation'] ?? null;

        if ($operation !== null && ($refusal = GuardedOperation::refusal((string) $operation)) !== null) {
            $problems[] = $refusal;
        }

        $type = $selectors['violation_type'] ?? null;

        if ($type !== null && ! in_array($type, ViolationType::SELECTABLE, true)) {
            $problems[] = 'unknown:violation_type';
        }

        $severity = $selectors['severity'] ?? null;

        if ($severity !== null && ! in_array($severity, self::SEVERITIES, true)) {
            $problems[] = 'unknown:severity';
        }

        $activity = $selectors['activity_code'] ?? null;

        if ($activity !== null && preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,63}$/', (string) $activity) !== 1) {
            $problems[] = 'unknown:activity_code';
        }

        $jurisdiction = $selectors['jurisdiction_id'] ?? null;

        if ($jurisdiction !== null && ! Jurisdiction::query()->whereKey($jurisdiction)->exists()) {
            $problems[] = 'unknown:jurisdiction';
        }

        $rule = $selectors['legal_rule_version_id'] ?? null;

        if ($rule !== null && ! LegalRuleVersion::query()->whereKey($rule)->exists()) {
            $problems[] = 'unknown:legal_rule_version';
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function contentProblems(array $content): array
    {
        $problems = [];
        $mode = $content['mode'] ?? GuardrailMode::ADVISORY;

        if (! in_array($mode, GuardrailMode::ALL, true)) {
            $problems[] = 'unknown:mode';
            $mode = GuardrailMode::ADVISORY;
        }

        if (! in_array($content['advice'] ?? GuardrailMode::DEFAULT_ADVICE, GuardrailMode::ADVICE, true)) {
            $problems[] = 'unknown:advice';
        }

        if (! in_array($content['trigger'] ?? LegalGuardrailPolicyVersion::ON_FINDING, LegalGuardrailPolicyVersion::TRIGGERS, true)) {
            $problems[] = 'unknown:trigger';
        }

        foreach (['title', 'title_ar', 'rationale'] as $words) {
            if (! is_string($content[$words] ?? null) || trim((string) $content[$words]) === '') {
                $problems[] = 'missing:'.$words;
            }
        }

        foreach (self::BEHAVIOUR_COLUMNS as $column => $situation) {
            $behaviour = $content[$column] ?? null;

            if ($behaviour === null) {
                $problems[] = 'missing:'.$column;
            } elseif (! in_array($behaviour, Degradation::BEHAVIOURS, true)) {
                $problems[] = 'unknown:'.$column;
            } elseif (! in_array($behaviour, Degradation::allowedFor((string) $mode, $situation), true)) {
                $problems[] = $situation === Degradation::MISSING_EVIDENCE && $behaviour === Degradation::BLOCK
                    ? 'an_absence_never_refuses'
                    : 'firmer_than_the_mode:'.$column;
            }
        }

        $hours = $content['escalate_after_hours'] ?? null;

        if ($hours !== null && (! is_int($hours) || $hours < 1 || $hours > 720)) {
            $problems[] = 'unknown:escalate_after_hours';
        }

        return $problems;
    }

    /**
     * Why a stored version may not be run any more, or null where it may.
     */
    public static function unrunnable(LegalGuardrailPolicy $policy, LegalGuardrailPolicyVersion $version): ?string
    {
        if ((int) $version->definition_version !== self::VERSION) {
            return self::OLDER_VOCABULARY;
        }

        if ($policy->operation !== null && ! GuardedOperation::exists((string) $policy->operation)) {
            return self::UNKNOWN_OPERATION;
        }

        $known = in_array($version->mode, GuardrailMode::ALL, true)
            && in_array($version->advice, GuardrailMode::ADVICE, true)
            && in_array($version->trigger, LegalGuardrailPolicyVersion::TRIGGERS, true)
            && ($policy->violation_type === null || in_array($policy->violation_type, ViolationType::SELECTABLE, true))
            && ($policy->severity === null || in_array($policy->severity, self::SEVERITIES, true));

        return $known ? null : self::UNKNOWN_WORD;
    }

    /**
     * What somebody approves: the whole policy as it would read, and the version it would replace.
     *
     * Naming what it replaces is what makes an old approval go stale by itself. If another version
     * comes into force while this one waits, the words no longer match and nobody can be said to
     * have agreed to replacing that.
     *
     * @param  list<LivePolicy>  $speaksBefore  firmer policies this one would speak before
     * @return array<string, mixed>
     */
    public static function payload(
        LegalGuardrailPolicy $policy,
        LegalGuardrailPolicyVersion $version,
        ?LegalGuardrailPolicyVersion $replaces,
        array $speaksBefore = [],
    ): array {
        return [
            'about' => [
                'scope_kind' => (string) $policy->scope_kind,
                'company_id' => $policy->company_id,
                'legal_entity_id' => $policy->legal_entity_id,
                'jurisdiction_id' => $policy->jurisdiction_id,
                'operation' => $policy->operation,
                'violation_type' => $policy->violation_type,
                'activity_code' => $policy->activity_code,
                'severity' => $policy->severity,
                'legal_rule_version_id' => $policy->legal_rule_version_id,
            ],
            'says' => self::said($version),
            'replaces' => $replaces === null ? null : [
                'version_number' => (int) $replaces->version_number,
                'mode' => (string) $replaces->mode,
                'advice' => (string) $replaces->advice,
                'ends_policy' => (bool) $replaces->ends_policy,
            ],
            'speaks_before' => array_map(static fn (LivePolicy $other): array => [
                'policy_id' => $other->policyId,
                'version_number' => $other->versionNumber,
                'posture' => $other->posture(),
                'title' => $other->title,
            ], $speaksBefore),
        ];
    }

    /** @return array<string, mixed> */
    public static function said(LegalGuardrailPolicyVersion $version): array
    {
        return [
            'version_number' => (int) $version->version_number,
            'mode' => (string) $version->mode,
            'advice' => (string) $version->advice,
            'trigger' => (string) $version->trigger,
            'title' => (string) $version->title,
            'title_ar' => (string) $version->title_ar,
            'rationale' => (string) $version->rationale,
            'on_outage' => (string) $version->on_outage,
            'on_stale_rule' => (string) $version->on_stale_rule,
            'on_integration_unavailable' => (string) $version->on_integration_unavailable,
            'on_missing_evidence' => (string) $version->on_missing_evidence,
            'escalate_after_hours' => $version->escalate_after_hours,
            'ends_policy' => (bool) $version->ends_policy,
            'definition_version' => (int) $version->definition_version,
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public static function digest(array $payload): string
    {
        return ApprovalDigest::of($payload);
    }

    public static function ruleLabel(LegalGuardrailPolicy $policy): ?string
    {
        $version = $policy->ruleVersion;

        return $version instanceof LegalRuleVersion
            ? trim(($version->rule?->key ?? '').' '.$version->version_label)
            : null;
    }
}

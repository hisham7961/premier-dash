<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalGuardrailRelease;

/**
 * Every word a guardrail screen can show, and the sentence for every reason something is refused.
 *
 * Published once and in both languages, so the web and the handset cannot come to call the same
 * thing by two names, and a reader who changes language does not have to ask again.
 */
final class GuardrailVocabulary
{
    private const LOCALES = ['en', 'ar'];

    /**
     * Every value a client can meet, by what kind of thing it is.
     *
     * @return array<string, list<string>>
     */
    public static function codes(): array
    {
        return [
            'posture' => GuardrailMode::POSTURES,
            'effect' => LegalGuardrailDecision::EFFECTS,
            'would' => [
                LegalGuardrailDecision::PROCEEDED, LegalGuardrailDecision::WARNED,
                LegalGuardrailDecision::HELD, LegalGuardrailDecision::BLOCKED,
            ],
            'finding' => [...FindingKind::DECIDED, FindingKind::PROPOSED],
            // As true of an answer read a month later as on the day.
            'what_to_do' => FindingKind::ACTIONABLE,
            'trigger' => LegalGuardrailPolicyVersion::TRIGGERS,
            'behaviour' => Degradation::BEHAVIOURS,
            'situation' => Degradation::SITUATIONS,
            'violation_type' => ViolationType::ALL,
            'severity' => RiskVocabulary::SEVERITIES,
            'severity_threshold' => PolicyDefinition::SEVERITIES,
            'scope_kind' => LegalGuardrailPolicy::SCOPE_KINDS,
            'dimension' => ModeResolver::ORDER,
            'dimension_state' => ModeResolver::STATES,
            'because' => EffectiveMode::REASONS,
            'closer_by' => [...ModeResolver::ORDER, ModeResolver::EQUALLY_CLOSE],
            'release_kind' => LegalGuardrailRelease::KINDS,
            'basis' => LegalGuardrailRelease::BASES,
            'made_by' => GuardrailAttempt::MADE_BY,
            'version_state' => LegalGuardrailPolicyVersion::STATES,
            'policy_state' => PolicyState::ALL,
            'source' => Finding::SOURCES,
            'missing' => FindingReader::GAPS,
            'detail' => [
                Assessment::EVERY_TIME, Assessment::ONLY_SUGGESTED, Assessment::REGISTERS_UNREAD, Assessment::POLICIES_UNREAD,
                ...IntegrationSignal::TROUBLES,
                ...RuleStanding::STALENESS,
                'approval',
                ...LegalGuardrailRelease::KINDS,
            ],
        ];
    }

    /** @return array<string, array<string, array{en: string, ar: string}>> */
    public static function words(): array
    {
        $words = [];

        foreach (self::codes() as $kind => $codes) {
            foreach ($codes as $code) {
                $words[$kind][$code] = self::both('guardrails.word.'.$kind.'.'.$code);
            }
        }

        return $words;
    }

    /**
     * What each operation is called, whose it is and what it touches.
     *
     * @return list<array{key: string, en: string, ar: string, scope: string, touches: list<string>, effect: string}>
     */
    public static function operations(): array
    {
        $listed = [];

        foreach (GuardedOperation::catalogue() as $key => $entry) {
            $listed[] = ['key' => $key]
                + self::operation($key)
                + ['scope' => $entry['scope'], 'touches' => $entry['touches'], 'effect' => $entry['effect']];
        }

        return $listed;
    }

    /** @return array{en: string, ar: string} */
    public static function operation(string $key): array
    {
        // The key holds a dot, which the translator would read as a path.
        $said = [];

        foreach (self::LOCALES as $locale) {
            $all = trans('guardrails.operation', [], $locale);
            $said[$locale] = is_array($all) ? (string) ($all[$key] ?? $key) : $key;
        }

        /** @var array{en: string, ar: string} $said */
        return $said;
    }

    /**
     * Which answer a policy may give in each situation, by the mode it is written at.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function allowedBehaviours(): array
    {
        $allowed = [];

        foreach (GuardrailMode::ALL as $mode) {
            foreach (Degradation::SITUATIONS as $situation) {
                $allowed[$mode][$situation] = Degradation::allowedFor($mode, $situation);
            }
        }

        return $allowed;
    }

    /**
     * The things a person should be told once, wherever these screens are opened.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function sentences(): array
    {
        $said = [];

        foreach ([
            'everything_starts_watching', 'reaches_only_this_platform', 'overrides_end', 'policy_waits',
            'enforcement_waits', 'dry_run_changes_nothing', 'dry_run_reads_today', 'dry_run_ignores_arrivals',
            'dry_run_counts_the_assistant', 'company_without_a_person',
        ] as $key) {
            $said[$key] = self::both('guardrails.'.$key);
        }

        return $said;
    }

    /**
     * Why something was turned away, as a sentence.
     *
     * A key may carry the name of the field it is about after a colon. A key with no sentence of
     * its own is answered with a plain one and never with the key.
     *
     * @return array{en: string, ar: string}
     */
    public static function problem(string $problem): array
    {
        [$key, $field] = array_pad(explode(':', $problem, 2), 2, null);
        [$english, $arabic] = ApprovalWords::SENTENCES[$problem] ?? [null, null];
        $said = [];

        foreach (self::LOCALES as $locale) {
            $sentences = (array) trans('guardrails.problem', [], $locale);
            $named = (string) (((array) trans('guardrails.field', [], $locale))[$field ?? ''] ?? '');
            $own = $sentences[$key] ?? null;
            // The gate's own words, where this page has none or would leave the field it names empty.
            $gates = $own === null || (str_contains((string) $own, ':field') && $named === '') ? ($locale === 'ar' ? $arabic : $english) : null;

            $said[$locale] = $gates ?? strtr((string) ($own ?? $sentences['other'] ?? ''), [':field' => $named]);
        }

        /** @var array{en: string, ar: string} $said */
        return $said;
    }

    /**
     * @param  list<string>  $problems
     */
    public static function problemsInWords(array $problems, string $locale): string
    {
        $locale = $locale === 'ar' ? 'ar' : 'en';

        return implode(' ', array_values(array_unique(array_map(
            static fn (string $problem): string => self::problem($problem)[$locale],
            $problems,
        ))));
    }

    /** What an approval of one of these asks of the person who decides it. */
    public static function decisionNeeds(string $operation): array
    {
        $described = ApprovalOperation::describe($operation) ?? [];

        return [
            'second_person' => (bool) ($described['second_person'] ?? true),
            'qualification' => (bool) ($described['qualified_reviewer'] ?? false),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $key): array
    {
        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * Of all the policies that could speak about an attempt, which one does.
 *
 * Pure: the policies and the facts come in, one answer goes out, and nothing is read. That is what
 * lets a dry run ask the same question of a policy nobody has approved yet.
 *
 * ## The order, stated
 *
 * The closest policy speaks. Closeness is compared one question at a time, in the order of
 * {@see self::ORDER}, and the first difference settles it:
 *
 * 1. **Whose.** One company, then one legal person, then the whole group.
 * 2. **Which rule version.** Named before unnamed.
 * 3. **What kind of breach.** Named before unnamed.
 * 4. **How severe.** The narrower band first: "critical" speaks before "high or worse".
 * 5. **Which activity.** Named before unnamed.
 * 6. **Where.** The nearest place first: a free zone before its country, a country before nowhere.
 * 7. **Which operation.** Named before unnamed.
 *
 * Two policies can still be equally close, because a business may carry two activities and each may
 * have its own policy. Then the firmer one speaks, and between two equally firm the older. Doubt is
 * settled towards more care, and never by the order rows came back in.
 *
 * ## A gentler policy can speak before a firmer one
 *
 * That is what closeness means, and it is also the way a block could quietly be written off. So the
 * answer carries every policy that would have spoken and did not, says which of them were firmer,
 * and the screens show it.
 */
final class ModeResolver
{
    /** @var list<string> */
    public const ORDER = [
        'scope', 'rule_version', 'violation_type', 'severity', 'activity', 'jurisdiction', 'operation',
    ];

    public const MATCHED = 'matched';

    /** The policy does not mind. */
    public const NOT_ASKED = 'not_asked';

    public const NOT_MATCHED = 'not_matched';

    /** The policy asks and nobody has recorded the answer. */
    public const NOT_KNOWN = 'not_known';

    /** @var list<string> */
    public const STATES = [self::MATCHED, self::NOT_ASKED, self::NOT_MATCHED, self::NOT_KNOWN];

    /** Two policies that differ on no question. The firmer spoke, or the older of two as firm. */
    public const EQUALLY_CLOSE = 'equally_close';

    /** @param  list<LivePolicy>  $policies */
    public static function resolve(array $policies, ResolutionContext $context): EffectiveMode
    {
        $speaking = [];

        foreach ($policies as $policy) {
            if (! $context->hasFinding && ! $policy->speaksEveryTime()) {
                continue;
            }

            $dimensions = self::compare($policy, $context);

            if (self::allMatch($dimensions)) {
                $speaking[] = ['policy' => $policy, 'dimensions' => $dimensions, 'key' => self::closeness($policy, $context)];
            }
        }

        if ($speaking === []) {
            return EffectiveMode::unwritten();
        }

        usort($speaking, self::closerFirst(...));

        $governing = $speaking[0];
        /** @var LivePolicy $policy */
        $policy = $governing['policy'];

        $overruled = [];

        foreach (array_slice($speaking, 1) as $other) {
            /** @var LivePolicy $candidate */
            $candidate = $other['policy'];

            $overruled[] = [
                'policy_id' => $candidate->policyId,
                'version_number' => $candidate->versionNumber,
                'title' => $candidate->title,
                'title_ar' => $candidate->titleAr,
                'scope_kind' => $candidate->scopeKind,
                'posture' => $candidate->posture(),
                'firmer' => GuardrailMode::isFirmer($policy->posture(), $candidate->posture()),
                'because' => self::decidedBy($governing['key'], $other['key']),
            ];
        }

        return new EffectiveMode(
            mode: $policy->mode,
            posture: $policy->posture(),
            policy: $policy,
            because: $overruled === [] ? EffectiveMode::ONLY_POLICY : EffectiveMode::CLOSEST,
            dimensions: $governing['dimensions'],
            overruled: $overruled,
        );
    }

    /**
     * The policies that would have been asked, for a moment when the registers cannot be read.
     *
     * Which breach and how severe are exactly what is not known then, so those three conditions are
     * left aside. The closest scope that has a policy at all is the one that answers, for the reason
     * scope is compared first above.
     *
     * @param  list<LivePolicy>  $policies
     * @return list<LivePolicy>
     */
    public static function wouldBeAsked(array $policies, ResolutionContext $context): array
    {
        $byScope = [];

        foreach ($policies as $policy) {
            $dimensions = self::compare($policy, $context);
            unset($dimensions['violation_type'], $dimensions['severity'], $dimensions['rule_version']);

            if (self::allMatch($dimensions)) {
                $byScope[self::scopeRank($policy)][] = $policy;
            }
        }

        if ($byScope === []) {
            return [];
        }

        krsort($byScope);

        return array_values(reset($byScope));
    }

    /**
     * Whether one policy would speak before another wherever both apply.
     *
     * The same comparison as {@see self::resolve()} with no attempt in hand. Two places are compared
     * only as named or not named, since which is nearer depends on where the attempt is.
     */
    public static function standsBefore(LivePolicy $first, LivePolicy $other): bool
    {
        return (self::standingCloseness($first) <=> self::standingCloseness($other)) > 0;
    }

    /** @return list<int> */
    private static function standingCloseness(LivePolicy $policy): array
    {
        return self::closeness($policy, new ResolutionContext(
            operation: $policy->operation ?? '',
            jurisdictionLineage: $policy->jurisdictionId === null ? [] : [$policy->jurisdictionId],
        ));
    }

    /**
     * Each of the seven questions, what the policy asks and what the attempt answers.
     *
     * @return array<string, array{state: string, wanted: mixed, had: mixed}>
     */
    public static function compare(LivePolicy $policy, ResolutionContext $context): array
    {
        $scope = match ($policy->scopeKind) {
            'company' => self::line($policy->companyId, $context->companyIds, in_array($policy->companyId, $context->companyIds, true)),
            'legal_entity' => self::line($policy->legalEntityId, $context->legalEntityId, $policy->legalEntityId === $context->legalEntityId),
            default => ['state' => self::NOT_ASKED, 'wanted' => null, 'had' => null],
        };

        return [
            'scope' => $scope,
            'rule_version' => self::asked($policy->ruleVersionId, $context->ruleVersionId,
                static fn (): bool => $policy->ruleVersionId === $context->ruleVersionId),
            'violation_type' => self::asked($policy->violationType, self::classified($context->violationType),
                static fn (): bool => $policy->violationType === $context->violationType),
            'severity' => self::asked($policy->severity, $context->severity,
                static fn (): bool => FindingKind::severityWeight($context->severity) >= FindingKind::severityWeight($policy->severity)),
            'activity' => self::asked($policy->activityCode, $context->activityCodes,
                static fn (): bool => in_array($policy->activityCode, $context->activityCodes, true)),
            'jurisdiction' => self::asked($policy->jurisdictionId, $context->jurisdictionLineage,
                static fn (): bool => in_array($policy->jurisdictionId, $context->jurisdictionLineage, true)),
            'operation' => self::asked($policy->operation, $context->operation,
                static fn (): bool => $policy->operation === $context->operation),
        ];
    }

    /**
     * How close a policy is, one number per question in {@see self::ORDER}, larger being closer.
     *
     * @return list<int>
     */
    private static function closeness(LivePolicy $policy, ResolutionContext $context): array
    {
        $place = $policy->jurisdictionId === null
            ? false
            : array_search($policy->jurisdictionId, $context->jurisdictionLineage, true);

        return [
            self::scopeRank($policy),
            $policy->ruleVersionId === null ? 0 : 1,
            $policy->violationType === null ? 0 : 1,
            $policy->severity === null ? 0 : FindingKind::severityWeight($policy->severity),
            $policy->activityCode === null ? 0 : 1,
            $place === false ? 0 : count($context->jurisdictionLineage) - $place,
            $policy->operation === null ? 0 : 1,
        ];
    }

    private static function scopeRank(LivePolicy $policy): int
    {
        return match ($policy->scopeKind) {
            'company' => 2,
            'legal_entity' => 1,
            default => 0,
        };
    }

    /**
     * @param  array{policy: LivePolicy, key: list<int>}  $a
     * @param  array{policy: LivePolicy, key: list<int>}  $b
     */
    private static function closerFirst(array $a, array $b): int
    {
        return ($b['key'] <=> $a['key'])
            ?: (GuardrailMode::rank($b['policy']->posture()) <=> GuardrailMode::rank($a['policy']->posture()))
            ?: ($a['policy']->policyId <=> $b['policy']->policyId);
    }

    /**
     * The first question on which two policies differ, which is the reason one spoke first.
     *
     * @param  list<int>  $governing
     * @param  list<int>  $other
     */
    private static function decidedBy(array $governing, array $other): string
    {
        foreach (self::ORDER as $index => $dimension) {
            if ($governing[$index] !== $other[$index]) {
                return $dimension;
            }
        }

        return self::EQUALLY_CLOSE;
    }

    /** @return array{state: string, wanted: mixed, had: mixed} */
    private static function asked(mixed $wanted, mixed $had, callable $matches): array
    {
        if ($wanted === null) {
            return ['state' => self::NOT_ASKED, 'wanted' => null, 'had' => $had];
        }

        if ($had === null || $had === []) {
            return ['state' => self::NOT_KNOWN, 'wanted' => $wanted, 'had' => null];
        }

        return self::line($wanted, $had, (bool) $matches());
    }

    /** @return array{state: string, wanted: mixed, had: mixed} */
    private static function line(mixed $wanted, mixed $had, bool $matches): array
    {
        return ['state' => $matches ? self::MATCHED : self::NOT_MATCHED, 'wanted' => $wanted, 'had' => $had];
    }

    /** A record nobody classified has no kind of breach to match on. */
    private static function classified(?string $type): ?string
    {
        return $type === ViolationType::UNCLASSIFIED ? null : $type;
    }

    /** @param  array<string, array{state: string, wanted: mixed, had: mixed}>  $dimensions */
    private static function allMatch(array $dimensions): bool
    {
        foreach ($dimensions as $line) {
            if ($line['state'] === self::NOT_MATCHED || $line['state'] === self::NOT_KNOWN) {
                return false;
            }
        }

        return true;
    }
}

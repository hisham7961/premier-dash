<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * What is on the registers about one legal person, read as a guardrail needs it.
 *
 * Nothing here decides anything. It reads the risk register and the obligations, says how far each
 * record may be relied on, and checks the one thing a refusal may never assume: that the rule a
 * breach cites applies to this business at all.
 *
 * ## Read for the platform, not for the person acting
 *
 * The scope is lifted for the one legal person the attempt is about. The person exporting a report
 * may have no permission to read the risk register, and a protection that vanished for exactly those
 * people would protect against nobody. What they are told afterwards is the policy and the rule,
 * never the record.
 *
 * ## An absence is recorded as an absence
 *
 * A duty whose date has passed with nothing on file is `evidence_missing`, including where somebody
 * marked it non-compliant for that reason: the papers may be in a drawer. Only a filing an authority
 * rejected, or a risk a person or an authority established, is a violation.
 */
final class FindingReader implements ReadsFindings
{
    /** @var list<string> What a finding may say is missing, besides the name of a fact. */
    public const GAPS = ['proof_the_duty_was_met', 'the_rule_says_it_does_not_apply_here', 'whether_the_rule_applies'];

    /** @var array<int, list<int>> */
    private array $lineages = [];

    public function __construct(private readonly LegalEntityContext $entities) {}

    public function about(int $legalEntityId, CarbonImmutable $asOf): EntityStanding
    {
        return $this->entities->runUnscoped(function () use ($legalEntityId, $asOf): EntityStanding {
            /** @var LegalEntity|null $entity */
            $entity = LegalEntity::query()->whereKey($legalEntityId)->first();

            if ($entity === null) {
                throw new InvalidArgumentException('no such legal person');
            }

            // What is recorded with a time is asked by the moment, and what is recorded with a date by the entity's own day.
            $day = CarbonImmutable::parse(BusinessTime::dayOf($asOf, (new EntityClock)->zoneOf($entity)['zone']));
            $findings = [
                ...$this->fromRisks($entity, $asOf, $day),
                ...$this->fromObligations($entity, $asOf, $day),
            ];

            return new EntityStanding(
                legalEntityId: $legalEntityId,
                jurisdictionLineage: $this->lineage($entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id),
                activityCodes: $this->activities($entity, $day),
                findings: $findings,
                staleRules: $this->staleRules($findings, $day),
            );
        });
    }

    /** @return list<Finding> */
    private function fromRisks(LegalEntity $entity, CarbonImmutable $asOf, CarbonImmutable $day): array
    {
        $risks = LegalRisk::query()
            ->where('legal_entity_id', $entity->id)
            ->whereDate('detected_on', '<=', $day->toDateString())
            ->where(fn ($open) => $open->stillOpen()->orWhere('closed_at', '>', $asOf))
            ->with(['ruleVersion.rule', 'obligation.contributions'])
            ->orderBy('id')
            ->get();

        $findings = [];

        foreach ($risks as $risk) {
            /** @var LegalRisk $risk */
            $version = $risk->ruleVersion;

            $finding = new Finding(
                kind: match (true) {
                    $risk->isProposal() => FindingKind::PROPOSED,
                    $risk->isSettled() => FindingKind::VIOLATION,
                    default => FindingKind::SUSPECTED,
                },
                source: Finding::RISK,
                id: (int) $risk->id,
                violationType: ViolationType::ofRuleKind($version?->rule?->kind),
                severity: (string) $risk->severity,
                jurisdictionId: $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,
                jurisdictionLineage: $this->lineage($risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id),
                ruleVersionId: $version === null ? null : (int) $version->id,
                ruleVersionLabel: self::label($version),
                activityCodes: $risk->obligation === null ? [] : self::activityCodesOf($risk->obligation),
                since: $risk->detected_on?->toDateString(),
            );

            $findings[] = $finding->kind === FindingKind::PROPOSED || $version === null
                ? $finding
                : $this->settleApplicability($finding, $entity, $version, $day);
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function fromObligations(LegalEntity $entity, CarbonImmutable $asOf, CarbonImmutable $day): array
    {
        $today = $day->toDateString();

        $obligations = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('created_at', '<=', $asOf)
            ->where(fn ($worth) => $worth
                ->where('applicability', 'unknown')
                ->orWhere('compliance_status', LegalObligation::NON_COMPLIANT)
                ->orWhere(fn ($late) => $late
                    ->where('applicability', 'yes')
                    ->whereNotNull('due_on')
                    ->whereDate('due_on', '<', $today)
                    ->exceptUntold()
                    ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)))
            ->with(['rule', 'determinedByVersion.rule', 'contributions'])
            ->withCount('evidence')
            ->orderBy('id')
            ->get();

        $findings = [];

        foreach ($obligations as $obligation) {
            /** @var LegalObligation $obligation */
            [$kind, $missing] = self::kindOf($obligation);

            if ($kind === null) {
                continue;
            }

            $version = $obligation->determinedByVersion;

            $findings[] = new Finding(
                kind: $kind,
                source: Finding::OBLIGATION,
                id: (int) $obligation->id,
                violationType: ViolationType::ofRuleKind($obligation->rule?->kind ?? $version?->rule?->kind),
                // An obligation records no severity. A risk raised over it does.
                severity: null,
                jurisdictionId: (int) $obligation->jurisdiction_id,
                jurisdictionLineage: $this->lineage((int) $obligation->jurisdiction_id),
                ruleVersionId: $version === null ? null : (int) $version->id,
                ruleVersionLabel: self::label($version),
                activityCodes: self::activityCodesOf($obligation),
                missing: $missing,
                since: $obligation->due_on?->toDateString(),
            );
        }

        return $findings;
    }

    /** @return array{0: string|null, 1: list<string>} */
    private static function kindOf(LegalObligation $obligation): array
    {
        if ($obligation->isUnknown()) {
            return [FindingKind::UNKNOWN, $obligation->unreadInputs()];
        }

        if ($obligation->lifecycle_state === LegalObligation::REJECTED && $obligation->isBreach()) {
            return [FindingKind::VIOLATION, []];
        }

        // Late, or marked non-compliant for being late. Something on file answers both.
        return (int) $obligation->evidence_count === 0
            ? [FindingKind::EVIDENCE_MISSING, ['proof_the_duty_was_met']]
            : [null, []];
    }

    /**
     * Ask the rule itself whether it applies here, before anybody is stopped over it.
     *
     * A `no` is not read as "nothing is wrong". The register says a rule was broken and the rule
     * says it does not reach this business; one of the two is mistaken, nobody here can say which,
     * and that is what unknown means.
     */
    private function settleApplicability(Finding $finding, LegalEntity $entity, LegalRuleVersion $version, CarbonImmutable $day): Finding
    {
        [$evidence, $gaps] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            $day,
            place: $version,
        );

        try {
            $verdict = $version->evaluate($evidence);
        } catch (InvalidArgumentException) {
            $verdict = RuleVerdict::couldNotBeEvaluated();
        }

        if ($verdict->isYes()) {
            return $finding;
        }

        if ($verdict->isNo()) {
            return $finding->becoming(FindingKind::UNKNOWN, ['the_rule_says_it_does_not_apply_here']);
        }

        $missing = array_values(array_unique([...$verdict->missing, ...array_keys($gaps), ...$verdict->refused]));

        return $finding->becoming(FindingKind::UNKNOWN, $missing === [] ? ['whether_the_rule_applies'] : $missing);
    }

    /**
     * @param  list<Finding>  $findings
     * @return array<int, string>
     */
    private function staleRules(array $findings, CarbonImmutable $day): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (Finding $finding): ?int => $finding->ruleVersionId,
            $findings,
        ))));

        $stale = [];

        foreach (LegalRuleVersion::query()->whereKey($ids)->get() as $version) {
            $reason = RuleStanding::staleness($version, $day->toDateString());

            if ($reason !== null) {
                $stale[(int) $version->id] = $reason;
            }
        }

        return $stale;
    }

    /** @return list<string> */
    private function activities(LegalEntity $entity, CarbonImmutable $day): array
    {
        $codes = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->authoritative()
            ->effectiveOn($day)
            ->get()
            ->map(static fn (LegalEntityFact $fact): mixed => $fact->value['code'] ?? null)
            ->filter(static fn (mixed $code): bool => is_string($code) && $code !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($codes);
    }

    /** @return list<string> */
    private static function activityCodesOf(LegalObligation $obligation): array
    {
        return $obligation->contributions
            ->pluck('activity_code')
            ->filter(static fn (mixed $code): bool => is_string($code) && $code !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** @return list<int> */
    private function lineage(?int $jurisdictionId): array
    {
        if ($jurisdictionId === null) {
            return [];
        }

        return $this->lineages[$jurisdictionId] ??= array_map(
            static fn (Jurisdiction $place): int => (int) $place->id,
            Jurisdiction::query()->with('parent.parent.parent')->find($jurisdictionId)?->lineage() ?? [],
        );
    }

    private static function label(?LegalRuleVersion $version): ?string
    {
        return $version === null ? null : trim(($version->rule?->key ?? '').' '.$version->version_label);
    }
}

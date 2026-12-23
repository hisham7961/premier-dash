<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailDecision;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Policies and records in, one answer out. Writes nothing, sends nothing, asks no model.
 *
 * ## How an answer is reached
 *
 * Every open record is weighed on its own: which policy speaks about it, and what that policy asks.
 * The attempt itself is weighed too, for the policies that speak every time. The firmest answer
 * governs, and the trace keeps all of them, so somebody who puts the first problem right is not
 * surprised by a second.
 *
 * ## What may never happen here, whatever a policy says
 *
 * - A question nobody could answer never stops anybody. Where it is not known whether a rule
 *   applies, the operation goes ahead and the answer is recorded as unknown.
 * - A gap in the file never refuses. The most it can do is ask for a person.
 * - A possibility nobody has settled never refuses either. A policy that refuses breaches holds
 *   suspicions, so that somebody settles them.
 * - What the assistant suggested counts for nothing until somebody confirms it.
 *
 * ## Where nobody wrote a policy
 *
 * The platform advises over one thing: a breach that a person or an authority confirmed, and where
 * it names a rule, one that is approved and still stands. A suspicion, a gap in the file, a question
 * nobody could answer and a suggestion are written down, and nobody is alerted over them.
 *
 * ## When the registers cannot be read
 *
 * The policies that would have been asked each say what they do then, and the firmest of those is
 * followed. If the policies themselves cannot be read there is nothing to follow: whether any
 * applies is unknown, so the operation goes ahead and says so.
 */
final class GuardrailEvaluator
{
    public function __construct(
        private readonly ReadsFindings $findings,
        private readonly IntegrationSignal $integration,
    ) {}

    /** @param  array{live: list<LivePolicy>, unrunnable: list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>}  $policies */
    public function assess(GuardedUnit $unit, string $operation, array $policies, ?CarbonImmutable $asOf = null): Assessment
    {
        $asOf ??= CarbonImmutable::now();
        $live = array_values(array_filter(
            $policies['live'],
            static fn (LivePolicy $policy): bool => $policy->operation === null || $policy->operation === $operation,
        ));

        $context = new ResolutionContext($operation, $unit->companyIds, $unit->legalEntityId);

        try {
            $standing = $this->standing($unit, $asOf);
        } catch (Throwable $failure) {
            report($failure);

            return $this->withoutTheRegisters($unit, $context, $live, $policies['unrunnable']);
        }

        $context = new ResolutionContext(
            $operation, $unit->companyIds, $unit->legalEntityId,
            $standing->jurisdictionLineage, $standing->activityCodes,
        );

        $answers = [$this->weighTheAttempt($context, $live)];

        foreach ($standing->findings as $finding) {
            $answers[] = $this->weigh($finding, $context, $live, $standing->staleRules);
        }

        // Asked only where a policy would act on the answer. How current the accounts are is already
        // printed beside every figure, and writing it here as well would be a second copy.
        if (GuardedOperation::readsAccounts($operation)
            && ModeResolver::wouldBeAsked($live, $context) !== []
            && ($trouble = $this->integration->troubleWith($unit->companyIds)) !== null) {
            $answers[] = $this->fromBehaviour($context, $live, Degradation::INTEGRATION_UNAVAILABLE, FindingKind::INTEGRATION_UNAVAILABLE, $trouble);
        }

        return $this->conclude($unit, $answers, $policies['unrunnable']);
    }

    private function standing(GuardedUnit $unit, CarbonImmutable $asOf): EntityStanding
    {
        if ($unit->legalEntityId === null) {
            // A company matched to no legal person has no registers to read. That is not a clean
            // bill: the policies about it still speak, and the overview says the link is missing.
            return new EntityStanding(0, [], [], []);
        }

        // Its own savepoint, so that a query that fails here does not take the caller's work with it.
        return DB::transaction(fn (): EntityStanding => $this->findings->about($unit->legalEntityId, $asOf));
    }

    /**
     * @param  list<LivePolicy>  $live
     * @param  array<int, string>  $staleRules
     * @return array<string, mixed>
     */
    private function weigh(Finding $finding, ResolutionContext $context, array $live, array $staleRules): array
    {
        if ($finding->kind === FindingKind::PROPOSED) {
            return self::answer(FindingKind::NONE, GuardrailMode::OBSERVE, EffectiveMode::unwritten(), $finding, Assessment::ONLY_SUGGESTED);
        }

        $mode = ModeResolver::resolve($live, $context->about($finding));
        $policy = $mode->policy;
        $stale = $finding->ruleVersionId === null ? null : ($staleRules[$finding->ruleVersionId] ?? null);

        if ($policy === null) {
            return self::withoutAPolicy($finding, $mode, $stale);
        }

        $posture = $mode->posture;
        $kind = $finding->kind;
        $detail = null;

        if ($stale !== null && $kind !== FindingKind::UNKNOWN) {
            $posture = $policy->postureWhen(Degradation::STALE_RULE);
            $detail = $stale;

            if ($kind !== FindingKind::EVIDENCE_MISSING) {
                $kind = FindingKind::RULE_STALE;
            }
        }

        $posture = match ($finding->kind) {
            FindingKind::UNKNOWN => GuardrailMode::gentler($posture, GuardrailMode::WARN),
            FindingKind::EVIDENCE_MISSING => GuardrailMode::gentler($posture, $policy->postureWhen(Degradation::MISSING_EVIDENCE)),
            FindingKind::SUSPECTED => GuardrailMode::gentler($posture, GuardrailMode::HOLD),
            default => $posture,
        };

        // Said twice on purpose: once by what each behaviour may be, and once here, where a policy
        // written by hand into the table would arrive.
        if ($finding->kind === FindingKind::EVIDENCE_MISSING) {
            $posture = GuardrailMode::gentler($posture, GuardrailMode::HOLD);
        }

        return self::answer($kind, $posture, $mode, $finding, $detail);
    }

    /**
     * What the platform answers of its own accord.
     *
     * @return array<string, mixed>
     */
    private static function withoutAPolicy(Finding $finding, EffectiveMode $mode, ?string $stale): array
    {
        return match (true) {
            $finding->kind !== FindingKind::VIOLATION => self::answer($finding->kind, GuardrailMode::OBSERVE, $mode, $finding, null),
            $stale !== null => self::answer(FindingKind::RULE_STALE, GuardrailMode::OBSERVE, $mode, $finding, $stale),
            default => self::answer(FindingKind::VIOLATION, $mode->posture, $mode, $finding, null),
        };
    }

    /**
     * @param  list<LivePolicy>  $live
     * @return array<string, mixed>
     */
    private function weighTheAttempt(ResolutionContext $context, array $live): array
    {
        $mode = ModeResolver::resolve($live, $context);

        // Nothing is on record, so without a policy that speaks every time there is nothing to advise.
        return $mode->policy === null
            ? self::answer(FindingKind::NONE, GuardrailMode::OBSERVE, $mode, null, null)
            : self::answer(FindingKind::NONE, GuardrailMode::gentler($mode->posture, GuardrailMode::HOLD), $mode, null, Assessment::EVERY_TIME);
    }

    /**
     * What the policies declared they do in a situation none of them can be applied in.
     *
     * @param  list<LivePolicy>  $live
     * @return array<string, mixed>
     */
    private function fromBehaviour(ResolutionContext $context, array $live, string $situation, string $finding, string $detail): array
    {
        $asked = ModeResolver::wouldBeAsked($live, $context);
        $firmest = null;

        foreach ($asked as $policy) {
            if ($firmest === null
                || GuardrailMode::isFirmer($firmest->postureWhen($situation), $policy->postureWhen($situation))) {
                $firmest = $policy;
            }
        }

        if ($firmest === null) {
            return self::answer($finding, GuardrailMode::OBSERVE, EffectiveMode::unwritten(), null, $detail);
        }

        return self::answer(
            $finding,
            $firmest->postureWhen($situation),
            new EffectiveMode($firmest->mode, $firmest->posture(), $firmest, EffectiveMode::DECLARED, ModeResolver::compare($firmest, $context)),
            null,
            $detail,
        );
    }

    /**
     * @param  list<LivePolicy>  $live
     * @param  list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>  $unrunnable
     */
    private function withoutTheRegisters(GuardedUnit $unit, ResolutionContext $context, array $live, array $unrunnable): Assessment
    {
        return $this->conclude(
            $unit,
            [$this->fromBehaviour($context, $live, Degradation::OUTAGE, FindingKind::ENGINE_UNAVAILABLE, Assessment::REGISTERS_UNREAD)],
            $unrunnable,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     * @param  list<array{policy_id: int, version_number: int, title: string, title_ar: string, reason: string}>  $unrunnable
     */
    private function conclude(GuardedUnit $unit, array $answers, array $unrunnable): Assessment
    {
        usort($answers, static fn (array $a, array $b): int => (GuardrailMode::rank($b['posture']) <=> GuardrailMode::rank($a['posture']))
            ?: (FindingKind::weight($b['finding']) <=> FindingKind::weight($a['finding']))
            ?: (FindingKind::severityWeight($b['record']?->severity) <=> FindingKind::severityWeight($a['record']?->severity))
            ?: (($a['record']?->id ?? 0) <=> ($b['record']?->id ?? 0)));

        $first = $answers[0];
        /** @var EffectiveMode $mode */
        $mode = $first['mode'];
        /** @var Finding|null $record */
        $record = $first['record'];

        $considered = [];
        $relied = [];

        // An answer that stops rests on everything that would have stopped it, not on the first.
        $enough = min(GuardrailMode::rank($first['posture']), GuardrailMode::rank(GuardrailMode::HOLD));

        foreach ($answers as $answer) {
            if (! $answer['record'] instanceof Finding) {
                continue;
            }

            /** @var EffectiveMode $its */
            $its = $answer['mode'];

            if ($answer['record']->kind !== FindingKind::PROPOSED && GuardrailMode::rank($answer['posture']) >= $enough) {
                $relied[] = $answer['record'];
            }

            $considered[] = $answer['record']->toTrace() + [
                'counted_as' => $answer['finding'],
                'posture' => $answer['posture'],
                'policy_id' => $its->policy?->policyId,
                'policy_version_number' => $its->policy?->versionNumber,
                'detail' => $answer['detail'],
            ];
        }

        return new Assessment(
            unit: $unit,
            finding: $first['finding'],
            effect: self::effect($first['posture']),
            posture: $first['posture'],
            mode: $mode,
            governing: $record,
            relied: $relied,
            considered: $considered,
            unrunnable: $unrunnable,
            detail: $first['detail'],
            ruleVersionId: $record?->ruleVersionId ?? $mode->policy?->ruleVersionId,
            ruleVersionLabel: $record?->ruleVersionLabel ?? $mode->policy?->ruleVersionLabel,
        );
    }

    /** @return array<string, mixed> */
    private static function answer(string $finding, string $posture, EffectiveMode $mode, ?Finding $record, ?string $detail): array
    {
        return ['finding' => $finding, 'posture' => $posture, 'mode' => $mode, 'record' => $record, 'detail' => $detail];
    }

    private static function effect(string $posture): string
    {
        return match ($posture) {
            GuardrailMode::BLOCK => LegalGuardrailDecision::BLOCKED,
            GuardrailMode::HOLD => LegalGuardrailDecision::HELD,
            GuardrailMode::WARN => LegalGuardrailDecision::WARNED,
            default => LegalGuardrailDecision::PROCEEDED,
        };
    }
}

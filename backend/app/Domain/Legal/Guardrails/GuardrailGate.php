<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailRelease;
use App\Models\Scopes\GuardrailScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * The one place an operation is let through, held or refused.
 *
 * {@see self::run()} takes the operation as a function and calls it, or does not. Nobody outside
 * decides whether an answer means yes, so no caller can read one wrongly.
 *
 * ## A stopped operation touches nothing
 *
 * It is not started and rolled back. It is not started.
 *
 * ## A release and the act it allows are one transaction
 *
 * The release is locked, the operation runs, and only then is the release spent. A second request
 * racing for the same one waits, finds it spent and is held again, so what one person agreed to
 * happens once. An operation that turns out to be invalid spends nothing, because nothing happened.
 *
 * ## Advice never costs anybody their work
 *
 * Where a policy only advises, or nobody wrote one, a failure to write the note is reported and the
 * operation stands.
 * Where a policy stops something, a failure to write the hold fails the request.
 */
final class GuardrailGate
{
    /** Approvals about the guardrails themselves. Holding the release of a hold would hold it for ever. */
    private const OWN_APPROVALS = [
        ApprovalOperation::POLICY_CHANGE,
        ApprovalOperation::ENFORCEMENT_ACTIVATE,
        ApprovalOperation::GUARDRAIL_RELEASE,
    ];

    public function __construct(
        private readonly UnitReader $units,
        private readonly PolicyReader $policies,
        private readonly GuardrailEvaluator $evaluator,
        private readonly ApprovalGate $approvals,
        private readonly GuardrailAudit $audit,
    ) {}

    /** Whether an approval is one a guardrail may speak about. */
    public static function coversApproval(Approval $approval): bool
    {
        return $approval->scope_kind !== Approval::SCOPE_GLOBAL
            && ! in_array($approval->operation, self::OWN_APPROVALS, true);
    }

    /**
     * Do the operation, unless a policy holds or refuses it.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @param  (Closure(T): bool)|null  $happened  whether what came back means it took place
     * @return array{0: GuardrailOutcome, 1: T|null}
     */
    public function run(GuardrailAttempt $attempt, Closure $operation, ?Closure $happened = null): array
    {
        $assessments = $this->assess($attempt);
        $releases = $this->releasesFor($attempt, $assessments);

        if ($this->isStopped($assessments, $releases)) {
            return [$this->stop($attempt, $assessments, $releases), null];
        }

        if ($releases === []) {
            $result = $operation();

            return [
                $happened === null || $happened($result) ? $this->noteThatItHappened($attempt, $assessments) : GuardrailOutcome::nothingToSay(),
                $result,
            ];
        }

        return DB::transaction(function () use ($attempt, $assessments, $releases, $operation, $happened): array {
            if (! $this->stillStand($releases)) {
                // Spent, revoked or run out while this request was being weighed. It is held as
                // though the release had never been there.
                return [$this->stop($attempt, $assessments, []), null];
            }

            $result = $operation();

            if ($happened !== null && ! $happened($result)) {
                return [GuardrailOutcome::nothingToSay(), $result];
            }

            return [$this->spend($attempt, $assessments, $releases), $result];
        });
    }

    /**
     * What the policies answer, for each party the attempt touches. Reads only.
     *
     * @return list<Assessment>
     */
    public function assess(GuardrailAttempt $attempt): array
    {
        if (! GuardedOperation::exists($attempt->operation)) {
            throw new InvalidArgumentException('Not an operation a guardrail covers: '.$attempt->operation);
        }

        return array_map(
            fn (GuardedUnit $unit): Assessment => $this->assessUnit($unit, $attempt->operation),
            $this->units->of($attempt->companyIds, $attempt->legalEntityIds),
        );
    }

    private function assessUnit(GuardedUnit $unit, string $operation): Assessment
    {
        try {
            // Its own savepoint, so a query that fails does not take the caller's work with it.
            $policies = DB::transaction(fn (): array => $this->policies->inForce(
                $unit->companyIds,
                $unit->legalEntityId === null ? [] : [$unit->legalEntityId],
            ));
        } catch (Throwable $failure) {
            report($failure);

            // Whether a policy applies is exactly what is not known, and an unknown never stops
            // anybody. It is written down, so that the gap is not mistaken for a clean answer.
            return new Assessment(
                unit: $unit,
                finding: FindingKind::ENGINE_UNAVAILABLE,
                effect: LegalGuardrailDecision::PROCEEDED,
                posture: GuardrailMode::OBSERVE,
                mode: EffectiveMode::unwritten(),
                detail: Assessment::POLICIES_UNREAD,
            );
        }

        return $this->evaluator->assess($unit, $operation, $policies);
    }

    /**
     * What lets each stopped party through, by its place in the list.
     *
     * @param  list<Assessment>  $assessments
     * @return array<int, LegalGuardrailRelease|Approval>
     */
    private function releasesFor(GuardrailAttempt $attempt, array $assessments): array
    {
        $releases = [];

        foreach ($assessments as $index => $assessment) {
            if (! $assessment->stops()) {
                continue;
            }

            $release = $this->standingRelease($attempt, $assessment) ?? $this->approvedRelease($attempt, $assessment);

            if ($release !== null) {
                $releases[$index] = $release;
            }
        }

        return $releases;
    }

    /**
     * An override for this person, a correction, or an emergency release, given over exactly this.
     *
     * Read past the reader's own selection, and pinned to the one party, operation and subject it
     * was given for. Somebody who narrowed their company list has not lost their release.
     */
    private function standingRelease(GuardrailAttempt $attempt, Assessment $assessment): ?LegalGuardrailRelease
    {
        $policy = $assessment->mode->policy;

        if ($policy === null) {
            return null;
        }

        /** @var LegalGuardrailRelease|null $release */
        $release = LegalGuardrailRelease::query()
            ->withoutGlobalScope(GuardrailScope::class)
            ->standing()
            ->where('scope_kind', $assessment->unit->scopeKind())
            ->where('company_id', $assessment->unit->companyId())
            ->where('legal_entity_id', $assessment->unit->legalEntityId)
            ->where('operation', $attempt->operation)
            ->where('subject_key', $attempt->subjectKey)
            ->where('findings_digest', $assessment->findingsDigest())
            ->where('legal_guardrail_policy_version_id', $policy->versionId)
            ->where(static fn ($whom) => $whom
                ->where('kind', LegalGuardrailRelease::CORRECTION)
                ->when($attempt->actor !== null, static fn ($mine) => $mine->orWhere('granted_to', $attempt->actor?->id)))
            ->orderByDesc('id')
            ->first();

        return $release;
    }

    /** An approval of exactly this request. Only for what was held: a refusal is not somebody's to approve. */
    private function approvedRelease(GuardrailAttempt $attempt, Assessment $assessment): ?Approval
    {
        if ($assessment->effect !== LegalGuardrailDecision::HELD || $attempt->actor === null) {
            return null;
        }

        /** @var Approval|null $approval */
        $approval = $this->requestsLikeThis($attempt, $assessment)->usable()->latest('decided_at')->get()
            ->first($this->approvals->stillGivenBy(...));

        return $approval;
    }

    /** @return Builder<Approval> */
    private function requestsLikeThis(GuardrailAttempt $attempt, Assessment $assessment): Builder
    {
        return Approval::query()
            ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
            ->where('requested_by', $attempt->actor?->id)
            ->where('payload_digest', ApprovalDigest::of(self::askedFor($attempt, $assessment)));
    }

    /**
     * @param  list<Assessment>  $assessments
     * @param  array<int, LegalGuardrailRelease|Approval>  $releases
     */
    private function isStopped(array $assessments, array $releases): bool
    {
        foreach ($assessments as $index => $assessment) {
            if ($assessment->stops() && ! isset($releases[$index])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether every release is still good, holding each one until this transaction ends.
     *
     * @param  array<int, LegalGuardrailRelease|Approval>  $releases
     */
    private function stillStand(array $releases): bool
    {
        foreach ($releases as $release) {
            $still = $release instanceof Approval
                ? Approval::query()->whereKey($release->id)->usable()->lockForUpdate()->exists() && $this->approvals->stillGivenBy($release)
                : LegalGuardrailRelease::query()->withoutGlobalScope(GuardrailScope::class)
                    ->whereKey($release->id)->standing()->lockForUpdate()->exists();

            if (! $still) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<Assessment>  $assessments
     * @param  array<int, LegalGuardrailRelease|Approval>  $releases
     */
    private function spend(GuardrailAttempt $attempt, array $assessments, array $releases): GuardrailOutcome
    {
        $key = (string) Str::uuid();
        $written = [];

        foreach ($assessments as $index => $assessment) {
            $release = $releases[$index] ?? null;

            if ($release === null) {
                $written[] = $this->note($attempt, $assessment, $key);

                continue;
            }

            $how = $release instanceof Approval ? 'approval' : (string) $release->kind;
            $decision = $this->write($attempt, $assessment->released($how), $key, GuardrailWords::released($assessment, $how));

            if ($release instanceof Approval) {
                [$spent, $problems] = $this->approvals->consume(
                    ApprovalOperation::GUARDRAIL_RELEASE, (int) $release->id, $attempt->actor, self::askedFor($attempt, $assessment), 'guardrail decision '.$decision->id,
                );

                if ($spent === null) {
                    // The row is locked and was good a moment ago, so this is a mistake in here and
                    // not a race. The operation goes back with it.
                    throw new WriteRefused($problems);
                }
            }

            $this->audit->record(GuardrailAudit::HOLD_USED, $decision, [
                'operation' => $attempt->operation,
                'subject' => $attempt->subjectKey,
                'by' => $how,
                $release instanceof Approval ? 'approval_id' : 'release_id' => (int) $release->id,
                'policy_version_id' => $assessment->mode->policy?->versionId,
            ], $attempt->actor, $assessment->unit->auditCompanyId(), $assessment->unit->legalEntityId);

            $written[] = $decision;
        }

        return GuardrailOutcome::of(array_values(array_filter($written)));
    }

    /**
     * Keep what was seen about an operation that went ahead.
     *
     * @param  list<Assessment>  $assessments
     */
    private function noteThatItHappened(GuardrailAttempt $attempt, array $assessments): GuardrailOutcome
    {
        try {
            $key = (string) Str::uuid();

            return GuardrailOutcome::of(DB::transaction(fn (): array => array_values(array_filter(array_map(
                fn (Assessment $assessment): ?LegalGuardrailDecision => $this->note($attempt, $assessment, $key),
                $assessments,
            )))));
        } catch (Throwable $failure) {
            report($failure);

            return GuardrailOutcome::nothingToSay();
        }
    }

    /** One line about one party, unless there is nothing to say or the same thing was said just now. */
    private function note(GuardrailAttempt $attempt, Assessment $assessment, string $key): ?LegalGuardrailDecision
    {
        if (! $assessment->isWorthRecording()) {
            return null;
        }

        $same = $this->saidJustNow($attempt, $assessment);

        if ($same !== null) {
            return $same;
        }

        $decision = $this->write($attempt, $assessment, $key, GuardrailWords::reason($assessment));

        $this->audit->record(GuardrailAudit::EVALUATED, $decision, self::auditContext($attempt, $assessment),
            $attempt->actor, $assessment->unit->auditCompanyId(), $assessment->unit->legalEntityId);

        return $decision;
    }

    /**
     * Hold or refuse, for each party that asks for it.
     *
     * @param  list<Assessment>  $assessments
     * @param  array<int, LegalGuardrailRelease|Approval>  $releases
     */
    private function stop(GuardrailAttempt $attempt, array $assessments, array $releases): GuardrailOutcome
    {
        $key = (string) Str::uuid();
        $decisions = [];
        $approvals = [];

        foreach ($assessments as $index => $assessment) {
            if (! $assessment->stops() || isset($releases[$index])) {
                // It would have gone ahead for this party. It did not go ahead at all, so there is
                // nothing true to write about it.
                continue;
            }

            [$decision, $approval] = $assessment->effect === LegalGuardrailDecision::HELD
                ? $this->hold($attempt, $assessment, $key)
                : [$this->refuse($attempt, $assessment, $key), null];

            $decisions[] = $decision;

            if ($approval !== null) {
                $approvals[(int) $decision->id] = $approval;
            }
        }

        return GuardrailOutcome::of($decisions, $approvals);
    }

    private function refuse(GuardrailAttempt $attempt, Assessment $assessment, string $key): LegalGuardrailDecision
    {
        return $this->saidJustNow($attempt, $assessment) ?? DB::transaction(function () use ($attempt, $assessment, $key): LegalGuardrailDecision {
            $decision = $this->write($attempt, $assessment, $key, GuardrailWords::reason($assessment));

            $this->audit->record(GuardrailAudit::BLOCKED, $decision, self::auditContext($attempt, $assessment),
                $attempt->actor, $assessment->unit->auditCompanyId(), $assessment->unit->legalEntityId);

            return $decision;
        });
    }

    /**
     * Write the hold and ask for its release, together. Asking twice finds the first one.
     *
     * @return array{0: LegalGuardrailDecision, 1: Approval|null}
     */
    private function hold(GuardrailAttempt $attempt, Assessment $assessment, string $key): array
    {
        if ($attempt->actor === null) {
            return [$this->writeHold($attempt, $assessment, $key), null];
        }

        $answered = $this->answeredAlready($attempt, $assessment);

        if ($answered !== null) {
            return $answered;
        }

        try {
            return DB::transaction(function () use ($attempt, $assessment, $key): array {
                $decision = $this->writeHold($attempt, $assessment, $key);
                $payload = self::askedFor($attempt, $assessment);

                [$approval] = $this->approvals->request(
                    operation: ApprovalOperation::GUARDRAIL_RELEASE,
                    by: $attempt->actor,
                    payload: $payload,
                    companyId: $assessment->unit->companyId(),
                    legalEntityId: $assessment->unit->legalEntityId,
                    subjectType: LegalGuardrailDecision::SUBJECT_TYPE,
                    subjectId: (int) $decision->id,
                    idempotencyKey: 'guardrail:'.ApprovalDigest::of($payload),
                );

                // Nobody to ask is still a hold. It is on the list, and somebody with the authority
                // can answer it there.
                return [$decision, $approval];
            });
        } catch (UniqueConstraintViolationException $raced) {
            // Two requests a moment apart. The other one asked first.
            return $this->answeredAlready($attempt, $assessment) ?? throw $raced;
        }
    }

    /**
     * The hold this request already has: one waiting, or one somebody looked at and did not release.
     *
     * Asking again after a refusal would put the same question back in front of the person who
     * answered it, so the refusal stands for a day.
     *
     * @return array{0: LegalGuardrailDecision, 1: Approval}|null
     */
    private function answeredAlready(GuardrailAttempt $attempt, Assessment $assessment): ?array
    {
        /** @var Approval|null $approval */
        $approval = $this->requestsLikeThis($attempt, $assessment)
            ->where(static fn ($open) => $open
                ->where('status', '=', Approval::PENDING)
                ->orWhere(static fn ($refused) => $refused
                    ->where('status', '=', Approval::REJECTED)
                    ->where('decided_at', '>', now()->subHours(max(0, (int) config('premier.legal.guardrails.refusal_stands_hours', 24))))))
            ->latest('id')
            ->first();

        if ($approval === null || $approval->subject_id === null) {
            return null;
        }

        /** @var LegalGuardrailDecision|null $decision */
        $decision = LegalGuardrailDecision::query()
            ->withoutGlobalScope(GuardrailScope::class)
            ->whereKey($approval->subject_id)
            ->first();

        return $decision === null ? null : [$decision, $approval];
    }

    private function writeHold(GuardrailAttempt $attempt, Assessment $assessment, string $key): LegalGuardrailDecision
    {
        $decision = $this->write($attempt, $assessment, $key, GuardrailWords::reason($assessment));

        $this->audit->record(GuardrailAudit::HELD, $decision, self::auditContext($attempt, $assessment),
            $attempt->actor, $assessment->unit->auditCompanyId(), $assessment->unit->legalEntityId);

        return $decision;
    }

    /** The same answer to the same request by the same person, given within the last hour. */
    private function saidJustNow(GuardrailAttempt $attempt, Assessment $assessment): ?LegalGuardrailDecision
    {
        /** @var LegalGuardrailDecision|null $same */
        $same = LegalGuardrailDecision::query()
            ->withoutGlobalScope(GuardrailScope::class)
            ->where('operation', $attempt->operation)
            ->where('request_digest', $attempt->digest())
            ->where('findings_digest', $assessment->findingsDigest())
            ->where('scope_kind', $assessment->unit->scopeKind())
            ->where('company_id', $assessment->unit->companyId())
            ->where('legal_entity_id', $assessment->unit->legalEntityId)
            ->where('actor_id', $attempt->actor?->id)
            ->where('effect', $assessment->effect)
            ->where('legal_guardrail_policy_version_id', $assessment->mode->policy?->versionId)
            ->where('decided_at', '>', now()->subMinutes(max(0, (int) config('premier.legal.guardrails.quiet_minutes', 60))))
            ->orderByDesc('id')
            ->first();

        return $same;
    }

    /** @param  array{en: string, ar: string}  $reason */
    private function write(GuardrailAttempt $attempt, Assessment $assessment, string $key, array $reason): LegalGuardrailDecision
    {
        /** @var LegalGuardrailDecision $decision */
        $decision = LegalGuardrailDecision::query()->create([
            'attempt_key' => $key,
            'scope_kind' => $assessment->unit->scopeKind(),
            'company_id' => $assessment->unit->companyId(),
            'legal_entity_id' => $assessment->unit->legalEntityId,
            'operation' => $attempt->operation,
            'subject_key' => $attempt->subjectKey,
            'made_by' => $attempt->madeBy,
            'actor_id' => $attempt->actor?->id,
            'finding' => $assessment->finding,
            'posture' => $assessment->posture,
            'effect' => $assessment->effect,
            'legal_guardrail_policy_version_id' => $assessment->mode->policy?->versionId,
            'legal_rule_version_id' => $assessment->ruleVersionId,
            'reason_en' => $reason['en'],
            'reason_ar' => $reason['ar'],
            'request_summary' => $attempt->summary,
            'trace' => $assessment->toTrace($attempt->operation),
            'request_digest' => $attempt->digest(),
            'findings_digest' => $assessment->findingsDigest(),
            'decided_at' => now(),
        ]);

        return $decision;
    }

    /**
     * What somebody releasing a hold agrees to, and all they agree to.
     *
     * It names the policy, the rule and the kind of finding, and never the record. Whoever may read
     * the register can open the decision and follow it there.
     *
     * @return array<string, mixed>
     */
    private static function askedFor(GuardrailAttempt $attempt, Assessment $assessment): array
    {
        $policy = $assessment->mode->policy;

        return [
            'operation' => $attempt->operation,
            'subject' => $attempt->subjectKey,
            'summary' => $attempt->summary,
            'for_user_id' => $attempt->actor === null ? null : (int) $attempt->actor->id,
            'legal_entity_id' => $assessment->unit->legalEntityId,
            'company_ids' => $assessment->unit->companyIds,
            'finding' => $assessment->finding,
            'policy' => $policy === null ? null : [
                'id' => $policy->policyId,
                'version_number' => $policy->versionNumber,
                'title' => $policy->title,
                'title_ar' => $policy->titleAr,
            ],
            'rule_version' => $assessment->ruleVersionLabel,
            'request_digest' => $attempt->digest(),
            'findings_digest' => $assessment->findingsDigest(),
        ];
    }

    /** @return array<string, mixed> */
    private static function auditContext(GuardrailAttempt $attempt, Assessment $assessment): array
    {
        return [
            'operation' => $attempt->operation,
            'subject' => $attempt->subjectKey,
            'made_by' => $attempt->madeBy,
            'effect' => $assessment->effect,
            'finding' => $assessment->finding,
            'policy_id' => $assessment->mode->policy?->policyId,
            'policy_version_id' => $assessment->mode->policy?->versionId,
            'rule_version_id' => $assessment->ruleVersionId,
        ];
    }
}

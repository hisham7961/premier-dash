<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\Approval;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailRelease;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a person with the authority may do about an operation that was stopped.
 *
 * Three ways through, because three different things can be true. The decision was right and this
 * person may go ahead anyway: an override. The decision was wrong: a correction, for everybody, with
 * the work of putting the record right opened beside it. The check could not be made at all: an
 * emergency release, which says what was not working.
 *
 * None of them edits the decision, and each has a written reason and an end.
 *
 * ## It asks the engine nothing
 *
 * Every method works from the decision that was written down. The emergency path exists for the hours
 * when the engine cannot answer, so it must not need an answer from it.
 *
 * ## Not one's own
 *
 * Somebody who could lift the hold on their own operation was not held. The owner is the exception:
 * in a business of one there is nobody else, and the record says the owner did it.
 */
final class DecisionDesk
{
    /** @var array<string, string> what was not working => what the decision says it found */
    private const EMERGENCIES = [
        FindingKind::ENGINE_UNAVAILABLE => LegalGuardrailRelease::ENGINE_UNAVAILABLE,
        FindingKind::RULE_STALE => LegalGuardrailRelease::RULE_SOURCE_UNAVAILABLE,
        FindingKind::INTEGRATION_UNAVAILABLE => LegalGuardrailRelease::INTEGRATION_UNAVAILABLE,
    ];

    /** The least somebody has to write. Shorter than this is a keystroke and not a reason. */
    private const SHORTEST_REASON = 10;

    public function __construct(
        private readonly GuardrailAudit $audit,
        private readonly TaskBoard $tasks,
        private readonly ApprovalGate $approvals,
    ) {}

    /**
     * Let the person who was stopped go ahead until a stated time, the decision standing as right.
     *
     * @return array{0: LegalGuardrailRelease|null, 1: list<string>}
     */
    public function override(LegalGuardrailDecision $decision, User $by, string $reason, CarbonImmutable $until): array
    {
        $problems = $this->problems($decision, $by, $reason, $until, self::longest(LegalGuardrailRelease::OVERRIDE));

        if ($decision->actor_id === null) {
            $problems[] = 'nobody_to_release_it_to';
        }

        return $problems === []
            ? [$this->release(LegalGuardrailRelease::OVERRIDE, $decision, $by, $reason, $until), []]
            : [null, $problems];
    }

    /**
     * Say the decision was wrong. The original stays as it was.
     *
     * @return array{0: LegalGuardrailRelease|null, 1: list<string>, 2: Task|null}
     */
    public function correct(LegalGuardrailDecision $decision, User $by, string $reason, ?CarbonImmutable $until = null): array
    {
        $until ??= CarbonImmutable::now()->addHours(self::longest(LegalGuardrailRelease::CORRECTION));
        $problems = $this->problems($decision, $by, $reason, $until, self::longest(LegalGuardrailRelease::CORRECTION));

        if ($problems !== []) {
            return [null, $problems, null];
        }

        return DB::transaction(function () use ($decision, $by, $reason, $until): array {
            $release = $this->release(LegalGuardrailRelease::CORRECTION, $decision, $by, $reason, $until);

            // The correction ends. What led to the wrong answer is still on the register unless
            // somebody goes and changes it.
            [$task, $problems] = $this->tasks->openFor($decision, Task::GUARDRAIL_REMEDIATION, [
                'title' => (string) __('guardrails.remediation_title'),
                'detail' => (string) __('guardrails.remediation_detail', ['reason' => $reason]),
                'target_on' => $until->toDateString(),
            ], $by);

            if ($task === null) {
                throw new WriteRefused($problems);
            }

            return [$release, [], $task];
        });
    }

    /**
     * Let one operation through while the check cannot be made.
     *
     * Only where the decision itself says that something was not working. Where the check was made
     * and found a breach, the way through is an override, which says so.
     *
     * @return array{0: LegalGuardrailRelease|null, 1: list<string>}
     */
    public function releaseInAnEmergency(LegalGuardrailDecision $decision, User $by, string $reason, CarbonImmutable $until): array
    {
        $problems = $this->problems($decision, $by, $reason, $until, self::longest(LegalGuardrailRelease::EMERGENCY));
        $basis = self::EMERGENCIES[(string) $decision->finding] ?? null;

        if ($basis === null) {
            $problems[] = 'the_check_was_made';
        }

        if ($decision->actor_id === null) {
            $problems[] = 'nobody_to_release_it_to';
        }

        return $problems === []
            ? [$this->release(LegalGuardrailRelease::EMERGENCY, $decision, $by, $reason, $until, $basis), []]
            : [null, $problems];
    }

    /**
     * End a release before its time.
     *
     * @return array{0: LegalGuardrailRelease|null, 1: list<string>}
     */
    public function revoke(LegalGuardrailRelease $release, User $by, string $reason): array
    {
        if (mb_strlen(trim($reason)) < self::SHORTEST_REASON) {
            return [null, ['reason_is_too_short']];
        }

        return DB::transaction(function () use ($release, $by, $reason): array {
            // Locked, so that an operation already running under it finishes first and the next one
            // finds it gone.
            $claimed = LegalGuardrailRelease::query()->whereKey($release->id)->standing()->lockForUpdate()->first();

            if (! $claimed instanceof LegalGuardrailRelease) {
                return [null, ['release_has_ended']];
            }

            $claimed->forceFill([
                'revoked_at' => now(),
                'revoked_by' => $by->id,
                'revoked_reason' => trim($reason),
            ])->save();

            $this->audit->record(GuardrailAudit::REVOKED, $claimed, [
                'kind' => (string) $claimed->kind,
                'operation' => (string) $claimed->operation,
                'subject' => (string) $claimed->subject_key,
                'reason' => trim($reason),
            ], $by, $claimed->company_id, $claimed->legal_entity_id);

            return [$claimed, []];
        });
    }

    /**
     * Put an unanswered hold in front of more people.
     *
     * Asking twice finds the first escalation. A hold already answered has nothing to escalate.
     *
     * @return array{0: Task|null, 1: list<string>}
     */
    public function escalate(LegalGuardrailDecision $decision, ?User $by = null): array
    {
        if ($decision->effect !== LegalGuardrailDecision::HELD) {
            return [null, ['decision_is_not_waiting']];
        }

        if ($this->isAnswered($decision)) {
            return [null, ['decision_was_answered']];
        }

        return DB::transaction(function () use ($decision, $by): array {
            [$task, $problems] = $this->tasks->openFor($decision, Task::GUARDRAIL_ESCALATION, [
                'title' => (string) __('guardrails.escalation_title'),
                'detail' => (string) __('guardrails.escalation_detail', [
                    'policy' => self::policyTitle($decision),
                    'since' => $decision->decided_at?->toDateString() ?? '',
                ]),
            ], $by);

            if ($task !== null && $task->wasRecentlyCreated) {
                $this->audit->record(GuardrailAudit::ESCALATED, $decision, [
                    'operation' => (string) $decision->operation,
                    'task_id' => (int) $task->id,
                    'waiting_since' => $decision->decided_at?->toIso8601String(),
                ], $by, $decision->company_id, $decision->legal_entity_id);
            }

            return [$task, $problems];
        });
    }

    /**
     * Holds nobody has answered within the hours their policy gives, oldest first.
     *
     * The hours are the ones the policy said when it held the operation, not the ones it says now.
     *
     * @return list<array{id: int, company_id: int|null, legal_entity_id: int|null}> one of the two is set
     */
    public function waitingTooLong(int $limit = 500): array
    {
        return LegalGuardrailDecision::query()
            ->join('legal_guardrail_policy_versions as said', 'said.id', '=', 'legal_guardrail_decisions.legal_guardrail_policy_version_id')
            ->where('legal_guardrail_decisions.effect', LegalGuardrailDecision::HELD)
            ->whereNotNull('said.escalate_after_hours')
            ->whereRaw('legal_guardrail_decisions.decided_at + make_interval(hours => said.escalate_after_hours) <= ?', [now()])
            ->whereDoesntHave('releases')
            ->whereIn('legal_guardrail_decisions.id', Approval::query()
                ->pending()
                ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
                ->where('subject_type', '=', LegalGuardrailDecision::SUBJECT_TYPE)
                ->select('subject_id'))
            ->whereNotIn('legal_guardrail_decisions.id', Task::query()
                ->where('kind', Task::GUARDRAIL_ESCALATION)
                ->where('subject_type', '=', (new LegalGuardrailDecision)->getMorphClass())
                ->select('subject_id'))
            ->orderBy('legal_guardrail_decisions.decided_at')
            ->limit($limit)
            ->toBase()
            ->get(['legal_guardrail_decisions.id', 'legal_guardrail_decisions.company_id', 'legal_guardrail_decisions.legal_entity_id'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'company_id' => $row->company_id === null ? null : (int) $row->company_id,
                'legal_entity_id' => $row->legal_entity_id === null ? null : (int) $row->legal_entity_id,
            ])
            ->all();
    }

    /** Whether somebody has already said yes or no to a hold. */
    public function isAnswered(LegalGuardrailDecision $decision): bool
    {
        if ($decision->releases()->exists()) {
            return true;
        }

        // Approved, turned down, withdrawn or replaced: each is an answer, and only pending is not.
        return Approval::query()
            ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
            ->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, (int) $decision->id)
            ->where('status', '<>', Approval::PENDING)
            ->exists();
    }

    /** @return list<string> */
    private function problems(LegalGuardrailDecision $decision, User $by, string $reason, CarbonImmutable $until, int $longest): array
    {
        $problems = [];

        if (! $decision->stoppedTheOperation()) {
            $problems[] = 'decision_stopped_nothing';
        }

        if ((int) $decision->actor_id === (int) $by->id && ! $by->actsAsOwner()) {
            $problems[] = 'needs_a_second_person';
        }

        if (mb_strlen(trim($reason)) < self::SHORTEST_REASON) {
            $problems[] = 'reason_is_too_short';
        }

        if ($until->isPast()) {
            $problems[] = 'expiry_is_past';
        } elseif ($until->greaterThan(CarbonImmutable::now()->addHours($longest)->addMinute())) {
            $problems[] = 'expiry_is_too_far';
        }

        return $problems;
    }

    private function release(string $kind, LegalGuardrailDecision $decision, User $by, string $reason, CarbonImmutable $until, ?string $basis = null): LegalGuardrailRelease
    {
        return DB::transaction(function () use ($kind, $decision, $by, $reason, $until, $basis): LegalGuardrailRelease {
            /** @var LegalGuardrailRelease $release */
            $release = LegalGuardrailRelease::query()->create([
                'legal_guardrail_decision_id' => $decision->id,
                'scope_kind' => $decision->scope_kind,
                'company_id' => $decision->company_id,
                'legal_entity_id' => $decision->legal_entity_id,
                'kind' => $kind,
                'operation' => $decision->operation,
                'subject_key' => $decision->subject_key,
                'findings_digest' => $decision->findings_digest,
                'legal_guardrail_policy_version_id' => $decision->legal_guardrail_policy_version_id,
                'reason' => trim($reason),
                'basis' => $basis,
                'granted_by' => $by->id,
                'granted_to' => $kind === LegalGuardrailRelease::CORRECTION ? null : $decision->actor_id,
                'granted_at' => now(),
                'expires_at' => $until,
            ]);

            $this->closeTheRequest($decision, $by, $kind);

            $this->audit->record(match ($kind) {
                LegalGuardrailRelease::OVERRIDE => GuardrailAudit::OVERRIDDEN,
                LegalGuardrailRelease::CORRECTION => GuardrailAudit::CORRECTED,
                default => GuardrailAudit::EMERGENCY,
            }, $release, [
                'decision_id' => (int) $decision->id,
                'operation' => (string) $decision->operation,
                'subject' => (string) $decision->subject_key,
                'policy_version_id' => $decision->legal_guardrail_policy_version_id,
                'granted_to' => $release->granted_to,
                'reason' => trim($reason),
                'basis' => $basis,
                'expires_at' => $until->toIso8601String(),
            ], $by, $decision->company_id, $decision->legal_entity_id);

            return $release;
        });
    }

    /** The question has been answered another way, so nobody should be left holding it. */
    private function closeTheRequest(LegalGuardrailDecision $decision, User $by, string $kind): void
    {
        $waiting = Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
            ->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, (int) $decision->id)
            ->pluck('id');

        foreach ($waiting as $id) {
            $this->approvals->supersede((int) $id, $by, 'answered by '.$kind);
        }
    }

    /** The title as the decision has it, which is the policy as it read then. */
    private static function policyTitle(LegalGuardrailDecision $decision): string
    {
        $policy = $decision->trace['policy'] ?? null;
        $title = is_array($policy) ? ($policy[app()->getLocale() === 'ar' ? 'title_ar' : 'title'] ?? '') : '';

        return is_string($title) ? $title : '';
    }

    /** The longest a release of this kind may last, in hours. */
    public static function longest(string $kind): int
    {
        return max(1, (int) match ($kind) {
            LegalGuardrailRelease::CORRECTION => config('premier.legal.guardrails.correction_max_hours', 720),
            LegalGuardrailRelease::EMERGENCY => config('premier.legal.guardrails.emergency_max_hours', 24),
            default => config('premier.legal.guardrails.override_max_hours', 168),
        });
    }
}

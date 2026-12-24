<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationOverride;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A person's judgement in place of the worked-out status, asked for and approved as two acts.
 *
 * Neither compliant nor not applicable can be reached this way. The first takes evidence and the
 * second takes a rule, and an opinion is neither. What was worked out is never overwritten: it stays
 * on the obligation, and the override falls away by itself when that answer moves.
 */
final readonly class StatusOverrides
{
    public const SUBJECT = 'legal_obligation_override';

    public function __construct(
        private ApprovalGate $gate,
        private ObligationJudge $judge,
        private AuditLogger $audit,
        private EntityClock $clock = new EntityClock,
    ) {}

    /** @return array{0: ?LegalObligationOverride, 1: list<string>} */
    public function request(
        LegalObligation $obligation,
        string $status,
        string $reason,
        User $by,
        ?string $until = null,
    ): array {
        $reason = trim($reason);
        $worked = (string) ($obligation->computed_status ?? $obligation->compliance_status);

        $problems = array_values(array_filter([
            $reason === '' ? 'an_override_says_why' : null,
            in_array($status, LegalObligationOverride::REACHABLE, true) ? null : 'an_override_cannot_say:'.$status,
            $status === $worked ? 'the_status_already_says_that' : null,
            // Nobody has established that the duty exists, so nobody can say it was or may be missed.
            $obligation->applicability === 'unknown' && in_array($status, [LegalObligation::AT_RISK, LegalObligation::NON_COMPLIANT], true)
                ? 'nobody_could_tell_whether_it_applies' : null,
            $obligation->lifecycle_state === LegalObligation::CLOSED ? 'the_obligation_is_closed' : null,
            $until !== null && $until < $this->clock->dayFor($obligation) ? 'it_would_already_be_over' : null,
            $obligation->liveOverride()->exists() ? 'another_override_stands_or_waits' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($obligation, $status, $worked, $reason, $by, $until): array {
            $override = LegalObligationOverride::query()->create([
                'legal_obligation_id' => $obligation->id,
                'legal_entity_id' => $obligation->legal_entity_id,
                'overridden_from' => $worked,
                'status' => $status,
                'override_reason' => $reason,
                'overridden_by_user_id' => $by->id,
                'permission_held' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'state' => LegalObligationOverride::AWAITING,
                'until' => $until,
            ]);

            [$approval, $problems] = $this->gate->request(
                ApprovalOperation::STATUS_OVERRIDE,
                $by,
                self::payload($override),
                legalEntityId: (int) $override->legal_entity_id,
                jurisdictionId: (int) $obligation->jurisdiction_id,
                subjectType: self::SUBJECT,
                subjectId: (int) $override->id,
                note: $reason,
                idempotencyKey: self::SUBJECT.':'.$override->id,
            );

            if (! $approval instanceof Approval) {
                $override->delete();

                return [null, $problems];
            }

            $override->forceFill(['approval_id' => $approval->id])->save();
            $this->record('legal.obligation_override_requested', $override, $by);

            return [$override, []];
        });
    }

    /** @return array{0: ?LegalObligationOverride, 1: list<string>} */
    public function approve(LegalObligationOverride $override, User $by, ?string $note = null): array
    {
        return DB::transaction(function () use ($override, $by, $note): array {
            [$row, $problems] = $this->waiting($override);

            if (! $row instanceof LegalObligationOverride) {
                return [null, $problems];
            }

            $approval = $row->approval;

            if ($approval instanceof Approval && $approval->isPending()) {
                [$approval, $problems] = $this->gate->approve($approval->id, $by, $approval->payload_digest, $note);
            }

            if (! $approval instanceof Approval) {
                return [null, $problems];
            }

            [$approval, $problems] = $this->gate->consume(ApprovalOperation::STATUS_OVERRIDE, $approval->id, $by, self::payload($row), 'override:'.$row->id);

            if (! $approval instanceof Approval) {
                return [null, $problems];
            }

            $row->forceFill([
                'state' => LegalObligationOverride::IN_FORCE,
                'decided_by' => $approval->decided_by,
                'decided_at' => $approval->decided_at ?? CarbonImmutable::now(),
            ])->save();

            $this->record('legal.obligation_override_approved', $row, $by);
            $this->judge->judge($row->obligation, LegalObligationEvaluation::OVERRIDE, $by, reason: $row->override_reason);

            return [$row->fresh(), []];
        });
    }

    /** @return array{0: ?LegalObligationOverride, 1: list<string>} */
    public function reject(LegalObligationOverride $override, User $by, string $reason): array
    {
        return DB::transaction(function () use ($override, $by, $reason): array {
            [$row, $problems] = $this->waiting($override);

            if (! $row instanceof LegalObligationOverride) {
                return [null, $problems];
            }

            $approval = $row->approval;

            if ($approval instanceof Approval && $approval->isPending()) {
                [$rejected, $problems] = $this->gate->reject($approval->id, $by, $approval->payload_digest, $reason);

                if (! $rejected instanceof Approval) {
                    return [null, $problems];
                }
            }

            $row->forceFill([
                'state' => LegalObligationOverride::REJECTED,
                'decided_by' => $by->id,
                'decided_at' => CarbonImmutable::now(),
            ])->save();

            $this->record('legal.obligation_override_rejected', $row, $by, $reason);

            return [$row, []];
        });
    }

    /**
     * Take one back, whether it stands or still waits. The worked-out status is what remains.
     *
     * @return array{0: ?LegalObligationOverride, 1: list<string>}
     */
    public function end(LegalObligationOverride $override, User $by, string $reason): array
    {
        if (trim($reason) === '') {
            return [null, ['ending_an_override_says_why']];
        }

        return DB::transaction(function () use ($override, $by, $reason): array {
            $row = $this->locked($override);

            if (! $row instanceof LegalObligationOverride || ! in_array($row->state, LegalObligationOverride::LIVE, true)) {
                return [null, ['the_override_is_over']];
            }

            $approval = $row->approval;

            if ($approval instanceof Approval && $approval->isPending()) {
                [$withdrawn, $problems] = $this->gate->withdraw($approval->id, $by, $reason);

                if (! $withdrawn instanceof Approval) {
                    return [null, $problems];
                }
            }

            $row->forceFill([
                'state' => LegalObligationOverride::ENDED,
                'ended_at' => CarbonImmutable::now(),
                'ended_because' => LegalObligationOverride::TAKEN_BACK,
            ])->save();

            $this->record('legal.obligation_override_ended', $row, $by, $reason);
            $this->judge->judge($row->obligation, LegalObligationEvaluation::OVERRIDE, $by, reason: trim($reason));

            return [$row, []];
        });
    }

    /** @return array<string, mixed> */
    private static function payload(LegalObligationOverride $override): array
    {
        return [
            'override_id' => (int) $override->id,
            'obligation_id' => (int) $override->legal_obligation_id,
            'from' => (string) $override->overridden_from,
            'to' => (string) $override->status,
            'until' => $override->until?->toDateString(),
            'reason' => (string) $override->override_reason,
        ];
    }

    /** @return array{0: ?LegalObligationOverride, 1: list<string>} */
    private function waiting(LegalObligationOverride $override): array
    {
        $row = $this->locked($override);

        return $row instanceof LegalObligationOverride && $row->state === LegalObligationOverride::AWAITING
            ? [$row, []]
            : [null, ['the_override_is_not_waiting']];
    }

    private function locked(LegalObligationOverride $override): ?LegalObligationOverride
    {
        return LegalObligationOverride::query()
            ->with(['obligation.legalEntity', 'approval'])
            ->whereKey($override->id)
            ->lockForUpdate()
            ->first();
    }

    private function record(string $action, LegalObligationOverride $row, User $by, ?string $reason = null): void
    {
        $this->audit->log(
            $action,
            $row->obligation,
            ['status' => ['from' => $row->overridden_from, 'to' => $row->status]],
            [
                'override_id' => (int) $row->id,
                'reason' => $reason ?? $row->override_reason,
                'legal_entity_id' => (int) $row->legal_entity_id,
            ],
            $by,
            ObligationJudge::companyOf($row->obligation),
        );
    }
}

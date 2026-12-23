<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Deciding on evidence: accepting it, refusing it, taking an acceptance back, and holding it.
 *
 * Every decision goes through the one approval gate, so it is bound to a digest of exactly what was
 * decided on and leaves the same trail as every other approval. The status moves inside the same
 * transaction, because a status that lagged its evidence would be a claim with nothing under it.
 *
 * Holding is separate from all of that. A hold says the record must survive, whatever anybody thinks
 * of it, and the database refuses to delete what is held even when the obligation or the entity
 * above it goes.
 */
final readonly class EvidenceRegister
{
    public const SUBJECT = 'legal_obligation_evidence';

    public function __construct(
        private ApprovalGate $gate,
        private ObligationJudge $judge,
        private AuditLogger $audit,
    ) {}

    /**
     * Ask for a decision, so that the evidence shows up among the approvals waiting for somebody.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(LegalObligationEvidence $evidence, User $by, ?string $note = null): array
    {
        if ($evidence->review_state !== LegalObligationEvidence::AWAITING) {
            return [null, ['evidence_is_already_'.$evidence->review_state]];
        }

        return $this->gate->request(
            ApprovalOperation::EVIDENCE_ACCEPT,
            $by,
            self::payload($evidence),
            legalEntityId: (int) $evidence->legal_entity_id,
            jurisdictionId: (int) $evidence->obligation->jurisdiction_id,
            subjectType: self::SUBJECT,
            subjectId: (int) $evidence->id,
            subjectVersion: (string) $evidence->version,
            note: $note,
            idempotencyKey: self::SUBJECT.':'.$evidence->id,
        );
    }

    /**
     * Accept it. The version it corrects stops counting in the same moment.
     *
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    public function accept(LegalObligationEvidence $evidence, User $by, ?string $note = null): array
    {
        return $this->decide($evidence, $by, function (LegalObligationEvidence $row) use ($by, $note): array {
            [$approval, $problems] = $this->approved($row, $by, $note);

            if (! $approval instanceof Approval) {
                return $problems;
            }

            $obligation = $row->obligation;

            $row->forceFill([
                'review_state' => LegalObligationEvidence::ACCEPTED,
                'reviewed_by' => $approval->decided_by ?? $by->id,
                'reviewed_at' => $approval->decided_at ?? CarbonImmutable::now(),
                'review_note' => $note ?? $approval->decision_note,
                'approval_id' => $approval->id,
                'accepted_rule_version_id' => $obligation->determined_rule_version_id,
            ])->save();

            $earlier = $row->replaces;

            if ($earlier instanceof LegalObligationEvidence && in_array($earlier->review_state, [
                LegalObligationEvidence::AWAITING, LegalObligationEvidence::ACCEPTED,
            ], true)) {
                $earlier->forceFill([
                    'review_state' => LegalObligationEvidence::REPLACED,
                    'reviewed_at' => $earlier->reviewed_at ?? CarbonImmutable::now(),
                ])->save();
            }

            $this->record('legal.obligation_evidence_accepted', $row, LegalObligationEvidence::AWAITING, $by);

            return [];
        });
    }

    /**
     * Refuse it. It stays on record as refused, with the reason.
     *
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    public function reject(LegalObligationEvidence $evidence, User $by, string $reason): array
    {
        if (trim($reason) === '') {
            return [null, ['a_refusal_says_why']];
        }

        return $this->decide($evidence, $by, function (LegalObligationEvidence $row) use ($by, $reason): array {
            [$asked, $problems] = $this->pending($row, $by);

            if (! $asked instanceof Approval) {
                return $problems;
            }

            [$rejected, $problems] = $this->gate->reject($asked->id, $by, $asked->payload_digest, $reason);

            if (! $rejected instanceof Approval) {
                return $problems;
            }

            $row->forceFill([
                'review_state' => LegalObligationEvidence::REJECTED,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
                'review_note' => trim($reason),
                'approval_id' => $rejected->id,
            ])->save();

            $this->record('legal.obligation_evidence_rejected', $row, LegalObligationEvidence::AWAITING, $by);

            return [];
        });
    }

    /**
     * Take an acceptance back. The status falls with it.
     *
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    public function withdraw(LegalObligationEvidence $evidence, User $by, string $reason): array
    {
        if (trim($reason) === '') {
            return [null, ['a_withdrawal_says_why']];
        }

        return $this->decide($evidence, $by, function (LegalObligationEvidence $row) use ($by, $reason): array {
            $row->forceFill([
                'review_state' => LegalObligationEvidence::WITHDRAWN,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
                'review_note' => trim($reason),
            ])->save();

            $this->record('legal.obligation_evidence_withdrawn', $row, LegalObligationEvidence::ACCEPTED, $by);

            return [];
        }, LegalObligationEvidence::ACCEPTED);
    }

    /**
     * Put a legal hold on it, or lift one. Neither changes what the evidence proves.
     *
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    public function hold(LegalObligationEvidence $evidence, User $by, bool $held, string $reason): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return [null, ['a_hold_says_why']];
        }

        if ($evidence->legal_hold === $held) {
            return [null, [$held ? 'already_held' : 'not_held']];
        }

        return DB::transaction(function () use ($evidence, $by, $held, $reason): array {
            $why = $evidence->legal_hold_reason;
            $evidence->forceFill([
                'legal_hold' => $held,
                'legal_hold_reason' => $reason,
                'legal_hold_by' => $by->id,
                'legal_hold_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->log(
                $held ? 'legal.obligation_evidence_held' : 'legal.obligation_evidence_released',
                $evidence,
                ['legal_hold' => ['from' => ! $held, 'to' => $held]],
                // Why it is held is kept with the evidence, which shows it for as long as it is.
                ['legal_entity_id' => (int) $evidence->legal_entity_id, ...($held ? [] : ['reason' => $reason, 'was_held_because' => $why])],
                $by,
                ObligationJudge::companyOf($evidence->obligation),
            );

            return [$evidence, []];
        });
    }

    /**
     * What a person decides on, exactly. Its reference and description travel as a digest: they are
     * evidence, and an approvals list is read by more people than the evidence is.
     *
     * @return array<string, mixed>
     */
    public static function payload(LegalObligationEvidence $evidence): array
    {
        return [
            'evidence_id' => (int) $evidence->id,
            'obligation_id' => (int) $evidence->legal_obligation_id,
            'version' => (int) $evidence->version,
            'kind' => (string) $evidence->kind,
            'shows' => (string) $evidence->shows,
            'provenance' => (string) $evidence->provenance,
            'occurred_on' => $evidence->occurred_on?->toDateString(),
            'valid_until' => $evidence->valid_until?->toDateString(),
            'file_sha256' => $evidence->sha256,
            'source_version_id' => $evidence->legal_source_version_id === null ? null : (int) $evidence->legal_source_version_id,
            // Only where it names one, so that what was put forward before pieces could still reads as it did.
            ...array_filter(['payment_id' => $evidence->payment_id, 'invoice_id' => $evidence->invoice_id]),
            'said_sha256' => ApprovalDigest::of([
                'reference' => (string) $evidence->reference,
                'description' => (string) $evidence->description,
            ]),
        ];
    }

    /**
     * @param  Closure(LegalObligationEvidence): list<string>  $act
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    private function decide(
        LegalObligationEvidence $evidence,
        User $by,
        Closure $act,
        string $from = LegalObligationEvidence::AWAITING,
    ): array {
        return DB::transaction(function () use ($evidence, $by, $act, $from): array {
            $row = LegalObligationEvidence::query()
                ->with(['obligation.legalEntity', 'replaces'])
                ->whereKey($evidence->id)
                ->lockForUpdate()
                ->first();

            if (! $row instanceof LegalObligationEvidence) {
                return [null, ['evidence_not_found']];
            }

            if ($row->review_state !== $from) {
                return [null, ['evidence_is_'.$row->review_state]];
            }

            // Returned rather than thrown, so what the gate wrote down about refusing is kept.
            $problems = $act($row);

            if ($problems !== []) {
                return [null, $problems];
            }

            $this->judge->judge(
                $row->obligation,
                LegalObligationEvaluation::REVIEW,
                $by,
                reason: $row->review_note,
            );

            return [$row, []];
        });
    }

    /** @return array{0: ?Approval, 1: list<string>} */
    private function approved(LegalObligationEvidence $row, User $by, ?string $note): array
    {
        $standing = $this->gate->standingFor(ApprovalOperation::EVIDENCE_ACCEPT, self::SUBJECT, (int) $row->id);

        if (! $standing instanceof Approval) {
            [$asked, $problems] = $this->pending($row, $by);

            if (! $asked instanceof Approval) {
                return [null, $problems];
            }

            [$standing, $problems] = $this->gate->approve($asked->id, $by, $asked->payload_digest, $note);

            if (! $standing instanceof Approval) {
                return [null, $problems];
            }
        }

        return $this->gate->consume(ApprovalOperation::EVIDENCE_ACCEPT, $standing->id, $by, self::payload($row), 'evidence:'.$row->id);
    }

    /**
     * The request waiting on this evidence, raised now where nobody has yet.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    private function pending(LegalObligationEvidence $row, User $by): array
    {
        $asked = Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::EVIDENCE_ACCEPT)
            ->forSubject(self::SUBJECT, (int) $row->id)
            ->first();

        if (! $asked instanceof Approval) {
            return $this->ask($row, $by);
        }

        return ApprovalDigest::matches(self::payload($row), $asked->payload_digest)
            ? [$asked, []]
            : [null, ['the_evidence_changed_since_it_was_put_forward']];
    }

    /** What a person said of the evidence stays with the evidence. The trail names the act and the row. */
    private function record(string $action, LegalObligationEvidence $row, string $from, User $by): void
    {
        $this->audit->log(
            $action,
            $row->obligation,
            ['review_state' => ['from' => $from, 'to' => $row->review_state]],
            [
                'evidence_id' => (int) $row->id,
                'version' => (int) $row->version,
                'recorder_decided' => (int) $row->recorded_by === (int) $by->id,
                'legal_entity_id' => (int) $row->legal_entity_id,
            ],
            $by,
            ObligationJudge::companyOf($row->obligation),
        );
    }
}

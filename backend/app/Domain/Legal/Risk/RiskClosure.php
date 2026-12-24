<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closing a risk: one person asks, another agrees, and it closes on what they were both looking at.
 *
 * The approval signs the evidence as it stood, the state of the risk and the reason given. Anything
 * that moves between the asking and the closing changes the digest, and the closure is refused with
 * what moved, not carried over to a set of papers nobody approved.
 *
 * How it closes and why are read back from the approved payload. They are never taken from the
 * request that closes it, which could name another ending from the one that was agreed.
 */
final class RiskClosure
{
    public const NOTHING_ASKED = 'not_asked';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const LAPSED = 'lapsed';

    public const CLOSED = 'closed';

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly RiskRegister $register,
    ) {}

    /**
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function request(LegalRisk $risk, string $to, ?string $note, User $by): array
    {
        $note = blank($note) ? null : trim((string) $note);
        $problems = $this->mayNotCloseIt($risk, $by) ?: $this->register->problemsWithClosing($risk, $to, $note);

        if ($problems !== []) {
            return [null, $problems];
        }

        $payload = $this->payload($risk, $to, $note);
        $standing = $this->latest($risk);

        if ($standing instanceof Approval && $this->approvals->isStillOpen($standing)) {
            if ($standing->payload_digest === ApprovalDigest::of($payload)) {
                return [null, ['a_closure_is_already_waiting']];
            }

            if ($standing->isPending()) {
                // It asks about a state of affairs that has passed, and leaving it in the queue would
                // have somebody read and answer it for nothing.
                $this->approvals->supersede((int) $standing->id, $by);
            }
        }

        [$approval, $problems] = $this->approvals->request(
            ApprovalOperation::RISK_CLOSE,
            $by,
            $payload,
            legalEntityId: (int) $risk->legal_entity_id,
            subjectType: LegalRisk::class,
            subjectId: (int) $risk->id,
        );

        if ($approval instanceof Approval) {
            $this->register->recordClosureRequest($risk, $approval, $to, $by);
        }

        return [$approval, $problems];
    }

    /**
     * @return array{0: LegalRisk|null, 1: list<string>, 2: array<string, mixed>|null}
     */
    public function close(LegalRisk $risk, int $approvalId, User $by): array
    {
        $approval = Approval::query()->whereKey($approvalId)->first();

        if (! $approval instanceof Approval) {
            return [null, ['unknown:approval'], null];
        }

        if ((string) $approval->operation !== ApprovalOperation::RISK_CLOSE
            || (string) $approval->subject_type !== LegalRisk::class
            || (int) $approval->subject_id !== (int) $risk->id) {
            return [null, ['not_the_approval_for_this'], null];
        }

        $approved = is_array($approval->payload) ? $approval->payload : [];
        $to = (string) ($approved['close_as'] ?? '');
        $note = isset($approved['note']) ? (string) $approved['note'] : null;
        $moved = $this->whatMoved($risk, $approval);

        if ($approval->isUsable() && $moved !== null) {
            return [null, [$moved === 'evidence' ? 'the_evidence_has_moved' : 'the_risk_has_moved'], [
                'moved' => $moved,
                'approved' => $approved['evidence'] ?? null,
                'now' => $this->evidenceOf($risk),
            ]];
        }

        $problems = $risk->isClosed()
            ? ['the_risk_is_closed']
            : ($this->mayNotCloseIt($risk, $by) ?: $this->register->problemsWithClosing($risk, $to, $note));

        if ($problems !== []) {
            return [null, $problems, null];
        }

        return DB::transaction(function () use ($risk, $approvalId, $to, $note, $by): array {
            [$spent, $problems] = $this->approvals->consume(
                ApprovalOperation::RISK_CLOSE,
                $approvalId,
                $by,
                $this->payload($risk, $to, $note),
                'legal_risk:'.$risk->id,
            );

            return $spent === null
                ? [null, $problems, null]
                : [$this->register->closeOn($risk, $spent, $to, $note, $by), [], null];
        });
    }

    /** @return list<string> */
    private function mayNotCloseIt(LegalRisk $risk, User $by): array
    {
        return $this->register->whoLowered($risk) === (int) $by->id ? ['whoever_lowered_it_does_not_close_it'] : [];
    }

    /**
     * Where closing this risk has got to, for the page that shows it.
     *
     * @return array<string, mixed>
     */
    public function standing(LegalRisk $risk, User $reader, RiskDisclosure $disclosure): array
    {
        $approval = $this->latest($risk);
        $payload = is_array($approval?->payload) ? $approval->payload : [];
        $moved = $approval instanceof Approval && ($approval->isPending() || $approval->isUsable())
            ? $this->whatMoved($risk, $approval)
            : null;

        return [
            'state' => match (true) {
                $risk->isClosed() => self::CLOSED,
                ! $approval instanceof Approval => self::NOTHING_ASKED,
                $approval->isPending() => self::WAITING,
                $approval->isUsable() && $this->approvals->stillGivenBy($approval) => self::APPROVED,
                $approval->status === Approval::REJECTED => self::REFUSED,
                $approval->isApproved() => self::LAPSED,
                default => self::NOTHING_ASKED,
            },
            'approval_id' => $approval === null ? null : (int) $approval->id,
            'payload_digest' => $approval?->payload_digest,
            'close_as' => $payload['close_as'] ?? null,
            'note' => $disclosure->parties ? ($payload['note'] ?? null) : null,
            'note_withheld' => ! $disclosure->parties && filled($payload['note'] ?? null),
            'evidence' => $payload['evidence'] ?? null,
            'moved' => $moved,
            'asked_by' => $approval?->requester?->name,
            'asked_at' => $approval?->requested_at?->toJSON(),
            'decided_by' => $approval?->decider?->name,
            'decided_at' => $approval?->decided_at?->toJSON(),
            'decision_note' => $disclosure->parties ? $approval?->decision_note : null,
            'expires_at' => $approval?->expires_at?->toJSON(),

            // Both halves of it, so that a page can say "somebody else has to answer this" to the
            // one who asked and "you may not answer this" to the one without the permission.
            'you_asked' => $approval !== null && (int) $approval->requested_by === (int) $reader->id,
            'you_lowered_it' => $this->register->whoLowered($risk) === (int) $reader->id,
            'may_decide' => $approval !== null
                && $approval->isPending()
                && (int) $approval->requested_by !== (int) $reader->id
                && $this->approvals->mayDecide($reader, ApprovalOperation::RISK_CLOSE),
        ];
    }

    /**
     * What the approver signs.
     *
     * No amount of money is in it: the approvals queue has its own readers and the penalty has its
     * own grant. The moment the risk was last changed stands in for it, so that a penalty imposed
     * after the approval still undoes the approval.
     *
     * @return array<string, mixed>
     */
    private function payload(LegalRisk $risk, string $to, ?string $note): array
    {
        $required = is_array($risk->required_closure_documents) ? array_map(strval(...), $risk->required_closure_documents) : [];
        sort($required);

        return [
            'legal_risk_id' => (int) $risk->id,
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'close_as' => $to,
            'note' => $note,
            'closing_from' => (string) $risk->remediation_state,
            'severity' => (string) $risk->severity,
            'determination' => (string) $risk->determination,
            'required_documents' => $required,
            'evidence' => $this->evidenceOf($risk),
            'risk_as_of' => $risk->updated_at?->toJSON(),
        ];
    }

    /** @return array{digest: string, count: int} */
    private function evidenceOf(LegalRisk $risk): array
    {
        return ['digest' => $this->register->evidenceDigest($risk), 'count' => $risk->evidence()->count()];
    }

    /** @return 'evidence'|'risk'|null */
    private function whatMoved(LegalRisk $risk, Approval $approval): ?string
    {
        $approved = is_array($approval->payload) ? $approval->payload : [];
        $now = $this->payload($risk, (string) ($approved['close_as'] ?? ''), $approved['note'] ?? null);

        if (ApprovalDigest::of($now) === $approval->payload_digest) {
            return null;
        }

        return ($approved['evidence']['digest'] ?? null) === $now['evidence']['digest'] ? 'risk' : 'evidence';
    }

    private function latest(LegalRisk $risk): ?Approval
    {
        return Approval::query()
            ->with(['requester:id,name', 'decider:id,name'])
            ->forOperation(ApprovalOperation::RISK_CLOSE)
            ->forSubject(LegalRisk::class, (int) $risk->id)
            ->whereNotIn('status', [Approval::WITHDRAWN, Approval::SUPERSEDED])
            ->latest('id')
            ->first();
    }
}

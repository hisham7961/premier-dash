<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Papers\Papers;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\DataRooms\RoomReleases;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Http\Controllers\Api\V1\TaxChangeController;
use App\Http\Support\AskedEngagement;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\ConsolidationGroup;
use App\Models\LegalAdviceReview;
use App\Models\LegalDataRoom;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * An approval somebody is about to grant, wherever they grant it.
 *
 * Most are granted on the approvals page. A few are granted on the page of the record they are
 * about, because that is what the person deciding is looking at: the evidence for a duty, a status
 * put by hand, the two signatures on a close and on a filing, an adviser's engagement, their name
 * under a version, the papers of a room, how a company's tax is set up and what the reports of a
 * group rest on. It is the same grant, so it meets the same policy.
 *
 * Null where nothing would be granted, or not by this person. The controller then answers.
 */
final class GuardedGrant
{
    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly EngagementDesk $engagements,
        private readonly RoomReleases $rooms,
        private readonly ReadableBooks $books,
        private readonly Papers $papers,
    ) {}

    /** @param  string|null  $operation  what is granted, where the route is about a record and not an approval */
    public function attempt(Request $request, User $user, ?string $operation): ?GuardrailAttempt
    {
        if ($operation === ApprovalOperation::EVIDENCE_ACCEPT) {
            return $this->ofEvidence($request, $user);
        }

        if ($operation === ApprovalOperation::ADVISER_ENGAGE) {
            return $this->ofAnEngagement($request, $user);
        }

        if ($operation === ApprovalOperation::DOCUMENT_SHARE_EXTERNAL) {
            return $this->ofARoom($request, $user);
        }

        $approval = match ($operation) {
            null => $request->route('approval'),
            ApprovalOperation::STATUS_OVERRIDE => self::behindAnOverride($request),
            ApprovalOperation::CLOSING_REVIEW, ApprovalOperation::CLOSING_APPROVE => self::behindAClose($request, $operation),
            FilingApproval::REVIEW, FilingApproval::APPROVE => self::behindAFiling($request, $operation),
            ApprovalOperation::ADVISER_RULE_SIGN_OFF, ApprovalOperation::ADVISER_REPORT_APPROVAL => self::behindAReview($request, $operation),
            // The page of settings lists every company its reader holds, whichever are in view.
            ApprovalOperation::TAX_SETTINGS_CHANGE => $this->books->opened(null, static fn (): ?Approval => TaxChangeController::one((int) $request->route('approval'))),
            ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE, ApprovalOperation::CONSOLIDATION_POLICY_APPROVE,
            ApprovalOperation::CONSOLIDATION_CHART_APPROVE, ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => $this->behindAGroup($request, $operation),
            // A guard that reads nothing would let everything past.
            default => throw new LogicException('No request is read for a grant of '.$operation),
        };

        if (! $approval instanceof Approval
            || $approval->status !== Approval::PENDING
            || ! GuardrailGate::coversApproval($approval)
            || ! $this->mayGrant($user, (string) $approval->operation, $approval)) {
            return null;
        }

        return self::grant(
            $user,
            (string) $approval->operation,
            'approval:'.$approval->id,
            (string) $approval->payload_digest,
            self::companiesOf($approval),
            $approval->legal_entity_id === null ? [] : [(int) $approval->legal_entity_id],
            (int) $approval->id,
        );
    }

    /** @return list<int> what is decided for a group is decided for each company in it */
    private static function companiesOf(Approval $approval): array
    {
        return $approval->consolidation_group_id !== null
            ? ConsolidationGroup::query()->find($approval->consolidation_group_id)?->companyIds() ?? []
            : ($approval->company_id === null ? [] : [(int) $approval->company_id]);
    }

    /** The structure, policy, accounts or entry of a group that the address names. */
    private function behindAGroup(Request $request, string $operation): ?Approval
    {
        $group = $request->route('group');
        $paper = $this->papers->for($operation);

        return ! $group instanceof ConsolidationGroup || $paper === null ? null : $paper->model()::query()
            ->where('consolidation_group_id', $group->id)->with('approval')
            ->find((int) $request->route($paper->called()))?->approval;
    }

    /**
     * Read from the evidence and not from its request, which may not be there: the one raised with
     * the evidence runs out after a week, and accepting it then raises the next one and grants it.
     */
    private function ofEvidence(Request $request, User $user): ?GuardrailAttempt
    {
        $evidence = LegalObligationEvidence::query()
            ->where('legal_obligation_id', (int) $request->route('obligation'))
            ->find((int) $request->route('evidence'));

        if (! $evidence instanceof LegalObligationEvidence || $evidence->review_state !== LegalObligationEvidence::AWAITING) {
            return null;
        }

        $asked = Approval::query()->pending()
            ->forOperation(ApprovalOperation::EVIDENCE_ACCEPT)
            ->forSubject(EvidenceRegister::SUBJECT, (int) $evidence->id)
            ->first();

        if (! $this->mayGrant($user, ApprovalOperation::EVIDENCE_ACCEPT, $asked)) {
            return null;
        }

        return self::grant(
            $user,
            ApprovalOperation::EVIDENCE_ACCEPT,
            'evidence:'.$evidence->id,
            ApprovalDigest::of(EvidenceRegister::payload($evidence)),
            [],
            [(int) $evidence->legal_entity_id],
            $asked instanceof Approval ? (int) $asked->id : null,
        );
    }

    /**
     * Read from what was typed, because nothing has been raised yet: whoever engages an adviser asks and
     * grants in one act. Where the business wants a second person this grants nothing, and the
     * approvals page holds the one who does.
     */
    private function ofAnEngagement(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $asked = AskedEngagement::in($request, $user);

        if (! $entity instanceof LegalEntity || $asked === null || ! $this->mayGrant($user, ApprovalOperation::ADVISER_ENGAGE, null)) {
            return null;
        }

        [$adviser, $terms] = $asked;

        if ($this->engagements->problems($user, $entity, $terms) !== []) {
            return null;
        }

        return self::grant(
            $user,
            ApprovalOperation::ADVISER_ENGAGE,
            'engagement:'.$entity->id.':'.$adviser->id,
            ApprovalDigest::of($terms->payload((int) $entity->id, (string) $adviser->name)),
            [],
            [(int) $entity->id],
            null,
        );
    }

    /** What is in a room now, going out until the day that was asked for. The same act asks and grants. */
    private function ofARoom(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $room = $request->route('dataRoom');
        $until = $request->input('until');

        if (! $entity instanceof LegalEntity
            || ! $room instanceof LegalDataRoom
            || (int) $room->legal_entity_id !== (int) $entity->id
            || ! ($until === null || (is_string($until) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) === 1))
            || ! $this->rooms->mayAgreeAlone($user)) {
            return null;
        }

        [$payload, $problems] = $this->rooms->whatGoesOut($room, $until);

        return $problems !== [] ? null : self::grant(
            $user,
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            'data_room:'.$room->id,
            ApprovalDigest::of($payload),
            [],
            [(int) $entity->id],
            null,
        );
    }

    /** The signature an adviser was asked for, which waits on the question itself. */
    private static function behindAReview(Request $request, string $operation): ?Approval
    {
        $entity = $request->route('entity');
        $review = $request->route('review');

        return $entity instanceof LegalEntity
            && $review instanceof LegalAdviceReview
            && (int) $review->legal_entity_id === (int) $entity->id
            && $review->approval?->operation === $operation
            ? $review->approval
            : null;
    }

    private static function behindAnOverride(Request $request): ?Approval
    {
        $override = LegalObligationOverride::query()
            ->where('legal_obligation_id', (int) $request->route('obligation'))
            ->where('state', LegalObligationOverride::AWAITING)
            ->find((int) $request->route('override'));

        return $override instanceof LegalObligationOverride ? $override->approval : null;
    }

    private static function behindAClose(Request $request, string $stage): ?Approval
    {
        $period = $request->route('period');

        return $period instanceof ClosingPeriod && $request->input('decision') === 'approve'
            ? ClosingApproval::waitingOn($period, $stage)
            : null;
    }

    private static function behindAFiling(Request $request, string $stage): ?Approval
    {
        $filing = $request->route('filing');

        return $filing instanceof LegalFiling && $request->input('decision') === 'approve'
            ? FilingApproval::waiting($filing, $stage)
            : null;
    }

    /** With no request there yet, whoever grants it is also the one who asks. */
    private function mayGrant(User $user, string $operation, ?Approval $asked): bool
    {
        $may = $asked === null ? $this->approvals->mayDecide($user, $operation) : $this->approvals->mayDecideThis($user, $asked);
        $askedByThem = $asked === null || (int) $asked->requested_by === (int) $user->id;

        return $may && ! ($askedByThem && ApprovalOperation::needsASecondPerson($operation));
    }

    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     */
    private static function grant(User $user, string $operation, string $subject, string $digest, array $companyIds, array $legalEntityIds, ?int $approvalId): GuardrailAttempt
    {
        return new GuardrailAttempt(
            operation: GuardedOperation::APPROVAL,
            actor: $user,
            companyIds: $companyIds,
            legalEntityIds: $legalEntityIds,
            subjectKey: $subject,
            request: ['digest' => $digest],
            summary: ['approval' => $approvalId, 'approved_operation' => $operation],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Models\Approval;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalOutwardOutcome;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person did outside after it was allowed: asked for here, done elsewhere, and written down with
 * the paper that shows it.
 *
 * This is the only way a contract comes to be called signed or a payment made. It takes an approval of
 * exactly that act, still good, and a document. A letter and a filing have the same two on their own
 * records and are not written down twice.
 */
final class OutwardOutcomes
{
    public const RECORDED = 'legal.outward_outcome.recorded';

    /** @var list<string> */
    public const OPERATIONS = [
        AutonomyCatalogue::PAY, AutonomyCatalogue::SIGN_A_CONTRACT,
        AutonomyCatalogue::ACT_FOR_THE_COMPANY, AutonomyCatalogue::SHARE_A_DOCUMENT,
    ];

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly OutwardActs $acts,
        private readonly CompanyContext $companies,
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Ask for a person to be allowed to do exactly this.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(string $operation, LegalEntity $entity, array $given, User $by, ?string $note = null): array
    {
        if (! AutonomyCatalogue::has($operation)) {
            return [null, [AutonomyCatalogue::NOT_LISTED]];
        }

        if (! in_array($operation, self::OPERATIONS, true)) {
            return [null, [AutonomyCatalogue::isNeverDoneHere($operation) ? 'never_done_from_here' : 'asked_for_on_its_own_page']];
        }

        [$act, $problems] = $this->acts->compose($operation, $entity, $given);

        if ($act === null || $act->payload === null) {
            return [null, $problems];
        }

        $approvalOperation = (string) AutonomyCatalogue::approvalFor($operation);

        // A contract is signed in one version, so a request for an earlier one is out of date. Two payments
        // about the same duty, or one paper for two readers, are two acts and both may wait.
        if ($operation === AutonomyCatalogue::SIGN_A_CONTRACT) {
            Approval::query()
                ->forOperation($approvalOperation)
                ->forSubject((string) $act->subjectType, (int) $act->subjectId)
                ->pending()
                ->where('payload_digest', '<>', (string) $act->digest())
                ->get()
                ->each(fn (Approval $stale) => $this->approvals->supersede((int) $stale->id, $by, 'asked_again'));
        }

        return $this->approvals->request(
            operation: $approvalOperation,
            by: $by,
            payload: $act->payload,
            legalEntityId: (int) $entity->id,
            subjectType: $act->subjectType,
            subjectId: $act->subjectId,
            subjectVersion: $act->subjectVersion,
            recipient: $act->recipient,
            note: $note,
            // Pressed twice, it is still one request.
            idempotencyKey: 'outward:'.$entity->id.':'.$act->digest(),
        );
    }

    /**
     * Write down that it was done, by somebody, outside this platform.
     *
     * @param  array{approval_id: int, evidence_document_id: int, done_on: string, reference?: ?string}  $given
     * @return array{0: ?LegalOutwardOutcome, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $given, User $by): array
    {
        $approval = Approval::query()
            ->whereKey((int) $given['approval_id'])
            ->where('legal_entity_id', '=', $entity->id)
            ->first();
        $operation = $approval === null ? null : self::operationOf((string) $approval->operation);

        if ($approval === null || $operation === null) {
            return [null, ['unknown:approval']];
        }

        [$act] = $this->acts->again($operation, $entity, $approval);
        $paper = LegalDocument::query()->whereKey((int) $given['evidence_document_id'])->where('legal_entity_id', '=', $entity->id)->with('attachment')->first();
        $shown = $paper?->attachment !== null && ! $paper->bytesAreGone() && $paper->attachment->stillReadableBy($this->companies->grantedIds());
        $on = (string) $given['done_on'];
        $zone = $this->clock->zoneOf($entity)['zone'];

        $problems = array_values(array_filter([
            $act === null || $act->payload === null || ! ApprovalDigest::matches($act->payload, (string) $approval->payload_digest) ? 'approval_of_something_else' : null,
            $approval->isApproved() ? null : 'approval_waiting',
            $shown ? null : 'unknown:document',
            // The paper that was put up to be signed shows what was agreed to, and not that it was signed.
            $shown && $act?->payload !== null && ($act->payload['document_id'] ?? null) === (int) $paper?->id ? 'evidence_is_the_paper_itself' : null,
            $on > $this->clock->today($entity)->toDateString() ? 'done_in_the_future' : null,
            // An approval does not reach back to what was done before it was given.
            $approval->decided_at !== null && $on < $approval->decided_at->setTimezone($zone)->toDateString() ? 'done_before_it_was_approved' : null,
        ]));

        if ($problems !== [] || $act === null || $act->payload === null || $paper === null) {
            return [null, $problems];
        }

        // Together, so that an approval is never used up with nothing written down for it. A refusal is
        // returned and not thrown, so that the gate's own record of it is kept.
        return DB::transaction(function () use ($entity, $act, $operation, $approval, $paper, $on, $given, $by): array {
            [$spent, $refused] = $this->approvals->consume((string) AutonomyCatalogue::approvalFor($operation), (int) $approval->id, $by, (array) $act->payload, 'outward-outcome:'.$operation.':'.$act->subjectId);

            if ($spent === null) {
                return [null, array_map(static fn (string $problem): string => match ($problem) {
                    'expired' => 'approval_expired',
                    'already_consumed' => 'approval_spent',
                    'digest_mismatch' => 'approval_of_something_else',
                    'approver_may_not_any_more' => 'approval_giver_may_not_any_more',
                    default => 'approval_waiting',
                }, $refused)];
            }

            $row = new LegalOutwardOutcome;
            $row->forceFill([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $act->companyId,
                'operation' => $operation,
                'subject_kind' => $act->subjectKind,
                'subject_id' => $act->subjectId,
                'approval_id' => (int) $spent->id,
                'payload_digest' => (string) $act->digest(),
                'evidence_document_id' => (int) $paper->id,
                'evidence_sha256' => (string) $paper->attachment?->sha256,
                'done_on' => $on,
                'reference' => ($given['reference'] ?? null) === null || trim((string) $given['reference']) === '' ? null : trim((string) $given['reference']),
                'recorded_by' => $by->id,
            ])->save();

            $this->audit->log(self::RECORDED, $row, [], [
                'legal_entity_id' => (int) $entity->id,
                'operation' => $operation,
                'approval_id' => (int) $spent->id,
                'payload_digest' => (string) $act->digest(),
                'evidence_document_id' => (int) $paper->id,
            ], $by, $act->companyId);

            return [$row, []];
        });
    }

    /** The act an approval is of, or null where it is not one of these. */
    public static function operationOf(string $approvalOperation): ?string
    {
        foreach (self::OPERATIONS as $operation) {
            if (AutonomyCatalogue::approvalFor($operation) === $approvalOperation) {
                return $operation;
            }
        }

        return null;
    }
}

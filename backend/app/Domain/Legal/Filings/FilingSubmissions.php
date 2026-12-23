<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\EntityClock;
use App\Domain\Support\ArtifactClass;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What was handed to an authority, and what the authority said.
 *
 * This is the only place a filing becomes submitted, accepted or rejected, and it takes a person
 * saying so, or an answer from the authority's own system. Making a file, downloading it or
 * approving it says none of the three.
 */
final class FilingSubmissions
{
    public const RECORDED = 'legal.filing_submission_recorded';

    public const RECEIPT_ADDED = 'legal.filing_receipt_added';

    public const OUTCOME_RECORDED = 'legal.filing_outcome_recorded';

    public function __construct(
        private readonly FilingReadiness $readiness,
        private readonly ApprovalGate $approvals,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** The day a document was handed in where it is owed: an evening in one country is the next day in another. */
    public static function handedInOn(LegalFilingSubmission $submission, LegalFiling $filing): string
    {
        return BusinessTime::dayOf($submission->submitted_at, self::zoneOf($filing));
    }

    /** The zone a filing's days are counted in: the one its deadline is in, or its entity's own. */
    private static function zoneOf(LegalFiling $filing): string
    {
        $clock = new EntityClock;
        $filing->loadMissing(['obligation', 'legalEntity']);

        return match (true) {
            $filing->obligation !== null => $clock->zoneFor($filing->obligation),
            $filing->legalEntity !== null => $clock->zoneOf($filing->legalEntity)['zone'],
            default => BusinessTime::zone(),
        };
    }

    /**
     * Write down that somebody handed an approved document in, somewhere outside this platform.
     *
     * It is about a document that was approved, and not about the filing as it stands today. An
     * entry posted in the books after it was handed in changes what the next version should say. It
     * does not change what the authority was given.
     *
     * Without the authority's number and without its receipt there is only somebody's word for it, so
     * they are asked to say in as many words that they have neither.
     *
     * @param  array{document_id?: ?int, submitted_at: string, submission_reference?: ?string, receipt_document_id?: ?int, nothing_to_show?: bool, note?: ?string}  $input
     * @return array{0: ?LegalFilingSubmission, 1: list<string>}
     */
    public function record(LegalFiling $filing, array $input, User $by): array
    {
        // A day on its own is a day where it is owed. The column keeps no offset, so it is told UTC.
        $at = CarbonImmutable::parse($input['submitted_at'], self::zoneOf($filing))->utc();
        $receipt = $input['receipt_document_id'] ?? null;
        $reference = self::textOrNull($input['submission_reference'] ?? null);
        $onTheirWord = $receipt === null && $reference === null;
        $saidSo = ($input['nothing_to_show'] ?? false) === true;
        $approved = FilingApproval::approvedDocuments($filing);
        $document = isset($input['document_id']) ? $approved->firstWhere('id', (int) $input['document_id']) : $approved->first();

        $problems = array_values(array_filter([
            $filing->isFiled() ? 'already_filed' : null,
            $document === null ? 'not_approved' : null,
            $document !== null && FilingApproval::hashInStorage($document) !== $document->content_sha256 ? 'file_not_as_approved' : null,
            $at->isFuture() ? 'submitted_in_the_future' : null,
            $receipt !== null && ! self::isOnFile($filing, (int) $receipt) ? 'unknown:document' : null,
            $onTheirWord && ! $saidSo ? 'nothing_to_show_for_it' : null,
        ]));

        if ($problems !== [] || $document === null) {
            return [null, $problems];
        }

        $row = $this->handedIn($filing, $document, $by, $at, [
            'channel' => LegalFilingSubmission::MANUAL,
            'submission_reference' => $reference,
            'receipt_document_id' => $receipt === null ? null : (int) $receipt,
            'said_nothing_to_show' => $onTheirWord,
            'note' => self::textOrNull($input['note'] ?? null),
        ]);

        return [$row, []];
    }

    /**
     * Write down that this platform handed it in, with what the authority's system answered.
     *
     * An acknowledgement says that something arrived. It is not an acceptance, whatever it is called.
     *
     * @param  array{reference: ?string, acknowledgement: array<string, mixed>}  $answered
     */
    public function recordSent(LegalFiling $filing, LegalFilingArtifact $document, string $connector, array $answered, User $by): LegalFilingSubmission
    {
        return $this->handedIn($filing, $document, $by, CarbonImmutable::now(), [
            'channel' => LegalFilingSubmission::CONNECTOR,
            'connector' => $connector,
            'submission_reference' => self::textOrNull($answered['reference']),
            'acknowledgement' => $answered['acknowledgement'],
        ]);
    }

    /**
     * Put the authority's receipt beside a submission that has none. One on record is evidence, and
     * another paper does not take its place.
     *
     * @return list<string>
     */
    public function addReceipt(LegalFilingSubmission $submission, int $documentId, User $by): array
    {
        $filing = $submission->filing;

        if (! $filing instanceof LegalFiling || ! self::isOnFile($filing, $documentId)) {
            return ['unknown:document'];
        }

        if ($submission->receipt_document_id !== null) {
            return ['receipt_already_recorded'];
        }

        $submission->forceFill(['receipt_document_id' => $documentId])->save();
        $this->audit->log(self::RECEIPT_ADDED, $submission, ['document_id' => $documentId], actor: $by, companyId: $filing->book()->companyId);

        return [];
    }

    /**
     * Write down what the authority decided.
     *
     * A person says so either way. Whether they say it from the authority's own paper or because
     * they were told is kept with the answer and shown beside it for good.
     *
     * @param  array{outcome: string, outcome_on: string, source: string, outcome_reason?: ?string, document_id?: ?int}  $input
     * @return list<string>
     */
    public function recordOutcome(LegalFilingSubmission $submission, array $input, User $by): array
    {
        /** @var LegalFiling $filing */
        $filing = $submission->filing;
        $on = CarbonImmutable::parse($input['outcome_on'])->toDateString();
        $paper = $input['document_id'] ?? null;
        $reason = self::textOrNull($input['outcome_reason'] ?? null);

        $problems = array_values(array_filter([
            $submission->outcome !== null ? 'outcome_already_recorded' : null,
            $on < self::handedInOn($submission, $filing) ? 'outcome_before_submission' : null,
            $on > BusinessTime::today(self::zoneOf($filing))->toDateString() ? 'outcome_in_the_future' : null,
            $input['outcome'] === LegalFilingSubmission::REJECTED && $reason === null ? 'rejection_without_a_reason' : null,
            $input['source'] === LegalFilingSubmission::EVIDENCE && $paper === null && ($submission->acknowledgement['outcome'] ?? null) === null ? 'evidence_not_named' : null,
            $paper !== null && ! self::isOnFile($filing, (int) $paper) ? 'unknown:document' : null,
        ]));

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($submission, $filing, $input, $on, $paper, $reason, $by): void {
            $submission->forceFill([
                'outcome' => $input['outcome'],
                'outcome_on' => $on,
                'outcome_reason' => $reason,
                'outcome_source' => $input['source'],
                'outcome_document_id' => $paper === null ? null : (int) $paper,
                'outcome_recorded_by' => $by->id,
                'outcome_recorded_at' => now(),
            ])->save();

            $filing->forceFill(['status' => $input['outcome'] === LegalFilingSubmission::ACCEPTED ? LegalFiling::ACCEPTED : LegalFiling::REJECTED])->save();

            if ($input['outcome'] === LegalFilingSubmission::ACCEPTED) {
                // The bytes are the ones that were approved. What is known about them has changed.
                $submission->artifact?->export?->forceFill(['artifact_class' => ArtifactClass::ACCEPTED_SUBMISSION])->save();
                PublishedProof::from($submission);
            }

            $this->audit->log(self::OUTCOME_RECORDED, $submission, [
                'legal_filing_id' => (int) $filing->id,
                'outcome' => $input['outcome'],
                'source' => $input['source'],
            ], actor: $by, companyId: $filing->book()->companyId);
        });

        return [];
    }

    /**
     * What the authority's own system answered about a filing it was handed.
     *
     * @param  array{outcome: string, on: string, reason: ?string, answer: array<string, mixed>}  $answer
     * @return list<string>
     */
    public function recordHeard(LegalFilingSubmission $submission, array $answer, User $by): array
    {
        if (! in_array($answer['outcome'], LegalFilingSubmission::OUTCOMES, true)) {
            // An answer nobody here can read is kept as nothing heard, never as a yes.
            return ['answer_not_understood'];
        }

        $submission->forceFill(['acknowledgement' => [...(array) $submission->acknowledgement, 'outcome' => $answer['answer']]]);

        return $this->recordOutcome($submission, [
            'outcome' => $answer['outcome'],
            'outcome_on' => $answer['on'],
            'source' => LegalFilingSubmission::EVIDENCE,
            'outcome_reason' => $answer['reason'],
        ], $by);
    }

    /** Why the filing is not a final one, approved on the document it has now. @return list<string> */
    public function whyNotFinal(LegalFiling $filing): array
    {
        if ($filing->isFiled() || $filing->status !== LegalFiling::APPROVED) {
            return [$filing->isFiled() ? 'already_filed' : 'not_approved'];
        }

        $read = $this->readiness->of($filing);

        return match (true) {
            $read['holding'] !== [] => array_map(static fn (string $check): string => 'held_by_'.$check, $read['holding']),
            $read['state'] !== FilingReadiness::READY_TO_SUBMIT => ['approval_not_standing'],
            default => [],
        };
    }

    /** @param  array<string, mixed>  $how */
    private function handedIn(LegalFiling $filing, LegalFilingArtifact $document, User $by, CarbonImmutable $at, array $how): LegalFilingSubmission
    {
        return DB::transaction(function () use ($filing, $document, $by, $at, $how): LegalFilingSubmission {
            $row = LegalFilingSubmission::query()->create([
                'legal_filing_id' => $filing->id,
                'company_id' => $filing->company_id,
                'legal_entity_id' => $filing->legal_entity_id,
                'artifact_id' => $document->id,
                'submitted_at' => $at,
                'submitted_by' => $by->id,
                ...$how,
            ]);

            $filing->forceFill(['status' => LegalFiling::SUBMITTED])->save();
            // Whatever was still being asked about it was about something that can no longer change.
            FilingApproval::closeWaiting($filing, $this->approvals, $by, 'handed_in');

            $this->audit->log(self::RECORDED, $row, [
                'legal_filing_id' => (int) $filing->id,
                'channel' => $row->channel,
                'document_id' => (int) $row->artifact_id,
                'said_nothing_to_show' => (bool) $row->said_nothing_to_show,
            ], actor: $by, companyId: $filing->book()->companyId);

            return $row;
        });
    }

    /** Whether a paper is on this entity's own file, and one that whoever names it could open. */
    private static function isOnFile(LegalFiling $filing, int $documentId): bool
    {
        return LegalDocument::query()
            ->openToWhoeverAsks()
            ->whereKey($documentId)
            ->where('legal_entity_id', '=', $filing->legal_entity_id)
            ->exists();
    }

    private static function textOrNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

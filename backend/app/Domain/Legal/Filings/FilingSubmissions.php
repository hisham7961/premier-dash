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

    /** The authority's system was asked, and no decision came of it. */
    public const ASKED = 'legal.filing_outcome_asked';

    /** Hours between two times the authority's system is asked about one filing: never less than this, */
    public const ASKED_AGAIN_AFTER = 1;

    /** and never more than this. A rejection can leave few days to put it right in. */
    public const ASKED_AGAIN_WITHIN = 24;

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

        return $row === null ? [null, ['already_filed']] : [$row, []];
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
        $now = CarbonImmutable::now();
        // The document has left. Whatever is wrong with the answer, that much is written down.
        $answered = self::keepable($answered);
        $reference = self::textOrNull($answered['reference']);

        return $this->writtenDown($filing, $document, $by, $now, [
            'channel' => LegalFilingSubmission::CONNECTOR,
            'connector' => $connector,
            'submission_reference' => $reference,
            'acknowledgement' => $answered['acknowledgement'],
            // Without a number of theirs there is nothing to ask about it by.
            'ask_again_at' => $reference === null ? null : self::nextAsking($now, $now),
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
        return $this->decided($submission, $input, $by);
    }

    /**
     * What the authority's own system answered when it was asked about a filing it was handed.
     *
     * A decision is recorded as the authority's. An answer that is none, or that lacks what a decision
     * has to have, changes nothing about the filing: it is kept as it came, for a person to read.
     *
     * @param  array{outcome: string, on: string, reason: ?string, answer: array<string, mixed>}|null  $answer  null while it has not decided
     * @param  ?User  $by  whoever asked, or nobody where this platform did by itself
     * @return list<string> why no decision is recorded, where there was an answer
     */
    public function recordHeard(LegalFilingSubmission $submission, ?array $answer, ?User $by): array
    {
        if ($answer === null) {
            $this->askedInVain($submission, LegalFilingSubmission::UNDECIDED, $by);

            return [];
        }

        $answer = self::keepable($answer);
        $heard = ['at' => CarbonImmutable::now()->toIso8601String(), ...$answer];
        $problems = in_array($answer['outcome'], LegalFilingSubmission::OUTCOMES, true) && self::isADay($answer['on'])
            ? $this->decided($submission, [
                'outcome' => $answer['outcome'],
                'outcome_on' => $answer['on'],
                'source' => LegalFilingSubmission::EVIDENCE,
                'outcome_reason' => $answer['reason'],
            ], $by, $heard)
            // Never taken for a yes.
            : ['answer_not_understood'];

        if ($problems !== [] && ! in_array('outcome_already_recorded', $problems, true)) {
            $this->askedInVain($submission, LegalFilingSubmission::UNREAD, $by, [...$heard, 'why' => $problems]);
        }

        return $problems;
    }

    /**
     * The authority's system was asked and did not answer. What went wrong is kept by its class and
     * never by its message, which may quote what was asked.
     *
     * @param  class-string<\Throwable>  $error
     */
    public function recordSilence(LegalFilingSubmission $submission, string $error, ?User $by): void
    {
        $this->askedInVain($submission, LegalFilingSubmission::SILENT, $by, error: $error);
    }

    /**
     * Take the turn of asking about it, before asking. However often the work is handed out, only one
     * of them asks, and one that was cut off is made up for at the next turn.
     */
    public function takeTurn(LegalFilingSubmission $submission): bool
    {
        $now = CarbonImmutable::now();

        return LegalFilingSubmission::query()
            ->whereKey($submission->id)
            ->whereNull('outcome')
            ->where('ask_again_at', '<=', $now)
            ->update(['ask_again_at' => self::nextAsking($submission->submitted_at, $now)]) === 1;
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

    /**
     * The first of two people who record the same hand-in. The other finds it recorded.
     *
     * @param  array<string, mixed>  $how
     * @return LegalFilingSubmission|null null where somebody recorded it since this filing was read
     */
    private function handedIn(LegalFiling $filing, LegalFilingArtifact $document, User $by, CarbonImmutable $at, array $how): ?LegalFilingSubmission
    {
        return DB::transaction(function () use ($filing, $document, $by, $at, $how): ?LegalFilingSubmission {
            self::holdFiling($filing);

            return $filing->isFiled() ? null : $this->writtenDown($filing, $document, $by, $at, $how);
        });
    }

    /** @param  array<string, mixed>  $how */
    private function writtenDown(LegalFiling $filing, LegalFilingArtifact $document, User $by, CarbonImmutable $at, array $how): LegalFilingSubmission
    {
        return DB::transaction(function () use ($filing, $document, $by, $at, $how): LegalFilingSubmission {
            self::holdFiling($filing);
            $row = LegalFilingSubmission::query()->create([
                'legal_filing_id' => $filing->id,
                'company_id' => $filing->company_id,
                'legal_entity_id' => $filing->legal_entity_id,
                'artifact_id' => $document->id,
                'submitted_at' => $at,
                'submitted_by' => $by->id,
                ...$how,
            ]);

            // What an authority decided about it meanwhile is not undone by a second hand-in.
            if (! $filing->isFiled()) {
                $filing->forceFill(['status' => LegalFiling::SUBMITTED])->save();
            }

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

    /**
     * @param  array{outcome: string, outcome_on: string, source: string, outcome_reason?: ?string, document_id?: ?int}  $input
     * @param  array<string, mixed>|null  $heard  what the authority's system answered, where it is known from there
     * @return list<string>
     */
    private function decided(LegalFilingSubmission $submission, array $input, ?User $by, ?array $heard = null): array
    {
        return DB::transaction(function () use ($submission, $input, $by, $heard): array {
            // Somebody can be writing an answer down while the platform is hearing it. The first one stands.
            self::hold($submission);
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
                // An answer of its system that nobody could take for a decision is a paper of its own.
                $input['source'] === LegalFilingSubmission::EVIDENCE && $paper === null && $heard === null && $submission->heard === [] ? 'evidence_not_named' : null,
                // And it is no paper for the opposite of what it says.
                $input['source'] === LegalFilingSubmission::EVIDENCE && $paper === null && $heard === null && self::saysOtherwise($submission->lastHeard(), $input['outcome']) ? 'its_system_said_otherwise' : null,
                $paper !== null && ! self::isOnFile($filing, (int) $paper) ? 'unknown:document' : null,
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $now = CarbonImmutable::now();
            $submission->forceFill([
                'outcome' => $input['outcome'],
                'outcome_on' => $on,
                'outcome_reason' => $reason,
                'outcome_source' => $input['source'],
                'outcome_document_id' => $paper === null ? null : (int) $paper,
                'outcome_recorded_by' => $by?->id,
                'outcome_recorded_at' => $now,
                'ask_again_at' => null,
                ...($heard === null ? [] : [
                    'asked_at' => $now, 'asked_by' => $by?->id, 'asked_came_to' => LegalFilingSubmission::DECIDED,
                    'heard' => [...$submission->heard, $heard],
                ]),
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

            return [];
        });
    }

    /**
     * The authority's system was asked and nothing was decided by it.
     *
     * @param  array<string, mixed>|null  $heard  what it answered all the same
     */
    private function askedInVain(LegalFilingSubmission $submission, string $cameTo, ?User $by, ?array $heard = null, ?string $error = null): void
    {
        DB::transaction(function () use ($submission, $cameTo, $by, $heard, $error): void {
            self::hold($submission);

            if ($submission->outcome !== null) {
                // Somebody wrote the answer down while this was asking.
                return;
            }

            $now = CarbonImmutable::now();
            $submission->forceFill([
                'asked_at' => $now,
                'asked_by' => $by?->id,
                'asked_came_to' => $cameTo,
                'ask_again_at' => self::nextAsking($submission->submitted_at, $now),
                'heard' => $heard === null || self::isTheSame($submission->lastHeard(), $heard) ? $submission->heard : [...$submission->heard, $heard],
            ])->save();

            // What it said stays on the record it is about. The trail says that it was asked and what came of it.
            $this->audit->log(self::ASKED, $submission, array_filter([
                'legal_filing_id' => (int) $submission->legal_filing_id,
                'came_to' => $cameTo,
                'error_class' => $error,
            ]), actor: $by, companyId: $submission->book()->companyId);
        });
    }

    /**
     * When it is asked again: after as long as it has waited so far, so that the pauses grow for as long
     * as there is no answer.
     */
    private static function nextAsking(CarbonImmutable $handedInAt, CarbonImmutable $now): CarbonImmutable
    {
        $waited = (int) $handedInAt->diffInMinutes($now);

        return $now->addMinutes(max(self::ASKED_AGAIN_AFTER * 60, min($waited, self::ASKED_AGAIN_WITHIN * 60)));
    }

    /** Where the filing stands now, with nobody else recording a hand-in of it until this is over. */
    private static function holdFiling(LegalFiling $filing): void
    {
        $filing->forceFill(['status' => LegalFiling::query()->whereKey($filing->id)->lockForUpdate()->firstOrFail()->status])->syncOriginalAttribute('status');
    }

    /** The row as it is now, with nobody else writing on it until this is over. */
    private static function hold(LegalFilingSubmission $submission): void
    {
        $now = LegalFilingSubmission::query()->whereKey($submission->id)->lockForUpdate()->firstOrFail();
        $submission->setRawAttributes($now->getAttributes(), sync: true);
    }

    /**
     * The same answer over again is one answer, whenever it came.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $now
     */
    private static function isTheSame(?array $before, array $now): bool
    {
        // The database keeps the keys in an order of its own.
        return $before !== null && array_diff_key($before, ['at' => true]) == array_diff_key($now, ['at' => true]);
    }

    /**
     * Whether the last thing its system answered names the other decision. A word nobody here knows names none.
     *
     * @param  array<string, mixed>|null  $heard
     */
    private static function saysOtherwise(?array $heard, string $outcome): bool
    {
        $said = $heard['outcome'] ?? null;

        return in_array($said, LegalFilingSubmission::OUTCOMES, true) && $said !== $outcome;
    }

    /**
     * What another system said, as far as the database takes it: a letter that is not in UTF-8 is marked
     * where it stood, and what is no letter at all is left out.
     */
    private static function keepable(mixed $said): mixed
    {
        return match (true) {
            is_string($said) => str_replace("\0", '', mb_scrub($said, 'UTF-8')),
            is_array($said) => array_combine(array_map(self::keepable(...), array_keys($said)), array_map(self::keepable(...), array_values($said))),
            default => $said,
        };
    }

    private static function isADay(mixed $said): bool
    {
        return is_string($said) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $said, $part) === 1
            && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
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

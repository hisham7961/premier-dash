<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Documents\Correspondence\Checklist;
use App\Domain\Legal\Documents\Correspondence\Exchange;
use App\Domain\Legal\Documents\Correspondence\NoticeReading;
use App\Domain\Legal\Documents\Correspondence\ResponseDeadline;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentLinks;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Approval;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\ProductRecall;
use App\Models\Task;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * A letter as a page shows it, and whether this reader may have it at all.
 *
 * What a letter asks for and when it is due are read off a paper, so each goes out with whether a
 * person has confirmed it and never as a plain value. A subject, a reference and a passage name
 * people and identify the business to the authority, so they are masked for a reader without the
 * grant. The kind of letter, how serious it is and where it stands are not.
 */
final class LegalCorrespondenceView
{
    public const RELATIONS = ['document.attachment', 'jurisdiction:id,name,name_ar', 'authority:id,name,name_ar', 'adverseEvent', 'recall'];

    public function __construct(
        private readonly LegalDocumentView $documents,
        private readonly CorrespondenceThread $letters,
        private readonly ApprovalGate $approvals,
        private readonly DocumentLinks $links,
        private readonly Exchange $exchange = new Exchange,
    ) {}

    /**
     * Let the reader through to this letter, or answer for them.
     *
     * Not found for another legal person's letter. Refused, with what may be said, for one that
     * belongs to a company they have lost.
     */
    public function admit(LegalEntity $entity, LegalCorrespondence $letter): void
    {
        abort_unless((int) $letter->legal_entity_id === (int) $entity->id, 404);

        if (! $this->letters->reaches($letter)) {
            throw new HttpResponseException(response()->json(['data' => $this->withheld($letter)], 403));
        }
    }

    /**
     * The same for writing it. One about a report of harm is written by whoever may read about the
     * person, because nobody else can tell what has to stay out of it.
     */
    public function admitWriter(LegalEntity $entity, LegalCorrespondence $letter, User $writer): void
    {
        $this->admit($entity, $letter);
        self::mayWrite($letter, $writer);
    }

    /** Asked before a letter is written, and before one that answers it is opened. */
    public static function mayWrite(LegalCorrespondence $letter, User $writer): void
    {
        if (! self::mayBeWrittenBy($letter, $writer)) {
            throw MissingPermission::of(Permissions::LEGAL_VIEW_ADVERSE_EVENTS, $writer);
        }
    }

    private static function mayBeWrittenBy(LegalCorrespondence $letter, User $writer): bool
    {
        return $letter->product_adverse_event_id === null || $writer->hasPermission(Permissions::LEGAL_VIEW_ADVERSE_EVENTS);
    }

    /** @return array<string, mixed> */
    public function withheld(LegalCorrespondence $letter): array
    {
        return [
            'id' => (int) $letter->id,
            'legal_entity_id' => (int) $letter->legal_entity_id,
            'withheld' => true,
            'reason' => 'This letter belongs to a company you no longer reach.',
            'reason_ar' => 'تنتمي هذه الرسالة إلى شركة لم تعد تصل إليها.',
        ];
    }

    /** @return array<string, mixed> */
    public function row(LegalCorrespondence $letter, User $reader, WorkingDays $calendar = new WorkingDays): array
    {
        if (! $this->letters->reaches($letter)) {
            return $this->withheld($letter);
        }

        $letter->loadMissing(self::RELATIONS);
        $words = DocumentDisclosure::visibleTo($reader)->parties;
        $masked = static fn (?string $text): ?string => $text === null || $words ? $text : DocumentDisclosure::MASK;
        $answered = ! $letter->isOutgoing() && $letter->isAnswered();

        return [
            'id' => (int) $letter->id,
            'legal_entity_id' => (int) $letter->legal_entity_id,
            'company_id' => $letter->company_id === null ? null : (int) $letter->company_id,
            'jurisdiction_id' => $letter->jurisdiction_id === null ? null : (int) $letter->jurisdiction_id,
            'authority_id' => $letter->authority_id === null ? null : (int) $letter->authority_id,
            'jurisdiction' => self::named($letter->jurisdiction),
            'authority' => self::named($letter->authority),

            'direction' => (string) $letter->direction,
            'classification' => (string) $letter->classification,
            'subject' => $masked((string) $letter->subject),
            'subject_ar' => $masked((string) $letter->subject_ar),
            'authority_reference' => $masked($letter->authority_reference),
            'masked' => ! $words,

            'received_on' => $letter->received_on?->toDateString(),
            'issued_on' => $letter->issued_on?->toDateString(),

            'requested_action' => $masked($letter->requested_action),
            'requested_action_ar' => $masked($letter->requested_action_ar),
            'requested_action_citation' => $letter->requested_action_citation,
            'requested_action_places' => NoticeReading::places($letter->requested_action_citation),
            'requested_action_confidence' => $letter->requested_action_confidence === null ? null : (string) $letter->requested_action_confidence,
            'requested_action_reviewed_at' => $letter->requested_action_reviewed_at?->toIso8601String(),
            'demand_actionable' => $letter->demandIsActionable(),

            'response_due_state' => (string) $letter->response_due_state,
            'response_due_at' => $letter->response_due_at?->toIso8601String(),
            'response_due_zone' => $letter->response_due_zone,
            'response_due_citation' => $letter->response_due_citation,
            'response_due_places' => NoticeReading::places($letter->response_due_citation),
            'response_due_confidence' => $letter->response_due_confidence === null ? null : (string) $letter->response_due_confidence,
            'response_due_reviewed_at' => $letter->response_due_reviewed_at?->toIso8601String(),
            'deadline_actionable' => $letter->deadlineIsActionable(),
            'deadline' => ResponseDeadline::of($letter, $answered, calendar: $calendar),
            'answered' => $answered,

            ...$this->amount($letter, $reader),

            'severity' => $letter->severity,
            'severity_reason' => $letter->severity_reason,
            'severity_reason_ar' => $letter->severity_reason_ar,
            'severity_inputs' => $letter->severity_inputs,

            'state' => (string) $letter->state,
            // Null for a paper this reader is not told about, as it is where there is none.
            'legal_document_id' => $letter->document === null ? null : (int) $letter->document->id,
            'replies_to_id' => $letter->replies_to_id === null ? null : (int) $letter->replies_to_id,
            'about' => self::about($letter),
        ];
    }

    /**
     * The report of harm or the recall it is about, which opens for whoever holds its company.
     *
     * @return array{kind: string, id: int, reference: string, link: string|null}|null
     */
    private static function about(LegalCorrespondence $letter): ?array
    {
        $case = $letter->recall ?? $letter->adverseEvent;

        return $case === null ? null : [
            'kind' => $case instanceof ProductRecall ? 'recall' : 'report',
            'id' => (int) $case->id,
            'reference' => (string) $case->reference,
            'link' => RecordPage::of(RecordPage::about($case), (int) $letter->legal_entity_id),
        ];
    }

    /**
     * One letter with everything known about it, and the exchange it is part of.
     *
     * @return array<string, mixed>
     */
    public function detail(LegalCorrespondence $letter, User $reader): array
    {
        $letter->load([
            ...self::RELATIONS, 'requirements.decider:id,name',
            'requirements.document' => static fn (Relation $found): Relation => $found->with(LegalDocumentView::RELATIONS),
        ]);
        $gone = (new Collection($letter->isOutgoing() ? $this->letters->papersWith($letter) : []))->load(LegalDocumentView::RELATIONS);
        $disclosure = DocumentDisclosure::visibleTo($reader);
        $letters = $this->exchange->lettersWith($letter);
        $reached = $letters->filter($this->letters->reaches(...))->values();
        $next = $this->exchange->next($reached);
        $history = array_map(static fn (array $entry): array => self::entry($entry, $disclosure), $this->exchange->timeline($reached));

        return $this->row($letter, $reader) + [
            'paper' => $this->paper($letter, $disclosure, $reader),
            'requirements' => $letter->requirements->map(fn (LegalCorrespondenceRequirement $item): array => $this->requirement($item, $disclosure, $reader))->all(),
            'checklist' => Checklist::standing($letter->requirements),
            'draft' => $this->draft($letter, $reader),
            // Whoever works on letters may write this one, and not only record what became of it.
            'may_be_written' => self::mayBeWrittenBy($letter, $reader),
            'approval' => $this->approval($letter, $reader, $disclosure),
            // Papers nobody could read, so nobody has looked in them for what may not leave.
            'enclosures_not_read' => count($this->letters->papersNobodyRead($letter)),
            'enclosures' => $gone->map(fn (LegalDocument $document): array => $this->documents->row($document, $reader))->all(),
            'tasks' => $this->tasks($letter, $disclosure, $reader),
            'evidence' => $this->evidence($letter, $reader),
            'letters' => $letters->map(fn (LegalCorrespondence $one): array => $this->mention($one, $disclosure))->all(),
            // Approving a letter is what moves it, so it is told once: by the decision and its note.
            'timeline' => array_values(array_filter($history, static fn (array $entry): bool => $entry['kind'] !== 'moved' || $entry['to'] !== CorrespondenceVocabulary::APPROVED)),
            'next_deadline' => $next,
            // The moves of this letter alone, for whoever asks about it and not the exchange.
            'history' => array_values(array_map(static fn (array $entry): array => [
                'from_state' => $entry['from'],
                'to_state' => $entry['to'],
                'at' => $entry['at'],
                'by' => $entry['by'],
                'approval_id' => $entry['approval_id'],
                'has_proof' => $entry['proof_kind'] !== null,
                'proof_kind' => $entry['proof_kind'],
            ], array_filter($history, static fn (array $entry): bool => $entry['kind'] === 'moved' && $entry['correspondence_id'] === (int) $letter->id))),
            'available_transitions' => CorrespondenceVocabulary::TRANSITIONS[(string) $letter->state] ?? [],
            'from_the_officer' => OfficerTrace::of('letter', (int) $letter->id),
        ];
    }

    /**
     * One saved version, as it was written.
     *
     * @return array<string, mixed>
     */
    public function version(LegalCorrespondence $letter, LegalCorrespondenceDraft $draft, User $reader): array
    {
        $visible = DocumentDisclosure::visibleTo($reader)->parties;
        // What left is told as it left. What is still here is told as it stands.
        $paragraphs = (array) $draft->paragraphs;
        $paragraphs = in_array((string) $letter->state, CorrespondenceVocabulary::NOT_SENT, true)
            ? StatementSupport::whileItIsHere($paragraphs)
            : $paragraphs;

        return [
            'version' => (int) $draft->version,
            'method' => (string) $draft->method,
            ...self::whoWrote($letter, $draft),
            'authored_at' => $draft->authored_at?->toIso8601String(),
            'text_sha256' => (string) $draft->text_sha256,
            'unsupported' => StatementSupport::unsupportedAmong($paragraphs),
            'gaps' => (int) $draft->gaps,
            'masked' => ! $visible,
            // Every word of a reply is about the business and the authority. All of it or none.
            'paragraphs' => $visible ? $this->paragraphs($paragraphs) : [],
        ];
    }

    /**
     * Whoever saved a version. Of a reply the officer drew up the first is its own, and each later one is a person's.
     *
     * @return array{author: ?string, by_the_officer: bool}
     */
    private static function whoWrote(LegalCorrespondence $letter, LegalCorrespondenceDraft $draft): array
    {
        $itsOwn = (int) $draft->version === 1 && $letter->isTheOfficers();

        return ['author' => $itsOwn ? null : $draft->author?->name, 'by_the_officer' => $itsOwn];
    }

    /**
     * The answer to an act on a letter: the letter as it now is, or why it was refused.
     *
     * @param  array{0: LegalCorrespondence|null, 1: list<string>}  $outcome
     */
    public function answer(array $outcome, User $reader, int $status = 200): JsonResponse
    {
        [$letter, $problems] = $outcome;

        return $letter === null
            ? self::refused($problems)
            // Said beside every letter, so that no client draws a button that appears to send it.
            : response()->json(['data' => $this->detail($letter, $reader) + ['transmission' => 'blocked']], $status);
    }

    /** @param  list<string>  $problems */
    public static function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'This could not be done to the letter.',
            'message_ar' => 'تعذّر تنفيذ هذا الإجراء على الرسالة.',
            'problems' => $problems,
        ], 422);
    }

    /** Whether a document is part of this letter's file, so that it may be fetched through it. */
    public function holds(LegalCorrespondence $letter, LegalDocument $document): bool
    {
        return isset($this->file($letter)[(int) $document->id]);
    }

    /**
     * Another letter of the exchange, by what tells it apart.
     *
     * @return array<string, mixed>
     */
    private function mention(LegalCorrespondence $letter, DocumentDisclosure $disclosure): array
    {
        return $this->letters->reaches($letter) ? [
            'id' => (int) $letter->id,
            'direction' => (string) $letter->direction,
            'state' => (string) $letter->state,
            'subject' => $disclosure->parties ? (string) $letter->subject : DocumentDisclosure::MASK,
            'subject_ar' => $disclosure->parties ? (string) $letter->subject_ar : DocumentDisclosure::MASK,
            'replies_to_id' => $letter->replies_to_id === null ? null : (int) $letter->replies_to_id,
        ] : $this->withheld($letter);
    }

    /**
     * What the letter puts a figure on. An exposure of the business, so it costs that grant, and where
     * the letter is a tax assessment what any amount of tax costs.
     *
     * @return array<string, mixed>
     */
    private function amount(LegalCorrespondence $letter, User $reader): array
    {
        $lacks = $reader->firstMissing($letter->classification === CorrespondenceVocabulary::TAX_ASSESSMENT
            ? TaxDisclosure::MODELLED
            : [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $visible = $lacks === null;
        $places = CurrencyPrecision::for((string) $letter->stated_currency);

        return [
            'stated_amount' => $letter->stated_amount === null || ! $visible ? null : [
                'amount' => self::asWritten((string) $letter->stated_amount, $places),
                'currency' => (string) $letter->stated_currency,
                'decimals' => $places,
            ],
            'stated_amount_withheld' => $letter->stated_amount !== null && ! $visible,
            'stated_amount_withheld_because' => $letter->stated_amount === null ? null : MissingPermission::field($lacks, $reader),
        ];
    }

    /** With the places its currency carries, and with more only where the letter gave more. */
    private static function asWritten(string $stored, int $places): string
    {
        $amount = BigDecimal::of($stored)->strippedOfTrailingZeros();

        return (string) $amount->toScale(max($places, $amount->getScale()));
    }

    /**
     * The paper the authority sent, how it was read, and the passages the letter's fields came from.
     *
     * @return array<string, mixed>|null
     */
    private function paper(LegalCorrespondence $letter, DocumentDisclosure $disclosure, User $reader): ?array
    {
        $document = $letter->document;

        if ($document === null) {
            return null;
        }

        $reading = LegalDocumentExtraction::query()->where('legal_document_id', $document->id)->orderByDesc('version')->first();
        $read = LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->whereNull('superseded_by_id')
            ->whereNull('rejected_at')
            ->whereIn('fact_key', [LegalFactKey::DOCUMENT_PERIOD, LegalFactKey::DOCUMENT_DATE, LegalFactKey::DOCUMENT_AMOUNT])
            ->with(['extraction:id,version', 'verifiedBy:id,name', 'rejectedBy:id,name'])
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->orderBy('id')
            ->get();
        $shown = static fn (Collection $facts): array => $facts->map(static fn (LegalEntityFact $fact): array => $disclosure->value($fact, $document))->values()->all();

        return [
            'document' => $this->documents->row($document, $reader),
            'reading' => $reading === null ? null : $disclosure->reading($reading),
            'demands' => $reading === null ? [] : LegalDocumentFinding::query()
                ->where('legal_document_extraction_id', $reading->id)
                ->where('clause', Clause::DEMAND)
                ->where('found', true)
                ->with(DocumentDisclosure::CLAUSE_WITH)
                ->orderBy('cited_page')
                ->orderBy('cited_line')
                ->get()
                ->map(static fn (LegalDocumentFinding $finding): array => $disclosure->clause($finding, $document))
                ->all(),
            // Every day and period to answer by that the paper gives. Two that differ are shown side
            // by side, because choosing between them is the reader's.
            'deadlines' => $shown($read->filter(static fn (LegalEntityFact $fact): bool => $fact->fact_key === LegalFactKey::DOCUMENT_PERIOD
                || ($fact->fact_key === LegalFactKey::DOCUMENT_DATE && ($fact->value['kind'] ?? '') === 'response_due'))),
            // Every amount it gives, each with what the words beside it say it is for. None of them is what
            // the letter states until somebody takes one over.
            'amounts' => $shown($read->where('fact_key', LegalFactKey::DOCUMENT_AMOUNT)),
        ];
    }

    /** @return array<string, mixed> */
    private function requirement(LegalCorrespondenceRequirement $item, DocumentDisclosure $disclosure, User $reader): array
    {
        $words = static fn (?string $text): ?string => $text === null || $disclosure->parties ? $text : DocumentDisclosure::MASK;

        return [
            'id' => (int) $item->id,
            'title' => $words((string) $item->title),
            'title_ar' => $words($item->title_ar),
            'is_required' => (bool) $item->is_required,
            'state' => (string) $item->state,
            // Found once and since retired or removed: the item says found and there is nothing to send.
            'is_answered' => $item->isAnswered(),
            'document' => $item->document === null ? null : $this->documents->row($item->document, $reader),
            'note' => $words($item->note),
            'quote' => $words($item->quote),
            'cited_page' => $item->cited_page,
            'cited_line' => $item->cited_line,
            'decided_by' => $item->decider?->name,
            'decided_at' => $item->decided_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function draft(LegalCorrespondence $letter, User $reader): ?array
    {
        $versions = $letter->isOutgoing() ? $letter->drafts()->with('author:id,name')->get() : new Collection;
        $latest = $versions->first();

        if (! $latest instanceof LegalCorrespondenceDraft) {
            return null;
        }

        return $this->version($letter, $latest, $reader) + [
            'versions' => $versions->map(static fn (LegalCorrespondenceDraft $draft): array => [
                'version' => (int) $draft->version,
                'method' => (string) $draft->method,
                ...self::whoWrote($letter, $draft),
                'authored_at' => $draft->authored_at?->toIso8601String(),
                'unsupported' => (int) $draft->unsupported,
                'gaps' => (int) $draft->gaps,
            ])->all(),
        ];
    }

    /**
     * The paragraphs with the documents they cite named, where this reader reaches them.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return list<array<string, mixed>>
     */
    private function paragraphs(array $paragraphs): array
    {
        $cited = collect($paragraphs)->flatMap(static fn (array $paragraph): array => $paragraph['rests_on'] ?? [])->pluck('document_id')->filter()->unique();
        $documents = LegalDocument::query()->whereKey($cited->all())->with('attachment')->get()->keyBy('id');

        return array_map(function (array $paragraph) use ($documents): array {
            $paragraph['rests_on'] = array_map(function (array $source) use ($documents): array {
                $document = isset($source['document_id']) ? $documents->get($source['document_id']) : null;

                return match (true) {
                    ! isset($source['document_id']) => $source,
                    // Not among the documents this reader is told of, so not by its number either.
                    $document === null => ['kind' => $source['kind'], 'withheld' => true],
                    ! $this->documents->reaches($document) => ['kind' => $source['kind'], 'document_id' => $source['document_id'], 'withheld' => true],
                    default => $source + ['title' => (string) $document->title, 'title_ar' => (string) $document->title_ar],
                };
            }, $paragraph['rests_on'] ?? []);

            return $paragraph;
        }, $paragraphs);
    }

    /**
     * The latest request to approve this letter, and whether it is of the letter as it now stands.
     *
     * @return array<string, mixed>|null
     */
    private function approval(LegalCorrespondence $letter, User $reader, DocumentDisclosure $disclosure): ?array
    {
        $latest = $letter->isOutgoing()
            ? Approval::query()
                ->forOperation(ApprovalOperation::CORRESPONDENCE_SEND)
                ->forSubject(LegalCorrespondence::class, (int) $letter->id)
                ->with(['requester:id,name', 'decider:id,name'])
                ->orderByDesc('id')
                ->first()
            : null;

        if ($latest === null) {
            return null;
        }

        $words = static fn (?string $text): ?string => $text === null || $disclosure->parties ? $text : DocumentDisclosure::MASK;

        return [
            'id' => (int) $latest->id,
            'operation' => (string) $latest->operation,
            'status' => (string) $latest->status,
            'payload_digest' => (string) $latest->payload_digest,
            'covers_this_letter' => hash_equals((string) $latest->payload_digest, ApprovalDigest::of($this->letters->payloadFor($letter))),
            'requested_by' => $latest->requester?->name,
            'requested_at' => $latest->requested_at?->toIso8601String(),
            'request_note' => $words($latest->request_note),
            'decided_by' => $latest->decider?->name,
            'decided_at' => $latest->decided_at?->toIso8601String(),
            // Closed by the platform when the letter changed, and the note is then a word for that.
            'decision_note' => $latest->status === Approval::SUPERSEDED ? null : $words($latest->decision_note),
            'expires_at' => $latest->expires_at?->toIso8601String(),
            'has_lapsed' => $latest->isApproved() && ! $latest->wasConsumed() && $latest->hasExpired(),
            'consumed_at' => $latest->consumed_at?->toIso8601String(),
            'may_decide' => $latest->isPending() && $this->approvals->mayDecideThis($reader, $latest),
            'needs_a_recent_password' => true,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function tasks(LegalCorrespondence $letter, DocumentDisclosure $disclosure, User $reader): array
    {
        return $letter->tasks()
            ->with(['assignee:id,name', 'completionDocument:id,legal_entity_id'])
            ->get()
            ->map(static function (Task $task) use ($letter, $disclosure, $reader): array {
                // The letter in hand is the subject, so the deadline is read from it.
                $task->setRelation('subject', $letter);

                return [
                    'id' => (int) $task->id,
                    'title' => $disclosure->parties ? (string) $task->title : null,
                    'detail' => $disclosure->parties ? $task->detail : null,
                    'masked' => ! $disclosure->parties,
                    'state' => (string) $task->state,
                    'is_settled' => $task->isSettled(),
                    'blocked_reason' => $disclosure->parties ? $task->blocked_reason : null,
                    'assigned_to' => $task->assigned_to === null ? null : (int) $task->assigned_to,
                    'assignee_name' => WhoHasIt::named($task, $reader),
                    'who_has_it' => WhoHasIt::of($task, $reader),
                    'target_on' => $task->target_on?->toDateString(),
                    'statutory_due_on' => $task->statutoryDueOn(),
                    'deadline_absence' => $task->deadlineAbsence(),
                    'target_misses_the_deadline' => $task->targetMissesTheDeadline(),
                    'completed_at' => $task->completed_at?->toIso8601String(),
                    'completion_note' => $disclosure->parties ? $task->completion_note : null,
                    'completion_document_id' => $task->completionDocument === null ? null : (int) $task->completionDocument->id,
                    'hand_on' => WorkHolder::handOn($task, $reader),
                ];
            })
            ->all();
    }

    /**
     * Every paper in this letter's file, and what it is there as.
     *
     * @return list<array<string, mixed>>
     */
    private function evidence(LegalCorrespondence $letter, User $reader): array
    {
        $file = $this->file($letter);

        return LegalDocument::query()
            ->whereKey(array_keys($file))
            ->with(LegalDocumentView::RELATIONS)
            ->orderBy('id')
            ->get()
            ->map(fn (LegalDocument $document): array => $this->documents->row($document, $reader) + ['held_as' => $file[(int) $document->id]])
            ->all();
    }

    /** @return array<int, list<string>> document id => letter, proof, enclosure, work or linked */
    private function file(LegalCorrespondence $letter): array
    {
        $file = [];
        $add = static function (?int $id, string $as) use (&$file): void {
            if ($id !== null) {
                $file[$id] = array_values(array_unique([...($file[$id] ?? []), $as]));
            }
        };

        $add($letter->legal_document_id === null ? null : (int) $letter->legal_document_id, 'letter');
        $letter->events()->whereNotNull('proof_document_id')->pluck('proof_document_id')->each(static fn (mixed $id) => $add((int) $id, 'proof'));

        foreach ($letter->isOutgoing() ? $this->letters->papersWith($letter) : [] as $document) {
            $add((int) $document->id, (int) $document->id === (int) $letter->legal_document_id ? 'letter' : 'enclosure');
        }

        if (! $letter->isOutgoing()) {
            $letter->requirements()->whereNotNull('legal_document_id')->pluck('legal_document_id')->each(static fn (mixed $id) => $add((int) $id, 'enclosure'));
        }

        $letter->tasks()->whereNotNull('completion_document_id')->pluck('completion_document_id')->each(static fn (mixed $id) => $add((int) $id, 'work'));

        foreach ($this->links->documentsFor('correspondence', (int) $letter->id) as $document) {
            $add((int) $document->id, 'linked');
        }

        return $file;
    }

    /**
     * One thing that happened, without the words this reader may not see.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private static function entry(array $entry, DocumentDisclosure $disclosure): array
    {
        $words = $entry['words'] ?? [];
        unset($entry['words']);

        return $entry + ($disclosure->parties
            ? $words
            : array_map(static fn (): string => DocumentDisclosure::MASK, $words));
    }

    /** @return array{id: int, name: string, name_ar: ?string}|null */
    private static function named(mixed $row): ?array
    {
        return $row === null ? null : [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'name_ar' => $row->name_ar === null ? null : (string) $row->name_ar,
        ];
    }
}

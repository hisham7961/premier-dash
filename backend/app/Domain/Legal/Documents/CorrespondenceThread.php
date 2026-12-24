<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\Correspondence\NoticeReading;
use App\Domain\Legal\Documents\Correspondence\ResponseDeadline;
use App\Domain\Legal\Documents\Correspondence\SeverityGrade;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Products\WordsAboutAPerson;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One letter to or from an authority, and the only writer of it and of its state.
 *
 * Every method returns `[$row, $problems]`, like the other writers of this module.
 *
 * A letter moves only along the moves {@see CorrespondenceVocabulary::TRANSITIONS} lists. Sent,
 * received, rejected and accepted say what happened between us and an authority, so each needs its
 * proof: a stored receipt, or a reference with who gave it and when. The table refuses them
 * without one too.
 *
 * "Sent" records that a person sent something. Nothing here sends it, and there is no transport
 * anywhere under this namespace for it to be sent by.
 *
 * What an approval covers is {@see payloadFor()}: the words in both languages, the enclosures by
 * their hashes, and who it is for. Approving records that somebody agreed to exactly that. The same
 * description is made again when the letter is marked as approved and when it is recorded as sent,
 * and where it has changed in between, the approval does not cover it.
 */
final class CorrespondenceThread
{
    /** What may be corrected about a letter after it was opened. */
    private const CHANGEABLE = [
        'classification', 'subject', 'subject_ar', 'company_id', 'jurisdiction_id', 'authority_id',
        'authority_reference', 'issued_on', 'received_on', 'legal_document_id',
        'stated_amount', 'stated_currency', 'requested_action_ar',
    ];

    /** What a letter of ours is about, beside a letter it answers. Whoever opens it says so once. */
    private const CASES = ['product_adverse_event_id', 'product_recall_id'];

    /** A letter about a report of harm repeats something the report keeps about a person. */
    public const ABOUT_A_PERSON = 'about_a_person:text';

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly ApprovalGate $approvals,
        private readonly DocumentRegister $documents,
        private readonly WordsAboutAPerson $words,
        private readonly NoticeReading $reading = new NoticeReading,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Record a letter that came, or open one of ours.
     *
     * A letter that came opens as received and needs the proof that it did. One of ours opens as a
     * draft, which claims nothing about anybody. What the paper itself says fills in what was left
     * empty, as a reading somebody still has to confirm.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function open(array $attributes, ?User $by): array
    {
        $entityId = (int) ($attributes['legal_entity_id'] ?? 0);
        $incoming = ($attributes['direction'] ?? null) === CorrespondenceVocabulary::INCOMING;
        [$proof, $unproved] = $this->proofFrom($attributes, $entityId);
        // A draft of ours claims nothing, so it needs no proof. One named all the same has to be real.
        $problems = [
            ...$this->problemsWith($attributes, $entityId),
            ...array_diff($unproved, $incoming ? [] : ['required:proof']),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        $columns = $this->writable($attributes);
        // An authority is somewhere, so naming it names the place whose clock and law these are.
        $columns['jurisdiction_id'] ??= LegalAuthority::query()->whereKey($columns['authority_id'] ?? null)->value('jurisdiction_id');
        $columns = [...$columns, ...$this->caseOf($columns)];

        if ($this->tellsOfThePerson(new LegalCorrespondence($columns), $columns + ['note' => $attributes['note'] ?? null], $by)) {
            return [null, [self::ABOUT_A_PERSON]];
        }

        if ($incoming && ($columns['legal_document_id'] ?? null) !== null) {
            $columns = [...$columns, ...$this->reading->proposals(LegalDocument::query()->findOrFail($columns['legal_document_id']), $columns)];
        }

        $opensAt = $incoming ? CorrespondenceVocabulary::RECEIVED : CorrespondenceVocabulary::INTERNAL_DRAFT;

        $letter = DB::transaction(function () use ($columns, $attributes, $by, $opensAt, $proof): LegalCorrespondence {
            $letter = LegalCorrespondence::query()->create([...$columns, 'state' => $opensAt, 'recorded_by' => $by?->id]);
            $this->event($letter, null, $opensAt, $by, $proof, null, $attributes['note'] ?? null);

            $this->audit->log('legal.correspondence.opened', $letter, [], [
                'legal_entity_id' => (int) $letter->legal_entity_id,
                'direction' => (string) $letter->direction,
                'classification' => (string) $letter->classification,
                'state' => $opensAt,
                ...array_filter($letter->only(self::CASES)),
            ], $by);

            return $letter;
        });

        return [$letter, []];
    }

    /**
     * Correct what is recorded about a letter, or attach the paper to it.
     *
     * What it asks for and when it is due are not here: those are read off the letter, and
     * {@see reviewExtraction()} is where a person settles them.
     *
     * @param  array<string, mixed>  $changes
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function amend(LegalCorrespondence $letter, array $changes, User $by): array
    {
        if (! $this->entities->isGranted((int) $letter->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $changes = $this->normalised(array_intersect_key($changes, array_flip(self::CHANGEABLE)));

        return DB::transaction(function () use ($letter, $changes, $by): array {
            $held = LegalCorrespondence::query()->whereKey($letter->id)->lockForUpdate()->firstOrFail();

            if ($held->isOutgoing() ? ! $held->isDraft() : $held->isTerminal()) {
                return [null, ['not_editable:'.(string) $held->state]];
            }

            $problems = $this->problemsWith([...$held->attributesToArray(), ...$changes], (int) $held->legal_entity_id, $changes);

            if ($held->isAboutACase() && array_key_exists('company_id', $changes) && (int) $changes['company_id'] !== (int) $held->company_id) {
                // Read by whoever holds that company, so it would show the case to people who may not open it.
                $problems[] = 'belongs_to_its_case:company';
            }

            if ($problems === [] && $this->tellsOfThePerson($held, $changes, $by)) {
                $problems[] = self::ABOUT_A_PERSON;
            }

            if ($problems !== []) {
                return [null, $problems];
            }

            $held->fill($changes);

            if (! $held->isOutgoing()) {
                if ($held->isDirty('legal_document_id') && $held->legal_document_id !== null) {
                    $this->fillFrom($held, LegalDocument::query()->findOrFail($held->legal_document_id));
                }

                if ($held->isDirty(['received_on', 'issued_on', 'jurisdiction_id'])) {
                    $this->countAgain($held);
                }

                if ($held->isDirty('jurisdiction_id') && $held->response_due_at !== null && ! $held->deadlineIsSettled()) {
                    // The same day, by the clock of the place the letter is now said to be from.
                    $zone = NoticeReading::zoneOf($held->jurisdiction_id);
                    $held->forceFill([
                        'response_due_at' => CarbonImmutable::parse((string) $held->responseDueOn(), $zone)->startOfDay(),
                        'response_due_zone' => $zone,
                    ]);
                }
            }

            $changed = array_values(array_diff(array_keys($held->getDirty()), ['updated_at']));

            if ($changed === []) {
                return [$held, []];
            }

            $held->save();

            // Which columns, and not what was in them: a subject and a reference name people.
            $this->audit->log('legal.correspondence.amended', $held, [], [
                'legal_entity_id' => (int) $held->legal_entity_id,
                'fields' => $changed,
            ], $by);

            $this->contentsChanged($held, $by);

            return $held->isOutgoing() ? [$held->fresh(), []] : $this->grade($held, $by);
        });
    }

    /**
     * Move a letter to another state.
     *
     * The proof is looked at before the approval is spent, and everything happens under one lock,
     * so a move that is refused leaves the approval unspent and two people cannot both make it.
     *
     * @param  array<string, mixed>  $proof  `proof_document_id`, or `proof_reference`, `proof_party` and `proof_received_on`
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function move(
        LegalCorrespondence $thread,
        string $to,
        User $by,
        array $proof = [],
        ?int $approvalId = null,
        ?string $note = null,
    ): array {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! CorrespondenceVocabulary::stateExists($to)) {
            return [null, ['unknown:state']];
        }

        return DB::transaction(function () use ($thread, $to, $by, $proof, $approvalId, $note): array {
            $held = LegalCorrespondence::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();
            $from = (string) $held->state;

            if (! CorrespondenceVocabulary::mayMove($from, $to)) {
                return [null, ['illegal_transition:'.$from.'->'.$to]];
            }

            [$given, $unproved] = CorrespondenceVocabulary::isExternal($to) ? $this->proofFrom($proof, (int) $held->legal_entity_id) : [[], []];
            $sending = $to === CorrespondenceVocabulary::SENT;

            $problems = array_values(array_filter([
                ...$unproved,
                $sending && $approvalId === null ? 'required:approval' : null,
                ! $sending && $approvalId !== null ? 'not_applicable:approval' : null,
            ]));

            if ($problems === [] && $this->tellsOfThePerson($held, [...$given, 'note' => $note], $by)) {
                $problems[] = self::ABOUT_A_PERSON;
            }

            if ($problems !== []) {
                return [null, $problems];
            }

            [$approval, $problems] = match ($to) {
                CorrespondenceVocabulary::APPROVED => $this->standingApproval($held),
                CorrespondenceVocabulary::SENT => $this->approvals->consume(
                    ApprovalOperation::CORRESPONDENCE_SEND,
                    (int) $approvalId,
                    $by,
                    $this->payloadFor($held),
                    'legal_correspondence:'.$held->id,
                ),
                default => [null, []],
            };

            if ($problems !== []) {
                // Returned and not thrown, so that the gate's own record of the refusal is kept.
                return [null, array_map(static fn (string $problem): string => 'approval:'.$problem, $problems)];
            }

            $held->forceFill(['state' => $to])->save();
            $this->event($held, $from, $to, $by, $given, $approval === null ? null : (int) $approval->id, $note);

            $this->audit->log(
                'legal.correspondence.state_changed',
                $held,
                ['state' => ['from' => $from, 'to' => $to]],
                [
                    'legal_entity_id' => (int) $held->legal_entity_id,
                    'approval_id' => $approval?->id,
                    'payload_digest' => $approval?->payload_digest,
                    'proof' => array_keys($given),
                ],
                $by,
            );

            if ($to === CorrespondenceVocabulary::WITHDRAWN) {
                $this->endPending($held, $by, 'withdrawn');
            }

            $answered = $sending ? $held->repliesTo()->first() : null;

            if ($answered instanceof LegalCorrespondence) {
                // Its clock has stopped, so it is graded without one.
                $this->grade($answered, $by);
            }

            return [$held->fresh(), []];
        });
    }

    /**
     * Everything an approval of this letter covers, which is everything a person sending it sends.
     *
     * The severity and the time of the last change are left out: neither goes to anybody, and
     * grading a letter again must not undo an approval.
     *
     * @return array<string, mixed>
     */
    public function payloadFor(LegalCorrespondence $thread): array
    {
        $draft = $thread->latestDraft()->first();
        $paragraphs = StatementSupport::whileItIsHere((array) $draft?->paragraphs);

        return [
            'correspondence_id' => (int) $thread->id,
            'legal_entity_id' => (int) $thread->legal_entity_id,
            'authority_id' => $thread->authority_id === null ? null : (int) $thread->authority_id,
            'authority_reference' => $thread->authority_reference,
            'replies_to_id' => $thread->replies_to_id === null ? null : (int) $thread->replies_to_id,
            'direction' => (string) $thread->direction,
            'classification' => (string) $thread->classification,
            'subject' => (string) $thread->subject,
            'subject_ar' => (string) $thread->subject_ar,
            'requested_action' => $thread->requested_action,
            // Only where there is one: a line more would undo every approval given to another letter.
            ...array_map(intval(...), array_filter($thread->only(self::CASES), static fn (mixed $id): bool => $id !== null)),
            'text' => $draft === null ? null : [
                'version' => (int) $draft->version,
                'sha256' => (string) $draft->text_sha256,
                'paragraphs' => array_map(static fn (array $paragraph): array => [
                    'en' => $paragraph['text'] ?? null,
                    'ar' => $paragraph['text_ar'] ?? null,
                    // Shown to whoever approves, because it is what they are taking on trust.
                    'supported' => $paragraph['supported'] ?? null,
                ], $paragraphs),
                'unsupported' => StatementSupport::unsupportedAmong($paragraphs),
            ],
            'attachments' => array_map(static fn (LegalDocument $document): array => [
                'document_id' => (int) $document->id,
                'version' => (int) $document->version,
                'sha256' => $document->attachment?->sha256,
            ], $this->enclosures($thread)),
        ];
    }

    /**
     * The papers that go with a letter: the letter itself where it is a file, and what was found for it.
     *
     * What is found is ticked off on the list of the letter being answered, so a reply takes that
     * list as well as its own. In one order, because the approval hashes it.
     *
     * @return list<LegalDocument>
     */
    public function enclosures(LegalCorrespondence $thread): array
    {
        $found = LegalCorrespondenceRequirement::query()
            ->whereIn('legal_correspondence_id', array_filter([(int) $thread->id, $thread->isOutgoing() ? $thread->replies_to_id : null]))
            ->with('document.attachment')
            ->get()
            ->filter(static fn (LegalCorrespondenceRequirement $item): bool => $item->isAnswered())
            ->map(static fn (LegalCorrespondenceRequirement $item): LegalDocument => $item->document);

        return collect([$thread->document()->whereNull('privileged_at')->with('attachment')->first(), ...$found])
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->values()
            ->all();
    }

    /**
     * What went with a letter that was sent, as it was approved, and what goes with one still here.
     *
     * A paper found for it, retired or removed after it left is no part of what left.
     *
     * @return list<LegalDocument>
     */
    public function papersWith(LegalCorrespondence $letter): array
    {
        $spent = ! $letter->isOutgoing() ? null : Approval::query()
            ->forOperation(ApprovalOperation::CORRESPONDENCE_SEND)
            ->forSubject(LegalCorrespondence::class, (int) $letter->id)
            ->whereNotNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        return $spent === null ? $this->enclosures($letter) : LegalDocument::query()
            ->whereKey(array_column((array) ($spent->payload['attachments'] ?? []), 'document_id'))
            ->with('attachment')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** Why the file this letter is written in may not go out, where it is a file and may not. */
    private static function fileThatMayNotLeave(LegalCorrespondence $letter): ?string
    {
        $file = $letter->legal_document_id === null ? null : $letter->document()->first();

        return match (true) {
            $letter->legal_document_id === null => null,
            // Privileged, and this person is not told that it exists.
            $file === null => 'unknown:document',
            default => $file->privileged_at === null ? null : 'privileged:document',
        };
    }

    /**
     * Ask somebody to approve the letter as it now stands.
     *
     * Again for one already approved whose approval has lapsed: the words have not changed, and the
     * authority to send them has run out.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestSendApproval(LegalCorrespondence $thread, User $by, ?string $note = null): array
    {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(function () use ($thread, $by, $note): array {
            $held = LegalCorrespondence::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();
            [$standing] = $this->standingApproval($held);

            if (! $held->isOutgoing()
                || ! ($held->isDraft() || ((string) $held->state === CorrespondenceVocabulary::APPROVED && $standing === null))) {
                return [null, ['not_a_draft']];
            }

            $draft = $held->latestDraft()->first();

            if ($draft === null && $held->legal_document_id === null) {
                return [null, ['required:text']];
            }

            if (($draft?->gaps ?? 0) > 0) {
                return [null, ['unfinished:text']];
            }

            if (($kept = self::fileThatMayNotLeave($held)) !== null) {
                return [null, [$kept]];
            }

            if (StatementSupport::leansOnWhatMayNotGo(StatementSupport::whileItIsHere((array) $draft?->paragraphs))) {
                return [null, ['not_for_sending:source']];
            }

            // Somebody is asked to let these papers go, so each is looked at and not taken on trust.
            $papers = $this->enclosures($held);
            $unfit = collect($papers)->flatMap(fn (LegalDocument $paper): array => $this->documents->verifyBytes($paper)[1])->unique();

            if ($unfit->isNotEmpty()) {
                return [null, $unfit->values()->all()];
            }

            // Looked at again: more can have been written about the person since the words were saved.
            if ($this->tellsOfThePerson($held, ['note' => $note, ...self::wordsOf((array) $draft?->paragraphs)] + $held->attributesToArray(), $by)) {
                return [null, [self::ABOUT_A_PERSON]];
            }

            if ($held->isAboutACase() && $this->words->repeatInLetter($held, self::wordsIn($papers), $by)) {
                return [null, ['about_a_person:enclosure']];
            }

            $payload = $this->payloadFor($held);
            $this->endPending($held, $by, 'the_letter_changed', ApprovalDigest::of($payload));

            [$approval, $problems] = $this->approvals->request(
                ApprovalOperation::CORRESPONDENCE_SEND,
                $by,
                $payload,
                legalEntityId: (int) $held->legal_entity_id,
                jurisdictionId: $held->jurisdiction_id === null ? null : (int) $held->jurisdiction_id,
                subjectType: LegalCorrespondence::class,
                subjectId: (int) $held->id,
                subjectVersion: $draft === null ? (string) $held->state : 'text '.$draft->version,
                recipient: $held->authority?->name,
                note: $note,
                idempotencyKey: 'correspondence-send:'.$held->id,
            );

            if ($approval !== null && $approval->wasRecentlyCreated) {
                $this->audit->log('legal.correspondence.approval_requested', $held, [], [
                    'legal_entity_id' => (int) $held->legal_entity_id,
                    'approval_id' => (int) $approval->id,
                    'payload_digest' => (string) $approval->payload_digest,
                ], $by);
            }

            return [$approval, $problems];
        });
    }

    /**
     * Every word of some paragraphs, with what a gap is about and the passages they quote.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return list<string|null>
     */
    public static function wordsOf(array $paragraphs): array
    {
        return collect($paragraphs)->flatMap(static fn (array $paragraph): array => [
            $paragraph['text'] ?? null, $paragraph['text_ar'] ?? null, $paragraph['about']['title'] ?? null, $paragraph['about']['title_ar'] ?? null,
            ...array_column($paragraph['rests_on'] ?? [], 'quote'),
        ])->all();
    }

    /**
     * Which papers of a letter nobody could read, so that nobody has looked in them for what a report
     * of harm keeps about a person.
     *
     * @return list<LegalDocument>
     */
    public function papersNobodyRead(LegalCorrespondence $letter): array
    {
        return ! $letter->isOutgoing() || $letter->reportBehind() === null ? [] : array_values(array_filter(
            $this->enclosures($letter), static fn (LegalDocument $paper): bool => trim((string) self::readingOf($paper)?->text) === '',
        ));
    }

    /**
     * What stands in some papers and on their records.
     *
     * @param  list<LegalDocument>  $papers
     * @return list<string|null>
     */
    private static function wordsIn(array $papers): array
    {
        return collect($papers)->flatMap(static fn (LegalDocument $paper): array => [
            $paper->title, $paper->title_ar, $paper->reference, self::readingOf($paper)?->text,
        ])->all();
    }

    private static function readingOf(LegalDocument $paper): ?LegalDocumentExtraction
    {
        return LegalDocumentExtraction::query()->where('legal_document_id', $paper->id)->orderByDesc('version')->first();
    }

    /** @param  array<int|string, mixed>  $said */
    private function tellsOfThePerson(LegalCorrespondence $letter, array $said, ?User $by): bool
    {
        // The days, the numbers of records and the currency are nobody's.
        $words = array_filter($said, static fn (mixed $one, int|string $field): bool => is_string($one)
            && (is_int($field) || in_array($field, ['subject', 'subject_ar', 'authority_reference', 'requested_action', 'requested_action_ar', 'note', 'proof_reference', 'proof_party'], true)), ARRAY_FILTER_USE_BOTH);

        return $by !== null && $letter->isAboutACase() && $this->words->repeatInLetter($letter, array_values($words), $by);
    }

    /**
     * What a letter is about, from whoever opens it or from the letter it answers: an answer to a
     * question about a case is about that case, and so is the question.
     *
     * @param  array<string, mixed>  $columns
     * @return array<string, mixed>
     */
    private function caseOf(array $columns): array
    {
        if (array_filter(array_intersect_key($columns, array_flip(self::CASES))) !== []) {
            return [];
        }

        $answered = isset($columns['replies_to_id']) ? LegalCorrespondence::query()->find((int) $columns['replies_to_id']) : null;

        return $answered === null || ! $answered->isAboutACase() ? [] : [...$answered->only(self::CASES), 'company_id' => (int) $answered->company_id];
    }

    /**
     * Whether the person asking reaches the letter's own company, and every company its paper arrived
     * under ({@see LegalCorrespondence::stillReachedBy()}).
     */
    public function reaches(LegalCorrespondence $letter): bool
    {
        return $letter->loadMissing('document.attachment')->stillReachedBy($this->companies->grantedIds());
    }

    /**
     * Which of some approvals are about a letter this reader has lost: to send it, or to take up the work of
     * answering it, which is what the month's review asks for.
     *
     * An approval is kept under the legal person, and a legal person can have several companies. So
     * one that is about a letter has to be asked about the letter's company as well.
     *
     * @param  iterable<Approval>  $approvals
     * @return list<int> the ids of the approvals
     */
    public function withheldAmong(iterable $approvals): array
    {
        $about = collect($approvals)
            ->filter(static fn (Approval $approval): bool => $approval->operation === ApprovalOperation::CORRESPONDENCE_SEND
                || $approval->subject_type === LegalCorrespondence::class)
            ->mapWithKeys(static fn (Approval $approval): array => [(int) $approval->id => (int) $approval->subject_id]);

        if ($about->isEmpty()) {
            return [];
        }

        $letters = LegalCorrespondence::query()->whereKey($about->unique()->values()->all())->with('document.attachment')->get()->keyBy('id');

        return $about
            ->filter(fn (int $letter): bool => $letters->get($letter) === null || ! $this->reaches($letters->get($letter)))
            ->keys()
            ->all();
    }

    /**
     * What a letter says or encloses has changed, so nobody is left deciding on the old version.
     *
     * A change to the list of the letter being answered is a change to what the reply encloses.
     */
    public function contentsChanged(LegalCorrespondence $letter, User $by): void
    {
        $replies = $letter->isOutgoing()
            ? [$letter]
            : $letter->replies()->whereIn('state', CorrespondenceVocabulary::NOT_SENT)->get();

        foreach ($replies as $reply) {
            $this->endPending($reply, $by, 'the_letter_changed', ApprovalDigest::of($this->payloadFor($reply)));
        }
    }

    /**
     * Grade a letter to us, and keep what the grade came from.
     *
     * Written only where something it rests on has moved, and recorded in the trail only where the
     * grade itself has.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function grade(LegalCorrespondence $thread, ?User $by = null, ?CarbonImmutable $asOf = null): array
    {
        return $this->entities->isGranted((int) $thread->legal_entity_id)
            ? [$this->graded($thread, $by, $asOf), []]
            : [null, ['unknown:legal_entity']];
    }

    /**
     * Grade every letter of one legal person that still waits for an answer.
     *
     * A day passes without anybody touching a letter, and the days left are part of its grade. For
     * the nightly run, which is nobody and names the one legal person it was given.
     *
     * @return int how many changed grade
     */
    public function gradeWaiting(int $legalEntityId): int
    {
        return LegalCorrespondence::query()
            ->where('legal_entity_id', $legalEntityId)
            ->unanswered()
            ->orderBy('id')
            ->get()
            ->filter(function (LegalCorrespondence $letter): bool {
                $was = $letter->severity;

                return (string) $this->graded($letter)->severity !== (string) $was;
            })
            ->count();
    }

    private function graded(LegalCorrespondence $thread, ?User $by = null, ?CarbonImmutable $asOf = null): LegalCorrespondence
    {
        $before = $thread->severity;
        $graded = SeverityGrade::of($thread, $thread->isAnswered(), $asOf);
        $undated = static fn (?array $inputs): array => array_diff_key($inputs ?? [], ['as_of' => true]);

        if ($before === $graded['severity'] && $undated($thread->severity_inputs) == $undated($graded['severity_inputs'])) {
            return $thread;
        }

        $thread->forceFill($graded)->save();

        if ($before !== null && $before !== $graded['severity']) {
            $this->audit->log(
                'legal.correspondence.severity_changed',
                $thread,
                ['severity' => ['from' => $before, 'to' => $graded['severity']]],
                ['legal_entity_id' => (int) $thread->legal_entity_id, 'inputs' => $graded['severity_inputs']],
                $by,
            );
        }

        return $thread->fresh() ?? $thread;
    }

    /**
     * A person settles what a letter asks for, by when, or how much.
     *
     * By confirming what was read, by writing what the letter actually says, or by saying that it
     * states no deadline. Until then neither may drive a task, a reminder or a grade.
     *
     * An amount is not on the letter until somebody takes it over from the paper, so for that one
     * `$sawValue` is the hash of the amount that was on the screen, and "none" says it is not what the
     * letter wants.
     *
     * `$sawValue` is what was on the screen. Somebody confirming a value that has since changed
     * would be made to vouch for one they never saw.
     *
     * @param  array{value?: ?string, zone?: ?string, none?: bool}  $answer  empty to confirm what was read
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function reviewExtraction(LegalCorrespondence $thread, string $field, User $by, ?string $sawValue = null, array $answer = []): array
    {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($field === 'stated_amount') {
            return $this->settleAmount($thread, (string) $sawValue, ($answer['none'] ?? false) === true, $by);
        }

        if (! in_array($field, ['requested_action', 'response_due_at'], true)) {
            return [null, ['unknown:field']];
        }

        return DB::transaction(function () use ($thread, $field, $by, $sawValue, $answer): array {
            $held = LegalCorrespondence::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();

            if ($held->isTerminal()) {
                return [null, ['not_editable:'.(string) $held->state]];
            }

            $current = $field === 'requested_action'
                ? $held->requested_action
                : $held->response_due_at?->toIso8601String();
            $value = trim((string) ($answer['value'] ?? ''));
            $none = ($answer['none'] ?? false) === true;

            if ($sawValue !== null && $sawValue !== $current) {
                return [null, ['stale:'.$field]];
            }

            if ($none && $field !== 'response_due_at') {
                return [null, ['not_applicable:none']];
            }

            if ($current === null && $value === '' && ! $none) {
                return [null, ['nothing_to_review']];
            }

            if ($field === 'response_due_at' && $value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return [null, ['not_a_date:value']];
            }

            $held->forceFill(match (true) {
                $field === 'requested_action' => $value === '' || $value === $current ? [] : [
                    'requested_action' => $value,
                    // A translation of the words that were replaced is a translation of something else.
                    'requested_action_ar' => null,
                    'requested_action_confidence' => null,
                ],
                $none => [
                    'response_due_state' => CorrespondenceVocabulary::DEADLINE_UNKNOWN,
                    'response_due_at' => null, 'response_due_zone' => null,
                    'response_due_citation' => null, 'response_due_confidence' => null,
                    'response_period_days' => null, 'response_period_day_type' => null, 'response_period_runs_from' => null,
                ],
                $value !== '' && $value !== $held->responseDueOn() => $this->deadlineGiven($held, $value, $answer['zone'] ?? null),
                default => [],
            });

            $held->forceFill($field === 'requested_action'
                ? ['requested_action_reviewed_by' => $by->id, 'requested_action_reviewed_at' => CarbonImmutable::now()]
                : ['response_due_reviewed_by' => $by->id, 'response_due_reviewed_at' => CarbonImmutable::now()]);

            $corrected = $held->isDirty($field === 'requested_action' ? 'requested_action' : ['response_due_at', 'response_due_state']);
            $held->save();

            $this->audit->log('legal.correspondence.extraction_reviewed', $held, [], [
                'legal_entity_id' => (int) $held->legal_entity_id,
                'field' => $field,
                'corrected' => $corrected,
            ], $by);

            $this->contentsChanged($held, $by);

            return [$held->fresh(), []];
        });
    }

    /**
     * Record an amount read in the letter's paper as what the letter wants, or say that it is not that.
     *
     * The same act settles it on the paper, so nobody is asked about one amount twice.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    private function settleAmount(LegalCorrespondence $thread, string $shown, bool $none, User $by): array
    {
        return DB::transaction(function () use ($thread, $shown, $none, $by): array {
            $held = LegalCorrespondence::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();
            $paper = $held->legal_document_id === null ? null : LegalDocument::query()->find($held->legal_document_id);

            if ($held->isOutgoing() || $held->isTerminal()) {
                return [null, ['not_editable:'.(string) $held->state]];
            }

            $disclosure = DocumentDisclosure::visibleTo($by);
            $read = $paper === null ? null : LegalEntityFact::query()
                ->where('legal_document_id', $paper->id)
                ->where('fact_key', LegalFactKey::DOCUMENT_AMOUNT)
                ->whereNull('superseded_by_id')
                ->whereNull('rejected_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                // One that is withheld from this person was not on their screen, whatever they send.
                ->first(static fn (LegalEntityFact $fact): bool => ! $disclosure->withholds($fact, $paper)
                    && hash_equals(ProposedValue::identityOf((string) $fact->fact_key, (array) $fact->value), $shown));

            if ($read === null) {
                return [null, ['stale:stated_amount']];
            }

            $papers = new DocumentReadings($this->entities, $this->audit);

            if ($none) {
                [$refused, $problems] = $papers->rejectValue($read, $shown, null, $by);

                return $refused === null ? [null, $problems] : [$held, []];
            }

            // An amount somebody recorded since is theirs to change, and not to be written over from here.
            if ($held->stated_amount !== null && ! ($held->stated_currency === $read->value['currency'] && BigDecimal::of((string) $held->stated_amount)->isEqualTo((string) $read->value['amount']))) {
                return [null, ['stale:stated_amount']];
            }

            [$letter, $problems] = $this->amend($held, ['stated_amount' => (string) $read->value['amount'], 'stated_currency' => (string) $read->value['currency']], $by);

            if ($letter !== null && $read->isProposal()) {
                $papers->confirmValue($read, $shown, null, $by);
            }

            return [$letter, $problems];
        });
    }

    /**
     * The paper behind some letters has been read again.
     *
     * Fills in what is still open on each. Whatever a person wrote or confirmed stays.
     */
    public function readingArrived(LegalDocument $paper): void
    {
        LegalCorrespondence::query()
            ->where('legal_entity_id', $paper->legal_entity_id)
            ->where('legal_document_id', $paper->id)
            ->where('direction', CorrespondenceVocabulary::INCOMING)
            ->live()
            ->get()
            ->each(function (LegalCorrespondence $letter) use ($paper): void {
                $this->fillFrom($letter, $paper);
                $letter->save();
            });
    }

    /**
     * The weekend or the holidays of a place were recorded or corrected, so the periods in working days
     * that letters from there give are counted once more, whoever they were written to.
     *
     * Only where nobody has settled the day. One a person confirmed stays as they confirmed it, and its
     * page says what counting it today would give.
     */
    public function daysOffChanged(Jurisdiction $place, User $by): void
    {
        $places = Jurisdiction::idsWithin((int) $place->id);
        $entities = $this->entities->runUnscoped(static fn (): array => self::waitingOnDaysOffIn($places)
            ->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->all());

        foreach ($entities as $id) {
            $this->entities->runOnly((int) $id, fn () => $this->countAllAgain($places, $by));
        }
    }

    /** @param  list<int>  $places */
    private function countAllAgain(array $places, User $by): void
    {
        foreach (self::waitingOnDaysOffIn($places)->get() as $letter) {
            $before = $letter->responseDueOn();
            self::count($letter);

            if ($letter->responseDueOn() === $before) {
                continue;
            }

            DB::transaction(function () use ($letter, $by): void {
                $letter->save();
                $this->audit->log('legal.correspondence.counted_again', $letter, [], ['legal_entity_id' => (int) $letter->legal_entity_id], $by);
            });
        }
    }

    /**
     * Letters from these places that give a period in working days, still open and settled by nobody.
     *
     * @param  list<int>  $places
     * @return Builder<LegalCorrespondence>
     */
    private static function waitingOnDaysOffIn(array $places): Builder
    {
        return LegalCorrespondence::query()->live()
            ->where('response_period_day_type', 'working')
            ->whereNull('response_due_reviewed_at')
            ->whereIn('jurisdiction_id', $places);
    }

    /**
     * What a person says the deadline is, in place of what was read.
     *
     * A period the letter gives stays beside the day somebody counted from it, so that the counting
     * can be checked. Otherwise the day is one the letter states.
     *
     * @return array<string, mixed>
     */
    private function deadlineGiven(LegalCorrespondence $letter, string $day, ?string $zone): array
    {
        $zone ??= $letter->response_due_zone ?? NoticeReading::zoneOf($letter->jurisdiction_id);

        return [
            'response_due_state' => $letter->response_period_days === null
                ? CorrespondenceVocabulary::DEADLINE_STATED
                : CorrespondenceVocabulary::DEADLINE_COMPUTED,
            'response_due_at' => CarbonImmutable::parse($day, $zone)->startOfDay(),
            'response_due_zone' => $zone,
            'response_due_confidence' => null,
        ];
    }

    /** Put what the paper says into the columns no person has filled or settled. */
    private function fillFrom(LegalCorrespondence $letter, LegalDocument $paper): void
    {
        $known = $letter->attributesToArray();

        // Read off an earlier reading and never confirmed, so a newer reading may replace it.
        if ($letter->requested_action_reviewed_at === null && $letter->requested_action_confidence !== null) {
            $known['requested_action'] = null;
        }

        if (! $letter->deadlineIsSettled() && ($letter->response_due_at === null || $letter->response_due_confidence !== null)) {
            $known['response_due_state'] = CorrespondenceVocabulary::DEADLINE_NOT_READ;
        }

        $read = $this->reading->proposals($paper, $known);

        if (isset($read['response_due_state'])) {
            $read += array_fill_keys([
                'response_due_at', 'response_due_zone', 'response_due_citation', 'response_due_confidence',
                'response_period_days', 'response_period_day_type', 'response_period_runs_from',
            ], null);
        }

        $letter->forceFill($read);
    }

    /**
     * Count a period again after the day it runs from was corrected, or the place whose days off it passes
     * over.
     *
     * Somebody who confirmed the old day confirmed a different one, so it goes back to be looked at.
     */
    private function countAgain(LegalCorrespondence $letter): void
    {
        $from = match ((string) $letter->response_period_runs_from) {
            'receipt' => 'received_on',
            'issue' => 'issued_on',
            default => null,
        };
        $moved = array_filter([$from, $letter->response_period_day_type === 'working' ? 'jurisdiction_id' : null]);

        if ($from === null || ! $letter->isDirty($moved)) {
            return;
        }

        $letter->forceFill(['response_due_reviewed_by' => null, 'response_due_reviewed_at' => null]);
        self::count($letter);
    }

    /** Put the day a letter's own period ends on into its columns, or that it cannot be counted. */
    private static function count(LegalCorrespondence $letter): void
    {
        $letter->forceFill([
            'response_due_at' => null,
            'response_due_zone' => null,
            ...ResponseDeadline::fromPeriod(
                (int) $letter->response_period_days,
                (string) $letter->response_period_day_type,
                (string) $letter->response_period_runs_from,
                $letter->received_on?->toDateString(),
                $letter->issued_on?->toDateString(),
                $letter->response_due_zone ?? NoticeReading::zoneOf($letter->jurisdiction_id),
                $letter->jurisdiction_id === null ? null : (int) $letter->jurisdiction_id,
            ),
        ]);
    }

    /** @return array{0: Approval|null, 1: list<string>} the unspent approval that covers this letter as it stands */
    private function standingApproval(LegalCorrespondence $letter): array
    {
        $approval = $this->approvals->standingFor(ApprovalOperation::CORRESPONDENCE_SEND, LegalCorrespondence::class, (int) $letter->id);

        return match (true) {
            $approval === null => [null, ['not_approved']],
            ! $this->approvals->covers((string) $approval->payload_digest, $this->payloadFor($letter)) => [null, ['digest_mismatch']],
            default => [$approval, []],
        };
    }

    /** Close a request that is waiting on this letter, unless it is of the letter as it now stands. */
    private function endPending(LegalCorrespondence $letter, User $by, string $why, ?string $unlessDigest = null): void
    {
        Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::CORRESPONDENCE_SEND)
            ->forSubject(LegalCorrespondence::class, (int) $letter->id)
            ->when($unlessDigest !== null, static fn ($query) => $query->where('payload_digest', '<>', $unlessDigest))
            ->pluck('id')
            ->each(fn (mixed $id) => $this->approvals->supersede((int) $id, $by, $why));
    }

    /**
     * Everything wrong with a letter as described.
     *
     * An id is looked for among the records of the same legal person, and one that is not there is
     * unknown, whoever it belongs to. `$naming` narrows that to the ids somebody is giving now, so
     * that a company unlinked last year does not stop a letter's subject being corrected today.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>|null  $naming
     * @return list<string>
     */
    private function problemsWith(array $attributes, int $entityId, ?array $naming = null): array
    {
        $problems = [];

        if ($entityId <= 0 || ! $this->entities->isGranted($entityId)) {
            return ['unknown:legal_entity'];
        }

        if (! in_array((string) ($attributes['direction'] ?? ''), CorrespondenceVocabulary::DIRECTIONS, true)) {
            $problems[] = 'unknown:direction';
        }

        if (! CorrespondenceVocabulary::classificationExists((string) ($attributes['classification'] ?? ''))) {
            $problems[] = 'unknown:classification';
        }

        foreach (['subject', 'subject_ar'] as $field) {
            if (trim((string) ($attributes[$field] ?? '')) === '') {
                $problems[] = 'required:'.$field;
            }
        }

        return [
            ...$problems,
            ...$this->unknownRecords($naming ?? $attributes, $entityId),
            ...self::deadlineProblems($attributes),
            ...self::amountProblems($attributes),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function unknownRecords(array $attributes, int $entityId): array
    {
        $id = static fn (string $key): ?int => ($attributes[$key] ?? null) === null ? null : (int) $attributes[$key];
        $problems = [];

        if ($id('company_id') !== null && ! ($this->companies->isGranted($id('company_id'))
            && in_array($id('company_id'), EntityBooks::verifiedCompanies(LegalEntity::query()->findOrFail($entityId)), true))) {
            $problems[] = 'unknown:company';
        }

        if ($id('jurisdiction_id') !== null && ! Jurisdiction::query()->whereKey($id('jurisdiction_id'))->exists()) {
            $problems[] = 'unknown:jurisdiction';
        }

        if ($id('authority_id') !== null && ! LegalAuthority::query()->whereKey($id('authority_id'))->exists()) {
            $problems[] = 'unknown:authority';
        }

        if ($id('legal_document_id') !== null && ! $this->reachesDocument($id('legal_document_id'), $entityId)) {
            $problems[] = 'unknown:document';
        }

        $answered = $id('replies_to_id') === null
            ? null
            : LegalCorrespondence::query()->whereKey($id('replies_to_id'))->where('legal_entity_id', $entityId)->first();

        if ($id('replies_to_id') !== null && ($answered === null || ! $this->reaches($answered))) {
            $problems[] = 'unknown:replies_to';
        }

        foreach (['product_adverse_event_id' => ProductAdverseEvent::class, 'product_recall_id' => ProductRecall::class] as $key => $case) {
            // In the companies whoever asks holds: the scope of either record sees to that.
            if ($id($key) !== null && ! $case::query()->whereKey($id($key))->where('legal_entity_id', $entityId)->where('company_id', $id('company_id'))->exists()) {
                $problems[] = 'unknown:case';
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private static function deadlineProblems(array $attributes): array
    {
        $state = (string) ($attributes['response_due_state'] ?? CorrespondenceVocabulary::DEADLINE_NOT_READ);
        $dated = ($attributes['response_due_at'] ?? null) !== null;

        return array_values(array_filter([
            in_array($state, CorrespondenceVocabulary::DEADLINE_STATES, true) ? null : 'unknown:response_due_state',
            // A date beside "the letter states none", or a stated deadline with no date.
            in_array($state, CorrespondenceVocabulary::DEADLINE_DATED, true) === $dated ? null : 'mismatch:response_due_at',
            $state === CorrespondenceVocabulary::DEADLINE_NOT_COUNTED && ($attributes['response_period_days'] ?? null) === null
                ? 'required:response_period_days'
                : null,
            // A deadline is a day in a place, and two places an hour apart end the day at different moments.
            $dated && ($attributes['response_due_zone'] ?? null) === null ? 'required:response_due_zone' : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private static function amountProblems(array $attributes): array
    {
        $amount = $attributes['stated_amount'] ?? null;
        $currency = $attributes['stated_currency'] ?? null;

        return array_values(array_filter([
            ($amount === null) === ($currency === null) ? null : 'mismatch:stated_amount',
            $amount !== null && ! BigDecimal::of((string) $amount)->isPositive() ? 'out_of_range:stated_amount' : null,
        ]));
    }

    /**
     * What proves that something was sent, received, refused or accepted, and what is wrong with it.
     *
     * A document proves nothing without its file, so the file is looked at here.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function proofFrom(array $input, int $entityId): array
    {
        $documentId = (int) ($input['proof_document_id'] ?? 0);

        if ($documentId > 0) {
            if (! $this->reachesDocument($documentId, $entityId)) {
                return [[], ['unknown:proof_document']];
            }

            [, $problems] = $this->documents->verifyBytes(LegalDocument::query()->with('attachment')->findOrFail($documentId));

            return $problems === [] ? [['proof_document_id' => $documentId], []] : [[], $problems];
        }

        $reference = trim((string) ($input['proof_reference'] ?? ''));
        $party = trim((string) ($input['proof_party'] ?? ''));
        $receivedOn = $input['proof_received_on'] ?? null;

        return $reference === '' || $party === '' || $receivedOn === null ? [[], ['required:proof']] : [[
            'proof_reference' => $reference,
            'proof_party' => $party,
            'proof_received_on' => $receivedOn,
        ], []];
    }

    /** A document of this legal person, whose file the person asking still reaches. */
    private function reachesDocument(int $documentId, int $entityId): bool
    {
        $document = LegalDocument::query()->whereKey($documentId)->where('legal_entity_id', $entityId)->with('attachment')->first();

        return $document !== null
            && ($document->attachment === null || $document->attachment->stillReadableBy($this->companies->grantedIds()));
    }

    /** @param  array<string, mixed>  $proof */
    private function event(
        LegalCorrespondence $letter,
        ?string $from,
        string $to,
        ?User $by,
        array $proof,
        ?int $approvalId,
        ?string $note,
    ): void {
        LegalCorrespondenceEvent::query()->create([
            'legal_correspondence_id' => $letter->id,
            'legal_entity_id' => $letter->legal_entity_id,
            'from_state' => $from,
            'to_state' => $to,
            'acted_by' => $by?->id,
            'acted_at' => CarbonImmutable::now(),
            'note' => trim((string) $note) === '' ? null : mb_substr(trim((string) $note), 0, 2000),
            'approval_id' => $approvalId,
            ...$proof,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        return $this->normalised([
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
            ...array_intersect_key($attributes, array_flip([
                ...self::CHANGEABLE,
                'legal_entity_id', 'direction', 'replies_to_id', ...self::CASES,
                'requested_action', 'requested_action_citation', 'requested_action_confidence',
                'response_due_state', 'response_due_at', 'response_due_zone', 'response_due_citation', 'response_due_confidence',
                'response_period_days', 'response_period_day_type', 'response_period_runs_from',
            ])),
        ]);
    }

    /**
     * @param  array<string, mixed>  $columns
     * @return array<string, mixed>
     */
    private function normalised(array $columns): array
    {
        foreach ($columns as $column => $value) {
            if (is_string($value)) {
                $columns[$column] = trim($value) === '' ? null : trim($value);
            }
        }

        if (isset($columns['stated_currency'])) {
            $columns['stated_currency'] = strtoupper((string) $columns['stated_currency']);
        }

        // A day said without a clock is a day where the letter is from.
        if (is_string($columns['response_due_at'] ?? null) && ($columns['response_due_zone'] ?? null) !== null) {
            $columns['response_due_at'] = CarbonImmutable::parse($columns['response_due_at'], $columns['response_due_zone']);
        }

        return $columns;
    }
}

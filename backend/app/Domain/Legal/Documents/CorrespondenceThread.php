<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Moving a government exchange through its life — V4 §23, R23.14 to R23.16.
 *
 * The only writer of `legal_correspondence.state`, and the only place
 * `legal_correspondence_events` rows are made. Returns `[$row, $problems]` like every other writer
 * in this module.
 *
 * ## Four gates, in this order, and each exists for a different failure
 *
 *  1. **Scope.** The reader holds the legal entity, checked against the resolved context rather
 *     than against the request body.
 *  2. **The transition is declared** (R23.14). `CorrespondenceVocabulary::TRANSITIONS` is the whole
 *     set; anything else is refused by name rather than quietly applied. There is no edge back to
 *     `internal_draft`, which is what makes gate 4 enforceable at all.
 *  3. **Proof, for the four external states** (R23.15). `sent`, `received`, `rejected` and
 *     `accepted` are claims about what an authority did, and the owner's own bullet is that they
 *     must not be asserted without a receipt. The database CHECK refuses the event row as well, so
 *     a direct insert meets the same floor.
 *  4. **An approval bound to the exact payload, for a send** (R23.16). Nothing leaves without it.
 *
 * ## What "nothing leaves" means here, literally
 *
 * `sent` records that a human sent something. It does not send it. There is no HTTP client, no
 * mailable and no messaging transport anywhere under this namespace, and
 * `NoOutboundCorrespondenceTest` fails the build if one appears — R23.17, and the honest baseline
 * is that this application has never sent an email. A screen must therefore present transmission as
 * a step a person performs outside the platform and then records here, not as a button that
 * silently does nothing.
 *
 * ## The payload an approval is bound to
 *
 * {@see payloadFor()} is the canonical description of what is being authorised: the thread, its
 * reply text, its attachments and the authority it is going to. `ApprovalDigest` hashes it, the
 * decider sees that hash, and `consume()` re-checks it at the moment of the act. R23.16 asks that
 * editing the draft after approval invalidate the approval, and that is what the second check
 * delivers — not a flag somebody has to remember to clear, but a digest that no longer matches.
 */
final class CorrespondenceThread
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly ApprovalGate $approvals,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Open a thread.
     *
     * An incoming notice opens at `received` — it arrived, and the stamped envelope is the proof of
     * that — so the opening event carries proof like any other external claim. An outgoing reply
     * opens at `internal_draft`, which asserts nothing about anybody.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function open(array $attributes, ?User $by): array
    {
        $entityId = isset($attributes['legal_entity_id']) ? (int) $attributes['legal_entity_id'] : 0;
        $problems = $this->problemsWith($attributes, $entityId);

        $direction = (string) ($attributes['direction'] ?? '');
        $opensAt = $direction === CorrespondenceVocabulary::INCOMING
            ? CorrespondenceVocabulary::RECEIVED
            : CorrespondenceVocabulary::INTERNAL_DRAFT;

        $proof = $this->proofFrom($attributes, $entityId);

        if ($opensAt === CorrespondenceVocabulary::RECEIVED && $proof === null) {
            // R23.15 applies to the arrival too. "We received a penalty notice" is a claim about an
            // authority, and the envelope, the courier slip or the portal reference is what backs
            // it. Without one there is a letter and no account of where it came from.
            $problems[] = 'required:proof';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $thread = DB::transaction(function () use ($attributes, $by, $opensAt, $proof): LegalCorrespondence {
            /** @var LegalCorrespondence $thread */
            $thread = LegalCorrespondence::query()->create([
                ...$this->writable($attributes),
                'state' => $opensAt,
                'recorded_by' => $by?->id,
            ]);

            $this->event($thread, null, $opensAt, $by, $proof, null, $attributes['note'] ?? null);

            return $thread;
        });

        $this->audit->log(
            'legal.correspondence.opened',
            $thread,
            [],
            [
                'legal_entity_id' => (int) $thread->legal_entity_id,
                'direction' => (string) $thread->direction,
                'classification' => (string) $thread->classification,
                'state' => $opensAt,
            ],
            $by,
            $thread->company_id === null ? null : (int) $thread->company_id,
        );

        return [$thread, []];
    }

    /**
     * Move a thread to another state.
     *
     * `$proof` is required for the four external states and ignored for the rest. `$approvalId` is
     * required for a send and refused everywhere else: an approval spent on a state transition
     * that is not the one it authorised would make the trail say something untrue.
     *
     * @param  array<string, mixed>  $proof  document_id, or reference + party + received_on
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

        $from = (string) $thread->state;

        if (! CorrespondenceVocabulary::stateExists($to)) {
            return [null, ['unknown:state']];
        }

        if (! CorrespondenceVocabulary::mayMove($from, $to)) {
            // Named with both ends, because "illegal transition" on its own tells a client nothing
            // it can show a user. `PlanningAssumptionLog` refuses the same way.
            return [null, ['illegal_transition:'.$from.'->'.$to]];
        }

        $problems = [];
        $resolvedProof = null;

        if (CorrespondenceVocabulary::isExternal($to)) {
            $resolvedProof = $this->proofFrom($proof, (int) $thread->legal_entity_id);

            if ($resolvedProof === null) {
                $problems[] = 'required:proof';
            } elseif ($resolvedProof === false) {
                $problems[] = 'unknown:proof_document';
            }
        }

        $approval = null;

        if ($to === CorrespondenceVocabulary::SENT) {
            if ($approvalId === null) {
                $problems[] = 'required:approval';
            } else {
                // The digest is computed from the thread as it stands *now*, which is the whole
                // mechanism: an edit after approval changes the payload, the digests disagree, and
                // the send is refused. R23.16 asks for exactly that invalidation.
                [$approval, $approvalProblems] = $this->approvals->consume(
                    $approvalId,
                    $by,
                    $this->payloadFor($thread),
                    'legal_correspondence:'.$thread->id,
                );

                foreach ($approvalProblems as $problem) {
                    $problems[] = 'approval:'.$problem;
                }
            }
        } elseif ($approvalId !== null) {
            $problems[] = 'not_applicable:approval';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::transaction(function () use ($thread, $from, $to, $by, $resolvedProof, $approval, $note): void {
            $thread->forceFill(['state' => $to])->save();

            $this->event(
                $thread,
                $from,
                $to,
                $by,
                is_array($resolvedProof) ? $resolvedProof : null,
                $approval?->id === null ? null : (int) $approval->id,
                $note,
            );
        });

        $this->audit->log(
            'legal.correspondence.state_changed',
            $thread,
            ['state' => ['from' => $from, 'to' => $to]],
            [
                'legal_entity_id' => (int) $thread->legal_entity_id,
                'approval_id' => $approval?->id,
                'proof' => is_array($resolvedProof) ? array_keys($resolvedProof) : null,
            ],
            $by,
            $thread->company_id === null ? null : (int) $thread->company_id,
        );

        return [$thread->fresh(), []];
    }

    /**
     * The exact thing an approver approves, and the act re-checks — R23.16.
     *
     * Keys are sorted by `ApprovalDigest` before hashing, so the order here does not matter; what
     * matters is that everything a sender could change is in it. The reply text, the attachments
     * and the authority are the three a late edit would touch, so all three are included. The
     * thread's `updated_at` is deliberately *not*: a digest that changed every time anything was
     * touched would invalidate approvals on a severity re-grade, which is not an edit to what is
     * being sent.
     *
     * @return array<string, mixed>
     */
    public function payloadFor(LegalCorrespondence $thread): array
    {
        return [
            'correspondence_id' => (int) $thread->id,
            'legal_entity_id' => (int) $thread->legal_entity_id,
            'authority_id' => $thread->authority_id === null ? null : (int) $thread->authority_id,
            'authority_reference' => $thread->authority_reference,
            'direction' => (string) $thread->direction,
            'classification' => (string) $thread->classification,
            'subject' => (string) $thread->subject,
            'subject_ar' => (string) $thread->subject_ar,
            'requested_action' => $thread->requested_action,
            // The paper going with it, in a stable order, so two readers hash the same thing.
            'document_ids' => $this->attachedDocumentIds($thread),
        ];
    }

    /**
     * Raise the approval a send needs, so the decider sees the digest of what they are approving.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestSendApproval(LegalCorrespondence $thread, User $by, ?string $note = null): array
    {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ((string) $thread->state !== CorrespondenceVocabulary::INTERNAL_DRAFT) {
            // Only a draft is approvable. Approving something already approved, sent or withdrawn
            // would mint an authority for an act that has happened or cannot happen.
            return [null, ['not_a_draft']];
        }

        return $this->approvals->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $by,
            $this->payloadFor($thread),
            legalEntityId: (int) $thread->legal_entity_id,
            jurisdictionId: $thread->jurisdiction_id === null ? null : (int) $thread->jurisdiction_id,
            subjectType: LegalCorrespondence::class,
            subjectId: (int) $thread->id,
            subjectVersion: (string) $thread->state,
            recipient: $thread->authority_reference,
            note: $note,
            idempotencyKey: 'correspondence-send:'.$thread->id,
        );
    }

    /**
     * Grade a notice's seriousness, showing the inputs — R23.10.
     *
     * Three inputs, named in the stored reason: what kind of letter it is, how long is left, and
     * whether the letter states an exposure. Deterministic, so two notices with the same inputs
     * grade the same — which is the acceptance criterion and the reason this is arithmetic over
     * declared weights rather than a model's opinion.
     *
     * **The deadline only counts when a person has confirmed it.** An unreviewed extracted date
     * driving a `critical` grade would be R23.8's prohibition reaching the owner's inbox as a red
     * banner, so an unreviewed thread is graded on the other two inputs and the reason says so.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function grade(LegalCorrespondence $thread, ?User $by = null, ?CarbonImmutable $asOf = null): array
    {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $asOf ??= CarbonImmutable::now();

        $weight = CorrespondenceVocabulary::CLASSIFICATION_WEIGHT[(string) $thread->classification] ?? 1;
        $daysLeft = null;

        if ($thread->deadlineIsActionable() && $thread->response_due_at !== null) {
            $daysLeft = (int) $asOf->startOfDay()->diffInDays(
                CarbonImmutable::parse($thread->response_due_at)->startOfDay(),
                false,
            );
        }

        /*
         * An unconfirmed deadline weighs the same as a distant one, not less than one.
         *
         * The first draft of this scored an unknown deadline at zero, and `CorrespondenceThreadTest`
         * caught what that means: a penalty notice whose deadline nobody had read graded *lower*
         * than the same notice with a deadline six months away. "We have not checked the clock"
         * would have made a letter look safer than "the clock says we have time", which is the
         * exact inversion Â§35's "unknown is not compliant" forbids. So the floor is the same 1 a
         * distant deadline scores, and the stored reason says the clock was not counted.
         */
        $urgency = match (true) {
            $daysLeft === null => 1,
            $daysLeft < 0 => 3,
            $daysLeft <= 3 => 3,
            $daysLeft <= 14 => 2,
            default => 1,
        };

        $severity = match (true) {
            $weight === 0 => CorrespondenceVocabulary::NONE,
            $weight + $urgency >= 6 => CorrespondenceVocabulary::CRITICAL,
            $weight + $urgency >= 4 => CorrespondenceVocabulary::HIGH,
            $weight + $urgency >= 2 => CorrespondenceVocabulary::MEDIUM,
            default => CorrespondenceVocabulary::LOW,
        };

        $inputs = [
            'classification' => (string) $thread->classification,
            'classification_weight' => $weight,
            'days_to_deadline' => $daysLeft,
            'deadline_reviewed' => $thread->deadlineIsActionable(),
            'deadline_state' => (string) $thread->response_due_state,
            'urgency_weight' => $urgency,
            'as_of' => $asOf->toDateString(),
        ];

        $deadlineClause = $daysLeft === null
            ? 'no reviewed response deadline'
            : sprintf('%d day(s) to the reviewed deadline', $daysLeft);

        $deadlineClauseAr = $daysLeft === null
            ? 'لا يوجد موعد رد مراجَع'
            : sprintf('%d يوم/أيام حتى الموعد المراجَع', $daysLeft);

        $thread->forceFill([
            'severity' => $severity,
            'severity_reason' => sprintf(
                'Graded from the classification (%s, weight %d) and %s.',
                (string) $thread->classification,
                $weight,
                $deadlineClause,
            ),
            'severity_reason_ar' => sprintf(
                'قُدِّرت من التصنيف (%s، الوزن %d) ومن %s.',
                (string) $thread->classification,
                $weight,
                $deadlineClauseAr,
            ),
            'severity_inputs' => $inputs,
        ])->save();

        return [$thread->fresh(), []];
    }

    /**
     * A person confirms what the letter demands, or when it must be answered — R23.7, R23.8.
     *
     * Until this is done neither value may drive a task, a reminder or a status.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function reviewExtraction(LegalCorrespondence $thread, string $field, User $by, ?string $sawValue = null): array
    {
        if (! $this->entities->isGranted((int) $thread->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $current = match ($field) {
            'requested_action' => $thread->requested_action === null ? null : (string) $thread->requested_action,
            'response_due_at' => in_array((string) $thread->response_due_state, CorrespondenceVocabulary::DEADLINE_DATED, true)
                ? CarbonImmutable::parse((string) $thread->response_due_at)->toIso8601String()
                : null,
            default => false,
        };

        if ($current === false) {
            return [null, ['unknown:field']];
        }

        if ($current === null) {
            return [null, ['nothing_to_review']];
        }

        if ($sawValue !== null && $sawValue !== $current) {
            // The reviewer confirms what they were shown. A stale screen is how an unreviewed value
            // becomes a reviewed one without anybody having read it.
            return [null, ['stale:'.$field]];
        }

        $thread->forceFill($field === 'requested_action' ? [
            'requested_action_reviewed_by' => $by->id,
            'requested_action_reviewed_at' => CarbonImmutable::now(),
        ] : [
            'response_due_reviewed_by' => $by->id,
            'response_due_reviewed_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->log(
            'legal.correspondence.extraction_reviewed',
            $thread,
            [],
            ['legal_entity_id' => (int) $thread->legal_entity_id, 'field' => $field],
            $by,
            $thread->company_id === null ? null : (int) $thread->company_id,
        );

        return [$thread->fresh(), []];
    }

    /**
     * Everything wrong with a proposed thread, as machine keys.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, int $entityId): array
    {
        $problems = [];

        if ($entityId <= 0 || ! $this->entities->isGranted($entityId)) {
            $problems[] = 'unknown:legal_entity';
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

        $deadlineState = (string) ($attributes['response_due_state'] ?? CorrespondenceVocabulary::DEADLINE_NOT_READ);

        if (! in_array($deadlineState, CorrespondenceVocabulary::DEADLINE_STATES, true)) {
            $problems[] = 'unknown:response_due_state';
        }

        $dated = in_array($deadlineState, CorrespondenceVocabulary::DEADLINE_DATED, true);
        $hasDate = ($attributes['response_due_at'] ?? null) !== null;

        if ($dated !== $hasDate) {
            // R23.8 in both directions. A date beside `unknown` would make "the letter states no
            // deadline" carry one, and a dated state with no date would be a deadline of nothing.
            $problems[] = 'mismatch:response_due_at';
        }

        if ($hasDate && ($attributes['response_due_zone'] ?? null) === null) {
            // A deadline is a date in a place. Kuwait and the UAE are both +04:00 today, which is
            // exactly why omitting the zone costs nothing until the day it costs a filing.
            $problems[] = 'required:response_due_zone';
        }

        return $problems;
    }

    /**
     * Normalise a proof bundle: a stored receipt, or a reference with a party and a date.
     *
     * Returns null when there is nothing, `false` when a named document is out of reach, and the
     * columns to write otherwise.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|false|null
     */
    private function proofFrom(array $input, int $entityId): array|false|null
    {
        $documentId = isset($input['proof_document_id']) ? (int) $input['proof_document_id'] : null;

        if ($documentId !== null && $documentId > 0) {
            $document = LegalDocument::query()->whereKey($documentId)->first();

            if ($document === null || (int) $document->legal_entity_id !== $entityId) {
                return false;
            }

            return ['proof_document_id' => $documentId];
        }

        $reference = isset($input['proof_reference']) ? trim((string) $input['proof_reference']) : '';
        $party = isset($input['proof_party']) ? trim((string) $input['proof_party']) : '';
        $receivedOn = $input['proof_received_on'] ?? null;

        if ($reference === '' || $party === '' || $receivedOn === null) {
            return null;
        }

        return [
            'proof_reference' => $reference,
            'proof_party' => $party,
            'proof_received_on' => $receivedOn,
        ];
    }

    /** @param array<string, mixed>|null $proof */
    private function event(
        LegalCorrespondence $thread,
        ?string $from,
        string $to,
        ?User $by,
        ?array $proof,
        ?int $approvalId,
        ?string $note,
    ): void {
        LegalCorrespondenceEvent::query()->create([
            'legal_correspondence_id' => $thread->id,
            'legal_entity_id' => $thread->legal_entity_id,
            'from_state' => $from,
            'to_state' => $to,
            'acted_by' => $by?->id,
            'acted_at' => CarbonImmutable::now(),
            'note' => $note === null ? null : mb_substr(trim($note), 0, 2000),
            'approval_id' => $approvalId,
            ...($proof ?? []),
        ]);
    }

    /**
     * The documents this exchange carries, in a stable order.
     *
     * The letter itself plus every receipt already on the trail. Sorted, because the digest is
     * computed over this list and an unordered set would hash differently on two reads for no
     * reason anybody could see.
     *
     * @return list<int>
     */
    private function attachedDocumentIds(LegalCorrespondence $thread): array
    {
        $ids = [];

        if ($thread->legal_document_id !== null) {
            $ids[] = (int) $thread->legal_document_id;
        }

        foreach ($thread->events()->get() as $event) {
            if ($event->proof_document_id !== null) {
                $ids[] = (int) $event->proof_document_id;
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        $writable = [
            'legal_entity_id' => (int) $attributes['legal_entity_id'],
            'direction' => (string) $attributes['direction'],
            'classification' => (string) $attributes['classification'],
            'subject' => trim((string) $attributes['subject']),
            'subject_ar' => trim((string) $attributes['subject_ar']),
            'response_due_state' => (string) ($attributes['response_due_state'] ?? CorrespondenceVocabulary::DEADLINE_NOT_READ),
        ];

        foreach ([
            'company_id', 'jurisdiction_id', 'authority_id', 'authority_reference', 'received_on',
            'issued_on', 'requested_action', 'requested_action_ar', 'requested_action_citation',
            'requested_action_confidence', 'response_due_at', 'response_due_zone', 'response_due_citation',
            'response_due_confidence', 'legal_document_id', 'replies_to_id',
        ] as $optional) {
            if (array_key_exists($optional, $attributes)) {
                $writable[$optional] = $attributes[$optional];
            }
        }

        return $writable;
    }
}

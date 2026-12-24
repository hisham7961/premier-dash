<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Advisers\WhatMayBeAsked;
use App\Domain\Legal\Closing\AdviceAwaited;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Reporting\ExportNames;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalDocument;
use App\Models\ReportExport;
use App\Models\User;

/**
 * What passes between a business and its adviser, as either of them reads it.
 *
 * One shape for both, so that neither is told less than the other about a verdict or an answer. What
 * a review is about is described from its own record each time, and the version it was asked about,
 * the one it was answered on and the one that stands now are all named.
 */
final class AdviceView
{
    /** What a list of reviews reads. */
    public const REVIEW_WITH = ['reviewer:id,name,deleted_at', 'askedBy:id,name,deleted_at', 'approval:id,status', 'engagement', 'vouching.doneBy:id,name,deleted_at'];

    public const REQUEST_WITH = ['askedBy:id,name,deleted_at', 'askedOf:id,name,deleted_at', 'answeredBy:id,name,deleted_at', 'answerDocument.'.LegalDocument::FILED_UNDER];

    public const NOTE_WITH = ['writtenBy:id,name,role_id,is_owner,deleted_at', 'writtenBy.role'];

    /** @return array<string, mixed> */
    public static function review(LegalAdviceReview $review, ?User $reader = null): array
    {
        $now = AdviceSubject::of($review);
        $signed = AdviceSubject::isSigned((string) $review->subject_kind);
        $asked = (string) $review->asked_digest;
        $answered = $review->answered_digest;
        $isTheirs = $reader !== null && (int) $review->reviewer_id === (int) $reader->id;
        $rules = app(WhatMayBeAsked::class);
        $cannot = $review->isOpen() && $isTheirs ? $rules->now($review, $now) : [];
        $wasOpen = $review->answered_at === null || $rules->wasOpenWhenAnswered($review);

        return [
            'id' => (int) $review->id,
            'engagement_id' => (int) $review->engagement_id,
            'state' => $review->state,
            'state_label' => Words::name('legal_advisers.review_state.'.$review->state),
            'subject' => self::subject($review, $now, self::isClosedTo($reader, $review)),
            'question' => $review->question,
            'wanted_by' => $review->wanted_by?->toDateString(),
            'asked_by' => $review->askedBy?->name,
            'asked_at' => $review->asked_at?->toIso8601String(),
            'adviser' => ['id' => (int) $review->reviewer_id, 'name' => (string) $review->reviewer?->name],
            'needs_a_signature' => $signed,
            'verdict' => $review->verdict,
            'verdict_label' => $review->verdict === null ? null : Words::name(
                $signed && $review->verdict === LegalAdviceReview::ACCEPTED
                    ? 'legal_advisers.verdict_signed.'.$review->subject_kind
                    : 'legal_advisers.verdict.'.$review->verdict,
            ),
            'remarks' => $review->remarks,
            'answered_at' => $review->answered_at?->toIso8601String(),
            'signed_as' => $review->signed_as,
            // On whose word the account the signature came from is the adviser's own.
            'vouched' => $review->vouching === null ? null : ['by' => $review->vouching->doneBy?->name, 'at' => $review->vouching->done_at->toIso8601String()],
            'signed_before_vouching' => $review->signed_as !== null && $review->vouching_id === null ? Words::text('legal_advisers.note.signed_before_vouching') : null,
            'versions' => [
                'asked' => $asked,
                'answered' => $answered,
                'now' => $now?->digest,
                // Null where the record is gone: nothing can be compared with it.
                'moved_since_asked' => $now === null ? null : $now->digest !== $asked,
                'moved_since_answered' => $answered === null || $now === null ? null : $now->digest !== $answered,
            ],
            'given_outside' => $wasOpen ? null : Words::text('legal_advisers.note.given_outside'),
            'taken_back_because' => self::because($review),
            'may_answer' => $review->isOpen() && $isTheirs && $cannot === [],
            'cannot_answer' => Refusal::notes($cannot, 'legal_advisers'),
            'has_a_file' => $now?->record instanceof ReportExport,
        ];
    }

    /** @return array<string, mixed> */
    public static function request(LegalAdviceRequest $request, ?User $reader = null): array
    {
        $about = $request->subject_kind === null
            ? null
            : AdviceSubject::find((string) $request->subject_kind, (int) $request->subject_id, (int) $request->legal_entity_id);
        $paper = $request->answerDocument;
        $mine = $reader !== null && (int) $request->asked_by === (int) $reader->id;
        $closing = AdviceAwaited::closingOf($request, $reader);

        return [
            'id' => (int) $request->id,
            'engagement_id' => (int) $request->engagement_id,
            'kind' => $request->kind,
            'kind_label' => Words::name('legal_advisers.request_kind.'.$request->kind),
            'title' => $request->title,
            'detail' => $request->detail,
            'about' => $about === null || self::isClosedTo($reader, $request) ? null : self::subject($request, $about),
            // The period that waits for the answer, to whoever may open those books. Whoever works here
            // and may not is still told that one does, because answering it is work on that period.
            'closing' => $closing,
            'is_for_a_closing' => $closing !== null || ($request->closing_period_id !== null && $reader?->isFromOutside() === false),
            'needed_on' => $request->needed_on?->toDateString(),
            'state' => $request->state,
            'state_label' => Words::name('legal_advisers.request_state.'.$request->state),
            'asked_by' => $request->askedBy?->name,
            'asked_at' => $request->created_at?->toIso8601String(),
            'asked_of' => $request->askedOf?->name,
            'answer' => $request->answer,
            'answered_by' => $request->answeredBy?->name,
            'answered_at' => $request->answered_at?->toIso8601String(),
            // Handed to the adviser, so theirs to read by name; anybody else is told what they may be.
            'document' => match (true) {
                $paper === null => null,
                $mine => ['id' => (int) $paper->id, 'title' => $paper->title, 'title_ar' => $paper->title_ar, 'masked' => false],
                $reader === null => ['id' => (int) $paper->id, 'title' => null, 'title_ar' => null, 'masked' => true],
                default => ['id' => (int) $paper->id] + RoomView::named($paper, DocumentDisclosure::visibleTo($reader)),
            },
            'closed_at' => $request->closed_at?->toIso8601String(),
            'taken_back_because' => self::because($request),
            'may_close' => $mine && in_array($request->state, LegalAdviceRequest::LIVE, true),
        ];
    }

    /** @return array<string, mixed> */
    public static function note(LegalAdviceNote $note, User $reader): array
    {
        return [
            'id' => (int) $note->id,
            'body' => $note->body,
            'written_by' => $note->writtenBy?->name,
            'by_the_adviser' => $note->writtenBy?->isFromOutside() === true,
            'mine' => (int) $note->written_by === (int) $reader->id,
            'written_at' => $note->created_at?->toIso8601String(),
            // Only ever true for a reader who may read such notes: the others were never given it.
            'privileged' => $note->privileged_at !== null,
        ];
    }

    /** @return array{text: string, text_ar: string}|null why it ended, where an engagement and not a person ended it */
    private static function because(LegalAdviceReview|LegalAdviceRequest $row): ?array
    {
        return $row->withdrawn_because === null ? null : Words::text('legal_advisers.withdrawn_because.'.$row->withdrawn_because);
    }

    /** Whether what a question or a request is about is not open to this adviser any more. For whoever works here it always is. */
    private static function isClosedTo(?User $reader, LegalAdviceReview|LegalAdviceRequest $row): bool
    {
        return $reader?->isFromOutside() === true && $row->subject_kind !== null
            && ! app(AdviserAssignments::class)->opens($reader, (string) $row->subject_kind, (int) $row->subject_id);
    }

    /**
     * What it is about, named from the record as it is now or as it was when it was asked.
     *
     * @return array<string, mixed>
     */
    private static function subject(LegalAdviceReview|LegalAdviceRequest $row, ?AdviceSubject $now, bool $closed = false): array
    {
        $kind = (string) $row->subject_kind;

        // What they said of it stays theirs to read. What the record is called went with the record.
        if ($closed) {
            return ['kind' => $kind, 'kind_label' => Words::name('legal_advisers.subject.'.$kind), 'id' => (int) $row->subject_id, 'closed' => true]
                + array_fill_keys(['title', 'title_ar', 'period', 'from', 'until', 'due_on', 'version', 'format', 'made_at'], null) + ['gone' => false];
        }

        $facts = $now->facts ?? (array) ($row->getAttribute('subject_facts') ?? []);
        $name = $now?->record instanceof ReportExport ? ExportNames::of($now->record) : null;

        return [
            'kind' => $kind,
            'kind_label' => Words::name('legal_advisers.subject.'.$kind),
            'id' => (int) $row->subject_id,
            'closed' => false,
            'title' => $name['en'] ?? $now?->title,
            'title_ar' => $name['ar'] ?? $now?->titleAr,
            'gone' => $now === null,
            'period' => $facts['period'] ?? null,
            'from' => $facts['period_from'] ?? $facts['effective_from'] ?? null,
            'until' => $facts['period_to'] ?? $facts['effective_to'] ?? null,
            'due_on' => $facts['due_on'] ?? null,
            'version' => $facts['version'] ?? $facts['label'] ?? null,
            // A file has no version. How it was made and when says which one it is.
            'format' => $facts['format'] ?? null,
            'made_at' => $now?->record instanceof ReportExport ? $now->record->created_at?->toIso8601String() : null,
        ];
    }
}

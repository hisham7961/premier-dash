<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\OutsideAdvisers;
use App\Domain\Access\Permissions;
use App\Domain\Access\Vouching;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Legal\Advisers\AdviceNotes;
use App\Domain\Legal\Advisers\AdviceRequests;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Advisers\AdviserActivity;
use App\Domain\Legal\Advisers\EngagementTerms;
use App\Domain\Legal\Advisers\Reviews;
use App\Domain\Legal\Advisers\Standings;
use App\Domain\Legal\Closing\AdviceAwaited;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\EntityBooks;
use App\Domain\Reporting\ExportNames;
use App\Http\Controllers\Concerns\SendsExportedFiles;
use App\Http\Controllers\Controller;
use App\Http\Support\AdviceView;
use App\Http\Support\AdviserLog;
use App\Http\Support\AskableRecords;
use App\Http\Support\AssignmentView;
use App\Http\Support\EngagementView;
use App\Http\Support\LegalDocumentDelivery;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Jobs\ReadAttachment;
use App\Jobs\ReadLegalDocument;
use App\Models\AdviserAssignment;
use App\Models\AiAttachment;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An adviser's own pages: what they were asked, what they said, what they need, and their papers.
 *
 * Everything here is one adviser's work under one engagement. The door has held the request to that
 * engagement before it comes here, and each query names the person as well, so one adviser never
 * reads what another was asked by the same business.
 */
final class AdviserPortalController extends Controller
{
    use SendsExportedFiles;

    private const WORDS = 'legal_advisers';

    public function __construct(
        private readonly EngagementInForce $engagements,
        private readonly Reviews $reviews,
        private readonly AdviceRequests $requests,
        private readonly AdviceNotes $notes,
        private readonly Standings $standings,
        private readonly Vouching $vouching,
        private readonly AuditLogger $audit,
        private readonly AssignmentView $assigned,
        private readonly AdviserAssignments $given,
    ) {}

    /** Where an adviser starts: what they are engaged for here, and what waits for them. */
    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $standing = $this->standings->reliedOn($adviser, (string) $engagement->discipline);

        return response()->json([
            'data' => EngagementView::terms($engagement) + [
                'entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
                'permissions' => $adviser->grantedPermissionKeys(),
                // What there is to see here, and nothing else is.
                'assigned' => $this->assigned->under($engagement, $adviser),
                'reviews' => $this->mine(LegalAdviceReview::query(), $adviser, $entity)
                    ->where('state', LegalAdviceReview::OPEN)
                    ->with(AdviceView::REVIEW_WITH)
                    ->orderByRaw('wanted_by is null, wanted_by, id')
                    ->limit(100)
                    ->get()
                    ->map(static fn (LegalAdviceReview $one): array => AdviceView::review($one, $adviser))
                    ->all(),
                'requests' => $this->mine(LegalAdviceRequest::query(), $adviser, $entity)
                    ->live()
                    ->with(AdviceView::REQUEST_WITH)
                    ->orderBy('id')
                    ->limit(100)
                    ->get()
                    ->map(static fn (LegalAdviceRequest $one): array => AdviceView::request($one, $adviser))
                    ->all(),
                'contacts' => $this->requests->contacts($engagement)
                    ->map(static fn (User $person): array => ['id' => (int) $person->id, 'name' => (string) $person->name])
                    ->all(),
                // The periods being closed now, for a question whose answer one of them waits for.
                'closings' => AdviceAwaited::offeredTo($entity, $engagement)->map(AdviceAwaited::named(...))->values()->all(),
                // What a signature given today would rest on, and what it waits for all the same.
                'signs_as' => $standing === null ? null : EngagementView::standing($standing, EngagementTerms::today()),
                'cannot_sign' => $standing === null ? [] : Refusal::notes($this->whoseAccount($adviser, null), self::WORDS),
            ],
            'meta' => $this->aboutThePages($adviser),
        ]);
    }

    public function reviews(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser] = $this->standing($request);

        return response()->json([
            'data' => $this->mine(LegalAdviceReview::query(), $adviser, $entity)
                ->with(AdviceView::REVIEW_WITH)
                ->orderByRaw("state <> 'open', wanted_by is null, wanted_by, id desc")
                ->limit(200)
                ->get()
                ->map(static fn (LegalAdviceReview $one): array => AdviceView::review($one, $adviser))
                ->all(),
            'meta' => ['verdicts' => Words::text(self::WORDS.'.note.a_verdict_changes_nothing')],
        ]);
    }

    public function review(Request $request, LegalEntity $entity, LegalAdviceReview $review): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $this->standsHere($review, $review->reviewer_id, $adviser, $entity);
        $signed = AdviceSubject::isSigned((string) $review->subject_kind)
            ? AdviceSubject::find((string) $review->subject_kind, (int) $review->subject_id, (int) $entity->id)
            : null;
        $standing = $this->standings->reliedOn($adviser, (string) $engagement->discipline, $signed);

        return response()->json([
            'data' => AdviceView::review($review->load(AdviceView::REVIEW_WITH), $adviser),
            'meta' => [
                'verdicts' => Words::text(self::WORDS.'.note.a_verdict_changes_nothing'),
                'signs_as' => $standing === null ? null : EngagementView::standing($standing, EngagementTerms::today()),
                'cannot_sign' => AdviceSubject::isSigned((string) $review->subject_kind)
                    ? Refusal::notes([...$standing === null ? ['no_current_standing'] : [], ...$this->whoseAccount($adviser, $review->asked_by)], self::WORDS)
                    : [],
            ],
        ]);
    }

    /** @return list<string> what a signature from this account waits for, where nobody but whoever asks for it vouches for it */
    private function whoseAccount(User $adviser, ?int $askedBy): array
    {
        return $this->vouching->whyNotSign($adviser, $askedBy) === null ? [] : ['your_account_is_not_vouched_for'];
    }

    /** What the adviser says of it. Accepting something that is signed has an address of its own. */
    public function verdict(Request $request, LegalEntity $entity, LegalAdviceReview $review): JsonResponse
    {
        [$adviser] = $this->standing($request);
        $this->standsHere($review, $review->reviewer_id, $adviser, $entity);

        if (! $review->isOpen()) {
            return Refusal::because(['review_is_settled'], self::WORDS);
        }

        $said = $request->validate([
            'verdict' => ['required', Rule::in(LegalAdviceReview::VERDICTS)],
            'remarks' => ['nullable', 'string', 'max:8000'],
            'seen' => ['required', 'string', 'size:64'],
        ]);

        if ($said['verdict'] === LegalAdviceReview::ACCEPTED && AdviceSubject::isSigned((string) $review->subject_kind)) {
            return Refusal::because(['needs_a_signature'], self::WORDS);
        }

        return $this->answered($adviser, $review, $said['verdict'], $said['remarks'] ?? null, $said['seen']);
    }

    /** A professional's name under the text of a rule. The rule stays as inactive as it was. */
    public function signRule(Request $request, LegalEntity $entity, LegalAdviceReview $review): JsonResponse
    {
        return $this->sign($request, $entity, $review, AdviceSubject::RULE_VERSION);
    }

    /** A professional's name under one file. A later version of the report is not the one approved. */
    public function approveReport(Request $request, LegalEntity $entity, LegalAdviceReview $review): JsonResponse
    {
        return $this->sign($request, $entity, $review, AdviceSubject::REPORT);
    }

    /**
     * The file a review is about, to the adviser who was asked about it.
     *
     * The bytes are compared with the digest in the question first. What an adviser signs is that
     * digest, and handing them another file under it would put their name to something they never saw.
     */
    public function reviewFile(Request $request, LegalEntity $entity, LegalAdviceReview $review, AskableRecords $askable): StreamedResponse|JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $this->standsHere($review, $review->reviewer_id, $adviser, $entity);
        abort_unless($review->subject_kind === AdviceSubject::REPORT && $review->state !== LegalAdviceReview::WITHDRAWN, 404);

        $file = ReportExport::query()->find($review->subject_id);
        $problems = $file === null ? ['record_gone'] : $askable->problemsGiving($file, $engagement);

        if ($file === null || $problems !== []) {
            return Refusal::because($problems, self::WORDS, 403);
        }

        $promised = (string) (((array) $review->subject_facts)['sha256'] ?? '');

        if ($file->file()?->is($promised) === false) {
            return Refusal::because(['record_moved'], self::WORDS, 409);
        }

        $name = ExportNames::of($file)['en'].'-'.$file->created_at?->format('Y-m-d').'.'.self::extensionOf($file);

        return $this->sendExportedFile($file, $name, fn () => $this->audit->log('advisor.report_downloaded', $review, [], [
            'legal_entity_id' => (int) $entity->id,
            'engagement_id' => (int) $engagement->id,
            'export_id' => (int) $file->id,
            'sha256' => $promised,
        ], $adviser));
    }

    public function notes(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser] = $this->standing($request);

        return response()->json([
            'data' => $this->mine(LegalAdviceNote::query(), $adviser, $entity)
                ->with(AdviceView::NOTE_WITH)
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(static fn (LegalAdviceNote $one): array => AdviceView::note($one, $adviser))
                ->all(),
            'meta' => [
                'may_mark' => $adviser->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED),
                'privileged_notes' => Words::text(self::WORDS.'.note.privileged_notes'),
            ],
        ]);
    }

    public function writeNote(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $said = $request->validate(['body' => ['required', 'string', 'max:8000'], 'privileged' => ['sometimes', 'boolean']]);
        [$note, $problems] = $this->notes->write($adviser, $engagement, $said['body'], $request->boolean('privileged'), null);

        return $note === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::note($note->load(AdviceView::NOTE_WITH), $adviser)], 201);
    }

    public function markNote(Request $request, LegalEntity $entity, LegalAdviceNote $note): JsonResponse
    {
        [$adviser] = $this->standing($request);
        $this->standsHere($note, $note->engagement?->user_id, $adviser, $entity);
        $request->validate(['privileged' => ['required', 'boolean']]);
        $problems = $this->notes->mark($adviser, $note, $request->boolean('privileged'));

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::note($note->load(AdviceView::NOTE_WITH), $adviser)]);
    }

    public function requests(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser] = $this->standing($request);

        return response()->json([
            'data' => $this->mine(LegalAdviceRequest::query(), $adviser, $entity)
                ->with(AdviceView::REQUEST_WITH)
                ->orderByRaw("state in ('closed', 'withdrawn'), id desc")
                ->limit(200)
                ->get()
                ->map(static fn (LegalAdviceRequest $one): array => AdviceView::request($one, $adviser))
                ->all(),
        ]);
    }

    /** Ask the business for something. The same question asked twice is one question. */
    public function raise(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $asked = $request->validate([
            'kind' => ['required', Rule::in(LegalAdviceRequest::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'detail' => ['nullable', 'string', 'max:4000'],
            'needed_on' => ['nullable', 'date_format:Y-m-d'],
            'asked_of' => ['nullable', 'integer'],
            'subject_kind' => ['nullable', 'required_with:subject_id', Rule::in(array_keys(AdviceSubject::AREA))],
            'subject_id' => ['nullable', 'required_with:subject_kind', 'integer', 'min:1'],
            'closing_period_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $about = isset($asked['subject_kind']) ? AdviceSubject::find($asked['subject_kind'], (int) $asked['subject_id'], (int) $entity->id) : null;

        $area = isset($asked['subject_kind']) ? AdviceSubject::AREA[$asked['subject_kind']] : null;

        if ($area !== null && ! in_array($area, $engagement->areas ?? [], true)) {
            return Refusal::because(['area_not_opened:'.$area], self::WORDS);
        }

        // One they were not given is as unknown as one that does not exist.
        if (isset($asked['subject_kind']) && ($about === null || ! $about->mayBeAskedAboutBy($adviser))) {
            return Refusal::because(['subject_unknown'], self::WORDS);
        }

        $closing = isset($asked['closing_period_id'])
            ? AdviceAwaited::offeredTo($entity, $engagement)->find((int) $asked['closing_period_id'])
            : null;

        if (isset($asked['closing_period_id']) && $closing === null) {
            return Refusal::because(['closing_unknown'], self::WORDS);
        }

        [$made, $problems] = $this->requests->raise($adviser, $engagement, $about, $asked, $closing);

        return $made === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::request($made->load(AdviceView::REQUEST_WITH), $adviser)], $made->wasRecentlyCreated ? 201 : 200);
    }

    public function close(Request $request, LegalEntity $entity, LegalAdviceRequest $adviceRequest): JsonResponse
    {
        [$adviser] = $this->standing($request);
        $this->standsHere($adviceRequest, $adviceRequest->asked_by, $adviser, $entity);
        $problems = $this->requests->close($adviser, $adviceRequest);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::request($adviceRequest->load(AdviceView::REQUEST_WITH), $adviser)]);
    }

    /** The papers the adviser brought in, the ones they were given in answer and the ones assigned to them. */
    public function documents(Request $request, LegalEntity $entity): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $given = AdviserAssignment::query()
            ->where('legal_entity_id', $entity->id)
            ->where('engagement_id', $engagement->id)
            ->where('subject_kind', 'document')
            ->standing()
            ->pluck('created_at', 'subject_id');

        return response()->json([
            'data' => $this->papers($entity)
                ->with(LegalDocumentView::RELATIONS)
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                // The day one was given to them, and not the day the business put it on record.
                ->map(fn (LegalDocument $paper): array => array_replace(
                    $this->paper($paper, $adviser, $engagement),
                    isset($given[$paper->id]) ? ['at' => $given[$paper->id]->toIso8601String()] : [],
                ))
                ->all(),
            'meta' => $this->aboutThePages($adviser),
        ]);
    }

    /** Bring a paper in, through the one way a file comes into this platform. */
    public function upload(Request $request, LegalEntity $entity, Attachments $attachments, DocumentRegister $register): JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $said = $request->validate([
            'file' => ['required', 'file'],
            'title' => ['nullable', 'string', 'max:255'],
            'classification' => ['nullable', 'string', Rule::in(DocumentCategory::CATEGORIES)],
        ]);
        $file = $request->file('file');

        // Compared with their own papers and with no others. That the business holds the same file
        // already is something it would tell them itself.
        $again = $file?->isValid() === true
            ? $this->papers($entity)->whereHas('attachment', static fn ($held) => $held->where('sha256', (string) hash_file('sha256', (string) $file->getRealPath())))->first()
            : null;

        if ($again !== null) {
            return response()->json(['data' => $this->paper($again, $adviser, $engagement), 'meta' => ['was_here_already' => true]]);
        }

        try {
            $attachment = $attachments->storeForLegalEntity((int) $entity->id, $adviser, EntityBooks::verifiedCompanies($entity), $file);
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation(app()->getLocale());
        }

        $name = filled($said['title'] ?? null) ? trim((string) $said['title']) : pathinfo((string) $attachment->original_name, PATHINFO_FILENAME);

        [$paper, $problems] = $register->record(
            array_filter([
                'classification' => $said['classification'] ?? null,
                'title' => $name,
                'title_ar' => $name,
                'legal_entity_id' => (int) $entity->id,
                'engagement_id' => (int) $engagement->id,
            ], static fn (mixed $value): bool => $value !== null),
            $adviser,
            $attachment,
            $attachment->hasBeenRead() ? ReadLegalDocument::readingOf($attachment) : null,
        );

        if ($paper === null) {
            // The bytes arrived and the record did not, so the orphan goes.
            $attachment->letGo();

            return Refusal::because($problems, self::WORDS);
        }

        ReadAttachment::soon($attachment, $adviser);

        $this->audit->log('advisor.document_uploaded', $paper, [], [
            'legal_entity_id' => (int) $entity->id,
            'engagement_id' => (int) $engagement->id,
            'sha256' => (string) $attachment->sha256,
        ], $adviser);

        return response()->json(['data' => $this->paper($paper->load(LegalDocumentView::RELATIONS), $adviser, $engagement), 'meta' => ['was_here_already' => false]], 201);
    }

    /**
     * A file to the adviser: one of their own, one they were handed in answer, or one of the register's
     * that was assigned to them with a copy, where their engagement lets them read who is named in it.
     */
    public function download(Request $request, LegalEntity $entity, LegalDocument $document, LegalDocumentView $papers, LegalDocumentDelivery $delivery): StreamedResponse|JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $assignment = $this->assignmentOf($document, $engagement);
        $via = ['engagement_id' => (int) $engagement->id] + ($assignment === null ? [] : ['assignment_id' => (int) $assignment->id]);
        $papers->admit($entity, $document);

        if ($this->isTheirs($document, $adviser)) {
            return $delivery->give($document, $adviser, $via);
        }

        if ($assignment === null || ! $this->given->mayTakeACopyOf($adviser, 'document', (int) $document->id)) {
            return Refusal::because(['copy_not_allowed'], self::WORDS, 403);
        }

        // Handed to them by somebody who could have taken it: that decision was about this file.
        return $assignment->origin === AdviserAssignment::HANDED_OVER
            ? $delivery->give($document, $adviser, $via)
            : $delivery->hand($document, $adviser, $via);
    }

    /** What they did here, for themselves. */
    public function activity(Request $request, LegalEntity $entity): JsonResponse
    {
        [, $engagement] = $this->standing($request);

        return AdviserLog::page(AdviserActivity::of($engagement, $request->integer('per_page', 50)), $request->user());
    }

    private function sign(Request $request, LegalEntity $entity, LegalAdviceReview $review, string $kind): JsonResponse
    {
        [$adviser] = $this->standing($request);
        $this->standsHere($review, $review->reviewer_id, $adviser, $entity);
        abort_unless($review->subject_kind === $kind, 404);

        $said = $request->validate(['remarks' => ['nullable', 'string', 'max:8000'], 'seen' => ['required', 'string', 'size:64']]);

        return $this->answered($adviser, $review, LegalAdviceReview::ACCEPTED, $said['remarks'] ?? null, $said['seen']);
    }

    private function answered(User $adviser, LegalAdviceReview $review, string $verdict, ?string $remarks, string $seen): JsonResponse
    {
        [$answered, $problems] = $this->reviews->answer($adviser, $review, $verdict, $remarks, $seen);

        return $answered === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::review($answered->load(AdviceView::REVIEW_WITH), $adviser)]);
    }

    /**
     * Who is asking, and the engagement the door held them to.
     *
     * These pages are an adviser's. Somebody who works here has the same records on their own.
     *
     * @return array{0: User, 1: UserLegalEntityAccess}
     */
    private function standing(Request $request): array
    {
        /** @var User $adviser */
        $adviser = $request->user();
        $engagement = $this->engagements->current($adviser);

        abort_if($engagement === null, 404);

        return [$adviser, $engagement->setRelation('user', $adviser)];
    }

    /** What stands under this entity's address and is this person's, or no answer at all. */
    private function standsHere(LegalAdviceReview|LegalAdviceRequest|LegalAdviceNote $row, mixed $whose, User $adviser, LegalEntity $entity): void
    {
        abort_unless((int) $row->legal_entity_id === (int) $entity->id && (int) $whose === (int) $adviser->id, 404);
    }

    /**
     * Everything between this adviser and this entity, whichever of their engagements it was under.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $rows
     * @return Builder<TModel>
     */
    private function mine(Builder $rows, User $adviser, LegalEntity $entity): Builder
    {
        return $rows->where('legal_entity_id', $entity->id)->whereIn('engagement_id', $this->engagementsOf($adviser, $entity));
    }

    /**
     * The papers of this entity that are open to them: the scope on the papers leaves exactly those.
     *
     * @return Builder<LegalDocument>
     */
    private function papers(LegalEntity $entity): Builder
    {
        return LegalDocument::query()->where('legal_entity_id', $entity->id);
    }

    /** Whether they brought it in themselves. */
    private function isTheirs(LegalDocument $paper, User $adviser): bool
    {
        return $paper->engagement_id !== null && (int) $paper->recorded_by === (int) $adviser->id;
    }

    private function assignmentOf(LegalDocument $paper, UserLegalEntityAccess $engagement): ?AdviserAssignment
    {
        return AdviserAssignment::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)->where('engagement_id', $engagement->id)
            ->where('subject_kind', 'document')->where('subject_id', $paper->id)->standing()->first();
    }

    /** @return Builder<UserLegalEntityAccess> */
    private function engagementsOf(User $adviser, LegalEntity $entity): Builder
    {
        return OutsideAdvisers::engagementsFor((int) $entity->id, (int) $adviser->id)->select('id');
    }

    /** @return array<string, mixed> */
    private function paper(LegalDocument $paper, User $adviser, UserLegalEntityAccess $engagement): array
    {
        $brought = $this->isTheirs($paper, $adviser);
        $takes = $brought || $this->given->mayTakeACopyOf($adviser, 'document', (int) $paper->id);

        return [
            'id' => (int) $paper->id,
            'title' => $paper->title,
            'title_ar' => $paper->title_ar,
            'classification' => $paper->classification,
            'classification_label' => DocumentCategory::labels()[$paper->classification] ?? null,
            'version' => (int) $paper->version,
            'brought_by_you' => $brought,
            'at' => $paper->created_at?->toIso8601String(),
            'has_file' => $paper->ai_attachment_id !== null && $paper->bytes_discarded_at === null,
            'may_download' => $takes && $engagement->may_take_copies && $paper->ai_attachment_id !== null && $paper->bytes_discarded_at === null
                && $paper->attachment?->isQuarantined() !== true && $paper->attachment?->awaitsAScan() !== true,
            // Why a file that is there does not open: the malware scan has not looked at it, or found something.
            'held' => match (true) {
                $paper->attachment?->isQuarantined() === true => AiAttachment::QUARANTINED,
                $paper->attachment?->awaitsAScan() === true => AiAttachment::WAITING,
                default => null,
            },
        ];
    }

    /** @return array<string, mixed> */
    private function aboutThePages(User $adviser): array
    {
        return [
            'verdicts' => Words::text(self::WORDS.'.note.a_verdict_changes_nothing'),
            'privileged_notes' => Words::text(self::WORDS.'.note.privileged_notes'),
            'may_mark' => $adviser->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED),
            'request_kinds' => array_map(
                static fn (string $kind): array => ['key' => $kind] + Words::name(self::WORDS.'.request_kind.'.$kind),
                LegalAdviceRequest::KINDS,
            ),
            // What there is to open, so that a page can say what stays closed beside what is open.
            'choices' => EngagementView::choices(),
            'accepted_extensions' => AcceptedTypes::extensions(asRecord: true),
            'max_bytes' => Limits::bytes(),
        ];
    }
}

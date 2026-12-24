<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Access\LegalEntityAccessDesk;
use App\Domain\Access\OutsideAdvisers;
use App\Domain\Access\Vouching;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Advisers\AdviceNotes;
use App\Domain\Legal\Advisers\AdviceRequests;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Advisers\AdviserActivity;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Domain\Legal\Advisers\EngagementTerms;
use App\Domain\Legal\Advisers\Reviews;
use App\Domain\Legal\Advisers\Standings;
use App\Domain\Legal\Work\WorkAbout;
use App\Domain\Reporting\ReportRunner;
use App\Http\Controllers\Controller;
use App\Http\Support\AdviceView;
use App\Http\Support\AdviserLog;
use App\Http\Support\AskableRecords;
use App\Http\Support\AskedEngagement;
use App\Http\Support\EngagementView;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\ListAcross;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Models\Approval;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * An adviser's engagement for one legal entity, as the business that gave it sees it: its terms,
 * what was asked of them and what they said, and everything they did.
 *
 * Every address here names the entity first and the engagement under it. An engagement of another
 * entity answers as one that does not exist.
 */
final class EngagementController extends Controller
{
    private const WORDS = 'legal_advisers';

    private const SHOWN_WITH = ['user.role', 'grantedBy:id,name,deleted_at', 'revokedBy:id,name,deleted_at'];

    public function __construct(
        private readonly EngagementDesk $desk,
        private readonly Reviews $reviews,
        private readonly AdviceRequests $requests,
        private readonly AdviceNotes $notes,
        private readonly AskableRecords $askable,
        private readonly Standings $standings,
        private readonly Vouching $vouching,
    ) {}

    public function index(Request $request, LegalEntity $entity, ApprovalGate $gate): JsonResponse
    {
        return response()->json($this->list($request, $entity, $gate));
    }

    /** Whoever is engaged for any of the companies that were asked about, the latest engagement first. */
    public function across(Request $request, ApprovalGate $gate, ListAcross $lists): JsonResponse
    {
        return $lists->answer(
            $request,
            fn (LegalEntity $entity): array => $this->list($request, $entity, $gate),
            static fn (array $row): array => [-$row['id']],
            counts: ['count', 'running', 'asked_for'],
            same: ['choices', 'beyond_you', 'needs_a_second_person', 'today', 'latest_end', 'notes'],
            joined: ['waiting'],
        );
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function list(Request $request, LegalEntity $entity, ApprovalGate $gate): array
    {
        /** @var User $reader */
        $reader = $request->user();
        $rows = OutsideAdvisers::engagementsFor((int) $entity->id)
            ->with(self::SHOWN_WITH)
            ->orderByDesc('id')
            ->get();

        $engaged = array_values(EngagementView::each($rows));
        $waiting = $this->waiting($entity, $gate, $reader);

        return [
            'data' => $engaged,
            'meta' => [
                'count' => count($engaged),
                'running' => count(array_filter($engaged, static fn (array $row): bool => $row['state'] === Engagement::STANDING)),
                'asked_for' => count($waiting),
                'waiting' => $waiting,
                'choices' => EngagementView::choices(),
                'beyond_you' => EngagementDesk::beyond($reader),
                'needs_a_second_person' => ApprovalOperation::needsASecondPerson(ApprovalOperation::ADVISER_ENGAGE),
                'today' => EngagementTerms::today(),
                'latest_end' => LegalEntityAccessDesk::longestForAnAdvisor()->setTimezone(EngagementTerms::zone())->toDateString(),
                'notes' => ['accounts' => Words::text(self::WORDS.'.note.whole_accounts')],
            ],
        ];
    }

    /**
     * Engage somebody, or ask for it where the business wants a second person to agree.
     */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(AskedEngagement::RULES);

        /** @var User $by */
        $by = $request->user();
        $adviser = AskedEngagement::adviser($asked, $by);

        [$engagement, $approval, $problems] = $this->desk->engage($by, $entity, $adviser, ['copies' => $request->boolean('copies')] + $asked);

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        return response()->json([
            'data' => $engagement === null ? null : EngagementView::whole($engagement->load(self::SHOWN_WITH)),
            'meta' => [
                'waits_for_approval' => $engagement === null,
                'approval_id' => $approval === null ? null : (int) $approval->id,
                'notes' => $engagement === null ? Refusal::notes(['engagement_waits'], self::WORDS) : [],
            ],
        ], 201);
    }

    public function show(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $row = $this->of($entity, $engagement);
        // Whatever passed between the two, whichever of their engagements it was under.
        $mine = static fn ($rows) => $rows
            ->where('legal_entity_id', $entity->id)
            ->whereIn('engagement_id', OutsideAdvisers::engagementsFor((int) $entity->id, (int) $row->user_id)->select('id'));

        $asked = $mine(LegalAdviceRequest::query())->with(AdviceView::REQUEST_WITH)->orderByDesc('id')->limit(200)->get();
        $work = WorkAbout::openOn($asked, $reader);

        return response()->json([
            'data' => EngagementView::whole($row) + [
                'reviews' => $mine(LegalAdviceReview::query())->with(AdviceView::REVIEW_WITH)->orderByDesc('id')->limit(200)->get()
                    ->map(static fn (LegalAdviceReview $one): array => AdviceView::review($one, $reader))->all(),
                'requests' => $asked->map(static fn (LegalAdviceRequest $one): array => AdviceView::request($one, $reader) + [
                    // Who here has it now. Whoever was asked first may have given it to somebody else.
                    'work' => $work[(int) $one->id] ?? null,
                ])->all(),
                'notes' => $mine(LegalAdviceNote::query())->with(AdviceView::NOTE_WITH)->orderByDesc('id')->limit(200)->get()
                    ->map(static fn (LegalAdviceNote $one): array => AdviceView::note($one, $reader))->all(),
                'documents' => $mine(LegalDocument::query())->with(LegalDocumentView::RELATIONS)->orderByDesc('id')->limit(200)->get()
                    ->map(static fn (LegalDocument $paper): array => app(LegalDocumentView::class)->row($paper, $reader))->all(),
            ],
            'meta' => [
                'choices' => EngagementView::choices(),
                'verdicts' => Words::text(self::WORDS.'.note.a_verdict_changes_nothing'),
                'privileged_notes' => Words::text(self::WORDS.'.note.privileged_notes'),
                'cannot_sign' => $this->whyNotSign($row, $reader),
                'today' => EngagementTerms::today(),
            ],
        ]);
    }

    /**
     * Why this reader cannot ask the adviser for a signature yet, where the engagement opens anything that
     * is signed.
     *
     * @return list<array{key: string, text: string, text_ar: string}>
     */
    private function whyNotSign(UserLegalEntityAccess $engagement, User $reader): array
    {
        $signed = array_intersect_key(AdviceSubject::AREA, AdviceSubject::SIGNED);
        $adviser = $engagement->user;

        if ($adviser === null || ! $engagement->stands() || array_intersect($signed, $engagement->areas ?? []) === []) {
            return [];
        }

        $licence = $this->standings->reliedOn($adviser, (string) $engagement->discipline);

        return [
            ...$licence === null ? [['key' => 'no_standing_to_sign'] + Words::text(self::WORDS.'.note.no_standing_to_sign')] : [],
            ...Refusal::notes(array_filter([$this->vouching->whyNotSign($adviser, (int) $reader->id)]), self::WORDS),
        ];
    }

    public function end(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $by */
        $by = $request->user();
        [$ended, $problems] = $this->desk->end($by, $row, $asked['reason']);

        return $ended === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => EngagementView::whole($ended->fresh(self::SHOWN_WITH) ?? $ended)]);
    }

    /** The records of one kind an adviser could be asked about, to choose from. */
    public function askable(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate([
            'kind' => ['required', Rule::in(array_keys(AdviceSubject::AREA))],
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
        ]);

        /** @var User $by */
        $by = $request->user();

        return response()->json([
            'data' => $this->askable->of($asked['kind'], $row, $by, $asked['q'] ?? null),
            'meta' => ['opened' => in_array(AdviceSubject::AREA[$asked['kind']], $row->areas ?? [], true)],
        ]);
    }

    public function ask(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate([
            'kind' => ['required', Rule::in(array_keys(AdviceSubject::AREA))],
            'subject_id' => ['required', 'integer', 'min:1'],
            'question' => ['nullable', 'string', 'max:2000'],
            'wanted_by' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();
        $subject = AdviceSubject::find($asked['kind'], (int) $asked['subject_id'], (int) $entity->id);

        // A report of somebody else's is as unknown here as one that does not exist.
        if ($subject === null || ! $subject->mayBeAskedAboutBy($by)) {
            return Refusal::because(['subject_unknown'], self::WORDS);
        }

        $file = $subject->record instanceof ReportExport ? $subject->record : null;
        $problems = $file === null ? [] : $this->askable->problemsGiving($file, $row);

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        [$review, $problems] = $this->reviews->ask($by, $row, $subject, $asked);

        if ($review === null) {
            return Refusal::because($problems, self::WORDS);
        }

        // A signature rests on this file, so it is kept past the day files are cleared away. Only then
        // is the maker of files called for: it reads the books, and a question about a duty needs none.
        if ($file !== null && $file->held_for === null) {
            app(ReportRunner::class)->hold($file, ReportExport::HELD_FOR_REVIEW);
        }

        return response()->json(['data' => AdviceView::review($review->load(AdviceView::REVIEW_WITH), $by)], 201);
    }

    public function withdrawReview(Request $request, LegalEntity $entity, int $engagement, LegalAdviceReview $review): JsonResponse
    {
        $this->standsUnder($entity, $this->of($entity, $engagement), $review);

        /** @var User $by */
        $by = $request->user();
        $problems = $this->reviews->withdraw($by, $review);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::review($review->load(AdviceView::REVIEW_WITH), $by)]);
    }

    /** Answer what the adviser asked for, in words or with a paper from the register. */
    public function answer(Request $request, LegalEntity $entity, int $engagement, LegalAdviceRequest $adviceRequest): JsonResponse
    {
        $this->standsUnder($entity, $this->of($entity, $engagement), $adviceRequest);
        $asked = $request->validate([
            'answer' => ['nullable', 'string', 'max:4000'],
            'document_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $by */
        $by = $request->user();
        $paper = null;

        if (isset($asked['document_id'])) {
            $paper = LegalDocument::query()->where('legal_entity_id', $entity->id)->with('attachment')->find((int) $asked['document_id']);

            // Handing a file on takes being allowed the file.
            if ($paper === null || ! app(LegalDocumentView::class)->mayHandOn($paper, $by)) {
                return Refusal::because(['paper_unknown'], self::WORDS);
            }
        }

        $problems = $this->requests->answer($by, $adviceRequest, $asked['answer'] ?? null, $paper);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::request($adviceRequest->load(AdviceView::REQUEST_WITH), $by)]);
    }

    public function writeNote(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate(['body' => ['required', 'string', 'max:8000'], 'privileged' => ['sometimes', 'boolean']]);

        /** @var User $by */
        $by = $request->user();
        [$note, $problems] = $this->notes->write($by, $row, $asked['body'], $request->boolean('privileged'), null);

        return $note === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => AdviceView::note($note->load(AdviceView::NOTE_WITH), $by)], 201);
    }

    /** What the adviser did for this entity, and what was done about their engagement. */
    public function activity(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        return AdviserLog::page(AdviserActivity::of($this->of($entity, $engagement), $request->integer('per_page', 50)), $request->user());
    }

    /** The engagement under this entity's address, or no answer at all. */
    private function of(LegalEntity $entity, int $engagement): UserLegalEntityAccess
    {
        return OutsideAdvisers::engagementsFor((int) $entity->id)->with(self::SHOWN_WITH)->findOrFail($engagement);
    }

    /** One of this adviser's for this entity, whichever of their engagements it was written under. */
    private function standsUnder(LegalEntity $entity, UserLegalEntityAccess $engagement, LegalAdviceReview|LegalAdviceRequest $row): void
    {
        abort_unless(
            (int) $row->legal_entity_id === (int) $entity->id
                && OutsideAdvisers::engagementsFor((int) $entity->id, (int) $engagement->user_id)->whereKey($row->engagement_id)->exists(),
            404,
        );
    }

    /**
     * Engagements somebody asked for and nobody has decided.
     *
     * @return list<array<string, mixed>>
     */
    private function waiting(LegalEntity $entity, ApprovalGate $gate, User $reader): array
    {
        return Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::ADVISER_ENGAGE)
            ->where('legal_entity_id', $entity->id)
            ->with('requester:id,name')
            ->orderBy('id')
            ->get()
            ->map(static function (Approval $asked) use ($gate, $reader): array {
                $terms = EngagementTerms::read((array) $asked->payload);

                return [
                    'approval_id' => (int) $asked->id,
                    'adviser' => $asked->recipient,
                    'discipline' => $terms->discipline,
                    'purpose' => $terms->purpose,
                    'from' => $terms->from,
                    'until' => $terms->until,
                    'areas' => $terms->areas,
                    'opens' => $terms->opens,
                    'copies' => $terms->copies,
                    'asked_by' => $asked->requester?->name,
                    'asked_at' => $asked->requested_at?->toIso8601String(),
                    'may_decide' => $gate->mayAnswer($reader, $asked),
                ];
            })
            ->all();
    }
}

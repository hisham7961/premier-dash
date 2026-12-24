<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Cases\CaseChain;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseProblems;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskMoney;
use App\Http\Controllers\Controller;
use App\Http\Support\CorrectionInWords;
use App\Http\Support\ListAcross;
use App\Http\Support\NamedAsProof;
use App\Http\Support\RecordTrail;
use App\Http\Support\RiskFineView;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalCaseChange;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §21's case file on the wire — R21.18.
 *
 * Every write goes through {@see CaseFile}, the only writer of both tables. This validates shapes,
 * applies the two gates on the way out, and turns a list of problem keys into a 422.
 *
 * ## The two gates, and which half of a case each covers
 *
 * The same {@see RiskDisclosure} the risk register uses, because a case and a risk disclose the same
 * two kinds of thing:
 *
 * - **`legal.view_sensitive_parties`** covers the counterparty, the title, the description and what
 *   a decision said. The counterparty is the sharpest of the four: it names a person or a company
 *   that has not agreed to be in this database, and on a case brought against the business it may
 *   be a former employee.
 * - **`legal.view_financial_exposure`** covers the penalty on every risk in the chain. A case does
 *   not carry its own copy of an amount — the figure lives on the risk, where §35's basis says what
 *   it rests on — so the gate is applied where the chain reads it.
 *
 * What is NOT gated: that a case exists, its type, its forum, its stage, its dates and whether its
 * next-step deadline has passed. A reader holding `legal.view` and neither narrower grant still
 * sees that there are three live objections and when each must be answered, which is what a
 * compliance centre is for.
 *
 * ## Why the index filters are a closed list
 *
 * As everywhere in this module: a `?counterparty=` filter is a binary search over a masked field.
 */
final class LegalCaseController extends Controller
{
    /** Everything the presenter reads off a case; the presenter itself queries for nothing. */
    private const RELATIONS = [
        'jurisdiction:id,name,name_ar',
        'authority:id,name,name_ar',
        'responsible:id,name',
        // Whose day a deadline is counted on.
        'legalEntity',
    ];

    public function __construct(
        private readonly CaseFile $cases,
        private readonly CaseChain $chain,
        private readonly CorrectionInWords $corrections,
        private readonly RiskFineView $fines,
        private readonly NamedAsProof $proof,
    ) {}

    /**
     * The vocabulary a client needs before it can render the file.
     *
     * The stages are per type, and that is the part a client cannot guess: an objection has no
     * pleadings and a dispute has no hearing, so a form built from one shared list would offer
     * stages the server will refuse.
     */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'types' => CaseVocabulary::TYPES,
                'contesting_types' => CaseVocabulary::CONTESTS_SOMETHING,
                'forums' => CaseVocabulary::FORUMS,
                'postures' => CaseVocabulary::POSTURES,
                'stages' => CaseVocabulary::STAGES,
                'closed_stages' => CaseVocabulary::CLOSED_STAGES,
                'changes' => LegalCaseChange::KINDS,
                'stages_by_type' => CaseVocabulary::STAGES_BY_TYPE,
                'risk_links' => CaseVocabulary::RISK_LINKS,
            ],
            'meta' => [
                'note' => 'A case closes decided, settled, withdrawn or lapsed. What a decision '
                    .'said is a document and an amount, never a score.',
                'note_ar' => 'تُغلق القضية بقرار أو تسوية أو سحب أو سقوط. وما قضى به القرار مستند '
                    .'ومبلغ، لا تقييم.',
            ],
        ]);
    }

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json($this->register($request, $entity));
    }

    /** The cases of every company that was asked about, the one to answer first ahead of the rest. */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        return $lists->answer(
            $request,
            fn (LegalEntity $entity): array => $this->register($request, $entity),
            static fn (array $case): array => [$case['is_closed'], $case['action_deadline'] ?? '9999-12-31', -$case['id']],
            counts: ['count', 'open', 'overdue', 'no_deadline', 'proposals'],
            same: ['may_read_financial_exposure', 'may_read_parties'],
        );
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function register(Request $request, LegalEntity $entity): array
    {
        $data = $request->validate([
            'type' => ['sometimes', 'string', 'in:'.implode(',', CaseVocabulary::TYPES)],
            'forum' => ['sometimes', 'string', 'in:'.implode(',', CaseVocabulary::FORUMS)],
            'posture' => ['sometimes', 'string', 'in:'.implode(',', CaseVocabulary::POSTURES)],
            'stage' => ['sometimes', 'string', 'in:'.implode(',', CaseVocabulary::STAGES)],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'open' => ['sometimes', 'boolean'],
            'overdue' => ['sometimes', 'boolean'],
            'authoritative' => ['sometimes', 'boolean'],
        ]);

        $disclosure = $this->disclosure($request);

        $cases = LegalCase::query()
            ->where('legal_entity_id', $entity->id)
            ->when($data['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($data['forum'] ?? null, fn ($q, $v) => $q->where('forum', $v))
            ->when($data['posture'] ?? null, fn ($q, $v) => $q->where('posture', $v))
            ->when($data['stage'] ?? null, fn ($q, $v) => $q->where('stage', $v))
            ->when($data['jurisdiction_id'] ?? null, fn ($q, $v) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $v)))
            ->when(
                array_key_exists('open', $data),
                fn ($q) => $request->boolean('open')
                    ? $q->stillOpen()
                    : $q->whereIn('stage', CaseVocabulary::CLOSED_STAGES),
            )
            ->when(
                array_key_exists('overdue', $data) && $request->boolean('overdue'),
                fn ($q) => $q->stillOpen()
                    ->whereNotNull('action_deadline')
                    ->whereDate('action_deadline', '<', (new EntityClock)->today($entity)->toDateString()),
            )
            ->when(
                array_key_exists('authoritative', $data),
                fn ($q) => $request->boolean('authoritative') ? $q->authoritative() : $q->proposals(),
            )
            ->with(self::RELATIONS)
            ->withCount('riskLinks')
            ->orderByRaw('case when stage in (\''.implode('\', \'', CaseVocabulary::CLOSED_STAGES).'\') then 1 else 0 end')
            ->orderByRaw('action_deadline is null')
            ->orderBy('action_deadline')
            ->orderByDesc('id')
            ->get();

        return [
            'data' => $cases->map(fn (LegalCase $case) => $this->present($case, $disclosure))->values()->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'count' => $cases->count(),
                'open' => $cases->reject(static fn (LegalCase $case): bool => $case->isClosed())->count(),
                'overdue' => $cases->filter(static fn (LegalCase $case): bool => $case->isOverdue())->count(),

                // Open with no day to answer by on record, which is not the same as nothing due.
                'no_deadline' => $cases->filter(static fn (LegalCase $case): bool => ! $case->isClosed() && $case->action_deadline === null)->count(),
                'proposals' => $cases->filter(static fn (LegalCase $case): bool => $case->isProposal())->count(),
                'may_read_financial_exposure' => $disclosure->exposure,
                'may_read_parties' => $disclosure->parties,
            ],
        ];
    }

    /**
     * One case with its chain — R21.18's *"without losing the link at any step"*.
     *
     * Up through what it contests, down through what contests it, and sideways to the risks each
     * step concerns with the penalty each risk carries.
     */
    public function show(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $disclosure = $this->disclosure($request);
        $case->loadMissing(self::RELATIONS)->loadCount('riskLinks');

        $chain = $this->cases->chainFor($case);

        return response()->json([
            'data' => [
                ...$this->present($case, $disclosure),
                'description' => $disclosure->parties ? $case->description : null,
                'description_ar' => $disclosure->parties ? $case->description_ar : null,
                'decision_summary' => $disclosure->parties ? $case->decision_summary : null,
                'decision_summary_ar' => $disclosure->parties ? $case->decision_summary_ar : null,
                'decision_document' => $disclosure->parties ? $case->decision_document : null,

                'chain' => [
                    'contests' => array_map(fn (array $step): array => $this->presentStep($step, $disclosure), $chain['contests']),
                    'contested_by' => array_map(fn (array $step): array => $this->presentStep($step, $disclosure), $chain['contested_by']),
                    'risks' => array_map(fn (array $row): array => $this->presentChainRisk($row, $disclosure), $chain['risks']),

                    // The whole matter in order, from any step of it.
                    'whole' => array_map(fn (array $step): array => $this->presentWhole($step, $case, $disclosure), $this->chain->wholeOf($case)),
                ],

                // What its decision set, each amount on the risk it is about, and the risks such an
                // amount can still be recorded on.
                'fines' => $this->fines->onCase($case, $disclosure, $this->user($request)),
                'fine_on' => $this->fines->placesFor($case, $disclosure, $this->user($request)),

                // Which stages are open from here, so a screen offers only those rather than
                // offering one and showing a refusal afterwards.
                'may_move_to' => CaseVocabulary::nextStagesFor((string) $case->type, (string) $case->stage),
            ],
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'may_read_financial_exposure' => $disclosure->exposure,
                'may_read_parties' => $disclosure->parties,

                /*
                 * Said rather than left to be inferred. A chain stops at the first step this reader
                 * cannot see — an appeal may contest a case of an entity they have no access to —
                 * and a chain that simply ended would read as a chain that was complete.
                 */
                'note' => 'The chain stops at the first step outside your access. A shorter chain '
                    .'does not mean there is nothing further.',
                'note_ar' => 'تتوقّف السلسلة عند أول خطوة خارج صلاحيتك. وقِصَر السلسلة لا يعني أنه '
                    .'لا شيء بعدها.',
            ],
        ]);
    }

    /**
     * What has happened to one case, latest first.
     *
     * The words of a case never enter the audit log, so a reader of the register may open it. A
     * correction and a day that moved say what was there before. Why, and who the other side is, go to
     * whoever may read who a matter is about.
     */
    public function history(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $disclosure = $this->disclosure($request);
        $reader = $this->user($request);
        $entries = $this->corrections->told(
            RecordTrail::of($case, CaseFile::ACTIONS),
            LegalCaseChange::query()->where('legal_case_id', $case->id)->get(),
            'legal_case_change_id',
            $disclosure,
            $reader,
        );

        return response()->json([
            // A stage can bring a new day, and the one before it is told the same way.
            'data' => array_map(fn (array $entry): array => isset($entry['said']) ? $entry : [
                ...$entry,
                'said' => $this->corrections->lines(array_intersect_key($entry['changes'], array_flip(CaseFile::DAYS)), $disclosure, $reader),
            ], $entries),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'legal_case_id' => (int) $case->id,
                'count' => count($entries),
                'note' => 'What changed and who changed it. Nothing here can be edited or deleted, and the words of the case are not in it.',
                'note_ar' => 'ما تغيّر ومَن غيّره. لا يُعدَّل شيء هنا ولا يُحذف، وليس فيه نصّ القضية.',
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$case, $problems] = $this->cases->open(
            [...$this->casePayload($request), 'legal_entity_id' => (int) $entity->id],
            $this->user($request),
        );

        if ($problems !== [] || $case === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($case, $request)], 201);
    }

    public function update(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        [$revised, $problems] = $this->cases->reviseDraft(
            $case,
            $this->casePayload($request),
            $this->user($request),
        );

        if ($problems !== [] || $revised === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($revised, $request)]);
    }

    /**
     * Give a case that is under way its new days, or correct what is written about it, with why.
     *
     * What is not sent stays as it is. Who a matter is about is not written over by somebody it is not
     * shown to, so sending that is refused and not dropped.
     */
    public function correct(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', LegalCaseChange::KINDS)],
            'reason' => ['required', 'string', 'max:2000'],
            'document_id' => ['sometimes', 'nullable', 'integer'],
            'correspondence_id' => ['sometimes', 'nullable', 'integer'],
            'paper' => ['sometimes', 'nullable', 'string', 'max:255'],
            ...array_map(static fn (array $rules): array => ['sometimes', ...$rules], [
                'title' => ['required', 'string', 'max:255'],
                'title_ar' => ['required', 'string', 'max:255'],
                'description' => ['required', 'string'],
                'description_ar' => ['required', 'string'],
                'counterparty' => ['nullable', 'string', 'max:255'],
                'reference' => ['nullable', 'string', 'max:128'],
                'filed_on' => ['nullable', 'date'],
                'hearing_on' => ['nullable', 'date'],
                'action_deadline' => ['nullable', 'date'],
                'jurisdiction_id' => ['nullable', 'integer'],
                'authority_id' => ['nullable', 'integer'],
                'forum' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::FORUMS)],
                'forum_name' => ['nullable', 'string', 'max:255'],
                'posture' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::POSTURES)],
                'responsible_user_id' => ['nullable', 'integer'],
            ]),
        ]);

        if (! $this->disclosure($request)->parties
            && array_intersect_key($data, array_flip([...CaseFile::SENTENCES, ...CaseFile::PARTIES])) !== []) {
            return $this->refused(['not_shown_to_you']);
        }

        if (! $this->proof->opensPaper($data['document_id'] ?? null) || ! $this->proof->opensLetter($data['correspondence_id'] ?? null)) {
            return $this->refused(['the_paper_was_not_found']);
        }

        [$corrected, $problems] = $this->cases->correct(
            $case,
            (string) $data['kind'],
            $data,
            (string) $data['reason'],
            array_intersect_key($data, ['document_id' => 0, 'correspondence_id' => 0, 'paper' => 0]),
            $this->user($request),
        );

        return $corrected === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->presented($corrected, $request)]);
    }

    public function moveStage(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $data = $request->validate([
            'stage' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::STAGES)],
            'filed_on' => ['sometimes', 'nullable', 'date'],
            'hearing_on' => ['sometimes', 'nullable', 'date'],
            'decision_on' => ['sometimes', 'nullable', 'date'],
            'action_deadline' => ['sometimes', 'nullable', 'date'],
            'decision_summary' => ['sometimes', 'nullable', 'string'],
            'decision_summary_ar' => ['sometimes', 'nullable', 'string'],
            'decision_document' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);

        [$moved, $problems] = $this->cases->moveStage(
            $case,
            (string) $data['stage'],
            $this->user($request),
            $data,
        );

        if ($problems !== [] || $moved === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($moved, $request)]);
    }

    /** Link a case to a risk it concerns, contests the penalty of, or arose from. */
    public function linkRisk(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $data = $request->validate([
            'legal_risk_id' => ['required', 'integer'],
            'link' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::RISK_LINKS)],
            'note' => ['sometimes', 'nullable', 'string'],
        ]);

        [$link, $problems] = $this->cases->link(
            $case,
            (int) $data['legal_risk_id'],
            (string) $data['link'],
            isset($data['note']) ? (string) $data['note'] : null,
            $this->user($request),
        );

        if ($problems !== [] || $link === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => [
            'id' => (int) $link->id,
            'legal_risk_id' => (int) $link->legal_risk_id,
            'link' => (string) $link->link,
        ]], 201);
    }

    /** Record that this case contests another's decision — the objection-to-appeal step. */
    public function contest(Request $request, LegalEntity $entity, LegalCase $case): JsonResponse
    {
        $this->belongsTo($case, $entity);

        $data = $request->validate(['contests_case_id' => ['required', 'integer']]);

        [$linked, $problems] = $this->cases->contests(
            $case,
            (int) $data['contests_case_id'],
            $this->user($request),
        );

        if ($problems !== [] || $linked === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($linked, $request)]);
    }

    /**
     * One case, as a reader of this file sees it.
     *
     * @return array<string, mixed>
     */
    private function present(LegalCase $case, RiskDisclosure $disclosure): array
    {
        return [
            'id' => (int) $case->id,
            'legal_entity_id' => (int) $case->legal_entity_id,
            'type' => (string) $case->type,
            'forum' => (string) $case->forum,
            'posture' => (string) $case->posture,
            'stage' => (string) $case->stage,
            'is_closed' => $case->isClosed(),
            'is_proposal' => $case->isProposal(),

            // Masked by name, both languages together: publishing the Arabic title while
            // withholding the English one returns the protected name one field lower down.
            'title' => $disclosure->parties ? $case->title : null,
            'title_ar' => $disclosure->parties ? $case->title_ar : null,

            /*
             * The sharpest of the gated fields. On a case brought against the business the other
             * side may be a former employee, and the forum's name is not a substitute: "the Labour
             * Court" plus a date is enough to identify a person to a colleague who knows.
             */
            'counterparty' => $disclosure->parties ? $case->counterparty : null,
            'masked' => ! $disclosure->parties,

            'jurisdiction_id' => $case->jurisdiction_id === null ? null : (int) $case->jurisdiction_id,
            'jurisdiction' => $case->jurisdiction?->name,
            'jurisdiction_ar' => $case->jurisdiction?->name_ar,
            'authority_id' => $case->authority_id === null ? null : (int) $case->authority_id,
            'authority' => $case->authority?->name,
            'authority_ar' => $case->authority?->name_ar,
            'forum_name' => $case->forum_name,
            'reference' => $disclosure->parties ? $case->reference : null,

            // The dates, ungated: that a matter exists and must be answered by a date is what a
            // compliance centre is for, and neither figure nor party is in it.
            'filed_on' => $case->filed_on?->toDateString(),
            'hearing_on' => $case->hearing_on?->toDateString(),
            'decision_on' => $case->decision_on?->toDateString(),
            'action_deadline' => $case->action_deadline?->toDateString(),
            'is_overdue' => $case->isOverdue(),

            'contests_case_id' => $case->contests_case_id === null ? null : (int) $case->contests_case_id,
            'responsible' => $case->responsible?->name,
            'responsible_user_id' => $case->responsible_user_id === null ? null : (int) $case->responsible_user_id,
            'risk_count' => (int) ($case->risk_links_count ?? 0),
            'recorded_at' => $case->recorded_at?->toJSON(),
        ];
    }

    /**
     * One step of the chain.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function presentStep(array $step, RiskDisclosure $disclosure): array
    {
        return [
            ...$step,
            'title' => $disclosure->parties ? $step['title'] : null,
            'title_ar' => $disclosure->parties ? $step['title_ar'] : null,
            'masked' => ! $disclosure->parties,
        ];
    }

    /**
     * One step of the whole matter: a case, or the risk whose penalty it is about.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function presentWhole(array $step, LegalCase $opened, RiskDisclosure $disclosure): array
    {
        $risk = $step['risk'] ?? null;

        if ($risk instanceof LegalRisk) {
            return [
                'step' => 'penalty',
                'id' => (int) $risk->id,
                'title' => $disclosure->parties ? $risk->title : null,
                'title_ar' => $disclosure->parties ? $risk->title_ar : null,
                'masked' => ! $disclosure->parties,
                'severity' => (string) $risk->severity,
                'determination' => (string) $risk->determination,
                'is_proposal' => $risk->isProposal(),
                'is_contested' => $step['contested'],
                'penalty' => $disclosure->exposure ? ['figure' => RiskMoney::penalty($risk), 'basis' => $risk->penalty_basis] : null,
                'exposure_withheld' => ! $disclosure->exposure,
            ];
        }

        /** @var LegalCase $case */
        $case = $step['case'];

        return [
            'step' => 'case',
            'is_this' => $case->is($opened),
            'contests_case_id' => $case->contests_case_id === null ? null : (int) $case->contests_case_id,
            'id' => (int) $case->id,
            'type' => (string) $case->type,
            'stage' => (string) $case->stage,
            'is_closed' => $case->isClosed(),
            'is_proposal' => $case->isProposal(),
            'title' => $disclosure->parties ? $case->title : null,
            'title_ar' => $disclosure->parties ? $case->title_ar : null,
            'masked' => ! $disclosure->parties,
            'filed_on' => $case->filed_on?->toDateString(),
            'decision_on' => $case->decision_on?->toDateString(),
            'action_deadline' => $case->action_deadline?->toDateString(),
            'is_overdue' => $case->isOverdue(),
        ];
    }

    /**
     * One risk on the chain, with its penalty behind the exposure gate.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function presentChainRisk(array $row, RiskDisclosure $disclosure): array
    {
        /** @var array<string, mixed>|null $risk */
        $risk = $row['risk'];

        return [
            'link' => $row['link'],
            'risk_id' => $row['risk_id'],
            'note' => $disclosure->parties ? $row['note'] : null,
            'risk' => $risk === null ? null : [
                'id' => $risk['id'],
                'title' => $disclosure->parties ? $risk['title'] : null,
                'title_ar' => $disclosure->parties ? $risk['title_ar'] : null,
                'masked' => ! $disclosure->parties,
                'severity' => $risk['severity'],
                'determination' => $risk['determination'],
                'is_proposal' => $risk['is_proposal'],

                /*
                 * The penalty, read off the risk rather than copied onto the case — one figure in
                 * one place with §35's basis beside it — and withheld as a block rather than
                 * field by field, because a currency and a basis with no amount still say roughly
                 * how much.
                 */
                'penalty' => $disclosure->exposure ? [
                    'figure' => $risk['penalty_figure'],
                    'amount' => $risk['penalty_amount'],
                    'low' => $risk['penalty_low'],
                    'high' => $risk['penalty_high'],
                    'currency' => $risk['penalty_currency'],
                    'basis' => $risk['penalty_basis'],
                ] : null,
                'exposure_withheld' => ! $disclosure->exposure,
            ],
        ];
    }

    /**
     * What a writer may set.
     *
     * `stage` is absent: a case starts `draft` and moves through {@see self::moveStage()}, which the
     * type's own stage list governs. A case that could be opened `decided` is a case whose outcome
     * is whatever somebody typed.
     *
     * @return array<string, mixed>
     */
    private function casePayload(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::TYPES)],
            'forum' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::FORUMS)],
            'posture' => ['required', 'string', 'in:'.implode(',', CaseVocabulary::POSTURES)],
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'description_ar' => ['required', 'string'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'forum_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'counterparty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:128'],
            'filed_on' => ['sometimes', 'nullable', 'date'],
            'hearing_on' => ['sometimes', 'nullable', 'date'],
            'action_deadline' => ['sometimes', 'nullable', 'date'],
            'responsible_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'provenance' => ['sometimes', 'string', 'in:observed,asserted,ai_proposed,verified'],

            // The two ways a contesting case names what it contests. One of them is required for an
            // objection or an appeal, which `CaseFile::problemsWith()` is what says.
            'contests_case_id' => ['sometimes', 'nullable', 'integer'],
            'contests_risk_id' => ['sometimes', 'nullable', 'integer'],

            /*
             * Accepted so they can be REFUSED by name. A decision is recorded by moving the stage,
             * which insists on the date and on what the decision held in both languages; dropping
             * these silently would leave a writer thinking they had recorded an outcome.
             */
            'decision_on' => ['sometimes', 'nullable', 'date'],
            'decision_summary' => ['sometimes', 'nullable', 'string'],
            'decision_summary_ar' => ['sometimes', 'nullable', 'string'],
            'decision_document' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presented(LegalCase $case, Request $request): array
    {
        $case->loadMissing(self::RELATIONS)->loadCount('riskLinks');

        return $this->present($case, $this->disclosure($request));
    }

    private function disclosure(Request $request): RiskDisclosure
    {
        return RiskDisclosure::visibleTo($this->user($request));
    }

    private function belongsTo(LegalCase $case, LegalEntity $entity): void
    {
        abort_unless((int) $case->legal_entity_id === (int) $entity->id, 404);
    }

    /**
     * @param  list<string>  $problems
     */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => CaseProblems::explain($problems),
        ], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

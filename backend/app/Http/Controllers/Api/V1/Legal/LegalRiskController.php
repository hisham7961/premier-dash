<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Risk\AffectedFigure;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskClosure;
use App\Domain\Legal\Risk\RiskConditions;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskHeatmap;
use App\Domain\Legal\Risk\RiskMoney;
use App\Domain\Legal\Risk\RiskPapers;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\CorrectionInWords;
use App\Http\Support\ListAcross;
use App\Http\Support\NamedAsProof;
use App\Http\Support\RecordNames;
use App\Http\Support\RecordTrail;
use App\Http\Support\RiskFineView;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskChange;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRiskFine;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §21's risk register on the wire.
 *
 * Every write goes through {@see RiskRegister}, which is the only writer of `legal_risks` and the
 * only place a promotion or a closure is decided. This controller validates shapes, applies §5's
 * masking and R21.16's exposure gate on the way out, and turns a list of problem keys into a 422 —
 * it decides nothing.
 *
 * ## Two gates, two kinds of harm
 *
 * {@see RiskDisclosure} resolves both from the reader once, at the top of each action, and the
 * presenter takes it rather than the request. A presenter that asked the request would be a
 * presenter that could be called from a job with no request, which is how a background export
 * comes to publish what a screen withholds.
 *
 * - **The money** needs `legal.view_financial_exposure`. Withheld in place as a named refusal, so
 *   a client shows "not yours to see" rather than a gap a reader reads as nought.
 * - **The words** need `legal.view_sensitive_parties`. A risk's title and description are where
 *   the facts of a dispute live, and those facts name employees, customers and counterparties.
 *
 * ## Why the index filters are a closed list
 *
 * The same argument as {@see GovernanceActController}: a `?title=` filter is a binary search over
 * content the reader may not read. Ask it two hundred times and the masking has told you the
 * title. So the filters are severity, likelihood, determination, remediation state, jurisdiction,
 * the detection dates and whether the deadline has passed — each validated against the vocabulary
 * itself, not merely accepted as a parameter name.
 *
 * ## What this surface cannot do
 *
 * It cannot write a determination: `store` records a suspicion whatever the body says, and the
 * only way past `possible` is `promotion`, which costs linked evidence and a named reviewer. It
 * cannot close a risk at all, which is {@see LegalRiskClosureController}'s and takes a second
 * person. And nothing here writes to Odoo or to
 * any authority: §21's register is this platform's record of what it believes, and R21.19 keeps
 * every act with an effect outside the platform behind `legal.approve_actions`.
 */
final class LegalRiskController extends Controller
{
    /**
     * Everything {@see self::present()} reads off a risk.
     *
     * Named once and loaded by every action, because the presenter itself queries for nothing: a
     * presenter that lazy-loads is a presenter whose cost depends on how many rows a screen asked
     * for, and this repository disables lazy loading outright so it would not merely be slow but
     * a 500. The column lists are narrow on purpose — a reader of this register is entitled to a
     * reviewer's name and to nothing else about them.
     */
    private const RELATIONS = [
        'jurisdiction:id,name,name_ar',
        'ruleVersion:id,legal_rule_id,version_label',
        'ruleVersion.rule:id,key,title,title_ar',
        'penaltyRuleVersion:id,legal_rule_id,version_label',
        'penaltyRuleVersion.rule:id,key,title,title_ar',
        'responsible:id,name',
        'attester:id,name',
        // The duty it belongs to goes by its rule's name, or by the one it was given.
        'obligation.rule:id,title,title_ar',
        // Whose day a deadline is counted on.
        'legalEntity',
    ];

    /** A paper this reader may not open: it is there, by its number. */
    private const NOT_OPEN = ['title' => null, 'title_ar' => null, 'to' => null];

    public function __construct(
        private readonly RiskRegister $register,
        private readonly PenaltyExposure $exposure,
        private readonly RiskHeatmap $heatmap,
        private readonly TaskBoard $tasks,
        private readonly RiskClosure $closure,
        private readonly CaseFile $cases,
        private readonly CorrectionInWords $corrections,
        private readonly RiskPapers $papers,
        private readonly RiskFineView $fines,
        private readonly RecordNames $names,
        private readonly NamedAsProof $proof,

        /*
         * §21's forecaster, and the one dependency this controller holds that neither module could.
         * `ARCHITECTURE.md` §2 gives Legal `Access`, `Approvals` and `Money`, and gives Intelligence
         * no Legal — so a class under `app/Domain/Legal` that imported this would fail
         * `ModuleBoundaryTest`, and so would the reverse. A controller may compose them, which is
         * what this is: the series is built by the register, the projecting by the engine, and
         * nothing here computes either.
         */
        private readonly ForecastEngine $forecasts,
    ) {}

    /**
     * The vocabulary a client needs before it can render the register.
     *
     * The `fact-keys` and `governance-act-kinds` precedent: a catalogue, not anybody's data, so it
     * costs `legal.view` alone. A screen cannot draw a severity chip, offer a promotion or grey out
     * an impossible remediation move without it, and a client that hard-codes these lists is a
     * client that disagrees with the database the first time one changes.
     */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'severities' => RiskVocabulary::SEVERITIES,
                'likelihoods' => RiskVocabulary::LIKELIHOODS,
                'determinations' => RiskVocabulary::DETERMINATIONS,
                'settled_determinations' => RiskVocabulary::SETTLED,
                'penalty_bases' => RiskVocabulary::PENALTY_BASES,
                'imposed_bases' => RiskVocabulary::IMPOSED_BASES,
                'remediation_states' => RiskVocabulary::REMEDIATION_STATES,
                'closed_states' => RiskVocabulary::CLOSED_STATES,
                'remediation_transitions' => RiskVocabulary::TRANSITIONS,

                // The moves that are asked for and approved by somebody else, not made.
                'states_that_need_an_approval' => RiskVocabulary::CLOSED_STATES,
                'evidence_kinds' => LegalRiskEvidence::KINDS,
                // What a piece of evidence can be said to bear on.
                'affected_figures' => AffectedFigure::labels(),

                // R21.11's corrective actions are tasks on the shared board, so a client needs the
                // board's own states to draw them.
                'action_states' => Task::STATES,
                'action_live_states' => Task::LIVE,
                'action_settled_states' => Task::SETTLED,
            ],
            'meta' => [
                'note' => 'Severity, likelihood and confidence are three independent judgements. '
                    .'Nothing multiplies them: a critical risk that is unlikely is still critical.',
                'note_ar' => 'الخطورة والاحتمال والثقة ثلاثة أحكام مستقلة. ولا شيء يضربها ببعضها: '
                    .'المخاطرة البالغة الخطورة تظل بالغة الخطورة وإن كانت مستبعدة.',
            ],
        ]);
    }

    /**
     * The register for one entity.
     *
     * 404 for an entity out of scope, never 403: a 403 would confirm the entity exists.
     */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json($this->list($request, $entity));
    }

    /**
     * The registers of every company that was asked about, the most serious first.
     *
     * Whatever is critical and confirmed in any of them is told ahead of the list, as it is for one. What
     * the risks could cost stays with each company's own page: no sum is made of several.
     */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        $rank = array_flip(RiskVocabulary::SEVERITIES);

        return $lists->answer(
            $request,
            fn (LegalEntity $entity): array => $this->list($request, $entity),
            static fn (array $risk): array => [$rank[$risk['severity']] ?? 99, -(int) str_replace('-', '', (string) $risk['detected_on']), -$risk['id']],
            counts: ['count', 'open', 'critical', 'proposals'],
            same: ['may_read_financial_exposure', 'may_read_parties', 'note', 'note_ar'],
            joined: ['always_shown'],
        );
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function list(Request $request, LegalEntity $entity): array
    {
        $data = $request->validate([
            'severity' => ['sometimes', 'string', 'in:'.implode(',', RiskVocabulary::SEVERITIES)],
            'likelihood' => ['sometimes', 'string', 'in:'.implode(',', RiskVocabulary::LIKELIHOODS)],
            'determination' => ['sometimes', 'string', 'in:'.implode(',', RiskVocabulary::DETERMINATIONS)],
            'remediation_state' => ['sometimes', 'string', 'in:'.implode(',', RiskVocabulary::REMEDIATION_STATES)],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'detected_from' => ['sometimes', 'date'],
            'detected_to' => ['sometimes', 'date'],
            'overdue' => ['sometimes', 'boolean'],
            'open' => ['sometimes', 'boolean'],

            /*
             * R21.19. `true` is the authoritative register — what a figure may be drawn from —
             * and `false` is the review queue of what a model has put forward. Neither is the
             * default: the register lists both, marked, because a queue nobody can open is a queue
             * nothing ever leaves, and a reader who did not ask the question should see everything
             * that has been recorded.
             */
            'authoritative' => ['sometimes', 'boolean'],
        ]);

        $disclosure = $this->disclosure($request);

        $query = LegalRisk::query()
            ->where('legal_entity_id', $entity->id)
            ->when($data['severity'] ?? null, fn ($q, $v) => $q->where('severity', $v))
            ->when($data['likelihood'] ?? null, fn ($q, $v) => $q->where('likelihood', $v))
            ->when($data['determination'] ?? null, fn ($q, $v) => $q->where('determination', $v))
            ->when($data['remediation_state'] ?? null, fn ($q, $v) => $q->where('remediation_state', $v))
            ->when($data['jurisdiction_id'] ?? null, fn ($q, $v) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $v)))
            ->when($data['detected_from'] ?? null, fn ($q, $v) => $q->whereDate('detected_on', '>=', $v))
            ->when($data['detected_to'] ?? null, fn ($q, $v) => $q->whereDate('detected_on', '<=', $v))
            ->when(
                array_key_exists('open', $data),
                fn ($q) => $request->boolean('open')
                    ? $q->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES)
                    : $q->whereIn('remediation_state', RiskVocabulary::CLOSED_STATES),
            )
            ->when(
                array_key_exists('authoritative', $data),
                fn ($q) => $request->boolean('authoritative') ? $q->authoritative() : $q->proposals(),
            )
            ->when(
                array_key_exists('overdue', $data) && $request->boolean('overdue'),
                fn ($q) => $q->whereNotNull('statutory_deadline')
                    ->whereDate('statutory_deadline', '<', (new EntityClock)->today($entity)->toDateString())
                    ->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES),
            )
            ->with(self::RELATIONS)
            ->withCount('evidence')
            ->orderByRaw($this->severityOrder())
            ->orderByDesc('detected_on')
            ->orderByDesc('id');

        $risks = $query->get();
        $pinned = $this->alwaysShown()->where('legal_entity_id', $entity->id)
            ->with(self::RELATIONS)->withCount('evidence')->orderByDesc('detected_on')->orderByDesc('id')->get();
        $listed = $risks->modelKeys();

        return [
            'data' => $risks->map(fn (LegalRisk $risk) => $this->present($risk, $disclosure))->values()->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'count' => $risks->count(),
                'open' => $risks->reject(static fn (LegalRisk $risk): bool => in_array($risk->remediation_state, RiskVocabulary::CLOSED_STATES, true))->count(),
                'critical' => $pinned->count(),

                /*
                 * What no filter removes. A critical breach somebody has confirmed and nobody has
                 * closed is on this page whatever was asked for, with whether the filters would
                 * have hidden it, and the same count for the other companies this reader can open.
                 */
                'always_shown' => $pinned->map(fn (LegalRisk $risk): array => [
                    ...$this->present($risk, $disclosure),
                    'left_out_by_the_filters' => ! in_array($risk->getKey(), $listed, true),
                ])->all(),
                'critical_elsewhere' => $this->criticalElsewhere($entity),
                'proposals' => $risks->filter(static fn (LegalRisk $risk): bool => $risk->isProposal())->count(),
                'may_read_financial_exposure' => $disclosure->exposure,
                'may_read_parties' => $disclosure->parties,

                // §35, published rather than left to each client to write. A register rendered
                // without it reads as a schedule of debts.
                'note' => 'A possible risk is not an established finding, and neither is a penalty '
                    .'an authority has imposed. Each row says which of the three it is.',
                'note_ar' => 'المخاطرة المحتملة ليست نتيجةً ثابتة، ولا هي غرامةٌ فرضتها جهة. وكل سطر '
                    .'يذكر أيَّ الثلاثة هو.',
            ],
        ];
    }

    /**
     * Critical, confirmed by a person or an authority, and still open.
     *
     * @return Builder<LegalRisk>
     */
    private function alwaysShown(): Builder
    {
        return LegalRisk::query()
            ->where('severity', RiskVocabulary::CRITICAL)
            ->whereIn('determination', RiskVocabulary::SETTLED)
            ->authoritative()
            ->stillOpen();
    }

    /**
     * The same, for the other companies in this reader's scope: which, and how many each.
     *
     * @return list<array<string, mixed>>
     */
    private function criticalElsewhere(LegalEntity $entity): array
    {
        $counts = $this->alwaysShown()
            ->where('legal_entity_id', '<>', $entity->id)
            ->pluck('legal_entity_id')
            ->countBy();

        return LegalEntity::query()
            ->whereKey($counts->keys()->all())
            ->orderBy('id')
            ->get(['id', 'name', 'name_ar'])
            ->map(static fn (LegalEntity $other): array => [
                'legal_entity_id' => (int) $other->id,
                'legal_entity' => $other->name,
                'legal_entity_ar' => $other->name_ar,
                'count' => (int) $counts[$other->id],
            ])
            ->all();
    }

    /** One risk, with its evidence and the trace of the conditions behind it. */
    public function show(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $disclosure = $this->disclosure($request);

        // Route-model binding hands back a bare row, so the presenter's relations are loaded here
        // rather than reached for inside it.
        $risk->loadMissing(self::RELATIONS)->loadCount('evidence');

        return response()->json([
            'data' => [
                ...$this->present($risk, $disclosure),

                // The rule it names, and whether each of that rule's conditions is met.
                'applicability' => RiskConditions::shown($risk, $disclosure),

                // R21.22: what a generated narrative quoted, and from where — stored rather than
                // interpolated into the prose, because a citation inside prose is one nothing can
                // check. Behind the parties gate: a quoted passage is a passage of a document.
                'citations' => $disclosure->parties ? ($risk->citations ?? []) : null,
                'remediation_plan' => $disclosure->parties ? $risk->remediation_plan : null,
                'closure_note' => $disclosure->parties ? $risk->closure_note : null,
                'required_closure_documents' => $risk->required_closure_documents,
                'evidence' => $this->evidenceOf($risk, $disclosure, $this->user($request)),

                // Papers somebody tied to it from the paper's own page. They are not evidence of it
                // until somebody says so.
                'tied_papers' => $this->tiedTo($risk, $this->user($request)),

                // What an authority decided about its fine, and what was paid of it.
                'fine' => $this->fines->of($risk, $disclosure, $this->user($request)),

                // R21.11's second clause: the open actions and who is doing each of them.
                'corrective_actions' => $this->actionsOn($risk, $disclosure, $this->user($request)),

                // What is being said about it to an authority or a court, and by whom it was started.
                'cases' => array_map(static fn (array $case): array => [
                    ...$case,
                    'title' => $disclosure->parties ? $case['title'] : null,
                    'title_ar' => $disclosure->parties ? $case['title_ar'] : null,
                    'masked' => ! $disclosure->parties,
                ], $this->cases->casesAbout($risk)),

                // Whether closing it has been asked for, by whom, and what has moved since.
                'closure' => $this->closure->standing($risk, $this->user($request), $disclosure),

                // Which moves are open from here, so a screen greys out the rest rather than
                // offering one and showing a refusal afterwards.
                'may_move_to' => array_values(array_filter(
                    RiskVocabulary::REMEDIATION_STATES,
                    static fn (string $state): bool => RiskVocabulary::mayMoveTo((string) $risk->remediation_state, $state),
                )),
                'may_promote_to' => array_values(array_filter(
                    RiskVocabulary::DETERMINATIONS,
                    static fn (string $to): bool => RiskVocabulary::mayPromoteTo((string) $risk->determination, $to),
                )),
            ],
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'may_read_financial_exposure' => $disclosure->exposure,
                'may_read_parties' => $disclosure->parties,
            ],
        ]);
    }

    /**
     * Penalty exposure for one entity over one period — R21.16.
     *
     * Its own route rather than a block on the index, because it is a different question with a
     * different gate: the index answers "what is on the register", this answers "how much might
     * this cost", and a reader may hold the first and not the second.
     */
    public function exposure(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'jurisdiction_id' => ['sometimes', 'integer'],
        ]);

        return response()->json([
            'data' => $this->exposure->for(
                $entity,
                (string) $data['from'],
                (string) $data['to'],
                $this->disclosure($request),
                isset($data['jurisdiction_id']) ? (int) $data['jurisdiction_id'] : null,
            ),
        ]);
    }

    /**
     * The risk matrix — R21.15.
     *
     * Counted server-side, so the total under the grid is the same number the index gives the same
     * reader. `legal.view` alone: a heatmap of counts discloses neither the money nor the words,
     * and withholding the shape of a register from somebody who may read the register would leave
     * them paging through a list to find out how bad it is.
     */
    public function heatmap(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'against' => ['sometimes', 'string', 'in:'.implode(',', RiskHeatmap::AGAINST)],
            'open' => ['sometimes', 'boolean'],
            'jurisdiction_id' => ['sometimes', 'integer'],
        ]);

        return response()->json([
            'data' => $this->heatmap->for(
                $entity,
                (string) $data['from'],
                (string) $data['to'],
                (string) ($data['against'] ?? 'likelihood'),
                $request->boolean('open'),
                isset($data['jurisdiction_id']) ? (int) $data['jurisdiction_id'] : null,
            ),
        ]);
    }

    /**
     * Everything that has happened to one risk — R21.14.
     *
     * Read out of `audit_logs`, which is append-only by construction: `AuditLog::booted()` throws
     * on both `updating` and `deleting`, and no route in the platform writes to it. So the history
     * is not a second copy of the truth that could drift from the register — it is the register's
     * own trail, and nothing here can edit it.
     *
     * ## Why this route and not the admin audit log
     *
     * `admin.view_audit_log` is a different authority: it opens every subject in the platform, and
     * a compliance officer reading one risk's history should not need it. So this reads the same
     * table filtered to one subject — and the filtering is safe because the subject was resolved
     * through the scoped model first. An entry about a risk is found by the risk's number, so a
     * route that took one straight off the URL would read any entity's history.
     *
     * Two guards, and each catches what the other does not. Route-model binding resolves `{risk}`
     * through `LegalEntityScope`, which refuses a risk of an entity this reader cannot see.
     * {@see self::belongsTo()} refuses a risk of an entity they CAN see but which is not the one in
     * the path — a reader holding two entities passes the scope for both, so without the pair check
     * one entity's history would be served under the other's name.
     *
     * ## What the entries do not contain
     *
     * No title, no description, no penalty figure, no closure note. The register's two gates do
     * not exist in this table, so the acts that write it record the shape of each change and never
     * its words — see {@see RiskRegister::RECORDED} and the acts beside it.
     *
     * A correction is kept in a table of its own, with what it changed and why. That is put beside
     * its entry here and goes through both gates, for whoever is reading. So is what an authority
     * decided about the fine.
     */
    public function history(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $entries = $this->corrections->toldOfFines(
            $this->corrections->told(
                RecordTrail::of($risk, RiskRegister::ACTIONS),
                LegalRiskChange::query()->where('legal_risk_id', $risk->id)->get(),
                'legal_risk_change_id',
                $this->disclosure($request),
                $this->user($request),
            ),
            LegalRiskFine::query()->where('legal_risk_id', $risk->id)->get(),
            $this->disclosure($request),
            $this->user($request),
        );

        return response()->json([
            'data' => $entries,
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'legal_risk_id' => (int) $risk->id,
                'count' => count($entries),
                'actions' => RiskRegister::ACTIONS,

                /*
                 * What the note claims is what it says, which a review of this commit found it did
                 * not: the comment here promised a reader could tell a short trail from a
                 * late-starting one, and the sentence below says nothing of the kind. The claim is
                 * withdrawn rather than the sentence extended, because no risk this code can
                 * produce HAS a late-starting trail — `RiskRegister::record()` is the only writer
                 * of `legal_risks` and logs `legal.risk_recorded` in the same call, so every row
                 * has at least one entry. A caveat about rows that cannot exist would be a second
                 * untrue sentence rather than a repair of the first.
                 */
                'note' => 'This trail is append-only and cannot be edited or deleted. It records '
                    .'what changed and who changed it, and deliberately not the words of a risk. An '
                    .'amount or a reason in it is shown to whoever may read it on the risk itself.',
                'note_ar' => 'هذا الأثر يُضاف إليه فقط ولا يُعدَّل ولا يُحذف. يسجّل ما تغيّر ومَن '
                    .'غيّره، ولا يسجّل عمداً نصّ المخاطرة. وما فيه من مبلغ أو سبب يظهر لمن يحق له '
                    .'قراءته على المخاطرة نفسها.',
            ],
        ]);
    }

    /**
     * Open one step of a risk's remediation plan — R21.11.
     *
     * A noun on the route and the verb in {@see TaskBoard::openCorrectiveAction()}, which opens and
     * assigns in one transaction: an action with nobody named is a plan that says something will be
     * done by no one, and the database refuses it too.
     */
    public function openAction(Request $request, LegalEntity $entity, LegalRisk $risk, TaskTrail $trail): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string'],

            /*
             * Required, and `exists` on top of it: an action with nobody named is a plan that says
             * something will be done by no one. That they can open it is asked below.
             */
            'responsible_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['sometimes', 'nullable', 'date'],
        ]);

        /** @var User $to */
        $to = User::query()->findOrFail((int) $data['responsible_user_id']);
        $problems = WorkHolder::problems($to, (int) $entity->id);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        [$task, $problems] = $this->tasks->openCorrectiveAction(
            $risk,
            [
                'title' => (string) $data['title'],
                'detail' => $data['detail'] ?? null,
                'target_on' => $data['target_on'] ?? null,
            ],
            $to,
            $this->user($request),
        );

        if ($problems !== [] || $task === null) {
            return $this->refused($problems);
        }

        $trail->opened($task, $this->user($request), ['legal_risk_id' => (int) $risk->id]);

        // The subject is the risk in hand, so it is set rather than loaded: `statutoryDueOn()`
        // reads the date through it, and lazy loading is disabled in this repository.
        $task->setRelation('subject', $risk);

        return response()->json(
            ['data' => $this->presentAction($task, $this->disclosure($request), $this->user($request))],
            201,
        );
    }

    /**
     * Move a corrective action along the task state machine.
     *
     * The board owns the transitions and what each state insists on — `blocked` needs a reason,
     * `done` needs a moment and a person — so this validates the shape and hands over.
     */
    public function moveAction(Request $request, LegalEntity $entity, LegalRisk $risk, Task $task, TaskTrail $trail): JsonResponse
    {
        $this->belongsTo($risk, $entity);
        $this->actionBelongsTo($task, $risk);

        $data = $request->validate([
            'state' => ['required', 'string', 'in:'.implode(',', Task::STATES)],
            'reason' => ['sometimes', 'nullable', 'string'],
            'percent' => ['sometimes', 'nullable', 'integer', 'between:0,100'],
        ]);

        $before = $trail->of($task);
        [$moved, $problems] = $this->tasks->move(
            $task,
            (string) $data['state'],
            $this->user($request),
            isset($data['reason']) ? (string) $data['reason'] : null,
        );

        /*
         * The problems decide, not the null. `TaskBoard::move()` hands the task BACK beside its
         * refusal — a caller holding a task it could not move still has the task — so a null check
         * alone would answer 200 to a blocked move with no reason and to a move out of a settled
         * state. The register's own writes return null as well as problems, so checking the
         * problems is right for both and the one rule is easier to keep.
         */
        if ($problems !== [] || $moved === null) {
            return $this->refused($problems);
        }

        if (array_key_exists('percent', $data)) {
            [, $progressProblems] = $this->tasks->recordProgress($moved, $data['percent'] === null ? null : (int) $data['percent']);

            if ($progressProblems !== []) {
                return $this->refused($progressProblems);
            }
        }

        $fresh = $moved->fresh() ?? $moved;
        $trail->changed($fresh, $before, $this->user($request));
        $fresh->setRelation('subject', $risk);

        return response()->json([
            'data' => $this->presentAction($fresh, $this->disclosure($request), $this->user($request)),
        ]);
    }

    /**
     * Where penalty exposure is heading, with everything that decided the answer — R21.21.
     *
     * *"Publish the input series, the chosen method, the competing methods with their backtest
     * errors and the rule versions used, and label the result an estimate rather than a probability
     * of legal fault."*
     *
     * ## Why every one of those five is in the payload
     *
     * A forecast of legal exposure is the single most misreadable figure in this platform. Read
     * loosely it says "you will owe this"; read as a probability it says "you are this likely to be
     * at fault". It is neither. So the response carries the series it was fitted to, the method
     * chosen, every method considered with the error it scored in backtesting, and the rule
     * versions the amounts came from — which together let a reader see that it is arithmetic over
     * recorded figures, and judge how much to trust it.
     *
     * The method is chosen by backtesting every candidate over the same held-out windows and taking
     * the smallest error. Nothing is fitted iteratively and nothing is random, which is what
     * explainable has to mean here: run it twice on the same register and the same method wins.
     *
     * ## What is not in it, on purpose
     *
     * No probability of liability, of any kind. §21 asks for the figure to be labelled an estimate
     * *rather than* a probability of legal fault, and the difference is not a matter of wording: a
     * percentage beside a legal risk reads as a chance of losing, and nothing in this platform
     * measures that. The figure is tagged {@see Stratum::ASSUMED} — the weakest stratum there is —
     * and the caveat says what a projection is not, in both languages.
     *
     * Imposed penalties are not projected either. `CashFlowEngine` keeps the same separation: an
     * amount an authority has already imposed is a liability with a date, and projecting it would
     * put it in the forecast and in the imposed total at once.
     */
    public function forecast(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'horizon' => ['sometimes', 'integer', 'between:1,12'],
            'jurisdiction_id' => ['sometimes', 'integer'],
        ]);

        $disclosure = $this->disclosure($request);
        $horizon = (int) ($data['horizon'] ?? 3);

        $series = $this->exposure->seriesFor(
            $entity,
            (string) $data['from'],
            (string) $data['to'],
            isset($data['jurisdiction_id']) ? (int) $data['jurisdiction_id'] : null,
        );

        $projection = $this->forecasts->project(
            Series::of($series['buckets']),
            Grain::MONTH,
            $horizon,

            // Floored at nought: an exposure cannot be negative, and a trend fitted through two
            // quiet months would otherwise project the authorities owing the business money.
            nonNegative: true,
        );

        return response()->json([
            'data' => [
                'legal_entity_id' => (int) $entity->id,
                'from' => (string) $data['from'],
                'to' => (string) $data['to'],
                'horizon' => $horizon,

                /*
                 * The whole projection, which already publishes the chosen method, every candidate
                 * with its backtest error, the per-step bands and a bilingual caveat — withheld
                 * entire without the exposure grant, because every number in it is money.
                 */
                'projection' => $disclosure->exposure ? $projection : null,
                'exposure_withheld' => ! $disclosure->exposure,

                // R21.21's "input series", so a reader can see what was fitted rather than trust it.
                'series' => $disclosure->exposure ? $series['buckets'] : null,

                /*
                 * The unit the series and the projection are in. Published because every other
                 * money figure in this module carries one, and a chart of bare decimal strings is a
                 * chart a reader supplies their own currency for — on a screen that sits beside an
                 * exposure total in a named one.
                 */
                'currency' => $series['currency'],
                'currency_decimals' => $series['currency_decimals'],

                /*
                 * Why there is no series, where there is none. An entity whose verified companies
                 * disagree on a currency and which declares none has nothing to state a figure in,
                 * and an empty series with no reason reads as a register with no penalties in it.
                 */
                'unavailable_reason' => $series['unavailable_reason'],
                'observations' => count($series['buckets']),
                'contributions' => $series['contributions'],

                /*
                 * A month holding a band contributed its LOW bound — a series is one number per
                 * bucket and the honest one is the floor — and the months that did are named, so a
                 * reader knows the line is a floor there rather than a figure.
                 *
                 * Behind the exposure gate with the series it describes. A bucket is listed here
                 * exactly when a contributing risk carries a band, which is the same bit the
                 * register publishes as `penalty.is_band` and withholds without this grant; left
                 * ungated it told a reader which months hold a penalty, and that only a range of
                 * it is known.
                 */
                'banded_buckets' => $disclosure->exposure ? $series['banded_buckets'] : null,
                'unpriceable' => $series['unpriceable'],

                // R21.21's "rule versions used". Not a courtesy: it is what makes the figure
                // checkable, and what shows a later reader which law it was computed under.
                'rule_versions' => $series['rule_versions'],
                'rules' => LegalRuleVersion::query()->with('rule:id,title,title_ar')
                    ->whereKey($series['rule_versions'])->orderBy('id')->get()
                    ->map(fn (LegalRuleVersion $version): array => $this->named($version))->all(),

                // The weakest stratum there is. Nothing downstream may read this as a measurement.
                'stratum' => Stratum::ASSUMED,

                'caveat' => 'A projection of potential penalty exposure is arithmetic over the '
                    .'penalties already recorded, extended forward. It is not a forecast of what '
                    .'will be imposed, not a probability of legal fault, and not a liability.',
                'caveat_ar' => 'توقُّع التعرُّض المحتمل للغرامات حسابٌ على الغرامات المسجَّلة بالفعل '
                    .'ممتدٌّ إلى الأمام. وهو ليس تنبؤاً بما سيُفرض، ولا احتمالاً للمخالفة، ولا التزاماً.',
            ],
            'meta' => [
                'may_read_financial_exposure' => $disclosure->exposure,
                'note' => 'Penalties an authority has already imposed are excluded from the series '
                    .'and reported on their own, so that a projection and a liability are never '
                    .'added together.',
                'note_ar' => 'الغرامات التي فرضتها جهة بالفعل مستبعَدة من السلسلة وتُعرض وحدها، كي '
                    .'لا يُجمع التوقُّع مع الالتزام أبداً.',
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$risk, $problems] = $this->register->record(
            [...$this->riskPayload($request, $entity), 'legal_entity_id' => (int) $entity->id],
            $this->user($request),
        );

        if ($risk === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($risk, $request)], 201);
    }

    /**
     * Correct or complete a risk while it is open, with why.
     *
     * What is not sent stays as it is. A part this person is not shown is not theirs to write over, so
     * sending one is refused and not dropped.
     */
    public function correct(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            ...array_map(static fn (array $rules): array => ['sometimes', ...$rules], [
                'title' => ['required', 'string', 'max:255'],
                'title_ar' => ['required', 'string', 'max:255'],
                'description' => ['required', 'string'],
                'description_ar' => ['required', 'string'],
                'remediation_plan' => ['nullable', 'string'],
                'severity' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::SEVERITIES)],
                'likelihood' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::LIKELIHOODS)],
                'confidence' => ['nullable', 'numeric', 'between:0,1'],
                'statutory_deadline' => ['nullable', 'date'],
                'responsible_user_id' => ['nullable', 'integer'],
                'legal_obligation_id' => ['nullable', 'integer'],
                'required_closure_documents' => ['array'],
                'financial_impact' => ['nullable', 'numeric'],
                'financial_impact_currency' => ['nullable', ...EntityBooks::currencyRules($entity)],
                'penalty_basis' => ['nullable', 'string', 'in:'.implode(',', RiskVocabulary::PENALTY_BASES)],
                'penalty_amount' => ['nullable', 'numeric'],
                'penalty_low' => ['nullable', 'numeric'],
                'penalty_high' => ['nullable', 'numeric'],
                'penalty_currency' => ['nullable', ...EntityBooks::currencyRules($entity)],
            ]),
            'required_closure_documents.*' => ['string', 'in:'.implode(',', LegalRiskEvidence::KINDS)],
        ]);

        $disclosure = $this->disclosure($request);

        if ((! $disclosure->parties && array_intersect_key($data, array_flip(RiskRegister::SENTENCES)) !== [])
            || (! $disclosure->exposure && array_intersect_key($data, array_flip(RiskRegister::MONEY)) !== [])) {
            return $this->refused(['not_shown_to_you']);
        }

        [$corrected, $problems] = $this->register->correct($risk, $data, (string) $data['reason'], $this->user($request));

        return $corrected === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->presented($corrected, $request)]);
    }

    public function attachEvidence(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', LegalRiskEvidence::KINDS)],
            // A paper of the archive goes by its number there, and brings its own hash with it.
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'reference' => ['required_without:legal_document_id', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'content_digest' => ['sometimes', 'nullable', 'prohibits:legal_document_id', 'string', 'max:64'],
            'provenance' => ['required', 'string', 'max:32'],
            'affects' => ['sometimes', 'array'],
            'affects.*' => ['string', 'distinct', 'in:'.implode(',', AffectedFigure::ALL)],
        ]);

        [$evidence, $problems] = match (true) {
            ! $this->proof->opensPaper($data['legal_document_id'] ?? null) => [null, ['unknown:legal_document_id']],
            isset($data['legal_document_id']) => $this->papers->attach($risk, (int) $data['legal_document_id'], $data, $this->user($request)),
            default => $this->register->attachEvidence($risk, $data, $this->user($request)),
        };

        if ($evidence === null) {
            return $this->refused($problems);
        }

        $papers = $this->names->of('document', array_filter([(int) $evidence->legal_document_id]), $this->user($request));

        return response()->json(
            ['data' => $this->presentEvidence($evidence, $this->disclosure($request), $papers)],
            201,
        );
    }

    /**
     * Promote a suspicion to a finding, or a finding to a determination — R21.8.
     *
     * A noun on the route and a verb here. The registry refuses without linked evidence and a
     * named reviewer, and refuses a model's proposal outright: §33's line is that an AI reviewer
     * role is not human legal sign-off, and the way past it is for a person to record the risk
     * themselves, which changes the provenance too.
     */
    public function promote(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'determination' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::SETTLED)],
            'determining_document' => ['sometimes', 'nullable', 'string'],
        ]);

        [$promoted, $problems] = $this->register->promote(
            $risk,
            (string) $data['determination'],
            $this->user($request),
            isset($data['determining_document']) ? (string) $data['determining_document'] : null,
        );

        if ($promoted === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($promoted, $request)]);
    }

    /**
     * Move the remediation, short of closing.
     *
     * A closed state is refused here with the reason: it is asked for and approved by a second
     * person through {@see LegalRiskClosureController}.
     */
    public function moveRemediation(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'remediation_state' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::REMEDIATION_STATES)],
        ]);

        [$moved, $problems] = $this->register->moveRemediation(
            $risk,
            (string) $data['remediation_state'],
            $this->user($request),
        );

        if ($moved === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->presented($moved, $request)]);
    }

    /**
     * One risk, as a reader of this register sees it.
     *
     * Takes a {@see RiskDisclosure} rather than the request, so the same presenter is safe in a job
     * or an export: a presenter that asks the request is one that answers "nobody" when there is no
     * request, and a presenter that asks nothing publishes everything.
     *
     * @return array<string, mixed>
     */
    private function present(LegalRisk $risk, RiskDisclosure $disclosure): array
    {
        $penalty = $risk->penaltyBounds();

        return [
            'id' => (int) $risk->id,
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'jurisdiction_id' => $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,
            'jurisdiction' => $risk->jurisdiction?->name,
            'jurisdiction_ar' => $risk->jurisdiction?->name_ar,

            /*
             * Masked by name, both languages at once. Masking the English title and publishing the
             * Arabic one returns the protected name one field lower down — on a payload that
             * visibly looks masked, which is worse than not masking at all.
             */
            'title' => $disclosure->parties ? $risk->title : null,
            'title_ar' => $disclosure->parties ? $risk->title_ar : null,
            'description' => $disclosure->parties ? $risk->description : null,
            'description_ar' => $disclosure->parties ? $risk->description_ar : null,
            'masked' => ! $disclosure->parties,

            // The three independent judgements, never combined into a score.
            'severity' => (string) $risk->severity,
            'likelihood' => (string) $risk->likelihood,
            'confidence' => $risk->confidence === null ? null : (string) $risk->confidence,

            'determination' => (string) $risk->determination,
            'provenance' => (string) $risk->provenance,

            /*
             * R21.19's "marked draft". Published as its own boolean rather than left to each client
             * to derive from the provenance string, because a client that forgets shows a model's
             * reading beside a reviewer's finding with nothing between them.
             */
            'is_proposal' => $risk->isProposal(),
            'is_settled' => $risk->isSettled(),
            'attested_by' => $risk->attester?->name,
            'attested_at' => $risk->attested_at?->toJSON(),
            'determining_document' => $disclosure->parties ? $risk->determining_document : null,

            // What makes the conduct a violation, pinned at detection.
            'legal_rule_version_id' => $risk->legal_rule_version_id === null ? null : (int) $risk->legal_rule_version_id,
            'rule_version_label' => $risk->ruleVersion?->version_label,
            'rule_title' => $risk->ruleVersion?->rule?->title,
            'rule_title_ar' => $risk->ruleVersion?->rule?->title_ar,
            'legal_source_version_id' => $risk->legal_source_version_id === null ? null : (int) $risk->legal_source_version_id,
            'source_locator' => $risk->source_locator,
            'legal_obligation_id' => $risk->legal_obligation_id === null ? null : (int) $risk->legal_obligation_id,
            'obligation' => $risk->obligation === null ? null : [
                'id' => (int) $risk->obligation->id,
                'title' => $risk->obligation->called()['en'],
                'title_ar' => $risk->obligation->called()['ar'],
                'due_on' => $risk->obligation->due_on?->toDateString(),
            ],

            // Which approved rule the penalty was worked out from. Public law, so nobody is refused it.
            'penalty_rule' => $risk->penaltyRuleVersion === null ? null : $this->named($risk->penaltyRuleVersion),

            // ── The money, behind its own grant ──
            'penalty' => $disclosure->exposure
                ? [
                    'figure' => RiskMoney::penalty($risk),
                    'amount' => $risk->penalty_amount === null ? null : (string) $risk->penalty_amount,
                    'low' => $penalty === null ? null : $penalty[0],
                    'high' => $penalty === null ? null : $penalty[1],
                    'currency' => $risk->penalty_currency,
                    'basis' => $risk->penalty_basis,
                    'is_band' => $risk->isPenaltyBand(),
                    'is_imposed' => $risk->isImposedPenalty(),
                    'imposed_on' => $risk->penalty_imposed_on?->toDateString(),
                    'exclusivity_group' => $risk->penalty_exclusivity_group,
                    'unavailable_reason' => $risk->amount_unavailable_reason,
                ]
                : null,
            'financial_impact' => $disclosure->exposure && $risk->financial_impact !== null
                ? [
                    'figure' => RiskMoney::impact($risk),
                    'amount' => (string) $risk->financial_impact,
                    'currency' => $risk->financial_impact_currency,
                ]
                : null,
            'exposure_withheld' => ! $disclosure->exposure,

            // ── The dates, kept apart ──
            'detected_on' => $risk->detected_on?->toDateString(),
            'statutory_deadline' => $risk->statutory_deadline?->toDateString(),
            'is_overdue' => $risk->isOverdue(),
            'recorded_at' => $risk->recorded_at?->toJSON(),

            // ── Remediation ──
            'remediation_state' => (string) $risk->remediation_state,
            'is_closed' => $risk->isClosed(),
            'responsible' => $risk->responsible?->name,
            'responsible_user_id' => $risk->responsible_user_id === null ? null : (int) $risk->responsible_user_id,
            'closed_at' => $risk->closed_at?->toJSON(),

            // From `withCount`, never a query of its own: see self::RELATIONS.
            'evidence_count' => (int) ($risk->evidence_count ?? 0),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function evidenceOf(LegalRisk $risk, RiskDisclosure $disclosure, User $reader): array
    {
        $items = $risk->evidence()->with('recorder:id,name')->orderBy('id')->get();
        $papers = $this->names->of('document', $items->pluck('legal_document_id')->filter()->map(intval(...))->values()->all(), $reader);

        return $items->map(fn (LegalRiskEvidence $item): array => $this->presentEvidence($item, $disclosure, $papers))->all();
    }

    /** @return list<array{id: int, title: ?string, title_ar: ?string, to: ?string}> each by its name to whoever may open it */
    private function tiedTo(LegalRisk $risk, User $reader): array
    {
        $tied = array_map(static fn (LegalDocument $document): int => (int) $document->id, $this->papers->besides($risk));
        $papers = $this->names->of('document', $tied, $reader);

        return array_map(static fn (int $id): array => ['id' => $id, ...($papers[$id] ?? self::NOT_OPEN)], $tied);
    }

    /**
     * One piece of evidence.
     *
     * One that is a paper of the archive goes by its title and is opened from here, by whoever may.
     *
     * The reference and the description name what was looked at, so they carry the parties gate
     * too — a filing receipt's reference is an authority's file number and a correspondence
     * reference is somebody's letter. The digest and the kind are never masked: they are what make
     * the set checkable, and neither names anybody.
     *
     * @param  array<int, array{title: ?string, title_ar: ?string, to: ?string}>  $papers  by number, as this reader may have them
     * @return array<string, mixed>
     */
    private function presentEvidence(LegalRiskEvidence $item, RiskDisclosure $disclosure, array $papers): array
    {
        return [
            'id' => (int) $item->id,
            'kind' => (string) $item->kind,
            'reference' => $disclosure->parties ? $item->reference : null,
            'description' => $disclosure->parties ? $item->description : null,
            'masked' => ! $disclosure->parties,
            'content_digest' => $item->content_digest,
            'provenance' => (string) $item->provenance,
            'is_independent' => $item->isIndependent(),
            'document' => $item->legal_document_id === null ? null : [
                'id' => (int) $item->legal_document_id, ...($papers[(int) $item->legal_document_id] ?? self::NOT_OPEN),
            ],
            'affects' => AffectedFigure::of($item->affects),
            'recorded_by' => $item->recorder?->name,
            'recorded_at' => $item->recorded_at?->toJSON(),
        ];
    }

    /**
     * What a writer may set.
     *
     * A closed list, and `determination`, `remediation_state`, `attested_by`, `closed_by` and the
     * closure digest are all absent from it: each of those is written by an act that costs
     * something. The registry refuses them again, so this is the first of two walls rather than
     * the only one.
     *
     * @return array<string, mixed>
     */
    private function riskPayload(Request $request, LegalEntity $entity): array
    {
        return $request->validate([
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'description_ar' => ['required', 'string'],
            'severity' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::SEVERITIES)],
            'likelihood' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::LIKELIHOODS)],
            'confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'provenance' => ['required', 'string', 'in:observed,asserted,ai_proposed,verified'],
            'legal_rule_version_id' => ['sometimes', 'nullable', 'integer'],
            'legal_source_version_id' => ['sometimes', 'nullable', 'integer'],
            'legal_obligation_id' => ['sometimes', 'nullable', 'integer'],
            'source_locator' => ['sometimes', 'nullable', 'string', 'max:255'],
            'conditions' => ['sometimes', 'array'],
            'condition_trace' => ['sometimes', 'array'],
            'citations' => ['sometimes', 'array'],
            'penalty_amount' => ['sometimes', 'nullable', 'numeric'],
            'penalty_low' => ['sometimes', 'nullable', 'numeric'],
            'penalty_high' => ['sometimes', 'nullable', 'numeric'],
            // Not a three-letter shape rule: the code has to be one that an Odoo account here has, or
            // the one this entity's own books are kept in, so a penalty cannot be recorded in a
            // currency nothing can price. `CurrencyMembershipTest` holds every such field to it.
            'penalty_currency' => ['sometimes', 'nullable', ...EntityBooks::currencyRules($entity)],
            'penalty_basis' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', RiskVocabulary::PENALTY_BASES)],
            'penalty_exclusivity_group' => ['sometimes', 'nullable', 'string', 'max:64'],
            'financial_impact' => ['sometimes', 'nullable', 'numeric'],
            'financial_impact_currency' => ['sometimes', 'nullable', ...EntityBooks::currencyRules($entity)],
            'amount_unavailable_reason' => ['sometimes', 'nullable', 'string', 'max:64'],
            'detected_on' => ['required', 'date'],
            'statutory_deadline' => ['sometimes', 'nullable', 'date'],
            'responsible_user_id' => ['sometimes', 'nullable', 'integer'],
            'remediation_plan' => ['sometimes', 'nullable', 'string'],
            'required_closure_documents' => ['sometimes', 'array'],
            'required_closure_documents.*' => ['string', 'in:'.implode(',', LegalRiskEvidence::KINDS)],
        ]);
    }

    /**
     * Severity first, as a register is read.
     *
     * An owner opening this wants the critical rows at the top, and a text sort puts `critical`
     * after `none` alphabetically. The order is {@see RiskVocabulary::SEVERITIES}' own, built from
     * the constant rather than typed again, so a severity added later sorts without a second edit.
     */
    private function severityOrder(): string
    {
        $cases = [];

        foreach (RiskVocabulary::SEVERITIES as $rank => $severity) {
            $cases[] = sprintf("when '%s' then %d", $severity, $rank);
        }

        return 'case severity '.implode(' ', $cases).' else 99 end';
    }

    /** @return array{rule_version_id: int, rule_version_label: string|null, title: string|null, title_ar: string|null} */
    private function named(LegalRuleVersion $version): array
    {
        return [
            'rule_version_id' => (int) $version->id,
            'rule_version_label' => $version->version_label,
            'title' => $version->rule?->title,
            'title_ar' => $version->rule?->title_ar,
        ];
    }

    /**
     * The corrective actions on one risk, open ones first.
     *
     * `TaskScope` is on the model and the risk was resolved through its own scope, so the rows this
     * returns are this entity's. Ordered live-before-settled because a remediation plan is read to
     * find out what is left to do, and a screen that lists ten finished steps above the one
     * outstanding has answered a different question.
     *
     * @return list<array<string, mixed>>
     */
    private function actionsOn(LegalRisk $risk, RiskDisclosure $disclosure, User $reader): array
    {
        return Task::query()
            ->forSubject($risk)
            ->where('kind', Task::RISK_CORRECTIVE_ACTION)
            ->with(['assignee:id,name', 'assigner:id,name'])
            ->orderByRaw("case when state in ('open', 'in_progress', 'blocked') then 0 else 1 end")
            ->orderBy('id')
            ->get()
            ->map(function (Task $task) use ($risk, $disclosure, $reader): array {
                // The subject is the risk we already hold. Set rather than eager-loaded, which
                // saves a polymorphic query per page and — more to the point — makes the date the
                // action reports provably the date on the risk in front of the reader.
                $task->setRelation('subject', $risk);

                return $this->presentAction($task, $disclosure, $reader);
            })
            ->all();
    }

    /**
     * One corrective action.
     *
     * The title and detail carry the parties gate: a remediation step names the person who has to
     * do it and often the counterparty it concerns — *"write to the registrar about the Al-X
     * filing"* — so a reader who may not read the risk's own words may not read its plan either.
     * The state, the dates and the assignee's name are not gated: knowing that work is outstanding
     * and who holds it is the point of the list, and `legal.view` is what opens the register.
     *
     * @return array<string, mixed>
     */
    private function presentAction(Task $task, RiskDisclosure $disclosure, User $reader): array
    {
        return [
            'id' => (int) $task->id,
            'title' => $disclosure->parties ? $task->title : null,
            'detail' => $disclosure->parties ? $task->detail : null,
            'masked' => ! $disclosure->parties,
            'state' => (string) $task->state,
            'is_live' => in_array((string) $task->state, Task::LIVE, true),
            'percent' => $task->progress_percent === null ? null : (int) $task->progress_percent,

            // R21.11's "named responsible user", and who named them — an assignment with nobody
            // accountable for making it is work that appeared on a list from nowhere.
            'responsible' => WhoHasIt::named($task, $reader),
            'who_has_it' => WhoHasIt::of($task, $reader),
            'responsible_user_id' => $task->assigned_to === null ? null : (int) $task->assigned_to,
            'assigned_by' => $task->assigner?->name,
            'assigned_at' => $task->assigned_at?->toJSON(),

            // The team's own target, and the law's date read through the risk — never a copy.
            'target_on' => $task->target_on?->toDateString(),
            'statutory_due_on' => $task->statutoryDueOn(),
            'deadline_absence' => $task->deadlineAbsence(),
            'target_misses_the_deadline' => $task->targetMissesTheDeadline(),

            'blocked_reason' => $disclosure->parties ? $task->blocked_reason : null,
            'progress_note' => $disclosure->parties ? $task->progress_note : null,
            'completed_at' => $task->completed_at?->toJSON(),
            'hand_on' => WorkHolder::handOn($task, $reader),
        ];
    }

    private function actionBelongsTo(Task $task, LegalRisk $risk): void
    {
        abort_unless(
            (string) $task->subject_type === $risk->getMorphClass()
                && (string) $task->subject_id === (string) $risk->id
                && (string) $task->kind === Task::RISK_CORRECTIVE_ACTION,
            404,
        );
    }

    /**
     * Load what the presenter needs, then present — for the write actions, whose model is fresh.
     *
     * @return array<string, mixed>
     */
    private function presented(LegalRisk $risk, Request $request): array
    {
        $risk->loadMissing(self::RELATIONS)->loadCount('evidence');

        return $this->present($risk, $this->disclosure($request));
    }

    private function disclosure(Request $request): RiskDisclosure
    {
        return RiskDisclosure::visibleTo($this->user($request));
    }

    private function belongsTo(LegalRisk $risk, LegalEntity $entity): void
    {
        abort_unless((int) $risk->legal_entity_id === (int) $entity->id, 404);
    }

    /**
     * @param  list<string>  $problems
     */
    private function refused(array $problems): JsonResponse
    {
        // The keys for a program and the sentences for a person, both languages of each.
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => RiskProblems::explain($problems),
        ], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

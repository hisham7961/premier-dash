<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Calendar\DayOff;
use App\Domain\Legal\Documents\DocumentLinks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Obligations\ApplicabilityMatrix;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\DueDatesAhead;
use App\Domain\Legal\Obligations\DutyTransactions;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Obligations\ObligationMerge;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Status\StatusView;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\EvidenceTargets;
use App\Http\Support\OfficerTrace;
use App\Models\Jurisdiction;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEscalation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalObligationOverride;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * §9's obligations, as far as a reader can see them.
 *
 * Reading costs `legal.view` and is scoped like every other read of entity data: `LegalEntityScope`
 * is on the model, so an obligation belonging to an entity this reader does not reach is not
 * filtered out of the list — it was never in the query. `show()` therefore answers 404 rather than
 * 403 for one outside the scope, which is the same answer the directory gives and says nothing about
 * whether it exists.
 *
 * Writing costs `legal.manage_obligations` — "create, assign, progress and close an obligation and
 * its tasks, and record the evidence that closes one", in that permission's own words.
 *
 * ## What this endpoint will not do
 *
 * **It will not set a status to `compliant`.** §9: compliance "requires evidence and applicable
 * approved rule coverage; pending approval is not proof of fulfillment". The database refuses a
 * `compliant` obligation with no evidence row, but a 500 from a trigger is a poor way to learn that,
 * so {@see recordEvidence()} is the only route to compliance and it says what it needs.
 *
 * **It will not hide what is unknown.** An applicability of `unknown` is presented as `unknown` with
 * its reasons, not as a dash and not by omission from the list. §9 forbids "implicit conversion of
 * unknown to not applicable", and a presenter that renders both as an empty cell has made that
 * conversion on the way to the screen, where no test of the engine would see it.
 *
 * **It will not present a deadline it does not have as simply blank.** Every filing with no date
 * carries a named reason in `applicability_reason['deadline']`, and that reason is presented beside
 * the empty date. A blank with no reason reads as something nobody got round to.
 */
class LegalObligationController extends Controller
{
    public function __construct(
        private readonly ObligationRegistry $registry,
        private readonly EvidenceRegister $register,
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit,
        private readonly DueDatesAhead $ahead,
        private readonly DocumentLinks $papers,
        private readonly EvidenceTargets $targets,
    ) {}

    /**
     * What the entities this reader reaches owe, newest deadline first.
     *
     * Paged, unlike the jurisdiction and entity lists: one entity in three jurisdictions with four
     * topics each produces obligations by the hundred once the packs are filled, and the Control
     * Tower reads this list rather than a summary table.
     */
    public function index(Request $request): JsonResponse
    {
        $query = LegalObligation::query()
            ->with([
                'jurisdiction:id,parent_id,code,level,name,name_ar,country_code,timezone',
                'legalEntity:id,name,name_ar,short_name,country_code',
                'rule:id,country_pack_id,key,kind,title,title_ar',
                'owner:id,name',
                'dueDocument:id,legal_entity_id',
                ...StatusView::LOADS,
            ])
            ->withCount('evidence');

        if ($request->filled('legal_entity_id')) {
            $query->where('legal_entity_id', (int) $request->input('legal_entity_id'));
        }

        if ($request->filled('jurisdiction_id')) {
            $query->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $request->input('jurisdiction_id')));
        }

        // A country is everything inside it as well: a duty owed to a state or a free zone of it is owed there.
        if ($request->filled('country')) {
            $query->whereHas('jurisdiction', fn ($place) => $place->where('country_code', strtoupper((string) $request->input('country'))));
        }

        if ($request->filled('legal_form')) {
            $query->whereHas('legalEntity', fn ($entity) => $entity->ofForm((string) $request->input('legal_form')));
        }

        // The duties a rule about this activity brought. One recorded by hand names no activity.
        if ($request->filled('activity')) {
            $query->whereHas('contributions', fn ($brought) => $brought->where('activity_code', (string) $request->input('activity')));
        }

        foreach (['topic', 'compliance_status', 'lifecycle_state', 'applicability', 'recurrence'] as $parameter) {
            if ($request->filled($parameter)) {
                $query->where($parameter, (string) $request->input($parameter));
            }
        }

        // One duty chosen by its name, in a form that asks which duty a record belongs to.
        if ($request->filled('q')) {
            $query->calledWith((string) $request->string('q')->trim());
        }

        if ($request->filled('due_before')) {
            $query->dueBy((string) $request->input('due_before'));
        }

        if ($request->filled('due_after')) {
            $query->whereNotNull('due_on')->whereDate('due_on', '>=', (string) $request->input('due_after'));
        }

        // Past its date and not yet filed, each against the day it is where it is owed. Deliberately
        // not a stored column: an obligation becomes overdue by the calendar turning over, not by
        // anything happening to the row, so a column would be wrong every day until rewritten.
        if ($request->boolean('overdue')) {
            $query->pastDueAt(CarbonImmutable::now())
                ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES);
        }

        // §9's distinction, as a filter rather than a count: the obligations nobody can yet answer.
        if ($request->boolean('undecided')) {
            $query->whereIn('compliance_status', LegalObligation::STATUSES_WITHOUT_AN_ANSWER);
        }

        $rows = $query
            ->untoldLast()
            ->orderByRaw('due_on is null, due_on asc')
            ->orderBy('id')
            ->paginate(min(200, max(1, (int) $request->integer('per_page', 50))));

        return response()->json([
            'data' => collect($rows->items())
                ->map(fn (LegalObligation $o): array => $this->present($o))
                ->all(),
            'meta' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'statuses' => LegalObligation::STATUSES,
                'labels' => LegalObligation::LABELS,
                'boundary' => LegalObligation::BOUNDARY,
                'statuses_without_an_answer' => LegalObligation::STATUSES_WITHOUT_AN_ANSWER,
                'lifecycle_states' => LegalObligation::LIFECYCLE_STATES,
                'filed_states' => LegalObligation::FILED_STATES,
                'recurrences' => LegalObligation::RECURRENCES,
                'evidence_kinds' => LegalObligationEvidence::KINDS,
                // Said on the list itself, because a list of obligations reads as the list of what
                // is owed. It is the list of what *this platform has rules for*, which is not the
                // same thing, and §4 forbids reading the gap as compliance.
                'coverage_note' => __('legal.obligation_list_is_what_is_known'),
            ],
        ]);
    }

    /** One obligation, with its evidence and the trace behind its applicability. */
    public function show(Request $request, int $obligation): JsonResponse
    {
        $row = LegalObligation::query()
            ->with([
                'jurisdiction:id,parent_id,code,level,name,name_ar,country_code,timezone,weekend_days',
                'legalEntity:id,name,name_ar,short_name,country_code',
                'rule:id,country_pack_id,key,kind,title,title_ar',
                'dueByVersion:id,legal_rule_id,version_label,status,effective_from,effective_to',
                'dueByVersion.rule:id,key,title,title_ar',
                'owner:id,name',
                'assigner:id,name',
                'recorder:id,name',
                'dueDocument:id,legal_entity_id',
                ...StatusView::LOADS,
                ...StatusView::EVIDENCE_LOADS,
                ...EvidenceTargets::LOADS,
                'overrides' => fn ($q) => $q->with(['requester:id,name', 'decider:id,name'])->orderByDesc('id'),
                'escalations' => fn ($q) => $q->with(['raiser:id,name', 'recipient:id,name', 'answerer:id,name'])->orderByDesc('id'),
                // §15's R15.10: every rule that asked for this filing, with its own version and the
                // source that version cites — provenance on the obligation rather than collapsed.
                'contributions' => fn ($q) => $q->with([
                    'rule:id,key,obligation_identity,kind,title,title_ar',
                    'ruleVersion:id,legal_rule_id,version_label,status,effective_from,effective_to,inputs',
                    'ruleVersion.citations:id,legal_rule_version_id,legal_source_version_id,article_note',
                    'ruleVersion.citations.sourceVersion:id,legal_source_id,version_label,status',
                    'ruleVersion.citations.sourceVersion.source:id,name,name_ar',
                ])->orderBy('id'),
                // §15's R15.11: the approved exemptions standing against it. An exempt obligation
                // stays on record and this is what says why.
                'exceptions' => fn ($q) => $q->with([
                    'rule:id,key,obligation_identity,kind,title,title_ar',
                    'ruleVersion:id,legal_rule_id,version_label,status,effective_from,effective_to',
                ])->orderBy('id'),
            ])
            ->whereKey($obligation)
            ->first();

        if (! $row instanceof LegalObligation) {
            return response()->json(['message' => __('legal.obligation_not_found')], 404);
        }

        return response()->json([
            'data' => $this->present($row) + [
                'from_the_officer' => OfficerTrace::of('duty', (int) $row->id),
                'applicability_reason' => $row->applicability_reason ?? [],
                'applies_because' => StatusView::appliesBecause($row->applicability, $row->applicability_reason, ! $row->wasFoundByARule()),
                'unread_inputs' => $row->unreadInputs(),
                'determined_by_version' => $this->presentVersion($row->determinedByVersion),
                'due_by_version' => $this->presentVersion($row->dueByVersion),
                'due_by_rule' => $row->dueByVersion?->rule?->only(['id', 'key', 'title', 'title_ar']),
                // The day the deadline was counted from, and what that day is.
                'due_from' => DeadlineResolver::countedFrom($row->due_basis),
                // Whether that day is one people work there, and what the rule makes of it.
                'due_day' => DayOff::of($row),
                // When it comes back, under the versions approved so far. Not kept anywhere.
                'next_dates' => $row->legalEntity === null ? [] : $this->ahead->of($row, $row->legalEntity),
                // Then it stays as it is, and no other comes after it.
                'is_place_switched_off' => in_array((int) $row->jurisdiction_id, Jurisdiction::idsSwitchedOff(), true),
                'closure_reason' => $row->closedBecause(),
                // Whose periods these are, where an authority gave the registration its own.
                'period_given' => $row->periodGiven(),
                'recorded_by' => $row->recorder?->name,
                // Who gave it to whoever has it, and when. Null where they took it on themselves.
                'given_by' => $row->assigner?->name,
                'given_at' => $row->assigned_at?->toIso8601String(),
                'missing' => MissingFacts::of($row),
                'evidence' => StatusView::evidence($row, $this->clock->dayFor($row), fn (LegalObligationEvidence $piece): array => $this->targets->of($piece, $row, $request->user())),
                'overrides' => $row->overrides->map(StatusView::override(...))->all(),
                'escalations' => $row->escalations
                    ->map(static fn (LegalObligationEscalation $asked): array => [
                        'id' => (int) $asked->id,
                        'raised_at' => $asked->raised_at?->toIso8601String(),
                        // Null when nobody answered a notice and the platform raised it itself.
                        'raised_by' => $asked->raiser?->name,
                        'raised_to' => $asked->recipient?->name,
                        'raised_to_id' => $asked->raised_to === null ? null : (int) $asked->raised_to,
                        'reason' => $asked->reason,
                        'answered_at' => $asked->answered_at?->toIso8601String(),
                        'answered_by' => $asked->answerer?->name,
                    ])
                    ->all(),
                'assignees' => $this->assignees($row, $request->user()),
                'next_steps' => ObligationDesk::STEPS[$row->lifecycle_state] ?? [],
                /*
                 * §15: a merged obligation keeps explicit provenance for every rule that
                 * contributed it. Each line says what that rule answered **on its own**, which is
                 * how a reader tells a filing two laws agree on from one resting on a single leg —
                 * and the obligation's own `applicability` above is the combination, never one
                 * line's answer.
                 */
                /*
                 * §15's exceptions. The obligation is present and reads `exempt`; these say what
                 * let it go, at which version, and for how long. A partial one is here too and
                 * leaves the duty exactly where it was — `is_full` is the whole difference, and a
                 * client that ignored it would tell an owner they need not file.
                 */
                'exceptions' => $row->exceptions
                    ->map(fn (LegalObligationException $e): array => [
                        'id' => (int) $e->id,
                        'rule' => $e->rule === null ? null : [
                            'id' => (int) $e->rule->id,
                            'key' => $e->rule->key,
                            'title' => $e->rule->title,
                            'title_ar' => $e->rule->title_ar,
                        ],
                        'rule_version' => $this->presentVersion($e->ruleVersion),
                        'scope' => $e->scope,
                        'is_full' => $e->is_full,
                        'effective_from' => $e->effective_from?->toDateString(),
                        'effective_to' => $e->effective_to?->toDateString(),
                        // One that ended stays on the list and excuses nothing any more.
                        'ended_on' => $e->ended_on?->toDateString(),
                        'ended_because' => $e->ended_because,
                        'activity_code' => $e->activity_code,
                        'determined_at' => $e->determined_at?->toJSON(),
                    ])
                    ->values()
                    ->all(),
                'contributions' => $row->contributions
                    ->map(fn (LegalObligationContribution $line): array => [
                        'id' => (int) $line->id,
                        'rule' => $line->rule === null ? null : [
                            'id' => (int) $line->rule->id,
                            'key' => $line->rule->key,
                            'obligation_identity' => $line->rule->obligation_identity,
                            'kind' => $line->rule->kind,
                            'title' => $line->rule->title,
                            'title_ar' => $line->rule->title_ar,
                        ],
                        'rule_version' => $this->presentVersion($line->ruleVersion),
                        // The texts that version cites, at the exact version each was accepted at.
                        // §35: source evidence governs every authoritative legal calculation.
                        'sources' => ($line->ruleVersion?->citations ?? collect())
                            ->map(static fn ($citation): array => [
                                'article_note' => $citation->article_note,
                                'source_version' => $citation->sourceVersion === null ? null : [
                                    'id' => (int) $citation->sourceVersion->id,
                                    'legal_source_id' => (int) $citation->sourceVersion->legal_source_id,
                                    'source' => $citation->sourceVersion->source?->only(['id', 'name', 'name_ar']),
                                    'version_label' => $citation->sourceVersion->version_label,
                                    'status' => $citation->sourceVersion->status,
                                ],
                            ])
                            ->values()
                            ->all(),
                        // Empty where the rule reads no activity fact at all: a general VAT rule
                        // applies whatever the business does, and naming an activity it did not
                        // read would invent a reason the filing is owed.
                        'activity_code' => $line->activity_code,
                        'applicability' => $line->applicability,
                        'applicability_reason' => $line->applicability_reason ?? [],
                        'applies_because' => StatusView::appliesBecause($line->applicability, $line->applicability_reason),
                        // The same way to the answer as sentences, the one the rule's own page draws.
                        'trace_in_words' => RuleWords::trace(
                            is_array($line->applicability_reason['trace'] ?? null) ? $line->applicability_reason['trace'] : null,
                            (array) ($line->ruleVersion?->inputs ?? []),
                        ),
                        'determined_at' => $line->determined_at?->toJSON(),
                    ])
                    ->values()
                    ->all(),
            ],
            'meta' => [
                // The day it is where the duty is owed: a date is late by that clock and no other.
                'today' => $this->clock->dayFor($row),
                'evidence_kinds' => LegalObligationEvidence::KINDS,
                'evidence_provenances' => LegalObligationEvidence::PROVENANCES,
                'evidence_shows' => LegalObligationEvidence::SHOWS,
                'override_may_say' => LegalObligationOverride::REACHABLE,
                'labels' => LegalObligation::LABELS,
                // What separates a breach from something that may become one, in one sentence.
                'boundary' => LegalObligation::BOUNDARY,
                'running_out_days' => StatusView::RUNNING_OUT_DAYS,
                // How far the texts behind the rule were checked.
                'rule_trust' => RuleProvenance::of([$row->determined_rule_version_id])[(int) $row->determined_rule_version_id] ?? null,
                // §15: every activity of this entity's that brought a contributing rule in.
                'contributing_activities' => ObligationMerge::activities($row->contributions),
                // The order the lines are combined in, so a client can explain the obligation's own
                // answer rather than guessing which line it came from.
                'merge_precedence' => ObligationMerge::PRECEDENCE,
                // The trace is the rule's own reasoning, not a conclusion about the entity. Said here
                // so a client does not present a `missing` input as a fact about the company.
                'trace_note' => __('legal.obligation_trace_explains_the_rule'),
            ],
        ]);
    }

    /**
     * What applies, per jurisdiction and per activity — §15's R15.13.
     *
     * The question an owner of several businesses in several countries actually asks: what does
     * each thing I do, in each place I do it, make me owe? A flat list of a hundred obligations
     * across four countries and three activities is a spreadsheet rather than an answer.
     *
     * Scoped by `LegalEntityScope` on the obligation, not by a clause here: an obligation belonging
     * to an entity this reader does not reach was never in the query. §29 — a jurisdiction filter
     * is not an authorization grant — so narrowing by jurisdiction narrows what is shown and never
     * widens who may see it.
     */
    public function matrix(Request $request): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_ids' => ['sometimes', 'array', 'max:100'],
            'legal_entity_ids.*' => ['integer'],
            'jurisdiction_ids' => ['sometimes', 'array', 'max:100'],
            'jurisdiction_ids.*' => ['integer'],
        ]);

        $entityIds = array_values(array_map('intval', $data['legal_entity_ids'] ?? []));
        $jurisdictionIds = array_values(array_map('intval', $data['jurisdiction_ids'] ?? []));

        $matrix = new ApplicabilityMatrix;
        $rows = $matrix->rows($entityIds, $jurisdictionIds);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'answers' => ApplicabilityMatrix::ANSWERS,
                /*
                 * R15.7, on the matrix. An activity with nothing researched against it is `unknown`
                 * with a stated reason, not an empty cell: a cosmetics importer in a country whose
                 * pack carries no cosmetics rules owes nothing *known*, which is a different
                 * sentence from owing nothing.
                 */
                'activities_with_nothing_researched' => $matrix->activitiesWithNothingResearched($entityIds, $rows),
                // Said rather than left to be inferred from a count of zero, which is what §9's
                // "no implicit conversion of unknown to not applicable" comes down to on a grid.
                'empty_note' => __('legal.obligation_list_is_what_is_known'),
            ],
        ]);
    }

    /**
     * Record evidence against an obligation, and move it to compliant where the caller asks.
     *
     * The only route to `compliant`. §9: compliance "requires evidence", and the status moving in
     * the same request as the evidence that justifies it is what keeps the two from drifting — a
     * separate status endpoint would let one be set and the other forgotten, and the trigger would
     * then refuse the write with a 500 rather than a reason.
     *
     * A paper on file is named by the paper and a payment by the payment, each looked up as something
     * this person could open. Their number then stands where nobody typed a reference.
     */
    public function recordEvidence(Request $request, int $obligation): JsonResponse
    {
        $row = LegalObligation::query()->with('legalEntity')->whereKey($obligation)->first();

        if (! $row instanceof LegalObligation) {
            return response()->json(['message' => __('legal.obligation_not_found')], 404);
        }

        $validated = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', LegalObligationEvidence::KINDS)],
            'reference' => ['nullable', 'required_without_all:legal_document_id,transaction', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'legal_source_version_id' => ['nullable', 'integer'],
            'occurred_on' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'provenance' => ['sometimes', 'string', Rule::in(LegalObligationEvidence::PROVENANCES)],
            'shows' => ['sometimes', 'string', Rule::in(LegalObligationEvidence::SHOWS)],
            'legal_document_id' => ['nullable', 'integer'],
            'transaction' => ['nullable', 'array:what,id'],
            'transaction.what' => ['required_with:transaction', 'string', Rule::in(DutyTransactions::WHAT)],
            'transaction.id' => ['required_with:transaction', 'integer'],
            'replaces_id' => ['nullable', 'integer'],
            'mark_compliant' => ['sometimes', 'boolean'],
        ]);

        [$evidence, $problems] = $this->put($row, $validated, $request->user());

        if ($problems !== [] || ! $evidence instanceof LegalObligationEvidence) {
            return response()->json([
                'message' => __('legal.obligation_evidence_rejected'),
                'problems' => $problems,
                'refusals' => Refusal::explain($problems),
            ], 422);
        }

        $marked = false;
        $statusProblems = [];

        if (($validated['mark_compliant'] ?? false) === true) {
            [$marked, $statusProblems] = $this->registry->markCompliant($row, $request->user(), $evidence);
        }

        // Written down whichever way the status went: the evidence is on record either way.
        $this->audit->log(
            'legal.obligation_evidence_recorded',
            $row,
            [],
            [
                'evidence_id' => (int) $evidence->id,
                'kind' => $evidence->kind,
                'legal_document_id' => $evidence->legal_document_id,
                'payment_id' => $evidence->payment_id,
                'invoice_id' => $evidence->invoice_id,
                'marked_compliant' => $marked,
                'legal_entity_id' => (int) $row->legal_entity_id,
            ],
            $request->user(),
            ObligationJudge::companyOf($row),
        );

        if ($statusProblems !== []) {
            // The evidence stands — it is a record of something that happened, and refusing to keep it
            // because the status could not move would lose it. The caller is told which half succeeded.
            return response()->json([
                'message' => __('legal.obligation_recorded_but_status_unchanged'),
                'problems' => $statusProblems,
                'refusals' => Refusal::explain($statusProblems),
                'data' => $this->present($row->fresh() ?? $row),
            ], 422);
        }

        if (! $marked && $request->user() instanceof User) {
            // Not decided here, so it goes to whoever decides: evidence nobody was told about would
            // hold the duty under review for ever.
            $this->register->ask($evidence->fresh(['obligation']), $request->user());
        }

        return response()->json([
            'data' => $this->present($row->fresh() ?? $row),
            'evidence_id' => (int) $evidence->id,
        ], 201);
    }

    /** The payments, bills and invoices that can be named as evidence of this duty, found by typing. */
    public function transactions(Request $request, int $obligation): JsonResponse
    {
        $row = LegalObligation::query()->with('legalEntity')->whereKey($obligation)->first();

        if (! $row instanceof LegalObligation) {
            return response()->json(['message' => __('legal.obligation_not_found')], 404);
        }

        $asked = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json($this->targets->offered($row, $request->user(), trim((string) ($asked['q'] ?? ''))));
    }

    /**
     * Put a piece forward with the paper and the entry it names, once both are known to be there and
     * to be this person's to open.
     *
     * @param  array<string, mixed>  $said
     * @return array{0: LegalObligationEvidence|null, 1: list<string>}
     */
    private function put(LegalObligation $duty, array $said, User $by): array
    {
        $paper = isset($said['legal_document_id']) ? $this->targets->paper($duty, (int) $said['legal_document_id']) : null;
        $entry = isset($said['transaction']) ? $this->targets->entry($duty, $said['transaction'], $by) : null;

        $problems = [
            ...(isset($said['legal_document_id']) && $paper === null ? ['document_not_found'] : []),
            ...(isset($said['transaction']) && $entry === null ? ['transaction_not_found'] : []),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        if ($entry !== null) {
            $said['reference'] ??= DutyTransactions::numbered($entry);
            $said['occurred_on'] ??= DutyTransactions::dated($entry);
        }

        return $paper === null
            ? $this->registry->recordEvidence($duty, $said, $by, $entry)
            : $this->papers->putForward($paper, $duty, $said, $by, $entry);
    }

    /**
     * Close an obligation, with the reason the database insists on.
     *
     * Closing says the work has stopped, not that the duty was met. {@see ObligationRegistry::close()}
     * never touches the status for that reason, and a closed obligation that was never answered still
     * reads `unknown` — which is the truth about it.
     */
    public function close(Request $request, int $obligation): JsonResponse
    {
        $row = LegalObligation::query()->whereKey($obligation)->first();

        if (! $row instanceof LegalObligation) {
            return response()->json(['message' => __('legal.obligation_not_found')], 404);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        [$closed, $problems] = $this->registry->close($row, $validated['reason'], $request->user());

        if ($problems !== [] || ! $closed instanceof LegalObligation) {
            return response()->json([
                'message' => __('legal.obligation_closure_rejected'),
                'problems' => $problems,
                'refusals' => Refusal::explain($problems),
            ], 422);
        }

        return response()->json([
            'data' => $this->present($closed),
            // Said on the response, because "closed" on a screen reads as "done".
            'note' => __('legal.obligation_closure_is_not_compliance'),
        ]);
    }

    /**
     * One obligation as a client sees it.
     *
     * `applicability` and `compliance_status` are always present and always a word. Neither is ever
     * null, blank or a dash: §9's three-valued applicability only survives to the screen if the
     * presenter refuses to flatten it, and `unknown` flattened to an empty cell is indistinguishable
     * from `not_applicable` flattened to one.
     *
     * @return array<string, mixed>
     */
    private function present(LegalObligation $obligation): array
    {
        /** @var array<string, mixed> $reason */
        $reason = $obligation->applicability_reason ?? [];
        // Nothing here says that there is such a paper.
        $unnamed = $obligation->restsOnAPaperOutOfSight();

        return [
            'id' => (int) $obligation->id,
            'legal_entity_id' => (int) $obligation->legal_entity_id,
            'legal_entity' => $obligation->legalEntity?->name,
            'legal_entity_ar' => $obligation->legalEntity?->displayName('ar'),
            'jurisdiction_id' => (int) $obligation->jurisdiction_id,
            'jurisdiction' => $obligation->jurisdiction?->code,
            'jurisdiction_name' => $obligation->jurisdiction?->name,
            'jurisdiction_name_ar' => $obligation->jurisdiction?->displayName('ar'),
            // What it is called, in both languages: its rule's title, or its key where a person wrote it.
            'title' => $obligation->called(),
            'obligation_key' => $obligation->obligation_key,
            'topic' => $obligation->topic,
            'rule' => $obligation->rule?->key,
            'rule_title' => $obligation->rule?->title,
            'rule_title_ar' => $obligation->rule?->title_ar ?? $obligation->rule?->title,
            'rule_kind' => $obligation->rule?->kind,
            'origin' => $obligation->origin,
            // For a duty no rule names: what it is, and what it rests on.
            'manual_title' => $obligation->manualTitle()['en'] ?? null,
            'manual_title_ar' => $obligation->manualTitle()['ar'] ?? null,
            'manual_provenance' => $unnamed ? null : $obligation->manual_provenance,
            // What somebody wrote as their reason for adding it, which stays with it when a rule finds it.
            'basis_given' => $unnamed ? null : $obligation->basisGiven(),
            'how_it_came' => $obligation->howItCame(),
            'recorded_at' => $obligation->recorded_by === null ? null : $obligation->created_at?->toJSON(),
            'came_from' => $unnamed ? null : $obligation->cameFrom(),

            'recurrence' => $obligation->recurrence,
            'period_key' => $obligation->period_key,
            'period_start' => $obligation->period_start?->toDateString(),
            'period_end' => $obligation->period_end?->toDateString(),

            // Three axes, presented as three. Nothing here is derived from anything else here.
            'applicability' => $obligation->applicability,
            'compliance_status' => $obligation->compliance_status,
            'lifecycle_state' => $obligation->lifecycle_state,

            // The word is never sent on its own: why, since when, under which rule version and
            // whether anybody stands behind that version travel with it.
            'status' => StatusView::summary($obligation),

            'applies' => $obligation->appliesTo(),
            'is_unknown' => $obligation->isUnknown(),
            'was_filed' => $obligation->wasFiled(),
            'is_breach' => $obligation->isBreach(),

            'due_on' => $obligation->due_on?->toDateString(),
            'due_timezone' => $obligation->due_timezone,
            'due_basis' => $obligation->due_basis,
            'due_rule_version_id' => $obligation->due_rule_version_id === null
                ? null
                : (int) $obligation->due_rule_version_id,
            // Where a document and not a rule states the date.
            'due_document_id' => $obligation->dueDocument === null ? null : (int) $obligation->due_document_id,
            // Why there is no date, where there is none. Presented beside the empty date rather than
            // buried in the trace, because the absence is the thing a reader has to act on.
            'no_due_date_because' => $obligation->due_on === null
                ? (is_string($reason['deadline'] ?? null) ? $reason['deadline'] : null)
                : null,
            'is_overdue' => $this->isOverdue($obligation),

            'determined_at' => $obligation->determined_at?->toJSON(),
            'determined_rule_version_id' => $obligation->determined_rule_version_id === null
                ? null
                : (int) $obligation->determined_rule_version_id,
            'owner' => $obligation->owner?->name,
            'owner_id' => $obligation->owner_id === null ? null : (int) $obligation->owner_id,
            'evidence_count' => (int) ($obligation->evidence_count ?? $obligation->evidence()->count()),
            'updated_at' => $obligation->updated_at?->toJSON(),
        ];
    }

    /**
     * Past its date and not yet filed.
     *
     * Computed on read, because an obligation becomes overdue by the calendar turning over rather
     * than by anything happening to the row.
     */
    private function isOverdue(LegalObligation $obligation): bool
    {
        if ($obligation->due_on === null || $obligation->wasFiled() || $obligation->isUntold()) {
            return false;
        }

        return $obligation->due_on->toDateString() < $this->clock->dayFor($obligation);
    }

    /**
     * The work that is open on it, from the task board, and who has each piece. One may have nobody.
     *
     * @return list<array<string, mixed>>
     */
    private function assignees(LegalObligation $obligation, User $reader): array
    {
        $named = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return Task::query()
            ->forSubject($obligation)
            ->live()
            ->with('assignee:id,name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Task $task): array => [
                'task_id' => (int) $task->id,
                'kind' => (string) $task->kind,
                // Withheld here as on the board, where the work may say who somebody is.
                'title' => ! $named && in_array((string) $task->kind, Task::NAMES_PARTIES, true) ? null : (string) $task->title,
                'state' => (string) $task->state,
                'target_on' => $task->target_on?->toDateString(),
                'assigned_to' => $task->assigned_to === null ? null : (int) $task->assigned_to,
                'name' => $task->assignee?->name,
                'may_hand_on' => WorkHolder::mayHandOn($reader, (string) $task->kind),
            ])
            ->all();
    }

    /**
     * A rule version, named rather than inlined.
     *
     * @return array<string, mixed>|null
     */
    private function presentVersion(?LegalRuleVersion $version): ?array
    {
        if (! $version instanceof LegalRuleVersion) {
            return null;
        }

        return [
            'id' => (int) $version->id,
            'legal_rule_id' => (int) $version->legal_rule_id,
            'version_label' => $version->version_label,
            'status' => $version->status,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
        ];
    }
}

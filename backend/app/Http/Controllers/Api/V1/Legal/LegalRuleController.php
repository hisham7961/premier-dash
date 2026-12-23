<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Products\ProductRequirement;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\Ordering;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleGrammar;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V4 §7's rules: the declarative statements a statutory figure is computed from.
 *
 * Thin, like {@see CountryPackController}. Every decision is in {@see LegalRuleRegistry}.
 *
 * ## Three things this controller exists to keep true
 *
 * **A rule is validated before it is stored.** The registry runs all three validators on every write
 * and this returns their problems together, so a curator sees that the expression reads an undeclared
 * input *and* that the outcome is missing its unit, rather than fixing one and resubmitting to learn
 * about the other. An invalid rule never becomes a row: a stored rule the engine throws on is a 500
 * waiting for whichever unlucky moment somebody asks it a question.
 *
 * **A digest is of what is stored.** `expression_digest` is computed by the registry and refused from
 * any payload. §4's "changes invalidate approval" is only true while the digest is of the actual
 * expression tree rather than a checksum somebody else calculated.
 *
 * **A model may propose and a person enacts.** `POST .../propose` writes `provenance: ai_proposed`
 * with a confidence score; `POST .../responsibility` is the only route to `human`, and until somebody
 * takes it the rule cannot be activated at all — the database refuses it as well, through
 * `legal_rule_versions_ai_cannot_activate`. §1 and §29 both turn on this, and it is deliberately two
 * requests: taking responsibility for a model's reading of the law is an act, not a flag on a form.
 *
 * ## Simulation is not determination
 *
 * `POST .../simulate` runs a version against supplied evidence and is available for drafts on
 * purpose: seeing what a rule *would* answer before it is law is the point of writing it down. The
 * verdict comes back beside the version's own status and its `is_active` flag, and the meta note says
 * in both languages that a simulation is not a determination. An `unknown` answer is returned as
 * `unknown`, with the evidence it lacked named in `missing` — never as `no`. §4: a threshold nobody
 * supplied a turnover for is not a turnover under the threshold.
 */
class LegalRuleController extends Controller
{
    public function __construct(
        private readonly LegalRuleRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /** The rules of a pack. */
    public function index(int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $rules = LegalRule::query()
            ->where('country_pack_id', $row->id)
            ->withCount('versions')
            ->orderBy('key')
            ->get();

        // `activeVersion()` is a method rather than a relation, so it cannot be eager-loaded.
        $active = LegalRuleVersion::query()
            ->whereIn('legal_rule_id', $rules->pluck('id')->all())
            ->where('status', LegalRuleVersion::ACTIVE)
            ->get()
            ->keyBy('legal_rule_id');
        $trust = RuleProvenance::of($active->pluck('id'));

        return response()->json([
            'data' => $rules->map(fn (LegalRule $rule): array => $this->present($rule) + [
                'active_version' => ($live = $active->get($rule->id)) === null
                    ? null
                    : $this->presentVersion($live, trust: $trust),
            ])->all(),
            'meta' => [
                'kinds' => LegalRule::KINDS,
                'outcome_fields' => RuleOutcome::KINDS,
            ],
        ]);
    }

    /** One rule, with every version newest first. */
    public function show(int $pack, int $rule): JsonResponse
    {
        $row = $this->ruleOf($pack, $rule);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_not_found')], 404);
        }

        $versions = LegalRuleVersion::query()
            ->where('legal_rule_id', $row->id)
            ->with(['citations'])
            ->orderByDesc('id')
            ->get();
        $trust = RuleProvenance::of($versions->modelKeys());

        return response()->json([
            'data' => $this->present($row) + [
                'versions' => $versions
                    ->map(fn (LegalRuleVersion $version): array => $this->presentVersion($version, true, $trust))
                    ->all(),
            ],
            'meta' => ['outcome_fields' => $row->outcomeFields()],
        ]);
    }

    /** Create a rule. It states nothing until a version is recorded under it. */
    public function store(Request $request, int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $data = $request->validate([
            'key' => ['required', 'string', 'max:96'],
            'kind' => ['required', 'string', 'max:32'],
            // §15's merge identity: which filing this rule is about, where it shares one with
            // another rule. The registry checks the shape; nothing merges without it.
            'obligation_identity' => ['nullable', 'string', 'max:96'],
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        [$rule, $problems] = $this->registry->createRule($row, $data, $request->user());

        if ($rule === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule.created', $rule, [], [
            'country_pack_id' => (int) $rule->country_pack_id,
            'key' => $rule->key,
            'obligation_identity' => $rule->obligation_identity,
            'kind' => $rule->kind,
        ], $request->user());

        return response()->json([
            'data' => $this->present($rule),
            'meta' => ['outcome_fields' => $rule->outcomeFields()],
        ], 201);
    }

    /**
     * Change a rule's own description.
     *
     * Not its kind, which decides what the outcome may say; and not its key once a version is in
     * force, because obligations and filings cite the key and a citation resolving to nothing reads
     * as evidence.
     */
    public function update(Request $request, int $pack, int $rule): JsonResponse
    {
        $row = $this->ruleOf($pack, $rule);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_not_found')], 404);
        }

        $data = $request->validate([
            // Declared so the registry's refusal is what a client meets.
            'kind' => ['sometimes'],
            'key' => ['sometimes', 'string', 'max:96'],
            // Refused by the registry once a version is in force, for the reason the key is:
            // obligations already recorded carry the key this identity produced.
            'obligation_identity' => ['sometimes', 'nullable', 'string', 'max:96'],
            'title' => ['sometimes', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$updated, $problems] = $this->registry->updateRule($row, $data);

        if ($updated === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule.updated', $updated, array_keys($data), [], $request->user());

        return response()->json(['data' => $this->present($updated)]);
    }

    /**
     * Record a version of a rule, written by a person.
     *
     * The expression, its declared inputs and its outcome are validated together before anything is
     * stored, and every problem comes back at once.
     */
    public function storeVersion(Request $request, int $pack, int $rule): JsonResponse
    {
        $written = $this->writeVersion($request, $pack, $rule, false);

        if ($written instanceof JsonResponse) {
            return $written;
        }

        return response()->json([
            'data' => $this->presentVersion($written),
            'meta' => ['note' => __('legal.legal_rule_version_is_a_draft')],
        ], 201);
    }

    /**
     * Record a version a model proposed.
     *
     * Validated exactly as a human-authored one is, and stored with `provenance: ai_proposed` and the
     * confidence score. It cannot be activated: §7 lets a model propose, §29 requires a person to
     * enact, and `POST .../responsibility` is the step between.
     */
    public function propose(Request $request, int $pack, int $rule): JsonResponse
    {
        $written = $this->writeVersion($request, $pack, $rule, true);

        if ($written instanceof JsonResponse) {
            return $written;
        }

        return response()->json([
            'data' => $this->presentVersion($written),
            'meta' => ['note' => __('legal.legal_rule_version_is_a_proposal')],
        ], 201);
    }

    /** A person takes responsibility for a proposal, which is what makes it enactable. */
    public function takeResponsibility(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:4000']]);

        [$owned, $problems] = $this->registry->takeResponsibilityFor($row, $request->user(), $data['note'] ?? null);

        if ($owned === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule_version.responsibility_taken', $owned, ['provenance', 'confidence'], [
            'expression_digest' => $owned->expression_digest,
            'note' => $owned->reviewNote(),
        ], $request->user());

        return response()->json([
            'data' => $this->presentVersion($owned),
            'meta' => ['note' => __('legal.legal_rule_version_responsibility_is_a_persons')],
        ]);
    }

    /** Move a version along its review states. Everything except `active`, which needs an approval. */
    public function markVersion(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate([
            'status' => ['required', 'string', 'max:32'],
            'note' => [
                Rule::requiredIf(in_array($request->input('status'), LegalRuleVersion::WITHOUT_LAW, true)),
                'nullable', 'string', 'max:2000',
            ],
        ]);

        [$marked, $problems] = $this->registry->markVersion($row, $data['status'], $request->user(), $data['note'] ?? null);

        if ($marked === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule_version.marked', $marked, ['status'], [
            'status' => $marked->status,
            'note' => $marked->status_note,
        ], $request->user());

        return response()->json(['data' => $this->presentVersion($marked)]);
    }

    /**
     * Cite the text a rule rests on.
     *
     * A rule may cite a draft text while it is being written — somebody has to read the bill before
     * it is law — but it cannot be activated until at least one cited text is accepted. A statutory
     * figure computed from an uncited rule is an assertion, not a calculation, and the database says
     * so too through `legal_rule_versions_cites_its_source`.
     */
    public function cite(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate([
            'legal_source_version_id' => ['required', 'integer'],
            'article_note' => ['nullable', 'string', 'max:255'],
        ]);

        [$citation, $problems] = $this->registry->cite(
            $row,
            (int) $data['legal_source_version_id'],
            $data['article_note'] ?? null,
        );

        if ($citation === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:legal_source_version_id', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.rule_version.cited', $row, [], [
            'legal_source_version_id' => (int) $data['legal_source_version_id'],
            'article_note' => $citation->article(),
        ], $request->user());

        return response()->json([
            'data' => [
                'legal_rule_version_id' => (int) $citation->legal_rule_version_id,
                'legal_source_version_id' => (int) $citation->legal_source_version_id,
                'article_note' => $citation->article(),
            ],
        ], 201);
    }

    /**
     * Remove a citation, while the rule is still a draft.
     *
     * Refused once it is in force: taking the evidence out from under a rule a figure was computed
     * from is the retroactive rewriting §30 forbids, whatever the reason.
     */
    public function uncite(Request $request, int $pack, int $rule, int $version, int $sourceVersion): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        [$removed, $problems] = $this->registry->uncite($row, $sourceVersion);

        if (! $removed) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:legal_source_version_id', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.rule_version.uncited', $row, [], [
            'legal_source_version_id' => $sourceVersion,
        ], $request->user());

        return response()->json(null, 204);
    }

    /**
     * Ask for permission to put a rule in force.
     *
     * Returns the approval to be decided, never an activation. Bound to the expression digest, so a
     * threshold edited between this request and the activation makes the approval stop matching.
     */
    public function requestActivation(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        [$approval, $problems] = $this->registry->requestActivation($row, $request->user());

        if ($approval === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule_version.activation_requested', $row, [], [
            'approval_id' => (int) $approval->id,
            'expression_digest' => $row->expression_digest,
        ], $request->user());

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => $approval->operation,
                'payload_digest' => $approval->payload_digest,
                'expires_at' => $approval->expires_at?->toIso8601String(),
                'status' => $approval->status,
            ],
            'meta' => ['note' => __('legal.legal_rule_version_awaits_approval')],
        ], 201);
    }

    /** Put a rule in force, on an approval granted for exactly this expression. */
    public function activate(Request $request, int $pack, int $rule, int $version, ReEvaluation $again): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$active, $problems] = $this->registry->activate($row, $request->user(), (int) $data['approval_id']);

        if ($active === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:approval', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.rule_version.activated', $active, ['status'], [
            'approval_id' => (int) $data['approval_id'],
            'expression_digest' => $active->expression_digest,
            'effective_from' => $active->effective_from?->toDateString(),
            'supersedes_id' => $active->supersedes_id === null ? null : (int) $active->supersedes_id,
        ], $request->user());

        // The one it takes the place of ends by the same act, and whoever reads that one's history
        // has to find it there. Named only where it was in force until now.
        foreach (LegalRuleVersion::query()->where('superseded_by_id', $active->id)->get() as $replaced) {
            $this->audit->log('legal.rule_version.superseded', $replaced, ['status'], [
                'superseded_by_id' => (int) $active->id,
                'approval_id' => (int) $data['approval_id'],
                'expression_digest' => $replaced->expression_digest,
            ], $request->user());
        }

        return response()->json([
            'data' => $this->presentVersion($active),
            'meta' => [
                'note' => __('legal.legal_rule_version_is_now_frozen'),
                // How many entities are being worked out again because of it, on the queue.
                'entities_to_look_at_again' => $again->afterRule($active, $request->user()),
            ],
        ]);
    }

    /**
     * Run a version against supplied evidence, without putting it in force.
     *
     * Writes nothing and is deliberately available for drafts. The answer is three-valued: an
     * `unknown` comes back as `unknown` with the evidence it lacked named, never as a `no`.
     */
    public function simulate(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate([
            'evidence' => ['sometimes', 'array'],
        ]);

        [$verdict, $problems] = $this->registry->simulate($row, $data['evidence'] ?? []);

        if ($verdict === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        return response()->json([
            'data' => [
                'answer' => $verdict->answer,
                'answers' => RuleEvaluator::ANSWERS,
                'worded' => RuleWords::say('answer.'.$verdict->answer),
                'trace' => $verdict->trace,
                'trace_in_words' => RuleWords::trace($verdict->trace, (array) ($row->inputs ?? [])),
                // What the rule gives where it applies, which a rule that is only tried gives too.
                'gives' => $verdict->isYes() ? RuleWords::outcome((string) $row->rule?->kind, (array) ($row->outcome ?? [])) : [],
                // Named rather than defaulted. §4: no coverage means unknown, not compliance.
                'missing' => $verdict->missing,
                'refused' => $verdict->refused,
                'unused' => $verdict->unused,
                'has_gaps' => $verdict->hasGaps(),
                'version' => [
                    'id' => (int) $row->id,
                    'status' => $row->status,
                    'is_active' => $row->isActive(),
                    'provenance' => $row->provenance,
                ],
            ],
            'meta' => ['note' => __('legal.legal_rule_simulation_is_not_a_determination')],
        ]);
    }

    /** The grammar, the input types and the outcome fields a client needs to build the editor. */
    public function grammar(): JsonResponse
    {
        return response()->json([
            'data' => [
                'operators' => RuleExpression::OPERATORS,
                'comparisons' => RuleExpression::COMPARISONS,
                'max_depth' => RuleExpression::MAX_DEPTH,
                'max_nodes' => RuleExpression::MAX_NODES,
                // Which operators read a set rather than one value, and how many values each may
                // compare against — so the editor can refuse a set question over a single-value
                // input before the registry has to.
                'set_operators' => RuleExpression::SET_OPERATORS,
                'max_set_values' => RuleExpression::MAX_SET_VALUES,
                // The operators that select by rank, which the editor must treat differently again:
                // each needs a stated end of the order and a count of places, and the input it
                // reads must declare `ordered_set` rather than `set`. Published as a keyed map so
                // the editor can show which quantifier each puts over the selection without
                // keeping its own copy of that pairing.
                'ordered_operators' => RuleExpression::ORDERED_OPERATORS,
                'order_ends' => Ordering::ENDS,
                'max_places' => Ordering::MAX_PLACES,
                'input_types' => RuleInputs::TYPES,
                'input_readings' => RuleInputs::READINGS,
                'ordered_input_types' => array_values(array_filter(RuleInputs::TYPES, RuleInputs::isOrdered(...))),
                'input_sources' => RuleInputs::SOURCES,
                // What a rule of source `sale` may ask about the goods. Derived from the
                // catalogue, so an attribute added there reaches the curator's editor without
                // a second list to keep in step.
                'sale_attributes' => SaleAttribute::catalogue(),
                // What a rule of source `record` may ask, and of which kind of record.
                'record_attributes' => RecordAttribute::catalogue(),
                // And of source `entity`, about the company itself, somewhere in `where`.
                'entity_attributes' => EntityAttribute::catalogue(),
                'entity_wheres' => EntityAttribute::WHERES,
                'product_requirements' => ProductRequirement::ALLOWED,
                'cross_border_questions' => CrossBorderVocabulary::ANSWERS,
                // And the figures this platform computes, which a `derived` input names with a
                // `derived_key` and a `registration_threshold` outcome names with `measures`.
                'derived_figures' => DerivedFigure::catalogue(),
                'derived_windows' => DerivedFigure::WINDOWS,
                // Over a window as well: whom the entity dealt with and in what. Those of one country or of
                // one state name it in `country` or in `state`, and some can be kept to a part with `of`.
                'dealing_figures' => DealingFigure::catalogue(),
                'parts_of_trade' => PartOfTrade::ALL,
                // Asked for the same way and over no window: who owns an entity is so on a day.
                'ownership_figures' => OwnershipFigure::catalogue(),
                'kinds' => RuleOutcome::KINDS,
                'outcome_fields' => array_combine(
                    RuleOutcome::KINDS,
                    array_map(RuleOutcome::fieldsFor(...), RuleOutcome::KINDS),
                ),
                'periods' => RuleOutcome::PERIODS,
                'anchors' => RuleOutcome::ANCHORS,
                'cost_kinds' => RuleOutcome::COSTS,
                'day_off_moves' => RuleOutcome::DAY_OFF_MOVES,
                // What a `loss_relief` outcome may say: how a loss carries forward, and which taxes
                // have losses to carry at all.
                'carry_terms' => RuleOutcome::CARRY_TERMS,
                'taxes_that_bear_losses' => TaxType::BEARS_LOSSES,
                // The same lists in words, with what each record answers, so that a form is chosen
                // from and nobody types a code.
                'offers' => RuleGrammar::offered(),
            ],
            'meta' => ['note' => __('legal.legal_rule_grammar_is_closed')],
        ]);
    }

    /**
     * The one place a version is written, whoever wrote it.
     *
     * A proposal and a human-authored version differ in provenance and in nothing else: both are
     * validated the same way, so an invalid proposal never becomes a row with a warning beside it.
     *
     * Answers the refusal itself, or hands back the row for the caller to present with its own 201 —
     * the status a route answers belongs in the method that route names, where both a reader and
     * `OpenApiResponseContractTest` will find it.
     */
    private function writeVersion(Request $request, int $pack, int $rule, bool $proposal): JsonResponse|LegalRuleVersion
    {
        $row = $this->ruleOf($pack, $rule);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_not_found')], 404);
        }

        $rules = [
            'country_pack_version_id' => ['required', 'integer'],
            'supersedes_id' => ['nullable', 'integer'],
            ...self::written(),
            // Refused by the registry, declared here so the refusal is what a client meets.
            'status' => ['sometimes'],
            'provenance' => ['sometimes'],
            'expression_digest' => ['sometimes'],
            'approval_id' => ['sometimes'],
        ];

        if ($proposal) {
            $rules['confidence'] = ['required', 'string', 'max:8'];
        }

        $data = $request->validate($rules);

        $packVersion = CountryPackVersion::query()
            ->where('country_pack_id', $row->country_pack_id)
            ->whereKey((int) $data['country_pack_version_id'])
            ->first();

        if ($packVersion === null) {
            return response()->json(['message' => __('legal.country_pack_version_not_found')], 404);
        }

        [$version, $problems] = $proposal
            ? $this->registry->propose($row, $packVersion, $data, $request->user(), (string) $data['confidence'])
            : $this->registry->recordVersion($row, $packVersion, $data, $request->user());

        if ($version === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:supersedes_id', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.rule_version.recorded', $version, [], [
            'legal_rule_id' => (int) $version->legal_rule_id,
            'country_pack_version_id' => (int) $version->country_pack_version_id,
            'version_label' => $version->version_label,
            'provenance' => $version->provenance,
            'expression_digest' => $version->expression_digest,
        ], $request->user());

        return $version;
    }

    /**
     * What a version says, whether it is written or corrected. A rule with no condition reads
     * nothing, so the list of what it reads may be empty and has to be sent.
     *
     * @return array<string, list<string>>
     */
    private static function written(): array
    {
        return [
            'version_label' => ['required', 'string', 'max:64'],
            'expression' => ['required', 'array'],
            'inputs' => ['present', 'array'],
            'outcome' => ['sometimes', 'array'],
            'cases' => ['sometimes', 'array'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'review_note' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * Correct a version while it is a draft. It goes back to being unread: whoever reviewed it read
     * other words, and an approval asked for earlier no longer matches.
     */
    public function reviseVersion(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate(self::written());
        [$revised, $problems] = $this->registry->reviseVersion($row, $data);

        if ($revised === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule_version.revised', $revised, array_keys($data), [
            'version_label' => $revised->version_label,
            'expression_digest' => $revised->expression_digest,
        ], $request->user());

        return response()->json(['data' => $this->presentVersion($revised)]);
    }

    /** The cases a rule has to pass: what is supplied, and what should come out. */
    public function setCases(Request $request, int $pack, int $rule, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $rule, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.legal_rule_version_not_found')], 404);
        }

        $data = $request->validate(['cases' => ['present', 'array']]);
        [$kept, $problems] = $this->registry->setCases($row, $data['cases']);

        if ($kept === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.rule_version.cases_set', $kept, ['cases'], [
            'cases' => count($kept->cases ?? []),
        ], $request->user());

        return response()->json(['data' => $this->presentVersion($kept)]);
    }

    /** A rule of this pack, or null, so a mismatched pair reads as 404. */
    private function ruleOf(int $pack, int $rule): ?LegalRule
    {
        return LegalRule::query()
            ->where('country_pack_id', $pack)
            ->whereKey($rule)
            ->first();
    }

    /** A version of this rule, or null, scoped through the pack as well. */
    private function versionOf(int $pack, int $rule, int $version): ?LegalRuleVersion
    {
        if ($this->ruleOf($pack, $rule) === null) {
            return null;
        }

        return LegalRuleVersion::query()
            ->where('legal_rule_id', $rule)
            ->whereKey($version)
            ->first();
    }

    /** @return array<string, mixed> */
    private function present(LegalRule $rule): array
    {
        return [
            'id' => (int) $rule->id,
            'country_pack_id' => (int) $rule->country_pack_id,
            'key' => $rule->key,
            // Null means this rule is its own obligation, which is what every rule meant before
            // §15's merge existed. A shared one says a curator has decided two rules ask for the
            // same filing — never a similarity score, never a model (§15, §35).
            'obligation_identity' => $rule->obligation_identity,
            'kind' => $rule->kind,
            'title' => $rule->title,
            'title_ar' => $rule->title_ar,
            'notes' => $rule->notes,
            'versions_count' => (int) ($rule->versions_count ?? 0),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $trust  worked out once by a caller listing many
     * @return array<string, mixed>
     */
    private function presentVersion(LegalRuleVersion $version, bool $withCitations = false, ?array $trust = null): array
    {
        $presented = [
            'id' => (int) $version->id,
            'legal_rule_id' => (int) $version->legal_rule_id,
            'country_pack_version_id' => (int) $version->country_pack_version_id,
            'version_label' => $version->version_label,
            'status' => $version->status,
            'expression' => $version->expression,
            'expression_digest' => $version->expression_digest,
            'inputs' => $version->inputs,
            'outcome' => $version->outcome,
            // The legal clock.
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            // The system clock, named so no client confuses the two.
            'recorded_at' => $version->recorded_at?->toIso8601String(),
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            // Who wrote it, and whether anybody has signed for it. §1: an AI interpretation must stay
            // distinguishable from a verified fact at every point a reader sees it.
            'provenance' => $version->provenance,
            'is_proposal' => $version->isProposal(),
            'confidence' => $version->confidence === null ? null : (string) $version->confidence,
            'review_note' => $version->reviewNote(),
            'approval_id' => $version->approval_id === null ? null : (int) $version->approval_id,
            'supersedes_id' => $version->supersedes_id === null ? null : (int) $version->supersedes_id,
            'superseded_by_id' => $version->superseded_by_id === null ? null : (int) $version->superseded_by_id,
            'is_active' => $version->isActive(),
            'is_readable' => $version->isReadable(),
            'is_frozen' => $version->isFrozen(),
            // A stored expression whose digest stopped matching is a corruption report, and a reader
            // deciding whether to trust a figure needs to see it rather than have it quietly repaired.
            'digest_matches' => $version->digestMatches(),
            // How far the texts it quotes were checked, and whether one is overdue or has changed.
            'trust' => ($trust ?? RuleProvenance::of([(int) $version->id]))[(int) $version->id] ?? null,
        ];

        if ($withCitations && $version->relationLoaded('citations')) {
            $presented['citations'] = $version->citations
                ->map(static fn ($citation): array => [
                    'legal_source_version_id' => (int) $citation->legal_source_version_id,
                    'article_note' => $citation->article(),
                ])
                ->all();
        }

        return $presented;
    }
}

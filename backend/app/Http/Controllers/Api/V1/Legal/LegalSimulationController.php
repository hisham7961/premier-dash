<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioLibrary;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\LegalScenarioVersion;
use App\Domain\Legal\Simulation\ScenarioOutcome;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Models\Currency;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §20's legal and tax simulator on the wire — V4 R20.1, R20.2, R20.3, R20.17, R20.25, R20.27.
 *
 * ## This is where the two modules meet, and it is the only place they may
 *
 * `ARCHITECTURE.md` §2 gives `Legal` a dependency on `Access`, `Approvals` and `Money`, and gives
 * `Intelligence` no dependency on `Legal`. Neither direction is open, which looks at first like a
 * problem for a requirement that asks for one simulator rather than two.
 *
 * It is not, because `ModuleBoundaryTest` reads `app/Domain` and a controller is not in it — and
 * that is not a loophole but the existing design: `AnalyticsRequest::metricContext()` has composed a
 * company scope with an analytics engine since V3, and this composes a legal supposition with the
 * what-if engine the same way. The engine stays the only thing that computes a simulated figure
 * (R20.1's *"no second simulator class"*), the legal module stays the only thing that reads a rule,
 * and the two meet in one method of one controller where the join is visible.
 *
 * What that costs is one honest piece of plumbing: for a `sales_growth` scenario this reads the
 * simulated revenue out of the engine's answer and hands it to `ScenarioOutcome` as a decimal string
 * and a currency. The legal module does not learn what a lever is, and the engine does not learn
 * what a jurisdiction is.
 *
 * ## Two permissions, not one, and a withheld figure rather than a closed door
 *
 * The route sits under `legal.view`, because this is a page of the Legal & Compliance Center and §3
 * allows one legal entry and no second workspace. The **measured** revenue a `sales_growth` scenario
 * starts from is a finance figure, so that half additionally needs `finance.view`.
 *
 * A reader holding `legal.view` alone therefore gets the legal half — which limits are in force,
 * what a crossing would require, what it might cost — with the supposed figure withheld by name.
 * That is `ThresholdPosition`'s own behaviour on the measured screen, and it leaks nothing: the
 * limits are public legal knowledge and the business's own turnover is not.
 *
 * ## Nothing here writes outside the scenario
 *
 * Running a simulation writes `last_run_at` and the pinned rule versions, and nothing else. There is
 * no path from this controller to an obligation, a registration, a filing or the Odoo mirror —
 * `SimulationBoundaryTest` asserts the absence rather than this docblock claiming it.
 */
final class LegalSimulationController extends Controller
{
    public function __construct(
        private readonly LegalScenarioLibrary $library,
        private readonly ScenarioOutcome $outcomes,
        private readonly LawfulPlanning $planning,
        private readonly SimulationGuard $guard,
        private readonly SimulationEngine $engine,
    ) {}

    /**
     * The vocabulary a client needs before it can render a scenario form — R20.2.
     *
     * The twelve types with `modelled` and a reason beside each that is not, the inputs each
     * modelled one takes, and the catalogue version a new scenario will be stamped with. A
     * catalogue rather than anybody's data, so it costs `legal.view` alone.
     */
    public function types(): JsonResponse
    {
        return response()->json([
            'data' => LegalScenarioType::catalogue(),
            'meta' => [
                'modelled' => LegalScenarioType::MODELLED,
                'fields' => LegalScenarioDefinition::FIELDS,
                'groups' => LegalScenarioType::GROUPS,
                'planning_statuses' => LegalScenarioLibrary::STATUSES,
                'definition_version' => LegalScenarioVersion::CURRENT,
                'basis' => SimulatedBasis::legal(),
                'basis_ar' => SimulatedBasis::legalAr(),
                'note' => 'Nine of the twelve are declared and not modelled. Each says which missing '
                    .'input stops it, and a request naming one is refused by name rather than '
                    .'answered with empty blocks.',
                'note_ar' => 'تسعةٌ من الاثني عشر معلنة وغير مُنمذَجة. ويذكر كلٌّ منها المُدخَل '
                    .'الناقص الذي يمنعه، ويُرفض الطلب الذي يسمّي أحدها بالاسم بدلاً من أن يُجاب '
                    .'بكتلٍ فارغة.',
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $reader = $this->user($request);

        $scenarios = WhatIfScenario::query()
            ->with(['user:id,name'])
            ->whereNotNull('legal_scenario_type')
            ->where(fn ($query) => $query->where('user_id', $reader->id)->orWhere('shared', true))
            ->orderByRaw('(user_id = ?) desc', [$reader->id])
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'data' => $scenarios->map(fn (WhatIfScenario $s): array => $this->library->present($s, $reader))->all(),
            'meta' => [
                'count' => $scenarios->count(),
                'note' => 'A scenario holds the question and no figures: the answer is recomputed '
                    .'from the rule versions in force every time it is opened, and a scenario whose '
                    .'rules have been withdrawn refuses rather than answering under the new ones.',
                'note_ar' => 'يحمل السيناريو السؤال ولا يحمل أرقاماً: ويُعاد احتساب الجواب من نسخ '
                    .'القواعد النافذة في كل مرة يُفتح فيها، والسيناريو الذي سُحبت قواعده يرفض بدل '
                    .'أن يُجيب بموجب الجديدة.',
            ],
        ]);
    }

    public function show(Request $request, int $scenario): JsonResponse
    {
        return response()->json([
            'data' => $this->library->present($this->readable($request, $scenario), $this->user($request)),
        ]);
    }

    /**
     * Save a legal scenario, refusing an unlawful one before it is stored — R20.23, R20.25.
     *
     * The guard runs before the write rather than on the answer, because a refusal recorded against
     * a stored scenario is a refusal with a row somebody can later edit the name of. Nothing is
     * written when a request is refused.
     */
    public function store(AnalyticsRequest $request, AuditLogger $audit): JsonResponse
    {
        $author = $this->user($request);
        $payload = $this->payload($request);

        $verdict = $this->guard->guard([
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
        ], $author);

        if (! $verdict['permitted']) {
            return response()->json([
                'error' => 'refused',
                'message' => $verdict['refusals'][0]['en'],
                'message_ar' => $verdict['refusals'][0]['ar'],
                'refusals' => $verdict['refusals'],
                'is_certified_lawful' => false,
            ], 422);
        }

        $legal = LegalScenarioDefinition::of($payload['scenario_type'], $payload['legal_definition']);

        [$saved, $problems] = $this->library->save(
            $author,
            $payload['name'],
            $payload['description'] ?? null,
            (bool) ($payload['shared'] ?? false),
            $this->financialDefinition($request, $payload)->toArray(),
            $legal,
            isset($payload['legal_entity_id']) ? (int) $payload['legal_entity_id'] : null,
        );

        if ($saved === null) {
            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,
                'refusal' => LegalScenarioType::declared($payload['scenario_type'])
                    ? LegalScenarioType::refusal($payload['scenario_type'])
                    : null,
            ], 422);
        }

        $audit->log('legal.scenario.saved', $saved, context: ['scenario_type' => $payload['scenario_type']]);

        return response()->json(['data' => $this->library->present($saved, $author)], 201);
    }

    /**
     * The scenario's answer — R20.3, R20.14, R20.18, R20.19, R20.20, R20.22.
     *
     * Its own route, like §19's comparison, because computing it reads every pack, every rule
     * version in force and every source behind them for each jurisdiction named: a list that
     * computed each row's answer would do that work for scenarios nobody opened.
     */
    public function outcome(AnalyticsRequest $request, int $scenario): JsonResponse
    {
        $reader = $this->user($request);
        $row = $this->readable($request, $scenario);
        $replay = $this->library->replay($row);

        if (! $replay['runnable']) {
            /*
             * 422 and the reasons, not a partial answer. A scenario whose pinned rule has been
             * withdrawn is the case this refusal exists for: recomputing it under the successor
             * would answer a different question under the same heading, and the owner would read
             * the difference as a change in their own business.
             */
            return response()->json([
                'error' => 'unprocessable',
                'message' => 'This scenario cannot be answered as it stands.',
                'message_ar' => 'لا يمكن الإجابة عن هذا السيناريو بحالته هذه.',
                'problems' => $replay['problems'],
                'data' => ['scenario' => $this->library->present($row, $reader)],
            ], 422);
        }

        $definition = $replay['definition'];
        [$supposedTurnover, $currency, $financial] = $this->supposedTurnover($request, $row, $definition);

        $outcome = $this->outcomes->for($definition, $supposedTurnover, $currency);
        $planning = $this->planning->for($definition);

        /*
         * Pin what the answer rested on — the rules the outcome read and the rules the planning
         * options came from. Both, because an option withdrawn is as much a change to the answer as
         * a threshold withdrawn, and a reader who acted on a relief needs to be told when the rule
         * granting it stops being in force.
         */
        $this->library->recordRun($row, [...$outcome['rule_versions'], ...$planning['rule_versions']]);

        unset($outcome['rule_versions'], $planning['rule_versions']);

        return response()->json([
            'data' => [
                ...$outcome,
                'optimization' => $planning,
                'financial' => $financial,
            ],
            'meta' => [
                'scenario' => $this->library->present($row->fresh(['user:id,name']) ?? $row, $reader),
                'is_a_decided_outcome' => false,
                'is_a_compliance_status' => false,
            ],
        ]);
    }

    /**
     * Put a scenario up for adoption as the plan — R20.25.
     *
     * The decision itself is made through the shared approval surface, not here: §2 forbids a
     * legal-only workflow engine beside the shared one, and an approval decided on its own
     * controller is how a second one starts.
     */
    public function requestApproval(Request $request, int $scenario): JsonResponse
    {
        $row = $this->readable($request, $scenario);
        $author = $this->user($request);

        [$approval, $problems] = $this->library->requestApproval($row, $author);

        if ($approval === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return response()->json(['data' => [
            'approval_id' => (int) $approval->id,
            'operation' => (string) $approval->operation,
            'payload_digest' => (string) $approval->payload_digest,
            'note' => 'Approving this records that somebody adopted the plan. It is not a finding '
                .'that the law agrees with it, and an approved planning scenario enters no '
                .'compliance count.',
            'note_ar' => 'اعتماد هذا يسجّل أن شخصاً تبنّى الخطة. وليس إثباتاً بأن القانون يوافق '
                .'عليها، ولا يدخل سيناريو التخطيط المعتمَد في أي عدّ للامتثال.',
        ]], 201);
    }

    /**
     * The supposed turnover a threshold is compared against, and where it came from.
     *
     * Three cases, and each is a different answer rather than a different code path:
     *
     * - A `threshold_crossing` scenario states its own figure. Nothing financial is read.
     * - A `sales_growth` scenario takes it from the engine's simulated revenue — this is the join,
     *   and it is a decimal string and a currency code crossing the boundary, nothing more.
     * - A reader without `finance.view` gets neither, and the figure is withheld by name with the
     *   grant that would open it. Not zero, and not a closed door: the limits are public legal
     *   knowledge, so the legal half of the answer is still worth opening.
     *
     * @return array{0: string|null, 1: string|null, 2: array<string, mixed>|null}
     */
    private function supposedTurnover(
        AnalyticsRequest $request,
        WhatIfScenario $row,
        LegalScenarioDefinition $definition,
    ): array {
        if ($definition->type !== LegalScenarioType::SALES_GROWTH) {
            return [$definition->decimal('supposed_turnover'), $definition->inputs['currency'] ?? null, null];
        }

        if (! $this->user($request)->hasPermission(Permissions::FINANCE_VIEW)) {
            return [null, null, [
                'revenue' => Metric::unavailable(
                    Unavailable::NOT_PERMITTED,
                    'The simulated revenue this scenario starts from needs the finance.view '
                        .'permission. The limits below are public legal knowledge and are shown.',
                    ['permission' => Permissions::FINANCE_VIEW],
                    'الإيراد المحاكى الذي ينطلق منه هذا السيناريو يتطلب صلاحية finance.view. أما '
                        .'الحدود أدناه فمعرفة قانونية عامة وتُعرض.',
                ),
            ]];
        }

        $financialDefinition = ScenarioDefinition::fromRow((array) $row->definition);

        if (! $financialDefinition->isRunnable()) {
            return [null, null, [
                'revenue' => Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'The financial half of this scenario was saved in a shape this platform no '
                        .'longer runs, so there is no simulated revenue to compare against a limit.',
                    ['problems' => array_column($financialDefinition->problems, 'code')],
                    'حُفظ الشق المالي لهذا السيناريو بصيغة لم تعد المنصّة تشغّلها، فلا إيراد محاكى '
                        .'يُقارَن بحدّ.',
                ),
            ]];
        }

        $context = $request->metricContext()
            ->withRange($financialDefinition->dateRange())
            ->withCurrency($financialDefinition->currency ?? $request->metricContext()->reportingCurrency);

        $simulation = $this->engine->run($context, $financialDefinition->assumptions);

        /** @var Metric $revenue */
        $revenue = $simulation['scenario']['revenue'];
        $money = $revenue->money();

        return [
            // `toDecimalString()` and not the rounded response string: this figure is going into a
            // comparison, and rounding a figure before comparing it with a statutory limit is how a
            // business comes to be reported over a limit it is a fraction under.
            $money?->toDecimalString(),
            $money?->currency,
            $simulation,
        ];
    }

    /**
     * The V3 half of the row, built by the engine's own reader.
     *
     * A `sales_growth` scenario carries real lever assumptions. The other modelled types carry one
     * assumption holding sales volume where it is — `sales_volume` at nought — because
     * `ScenarioDefinition` refuses a definition that supposes nothing, and a legal scenario still
     * lives on the row the financial engine owns.
     */
    private function financialDefinition(AnalyticsRequest $request, array $payload): ScenarioDefinition
    {
        $assumptions = [];

        foreach ($payload['assumptions'] ?? [] as $assumption) {
            $assumptions[] = Assumption::of((string) $assumption['lever'], (string) $assumption['change_percent']);
        }

        if ($assumptions === []) {
            $assumptions[] = Assumption::of(Lever::SALES_VOLUME, '0');
        }

        return ScenarioDefinition::of(
            $assumptions,
            $request->filled('range') && $request->input('range') === 'custom'
                ? ['start' => (string) $request->input('start'), 'end' => (string) $request->input('end')]
                : ['preset' => (string) $request->input('range', ScenarioDefinition::DEFAULT_PRESET)],
            $request->filled('currency') ? strtoupper((string) $request->input('currency')) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer', 'min:1'],

            /*
             * Not validated against the modelled list here. `LegalScenarioLibrary` refuses an
             * unmodelled type by name and says what is missing, and an `in:` rule would answer "the
             * selected scenario type is invalid" for a type this platform declares and explains at
             * length — which is exactly the refusal R20.2 asks not to give.
             */
            'scenario_type' => ['required', 'string', 'max:48'],

            'legal_definition' => ['required', 'array'],
            'legal_definition.as_of' => ['required', 'date_format:Y-m-d'],
            'legal_definition.jurisdiction_ids' => ['required', 'array', 'min:1'],
            'legal_definition.jurisdiction_ids.*' => ['integer', 'min:1'],
            'legal_definition.currency' => ['sometimes', ...Currency::codeRules()],
            // Bounded to four decimal places and three digits before them, as the V3 boundary bounds
            // a lever: below this point there is no float in the arithmetic at all.
            'legal_definition.supposed_turnover' => ['sometimes', 'numeric', 'min:0', 'decimal:0,4'],
            'legal_definition.distribution_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,4'],

            'assumptions' => ['sometimes', 'array', 'max:13'],
            'assumptions.*.lever' => ['required_with:assumptions', 'string'],
            'assumptions.*.change_percent' => ['required_with:assumptions', 'numeric', 'decimal:0,4'],
        ]);
    }

    /**
     * The scenario, or a 404.
     *
     * 404 and not 403, because a 403 would confirm that a scenario the reader may not open exists —
     * and the thing it would confirm is that somebody in this business is thinking about moving
     * revenue, distributing profits or crossing a registration limit.
     */
    private function readable(Request $request, int $id): WhatIfScenario
    {
        $scenario = WhatIfScenario::query()
            ->with(['user:id,name'])
            ->whereNotNull('legal_scenario_type')
            ->whereKey($id)
            ->first();

        abort_unless(
            $scenario instanceof WhatIfScenario && $scenario->isVisibleTo($this->user($request)),
            404,
        );

        return $scenario;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

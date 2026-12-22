<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Legal\NamedPlaces;
use App\Domain\Legal\Simulation\ChargeBasis;
use App\Domain\Legal\Simulation\GoverningRules;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioLibrary;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\LegalScenarioVersion;
use App\Domain\Legal\Simulation\RecordedRules;
use App\Domain\Legal\Simulation\ScenarioEntries;
use App\Domain\Legal\Simulation\ScenarioHeadline;
use App\Domain\Legal\Simulation\ScenarioInput;
use App\Domain\Legal\Simulation\ScenarioProblems;
use App\Domain\Legal\Simulation\ScenarioRecord;
use App\Domain\Legal\Simulation\ScenarioRuns;
use App\Domain\Legal\Simulation\ScenariosSideBySide;
use App\Domain\Legal\Simulation\ScenarioVocabulary;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Support\LegalSimulation;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The tax and compliance simulator on the wire.
 *
 * A legal scenario is a row of the table the finance simulator already keeps, opened here where its
 * legal half can be read. {@see LegalSimulation} joins the engine that works out figures with the
 * module that reads approved rules; this asks it, records what the answer rested on, and nothing
 * else.
 *
 * ## Three permissions, and a withheld figure rather than a closed door
 *
 * What a jurisdiction requires is public and costs `legal.view`. What this business sold is a
 * finance figure. What a plan would cost, withhold or expose it to is the modelled exposure. A reader
 * without one of the last two gets the rest of the answer with that figure withheld by name.
 *
 * ## What running one writes
 *
 * When it ran, which rule versions it read, and the runner's own record of it. There is no path from
 * here to an obligation, a registration, a filing or the Odoo mirror, and `SimulationBoundaryTest`
 * holds the module to that.
 */
final class LegalSimulationController extends Controller
{
    public function __construct(
        private readonly LegalScenarioLibrary $library,
        private readonly LegalSimulation $simulation,
        private readonly SimulationGuard $guard,
        private readonly ScenarioRuns $runs = new ScenarioRuns,
        private readonly ScenarioVocabulary $vocabulary = new ScenarioVocabulary,
    ) {}

    /**
     * What a client needs before it can draw a scenario's form.
     *
     * The types and what each is about, the inputs each takes with a name and a sentence for each,
     * and the words an answer groups its lines by. Nobody's data.
     */
    public function types(): JsonResponse
    {
        return response()->json([
            'data' => LegalScenarioType::catalogue(),
            'meta' => [
                'modelled' => LegalScenarioType::MODELLED,
                'fields' => LegalScenarioDefinition::FIELDS,
                'common_fields' => LegalScenarioDefinition::COMMON,
                'field_labels' => ScenarioInput::labels(),
                'groups' => LegalScenarioType::GROUPS,
                'categories' => ScenarioEntries::categories(),
                'charged_on' => ChargeBasis::labels(),
                'planning_statuses' => LegalScenarioLibrary::STATUSES,
                'comparison_limit' => ScenariosSideBySide::LIMIT,
                'definition_version' => LegalScenarioVersion::CURRENT,
                'basis' => SimulatedBasis::legal(),
                'basis_ar' => SimulatedBasis::legalAr(),
                'note' => 'Every type is answered from approved rules. Where no approved rule covers a '
                    .'place, the answer says that it is unknown.',
                'note_ar' => 'يُجاب عن كل نوع من قواعد معتمدة. وحيث لا تشمل مكاناً قاعدة معتمدة، يقول '
                    .'الجواب إن ذلك غير معروف.',
            ],
        ]);
    }

    /** The codes the approved rules of these places use on this date, for a form to offer. */
    public function vocabulary(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'as_of' => ['required', 'date_format:Y-m-d'],
            'jurisdiction_ids' => ['required', 'array', 'min:1', 'max:10'],
            'jurisdiction_ids.*' => ['integer', 'min:1'],
        ]);

        return response()->json([
            'data' => $this->vocabulary->for(array_map(intval(...), $asked['jurisdiction_ids']), $asked['as_of']),
            'meta' => [
                'as_of' => $asked['as_of'],
                'note' => 'Only the codes an approved rule names. A code that is not here may still be typed, and the answer will say no rule names it.',
                'note_ar' => 'الرموز التي تسمّيها قاعدة معتمدة فقط. ويمكن كتابة رمز ليس هنا، وسيقول الجواب إن لا قاعدة تسمّيه.',
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $reader = $this->user($request);

        $scenarios = WhatIfScenario::query()
            ->with(['user:id,name', 'planningApproval.decider:id,name', 'legalEntity:id,name,name_ar'])
            ->whereNotNull('legal_scenario_type')
            ->where(fn ($query) => $query->where('user_id', $reader->id)->orWhere('shared', true))
            ->orderByRaw('(user_id = ?) desc', [$reader->id])
            ->orderByDesc('updated_at')
            ->get();

        $places = NamedPlaces::of($scenarios
            ->flatMap(static fn (WhatIfScenario $s): array => array_map(intval(...), $s->legal_definition['jurisdiction_ids'] ?? []))
            ->unique()->values()->all());

        return response()->json([
            'data' => $scenarios->map(fn (WhatIfScenario $s): array => $this->library->present($s, $reader, $places))->all(),
            'meta' => [
                'count' => $scenarios->count(),
                'note' => 'A scenario holds the question and no figures: the answer is worked out again '
                    .'from the rule versions in force every time it is opened, and a scenario whose '
                    .'rules have changed says so rather than answering under the new ones.',
                'note_ar' => 'يحمل السيناريو السؤال ولا يحمل أرقاماً: ويُحتسب الجواب من جديد من نسخ '
                    .'القواعد النافذة في كل مرة يُفتح فيها، والسيناريو الذي تغيّرت قواعده يقول ذلك بدل '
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
     * Save a scenario, refusing an unlawful one before it is stored.
     *
     * The guard runs before the write and over every word the author typed. A refusal recorded
     * against a stored scenario would be a refusal with a row somebody can later edit the name of.
     */
    public function store(AnalyticsRequest $request, AuditLogger $audit): JsonResponse
    {
        $author = $this->user($request);
        $payload = $this->payload($request);
        $legal = LegalScenarioDefinition::of($payload['scenario_type'], (array) $request->input('legal_definition'));

        $verdict = $this->guard->guard([
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            ...$legal->typedText(),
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

        $financial = $this->financialDefinition($request, $payload)->toArray();
        $problems = $this->supposedBadly($payload, $financial);

        [$saved, $refused] = $problems !== [] ? [null, []] : $this->library->save(
            $author,
            $payload['name'],
            $payload['description'] ?? null,
            (bool) ($payload['shared'] ?? false),
            $financial,
            $legal,
            isset($payload['legal_entity_id']) ? (int) $payload['legal_entity_id'] : null,
            (bool) ($payload['is_new'] ?? false),
        );

        if ($saved === null) {
            $problems = [...$problems, ...$refused];

            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,

                // The sentences, for a form to put beside the field each is about.
                'details' => ScenarioProblems::explain($problems, [...$legal->problems, ...$legal->missingJurisdictions()]),
                'refusal' => LegalScenarioType::refusal($payload['scenario_type']),
            ], 422);
        }

        $audit->log('legal.scenario.saved', $saved, context: ['scenario_type' => $payload['scenario_type']]);

        return response()->json(['data' => $this->library->present($saved, $author)], 201);
    }

    public function destroy(Request $request, int $scenario): JsonResponse
    {
        abort_unless($this->library->forget($this->readable($request, $scenario), $this->user($request)), 403);

        return response()->json(['data' => ['id' => $scenario, 'removed' => true]]);
    }

    /**
     * The scenario's answer.
     *
     * Its own route, because working it out reads every rule in force for each place named, and a
     * list that did that for each of its rows would do it for scenarios nobody opened.
     */
    public function outcome(AnalyticsRequest $request, int $scenario): JsonResponse
    {
        $reader = $this->user($request);
        $row = $this->readable($request, $scenario);
        $replay = $this->library->replay($row);

        if (! $replay['runnable']) {
            /*
             * 422 and the reasons, not a partial answer. Working it out under a successor rule would
             * answer a different question under the same heading, and the owner would read the
             * difference as a change in their own business.
             */
            return response()->json([
                'error' => 'unprocessable',
                'message' => 'This scenario cannot be answered as it stands.',
                'message_ar' => 'لا يمكن الإجابة عن هذا السيناريو بحالته هذه.',
                'problems' => $replay['problems'],
                'data' => ['scenario' => $this->library->present($row, $reader)],
            ], 422);
        }

        $worked = $this->work($request, $row, $replay['definition']);

        if ($worked === null) {
            return $this->outOfReach($row, $reader);
        }

        $this->library->recordRun($row, $worked['versions']);
        $run = $this->runs->keep($row, $reader, $worked['rules']->kept(), $worked['versions'], $worked['record']->all(), $worked['answer']);

        return response()->json([
            'data' => ['headline' => ScenarioHeadline::of($worked['answer']), ...$worked['answer']],
            'meta' => [
                'scenario' => $this->library->present($row->fresh(['user:id,name', 'planningApproval.decider:id,name']) ?? $row, $reader),
                'run' => $this->runs->present($run),
                'is_a_decided_outcome' => false,
                'is_a_compliance_status' => false,
            ],
        ]);
    }

    /**
     * Several scenarios beside each other. Nothing is ranked.
     */
    public function compare(AnalyticsRequest $request): JsonResponse
    {
        $asked = $request->validate([
            'ids' => ['required', 'array', 'min:2', 'max:'.ScenariosSideBySide::LIMIT],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        $reader = $this->user($request);
        $columns = [];

        foreach (array_map(intval(...), $asked['ids']) as $id) {
            $row = $this->readable($request, $id);
            $replay = $this->library->replay($row);
            $worked = $replay['runnable'] ? $this->work($request, $row, $replay['definition']) : null;

            $columns[] = ['scenario' => $this->library->present($row, $reader), 'answer' => $worked['answer'] ?? null];
        }

        return response()->json(['data' => ScenariosSideBySide::of($columns)]);
    }

    /** What this reader's own runs of a scenario rested on. */
    public function runs(Request $request, int $scenario): JsonResponse
    {
        $row = $this->readable($request, $scenario);

        return response()->json([
            'data' => $this->runs->of($row, $this->user($request))->map($this->runs->present(...))->all(),
            'meta' => [
                'note' => 'Your own runs only. A run keeps the figures you were allowed to see, so nobody else is shown it.',
                'note_ar' => 'مرات تشغيلك أنت فقط. يحتفظ التشغيل بالأرقام التي يحقّ لك الاطلاع عليها، فلا يُعرض على غيرك.',
            ],
        ]);
    }

    /**
     * Work a past run out again from what it kept, and say whether it comes to the same answer.
     */
    public function reproduce(AnalyticsRequest $request, int $scenario, int $run): JsonResponse
    {
        $reader = $this->user($request);
        $row = $this->readable($request, $scenario);
        $kept = $this->runs->find($row, $run, $reader);

        abort_if($kept === null, 404);

        $problems = $this->runs->problemsWith($kept, $reader);

        if ($problems !== []) {
            return response()->json([
                'error' => 'unprocessable',
                'message' => 'This run cannot be worked out again.',
                'message_ar' => 'لا يمكن احتساب هذا التشغيل من جديد.',
                'problems' => $problems,
                'data' => ['run' => $this->runs->present($kept)],
            ], 422);
        }

        $question = $kept->question;
        $entityId = $question['legal_entity_id'] ?? null;
        $record = ScenarioRecord::of($kept->readings);

        $worked = $this->simulation->answer(
            LegalScenarioDefinition::fromRow($question['scenario_type'], (int) $question['legal_definition_version'], $question['legal_definition']),
            ScenarioDefinition::fromRow($question['definition']),
            $entityId === null ? null : LegalEntity::query()->find((int) $entityId),
            $reader,
            $request->metricContext(),
            new RecordedRules($kept->rules),
            $record,
        );

        return response()->json([
            'data' => ['headline' => ScenarioHeadline::of($worked['answer']), ...$worked['answer']],
            'meta' => [
                'run' => $this->runs->present($kept),
                // The question may have been changed since, to be about somewhere else.
                'places' => array_values(NamedPlaces::of(array_map(intval(...), $question['legal_definition']['jurisdiction_ids'] ?? []))),
                'reproduced_exactly' => $record->strayed() === []
                    && hash_equals($kept->answer_digest, ScenarioRuns::digestOf($worked['answer'])),
                'is_a_decided_outcome' => false,
                'is_a_compliance_status' => false,
            ],
        ]);
    }

    /**
     * Put a scenario up for adoption as the plan.
     *
     * The decision is made where every other approval is decided, and never here.
     */
    public function requestApproval(Request $request, int $scenario): JsonResponse
    {
        $row = $this->readable($request, $scenario);
        $author = $this->user($request);

        [$approval, $problems] = $this->library->requestApproval($row, $author);

        if ($approval === null) {
            return $this->refused($problems, $this->library->replay($row)['problems']);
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

    /** Mark an approved scenario as the plan, spending the approval that says so. */
    public function adopt(Request $request, int $scenario): JsonResponse
    {
        $row = $this->readable($request, $scenario);
        $asked = $request->validate(['approval_id' => ['required', 'integer', 'min:1']]);

        [$adopted, $problems] = $this->library->approvePlanning($row, $this->user($request), (int) $asked['approval_id']);

        if ($adopted === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->library->present($adopted, $this->user($request))]);
    }

    /**
     * @return array{answer: array<string, mixed>, versions: list<LegalRuleVersion>, rules: GoverningRules, record: ScenarioRecord}|null null where the scenario is about an entity this reader may not see
     */
    private function work(AnalyticsRequest $request, WhatIfScenario $row, LegalScenarioDefinition $definition): ?array
    {
        $entity = $row->legal_entity_id === null ? null : LegalEntity::query()->find((int) $row->legal_entity_id);

        if ($row->legal_entity_id !== null && $entity === null) {
            return null;
        }

        return $this->simulation->answer(
            $definition,
            ScenarioDefinition::fromRow((array) $row->definition),
            $entity,
            $this->user($request),
            $request->metricContext(),
        );
    }

    /**
     * A shared scenario about an entity that is not in the reader's scope.
     *
     * The question was shared, so its title is theirs to read. The entity was not, and answering
     * from another one's record would answer a different question.
     */
    private function outOfReach(WhatIfScenario $row, User $reader): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'message' => 'This scenario is about a legal entity that is not among the companies you are viewing.',
            'message_ar' => 'هذا السيناريو عن كيان قانوني ليس ضمن الشركات التي تعرضها الآن.',
            'problems' => [[
                'code' => 'the_entity_of_this_scenario_is_out_of_reach',
                'en' => 'The question can be read by anybody it was shared with. Answering it needs the entity it is about: choose its company, if you may see it.',
                'ar' => 'يستطيع قراءة السؤال كلُّ من شُورك معه. أما الإجابة عنه فتحتاج إلى الكيان الذي يخصّه: اختر شركته إن كان يحقّ لك الاطلاع عليها.',
            ]],
            'data' => ['scenario' => $this->library->present($row, $reader)],
        ], 422);
    }

    /**
     * @param  list<string>  $problems
     * @param  list<array{code: string, en: string, ar: string}>  $said
     */
    private function refused(array $problems, array $said = []): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => ScenarioProblems::explain($problems, $said),
        ], 422);
    }

    /**
     * What is wrong with the finance half of a scenario about sales, asked before it is stored.
     *
     * The engine refuses these when it reads a row back. A question that can never be answered is
     * refused while its author is still looking at it.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $financial
     * @return list<string>
     */
    private function supposedBadly(array $payload, array $financial): array
    {
        if ($payload['scenario_type'] !== LegalScenarioType::SALES_GROWTH) {
            return [];
        }

        return ($payload['assumptions'] ?? []) === []
            ? ['supposes_nothing']
            : array_column(ScenarioDefinition::fromRow($financial)->problems, 'code');
    }

    /**
     * The finance half of the row, built by the engine's own reader.
     *
     * A scenario about sales carries real assumptions. The others carry one that holds sales volume
     * where it is, because a finance definition that supposes nothing is refused, and a legal
     * scenario still lives on the row the finance engine owns.
     *
     * @param  array<string, mixed>  $payload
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
     * What surrounds the legal definition. The definition itself is read by the class that owns its
     * shape, which names each problem in both languages.
     *
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],

            // A name is one slot, so saving under it again changes that scenario. A form writing a new
            // one says so, and is told when the name is taken.
            'is_new' => ['sometimes', 'boolean'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer', 'min:1'],

            // Any word. The library refuses one it does not know by name, where an `in:` rule would
            // say only that the choice is invalid.
            'scenario_type' => ['required', 'string', 'max:48'],

            'legal_definition' => ['required', 'array', 'max:40'],

            'assumptions' => ['sometimes', 'array', 'max:13'],
            'assumptions.*.lever' => ['required_with:assumptions', 'string', 'in:'.implode(',', Lever::MODELLED), 'distinct'],
            'assumptions.*.change_percent' => ['required_with:assumptions', 'numeric', 'between:-'.Lever::LIMIT.','.Lever::LIMIT, 'decimal:0,4'],
        ]);
    }

    /**
     * The scenario, or a 404.
     *
     * 404 and not 403, because a 403 would confirm that a scenario the reader may not open exists,
     * and what it would confirm is that somebody here is thinking about moving revenue or
     * distributing profits.
     */
    private function readable(Request $request, int $id): WhatIfScenario
    {
        $scenario = $this->library->readableBy($this->user($request), $id);

        abort_if($scenario === null, 404);

        return $scenario;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

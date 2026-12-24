<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\NamedPlaces;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of a scenario's legal half — V4 R20.1, R20.17, R20.25, R20.26.
 *
 * ## It writes columns on the row V3 already has, and no table of its own
 *
 * R20.1 forbids a `legal_scenarios` table in place of `what_if_scenarios`, so a §20 scenario is a
 * V3 scenario row with its legal columns filled in. The financial half of that row — `definition`,
 * `definition_version`, `shared`, `last_run_at` — belongs to `ScenarioLibrary` (in
 * `Domain\Intelligence\WhatIf`) and is written by it. This class touches the `legal_*` columns and
 * the planning status, and takes the financial definition as an already-serialised array from the
 * caller rather than building one, because `ARCHITECTURE.md` §2 gives Legal no dependency on
 * Intelligence and this module has no business knowing what a lever is.
 *
 * The composition happens at the HTTP boundary, where `AnalyticsRequest::metricContext()` has
 * composed a company scope with an analytics engine since V3. That is the one place in this
 * codebase where two modules' vocabularies are allowed to meet, and it is where a legal supposition
 * meets a financial one.
 *
 * ## Author and sharing are V3's rules, unchanged
 *
 * A reader may run their own scenarios and any that somebody shared; only the author may redefine,
 * share or delete one. `WhatIfScenario::isVisibleTo()` and `isOwnedBy()` already say so and are not
 * restated here. What R20.26 adds is that scope is resolved **at replay** — so this class stores a
 * legal entity id as part of the question and never a figure computed under it, and a second
 * reader running a shared scenario is answered against their own entities or told they reach none.
 *
 * ## And an approved planning scenario is still not a fact
 *
 * R20.25: a saved scenario carries draft or approved-planning, decided through the shared approval
 * primitive, and *"an approved scenario confers no compliance status and enters no compliance
 * count."* There are two words and never a third. What approval records is that somebody decided
 * this is the plan — not that the law agrees with it, and not that anything has been done.
 *
 * `LegalEntity::KIND_PLANNED` sets the precedent this follows: a planned entity is excluded from
 * every compliance count, because a company that does not exist cannot be compliant or
 * non-compliant. A plan that has been approved is the same kind of thing.
 */
final class LegalScenarioLibrary
{
    public const DRAFT = 'draft';

    public const APPROVED_PLANNING = 'approved_planning';

    /** @var list<string> */
    public const STATUSES = [self::DRAFT, self::APPROVED_PLANNING];

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly PinnedRuleVersions $pins = new PinnedRuleVersions,
        private readonly PinnedTreaties $treaties = new PinnedTreaties,
    ) {}

    /**
     * Save a legal scenario. It holds the question and no answer.
     *
     * The financial definition arrives already serialised, from the engine that owns it. A name is
     * a slot, as it is for a V3 scenario: saving again under a name the author has used overwrites
     * it rather than accumulating "threshold test 2".
     *
     * @param  array<string, mixed>  $financialDefinition  as the what-if engine serialises one
     * @param  bool  $isNew  the author means to write another one, so a name already used is refused
     * @return array{0: WhatIfScenario|null, 1: list<string>}
     */
    public function save(
        User $author,
        string $name,
        ?string $description,
        bool $shared,
        array $financialDefinition,
        LegalScenarioDefinition $legal,
        ?int $legalEntityId = null,
        bool $isNew = false,
    ): array {
        $problems = [];

        if (trim($name) === '') {
            $problems[] = 'missing:name';
        }

        $refusal = LegalScenarioType::refusal($legal->type);

        if ($refusal !== null) {
            // By name, never accepted and answered with empty blocks: a scenario that came back with
            // no duties because nothing models it looks exactly like one that has none.
            $problems[] = $refusal['code'].':'.$legal->type;
        }

        foreach ($legal->problems as $problem) {
            $problems[] = $problem['code'];
        }

        foreach ($legal->missingJurisdictions() as $problem) {
            $problems[] = $problem['code'];
        }

        // Every entity the scenario names, whether it is the one it is about or one side of a move.
        $named = array_filter([
            $legalEntityId,
            $legal->integer('from_legal_entity_id'),
            $legal->integer('to_legal_entity_id'),
        ]);

        if ($named !== [] && LegalEntity::query()->whereKey(array_unique($named))->count() !== count(array_unique($named))) {
            // Out of scope or absent: the same answer either way, because saying which would tell a
            // reader that an entity they may not reach exists.
            $problems[] = 'legal_entity_not_found';
        }

        $held = WhatIfScenario::query()->where('user_id', $author->id)->where('name', $name)->first(['id', 'legal_scenario_type']);

        if ($held !== null && $held->legal_scenario_type === null) {
            // The finance simulator keeps its scenarios in the same table, and a name is one slot
            // across both. Overwriting that one would lose a question asked somewhere else.
            $problems[] = 'name_is_taken_by_a_finance_scenario';
        } elseif ($held !== null && $isNew) {
            $problems[] = 'name_is_taken';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        /** @var WhatIfScenario $scenario */
        $scenario = WhatIfScenario::query()->updateOrCreate(
            ['user_id' => $author->id, 'name' => $name],
            [
                'description' => $description,
                'definition' => $financialDefinition,
                'definition_version' => WhatIfScenario::DEFINITION_VERSION,
                'shared' => $shared,
                'legal_scenario_type' => $legal->type,
                'legal_definition' => $legal->toArray(),

                // Stamped by the server. Not settable: a scenario claiming a catalogue version it
                // was not written against is one that will be replayed under rules it never saw.
                'legal_definition_version' => LegalScenarioVersion::CURRENT,
                'legal_entity_id' => $legalEntityId,
                'planning_status' => self::DRAFT,

                /*
                 * Re-saving a definition clears the pins and the approval together. Both were about
                 * the previous question: pins that survived an edit would be re-read against a
                 * supposition they never answered, and an approval that survived one would say
                 * somebody decided a plan they never saw.
                 */
                'planning_approval_id' => null,
                'pinned_rule_versions' => null,
                'pinned_treaty_versions' => null,
            ],
        );

        $this->closeWaiting($scenario, $author, 'The question was changed after this was asked.', ApprovalDigest::of($this->approvalPayload($scenario)));

        return [$scenario->fresh(['user:id,name']) ?? $scenario, []];
    }

    /**
     * Read a stored scenario's legal half back, reporting everything that would stop it running.
     *
     * Three readings, and each catches something the others cannot. The **catalogue** reading says
     * whether the type is still declared and still modelled and whether its inputs still parse. The
     * **jurisdiction** reading says whether the places it names are still held. The **pin** reading
     * says whether the rule versions its last answer rested on are still in force — which is the one
     * that matters most, and `PinnedRuleVersions` says at length why.
     *
     * @return array{definition: LegalScenarioDefinition, problems: list<array{code: string, en: string, ar: string}>, runnable: bool, pinned_rule_versions: list<int>}
     */
    public function replay(WhatIfScenario $scenario): array
    {
        $definition = LegalScenarioDefinition::fromRow(
            (string) $scenario->legal_scenario_type,
            (int) $scenario->legal_definition_version,
            is_array($scenario->legal_definition) ? $scenario->legal_definition : [],
        );

        $problems = $definition->problems;

        if ($definition->asOf !== null) {
            $problems = [
                ...$problems,
                ...$definition->missingJurisdictions(),
                ...$this->pins->problemsWith($scenario->pinned_rule_versions, $definition->asOf, $scenario->last_run_at),
                ...$this->treaties->problemsWith($scenario->pinned_treaty_versions, $definition->day()),
            ];
        }

        return [
            'definition' => $definition,
            'problems' => array_values($problems),
            'runnable' => $problems === [],
            'pinned_rule_versions' => $this->pins->readIds($scenario->pinned_rule_versions),
        ];
    }

    /**
     * Record that a run happened, and which rule versions and treaty texts it rested on.
     *
     * The pins and `last_run_at` are written in one statement, because a scenario that has run and
     * lost its pins is indistinguishable from one that never ran — and the second of those is
     * runnable while the first must not be.
     *
     * Quietly, with `saveQuietly`, as V3 records a run: opening a scenario is not an edit of it and
     * must not move `updated_at`, which is what the author's library is sorted by.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @param  array<string, mixed>  $readings  as `ScenarioRecord::all()` gives them
     */
    public function recordRun(WhatIfScenario $scenario, iterable $versions, array $readings = []): void
    {
        $scenario->forceFill([
            'last_run_at' => now(),
            'pinned_rule_versions' => $this->pins->pin($versions),
            'pinned_treaty_versions' => TreatyPosition::readIn($readings),
        ])->saveQuietly();
    }

    /**
     * Ask for a planning scenario to be approved — R20.25.
     *
     * The payload is the question, not the answer: the type, the inputs, the jurisdictions and the
     * date. A decider is approving *this plan as stated*, and §4 makes a change invalidate the
     * approval — which works because the digest is of the supposition, so editing the scenario and
     * re-saving it clears the approval rather than carrying it onto a different question.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestApproval(WhatIfScenario $scenario, User $by): array
    {
        if ($scenario->legal_scenario_type === null) {
            return [null, ['not_a_legal_scenario']];
        }

        $replay = $this->replay($scenario);

        if (! $replay['runnable']) {
            /*
             * A plan that cannot be computed is not a plan somebody may approve. Approving one
             * would record a decision about figures nobody could see.
             */
            return [null, array_map(static fn (array $p): string => $p['code'], $replay['problems'])];
        }

        return $this->approvals->request(
            ApprovalOperation::PLANNING_SCENARIO_APPROVE,
            $by,
            $this->approvalPayload($scenario),
            legalEntityId: $scenario->legal_entity_id === null ? null : (int) $scenario->legal_entity_id,
            subjectType: WhatIfScenario::class,
            subjectId: (int) $scenario->id,
        );
    }

    /**
     * Mark a scenario as an approved plan, consuming the approval that says so.
     *
     * @return array{0: WhatIfScenario|null, 1: list<string>}
     */
    public function approvePlanning(WhatIfScenario $scenario, User $by, int $approvalId): array
    {
        if ($scenario->legal_scenario_type === null) {
            return [null, ['not_a_legal_scenario']];
        }

        [$consumed, $problems] = $this->approvals->consume(
            ApprovalOperation::PLANNING_SCENARIO_APPROVE,
            $approvalId,
            $by,
            $this->approvalPayload($scenario),
            'planning_scenario:'.$scenario->id,
        );

        if ($consumed === null) {
            return [null, $problems];
        }

        DB::transaction(function () use ($scenario, $consumed): void {
            $scenario->forceFill([
                'planning_status' => self::APPROVED_PLANNING,
                'planning_approval_id' => $consumed->id,
            ])->save();
        });

        return [$scenario->fresh(['user:id,name', 'planningApproval.decider:id,name']), []];
    }

    /** A legal scenario this reader wrote or was shown, or nothing. */
    public function readableBy(User $reader, int $id): ?WhatIfScenario
    {
        $scenario = WhatIfScenario::query()
            ->with(['user:id,name', 'planningApproval.decider:id,name'])
            ->whereNotNull('legal_scenario_type')
            ->whereKey($id)
            ->first();

        return $scenario instanceof WhatIfScenario && $scenario->isVisibleTo($reader) ? $scenario : null;
    }

    /** Remove a question. Only its author may, and its runs go with it. */
    public function forget(WhatIfScenario $scenario, User $author): bool
    {
        if ($scenario->legal_scenario_type === null || ! $scenario->isOwnedBy($author)) {
            return false;
        }

        $this->closeWaiting($scenario, $author, 'The scenario was removed.');

        return (bool) $scenario->delete();
    }

    /**
     * Close a request that is still waiting on a question that has changed or gone.
     *
     * Left open, somebody would be asked to decide about a plan nobody can show them.
     */
    private function closeWaiting(WhatIfScenario $scenario, User $by, string $note, ?string $stillGood = null): void
    {
        $waiting = Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::PLANNING_SCENARIO_APPROVE)
            ->forSubject(WhatIfScenario::class, (int) $scenario->id)
            ->when($stillGood !== null, static fn ($query) => $query->where('payload_digest', '<>', $stillGood))
            ->pluck('id');

        foreach ($waiting as $id) {
            $this->approvals->supersede((int) $id, $by, $note);
        }
    }

    /**
     * Where the plan stands: asked for, decided, or adopted, and by whom.
     *
     * @return array{state: string, approval_id: int|null, decided_by: string|null, decided_at: string|null}
     */
    private function adoptionOf(WhatIfScenario $scenario): array
    {
        $none = ['state' => 'not_asked', 'approval_id' => null, 'decided_by' => null, 'decided_at' => null];

        if ($scenario->planning_status === self::APPROVED_PLANNING) {
            $approval = $scenario->planningApproval;

            return [
                'state' => 'adopted',
                'approval_id' => $approval === null ? null : (int) $approval->id,
                'decided_by' => $approval?->decider?->name,
                'decided_at' => $approval?->decided_at?->toJSON(),
            ];
        }

        $latest = Approval::query()
            ->with('decider:id,name')
            ->forOperation(ApprovalOperation::PLANNING_SCENARIO_APPROVE)
            ->forSubject(WhatIfScenario::class, (int) $scenario->id)
            ->latest('id')
            ->first();

        // An approval of an earlier wording is an approval of something else.
        if (! $latest instanceof Approval || $latest->payload_digest !== ApprovalDigest::of($this->approvalPayload($scenario))) {
            return $none;
        }

        return match (true) {
            $latest->isPending() => [...$none, 'state' => 'waiting', 'approval_id' => (int) $latest->id],
            $latest->isUsable() && $this->approvals->stillGivenBy($latest) => [
                'state' => 'approved',
                'approval_id' => (int) $latest->id,
                'decided_by' => $latest->decider?->name,
                'decided_at' => $latest->decided_at?->toJSON(),
            ],
            $latest->status === Approval::REJECTED => [
                'state' => 'rejected',
                'approval_id' => (int) $latest->id,
                'decided_by' => $latest->decider?->name,
                'decided_at' => $latest->decided_at?->toJSON(),
            ],
            default => $none,
        };
    }

    /**
     * The scenario's legal half as a reader sees it.
     *
     * `is_a_decided_outcome` is published as a literal false rather than left to be inferred from
     * the status, because R20.24 is that a simulated outcome is never presented as a decided one and
     * a client should not have to know the vocabulary to render the badge. An approved planning
     * scenario is still a supposition; what was approved is the plan, not the law.
     *
     * @param  array<int, array<string, mixed>>|null  $places  already read, by id
     * @return array<string, mixed>
     */
    public function present(WhatIfScenario $scenario, User $reader, ?array $places = null): array
    {
        $replay = $this->replay($scenario);
        $asked = $replay['definition']->jurisdictionIds;
        $places ??= NamedPlaces::of($asked);

        return [
            'id' => (int) $scenario->id,
            'name' => (string) $scenario->name,
            'description' => $scenario->description,
            'scenario_type' => (string) $scenario->legal_scenario_type,
            'scenario_type_label' => LegalScenarioType::catalogue()[(string) $scenario->legal_scenario_type]['en'] ?? null,
            'scenario_type_label_ar' => LegalScenarioType::catalogue()[(string) $scenario->legal_scenario_type]['ar'] ?? null,
            'legal_entity_id' => $scenario->legal_entity_id === null ? null : (int) $scenario->legal_entity_id,
            'legal_entity' => $scenario->legalEntity?->name,
            'legal_entity_ar' => $scenario->legalEntity?->name_ar,

            // A move is between two companies that both exist and is about neither alone. More sales
            // are those of the companies in view, where no one of them is named.
            'is_about_a_prospect' => $scenario->legal_entity_id === null
                && ! in_array($scenario->legal_scenario_type, [LegalScenarioType::RELOCATION, LegalScenarioType::SALES_GROWTH], true),

            // In the order they were asked about, each with whether anything reviewed is on file.
            'places' => array_values(array_filter(array_map(static fn (int $id): ?array => $places[$id] ?? null, $asked))),
            'shared' => (bool) $scenario->shared,
            'is_mine' => $scenario->isOwnedBy($reader),
            'may_edit' => $scenario->isOwnedBy($reader),
            'author' => $scenario->user?->name,
            'planning_status' => (string) ($scenario->planning_status ?? self::DRAFT),
            'adoption' => $this->adoptionOf($scenario),

            // Said plainly, in both languages, on every scenario. §20: a simulation is never a
            // filing, a liability or a ledger change, whoever approved the plan.
            'is_a_decided_outcome' => false,
            'is_a_compliance_status' => false,
            'planning_note' => 'An approved planning scenario is a decision about what to do, not a '
                .'statement of what the law requires and not a compliance status. It enters no '
                .'compliance count.',
            'planning_note_ar' => 'سيناريو التخطيط المعتمَد قرارٌ بما يُفعَل، لا بيانٌ بما يقتضيه '
                .'القانون ولا حالة امتثال. ولا يدخل في أي عدّ للامتثال.',

            'definition' => $replay['definition'],
            'definition_version' => (int) $scenario->legal_definition_version,

            // The financial half as it was typed, so that a form can be filled in with it again.
            'financial_definition' => is_array($scenario->definition) ? $scenario->definition : [],
            'pinned_rule_versions' => $replay['pinned_rule_versions'],
            'runnable' => $replay['runnable'],
            'problems' => $replay['problems'],
            'last_run_at' => $scenario->last_run_at?->toJSON(),
            'updated_at' => $scenario->updated_at?->toJSON(),
        ];
    }

    /**
     * What a decider is signing for: the supposition, and nothing computed from it.
     *
     * @return array<string, mixed>
     */
    private function approvalPayload(WhatIfScenario $scenario): array
    {
        return [
            'scenario_id' => (int) $scenario->id,
            'scenario_type' => (string) $scenario->legal_scenario_type,
            'legal_definition' => is_array($scenario->legal_definition) ? $scenario->legal_definition : [],
            'legal_definition_version' => (int) $scenario->legal_definition_version,
            'legal_entity_id' => $scenario->legal_entity_id === null ? null : (int) $scenario->legal_entity_id,
            'definition' => is_array($scenario->definition) ? $scenario->definition : [],
        ];
    }
}

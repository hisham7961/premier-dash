<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioLibrary;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\LegalScenarioVersion;
use App\Domain\Legal\Simulation\PinnedRuleVersions;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Models\WhatIfScenario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * A §20 scenario holds the question, and the question is re-asked of the rules — V4 R20.1, R20.2,
 * R20.17, R20.25, R20.26.
 *
 * The one failure every case here is about: **a scenario answered under a rule that has since been
 * withdrawn, recomputed under its successor, with nothing on the screen to say so.** That is not a
 * hypothetical shortcut — it is what the obvious implementation does, and it is invisible. The
 * heading still says what the owner asked, the figure is current and defensible on its own, and an
 * owner comparing June's reading to March's learns that something changed and not what. The most
 * likely thing they conclude is that their own business moved.
 *
 * So the rule versions an answer rested on are pinned, re-read on every open, and a scenario whose
 * pins are no longer in force is **refused with the reason named** — not recomputed, not degraded,
 * not shown with a warning beside a number.
 */
final class LegalScenarioReplayTest extends TestCase
{
    use BuildsAnApprovedRule, RefreshDatabase;

    private const AS_OF = '2026-06-15';

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ───────────────────────────────── R20.2: the catalogue ──────────────────────────────────

    #[Test]
    public function the_twelve_scenario_types_are_declared_once_in_both_languages(): void
    {
        // Twelve, exactly, because the owner enumerated twelve — and a type that existed in an
        // engine and not in the catalogue would be a scenario no screen could name.
        $catalogue = LegalScenarioType::catalogue();

        self::assertCount(12, $catalogue);
        self::assertSame(LegalScenarioType::ALL, array_keys($catalogue));

        foreach ($catalogue as $key => $spec) {
            self::assertNotSame('', trim($spec['en']), $key.' has no English name');
            self::assertNotSame('', trim($spec['ar']), $key.' has no Arabic name');
            self::assertNotSame($spec['en'], $spec['ar'], $key.' has the same text in both languages');
            self::assertNotSame('', trim($spec['needs']), $key.' does not say what it needs');
            self::assertArrayHasKey($key, LegalScenarioType::GROUPS, $key.' is in no group');

            if ($spec['modelled']) {
                // A modelled type carries no excuse, because there is nothing to excuse.
                self::assertNull($spec['reason'], $key.' is modelled and still states a reason');
                self::assertNull($spec['reason_ar'], $key.' is modelled and still states an Arabic reason');

                continue;
            }

            // And an unmodelled one carries one in both languages. §35: unknown is not compliant and
            // missing is not zero, and a type declared with no reason is a type that reads as a bug.
            self::assertNotSame('', trim((string) $spec['reason']), $key.' is not modelled and says nothing');
            self::assertNotSame('', trim((string) $spec['reason_ar']), $key.' gives no Arabic reason');
        }
    }

    #[Test]
    public function the_modelled_flag_is_read_from_one_list_and_not_restated(): void
    {
        /*
         * R20.2's own acceptance: *"a test asserts the catalogue's `modelled` flags are read from one
         * list so the validator and the arithmetic cannot disagree."* Two lists of one fact is how a
         * type the validator accepts and the arithmetic ignores comes about, and the number that
         * comes back then looks exactly like an answer.
         */
        foreach (LegalScenarioType::ALL as $type) {
            self::assertSame(
                in_array($type, LegalScenarioType::MODELLED, true),
                LegalScenarioType::catalogue()[$type]['modelled'],
                $type.'\'s catalogue flag disagrees with MODELLED',
            );
        }

        self::assertSame(LegalScenarioType::modelledTypes(), LegalScenarioType::MODELLED);

        // Every modelled type declares its inputs, and no unmodelled one does: publishing a form for
        // an answer that does not exist is how an interface comes to be mistaken for a capability.
        foreach (LegalScenarioType::ALL as $type) {
            self::assertSame(
                LegalScenarioType::modelled($type),
                array_key_exists($type, LegalScenarioDefinition::FIELDS),
                $type.' declares inputs it cannot use, or uses inputs it does not declare',
            );
        }
    }

    #[Test]
    public function an_unmodelled_type_is_refused_by_name_and_an_undeclared_one_differently(): void
    {
        $unmodelled = LegalScenarioType::refusal(LegalScenarioType::IMPORT);

        self::assertSame('a_scenario_type_is_not_modelled', $unmodelled['code']);
        self::assertStringContainsString('tariff', $unmodelled['en']);
        self::assertStringContainsString('تصنيف', $unmodelled['ar']);

        // An undeclared type gets a different code and the list of what IS declared, because the
        // caller's next move differs: one is "ask something else", the other is "fix your client".
        $undeclared = LegalScenarioType::refusal('sell_the_company');

        self::assertSame('a_scenario_type_is_not_declared', $undeclared['code']);
        self::assertStringContainsString('sell_the_company', $undeclared['en']);
        self::assertStringContainsString(LegalScenarioType::DIVIDENDS, $undeclared['en']);
    }

    #[Test]
    public function saving_an_unmodelled_scenario_is_refused_rather_than_stored(): void
    {
        [$scenario, $problems] = $this->library()->save(
            $this->author(),
            'Importing from Shenzhen',
            null,
            false,
            $this->financialDefinition(),
            LegalScenarioDefinition::of(LegalScenarioType::IMPORT, $this->inputs()),
        );

        self::assertNull($scenario);
        self::assertContains('a_scenario_type_is_not_modelled:'.LegalScenarioType::IMPORT, $problems);
        self::assertSame(0, WhatIfScenario::query()->count(), 'an unrunnable scenario was stored anyway');
    }

    // ────────────────────────── R20.1: the question, on V3's own row ─────────────────────────

    #[Test]
    public function a_legal_scenario_is_a_row_of_the_table_v3_already_has_and_holds_no_figure(): void
    {
        [$scenario, $problems] = $this->save();

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(WhatIfScenario::class, $scenario);
        self::assertSame(LegalScenarioVersion::CURRENT, (int) $scenario->legal_definition_version);
        self::assertSame(LegalScenarioLibrary::DRAFT, (string) $scenario->planning_status);

        // R20.1: no second table. The legal half is columns on `what_if_scenarios`, and there is no
        // `legal_scenarios` anywhere — the specific mistake ARCHITECTURE_AND_REUSE.md names.
        self::assertFalse(
            (bool) DB::selectOne("SELECT to_regclass('legal_scenarios') IS NOT NULL AS present")?->present,
            'a parallel legal scenario table exists',
        );

        /*
         * And nowhere on the row for a figure to be. Every column here is part of the question or
         * part of its provenance: `pinned_rule_versions` holds identifiers, not amounts, and
         * `legal_definition` holds what was supposed.
         */
        $columns = array_map(
            static fn (object $c): string => (string) $c->column_name,
            DB::select("SELECT column_name FROM information_schema.columns WHERE table_name = 'what_if_scenarios' ORDER BY ordinal_position"),
        );

        self::assertSame([
            'id', 'user_id', 'name', 'description', 'definition', 'definition_version', 'shared',
            'last_run_at', 'created_at', 'updated_at', 'legal_scenario_type', 'legal_definition',
            'legal_definition_version', 'legal_entity_id', 'planning_status',
            'planning_approval_id', 'pinned_rule_versions',
        ], $columns);
    }

    #[Test]
    public function a_scenario_is_replayed_from_the_question_alone_and_is_runnable_before_it_has_run(): void
    {
        [$scenario] = $this->save();

        /** @var WhatIfScenario $reloaded */
        $reloaded = WhatIfScenario::query()->whereKey($scenario?->id)->sole();
        $replay = $this->library()->replay($reloaded);

        self::assertTrue($replay['runnable'], var_export($replay['problems'], true));
        self::assertSame([], $replay['problems']);
        self::assertSame([], $replay['pinned_rule_versions']);
        self::assertSame(self::AS_OF, $replay['definition']->asOf);
        self::assertSame([(int) $this->jurisdiction->id], $replay['definition']->jurisdictionIds);
        self::assertSame('375000', $replay['definition']->decimal('supposed_turnover'));
        self::assertSame('AED', $replay['definition']->inputs['currency']);
    }

    // ───────────── R20.17: the pins, and the rule that was withdrawn after the save ───────────

    #[Test]
    public function a_scenario_pinned_to_a_withdrawn_rule_version_refuses_rather_than_using_its_successor(): void
    {
        /*
         * The case this whole file exists for. A threshold rule says 375,000 in June; the scenario
         * is answered under it and pinned to it. In December a successor says something else and the
         * June version is superseded.
         *
         * A replay must now refuse, naming the rule, the version and its successor — and must NOT
         * come back with a figure computed under the successor, because the owner asked about the
         * predecessor and a December answer under a December rule is a different question with the
         * same heading.
         */
        $original = $this->threshold('375000');
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $this->library()->recordRun($scenario, [$original]);
        $scenario->refresh();

        self::assertSame([(int) $original->id], $scenario->pinned_rule_versions);
        self::assertTrue($this->library()->replay($scenario)['runnable'], 'the pin was not satisfied while in force');

        $successor = $this->supersede($original, '187500');

        self::assertSame(LegalRuleVersion::SUPERSEDED, (string) ($original->fresh()?->status));
        self::assertSame(LegalRuleVersion::ACTIVE, (string) $successor->status);

        $replay = $this->library()->replay($scenario->fresh() ?? $scenario);

        self::assertFalse($replay['runnable'], 'a scenario pinned to a superseded rule was still runnable');

        $codes = array_column($replay['problems'], 'code');
        self::assertContains('a_pinned_rule_version_is_no_longer_in_force', $codes);

        $problem = $replay['problems'][array_search('a_pinned_rule_version_is_no_longer_in_force', $codes, true)];

        // The rule, the version, what became of it, and the successor by name — in both languages,
        // because Arabic is this product's default and not a translation layer.
        self::assertStringContainsString('vat.registration', $problem['en']);
        self::assertStringContainsString((string) $original->version_label, $problem['en']);
        self::assertStringContainsString('superseded', $problem['en']);
        self::assertStringContainsString((string) $successor->version_label, $problem['en']);
        self::assertStringContainsString('vat.registration', $problem['ar']);
        self::assertStringContainsString('مُحلَّة', $problem['ar']);

        // And the pins are untouched by the refusal: the scenario still records what it was answered
        // under, which is what an author needs in order to decide whether to re-ask it.
        self::assertSame([(int) $original->id], $scenario->fresh()?->pinned_rule_versions);
    }

    #[Test]
    public function a_pinned_version_that_is_in_force_but_silent_on_the_date_is_refused(): void
    {
        /*
         * Active, approved, and effective from next year. `RulesInForce` makes exactly this
         * distinction for a measured period — *"a version activated this morning that takes effect
         * next quarter says nothing about this quarter"* — and a supposition is held to it too.
         */
        $future = $this->threshold('375000', effectiveFrom: '2027-01-01');
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $this->library()->recordRun($scenario, [$future]);

        $replay = $this->library()->replay($scenario->fresh() ?? $scenario);

        self::assertFalse($replay['runnable']);

        $codes = array_column($replay['problems'], 'code');
        self::assertContains('a_pinned_rule_version_does_not_speak_on_this_date', $codes);
        self::assertStringContainsString(self::AS_OF, $replay['problems'][0]['en']);
    }

    #[Test]
    public function a_pinned_version_that_has_gone_is_named_rather_than_ignored(): void
    {
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $scenario->forceFill(['pinned_rule_versions' => [987654]])->saveQuietly();

        $replay = $this->library()->replay($scenario->fresh() ?? $scenario);

        self::assertFalse($replay['runnable']);
        self::assertSame('a_pinned_rule_version_is_gone', $replay['problems'][0]['code']);
        self::assertStringContainsString('987654', $replay['problems'][0]['en']);
    }

    #[Test]
    public function an_edit_clears_the_pins_and_the_approval_together(): void
    {
        /*
         * Both were about the previous question. Pins that survived an edit would be re-read against
         * a supposition they never answered — which would make a scenario look verified under rules
         * that never saw it — and an approval that survived one would record that somebody decided a
         * plan they never read.
         */
        $rule = $this->threshold('375000');
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $this->library()->recordRun($scenario, [$rule]);
        $this->approve($scenario->fresh() ?? $scenario);

        $scenario = $scenario->fresh() ?? $scenario;
        self::assertSame(LegalScenarioLibrary::APPROVED_PLANNING, (string) $scenario->planning_status);
        self::assertNotNull($scenario->planning_approval_id);
        self::assertNotSame([], (array) $scenario->pinned_rule_versions);

        // Saved again under the same name — a name is a slot, as it is for a V3 scenario.
        [$again, $problems] = $this->save(turnover: '500000');

        self::assertSame([], $problems);
        self::assertSame((int) $scenario->id, (int) ($again?->id ?? 0), 'a re-save made a second row');
        self::assertNull($again?->pinned_rule_versions);
        self::assertNull($again?->planning_approval_id);
        self::assertSame(LegalScenarioLibrary::DRAFT, (string) ($again?->planning_status));
    }

    // ───────────────────── R20.25: approved planning is not a verified fact ──────────────────

    #[Test]
    public function an_approved_planning_scenario_is_still_published_as_a_supposition(): void
    {
        $this->threshold('375000');
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $approval = $this->approve($scenario);

        $presented = $this->library()->present($scenario->fresh() ?? $scenario, $this->author());

        self::assertSame(LegalScenarioLibrary::APPROVED_PLANNING, $presented['planning_status']);

        // The two things an approval does not make it. Published as literal falses rather than left
        // to be inferred from the status, so a client need not know the vocabulary to badge it.
        self::assertFalse($presented['is_a_decided_outcome']);
        self::assertFalse($presented['is_a_compliance_status']);
        self::assertStringContainsString('compliance count', (string) $presented['planning_note']);
        self::assertStringContainsString('امتثال', (string) $presented['planning_note_ar']);

        // The decider and the time are on the approval, not restated on the scenario: §29's whole
        // argument is that an official act hangs on one record rather than on a status somebody set.
        self::assertSame((int) $approval->id, (int) ($scenario->fresh()?->planning_approval_id));
        self::assertNotNull($approval->decided_at);
        self::assertSame($this->approver()->id, $approval->decided_by);
    }

    #[Test]
    public function the_database_refuses_an_approved_plan_with_no_approval_behind_it(): void
    {
        [$scenario] = $this->save();

        $this->expectException(QueryException::class);

        // A status somebody set, with nothing to say who decided it. The schema is where this is
        // cheapest to refuse, because every future writer meets it.
        DB::table('what_if_scenarios')
            ->where('id', $scenario?->id)
            ->update(['planning_status' => LegalScenarioLibrary::APPROVED_PLANNING]);
    }

    #[Test]
    public function the_database_refuses_a_verified_planning_status(): void
    {
        [$scenario] = $this->save();

        $this->expectException(QueryException::class);

        /*
         * R20.25 has two words and never a third. A planning scenario cannot become a verified fact
         * by being approved, and the shortest way to say so is a schema that cannot store the word.
         */
        DB::table('what_if_scenarios')
            ->where('id', $scenario?->id)
            ->update(['planning_status' => 'verified']);
    }

    #[Test]
    public function an_unrunnable_scenario_cannot_be_put_up_for_approval(): void
    {
        $rule = $this->threshold('375000');
        [$scenario] = $this->save();

        /** @var WhatIfScenario $scenario */
        $this->library()->recordRun($scenario, [$rule]);
        $this->supersede($rule, '187500');

        [$approval, $problems] = $this->library()->requestApproval($scenario->fresh() ?? $scenario, $this->author());

        self::assertNull($approval, 'a plan nobody can compute was put up for a decision');
        self::assertContains('a_pinned_rule_version_is_no_longer_in_force', $problems);
    }

    // ────────────────── R20.26: a shared scenario shares the supposition only ────────────────

    #[Test]
    public function a_shared_scenario_carries_the_question_and_never_the_authors_scope(): void
    {
        $entity = $this->entity();

        [$scenario, $problems] = $this->save(shared: true, entityId: (int) $entity->id);

        self::assertSame([], $problems, var_export($problems, true));

        /*
         * A second reader, with no grant over the author's legal entity. What they may see is the
         * question — the type, the date, the supposed turnover — and the entity id it names, which
         * is part of the question. What they may NOT see is any figure computed under it, and there
         * is none stored to see: `ScenarioLibrary`'s V3 guarantee holds because the row has nowhere
         * to put one.
         */
        $other = $this->userWith([Permissions::LEGAL_VIEW]);

        /** @var WhatIfScenario $reloaded */
        $reloaded = WhatIfScenario::query()->whereKey($scenario?->id)->sole();

        self::assertTrue($reloaded->isVisibleTo($other));
        self::assertFalse($reloaded->isOwnedBy($other));

        $presented = $this->library()->present($reloaded, $other);

        self::assertFalse($presented['is_mine']);
        self::assertFalse($presented['may_edit']);
        self::assertSame((int) $entity->id, $presented['legal_entity_id']);

        // Not one key of the published scenario is a figure. Listed rather than asserted in the
        // abstract, so that the day somebody adds a `last_result` the test says which key it was.
        $keys = array_keys($presented);
        sort($keys);

        self::assertSame([
            'author', 'definition', 'definition_version', 'description', 'id',
            'is_a_compliance_status', 'is_a_decided_outcome', 'is_about_a_prospect', 'is_mine',
            'last_run_at', 'legal_entity_id', 'may_edit', 'name', 'pinned_rule_versions',
            'planning_note', 'planning_note_ar', 'planning_status', 'problems', 'runnable',
            'scenario_type', 'scenario_type_label', 'scenario_type_label_ar', 'shared',
            'updated_at',
        ], $keys);
    }

    #[Test]
    public function a_scenario_naming_a_jurisdiction_that_has_gone_is_unrunnable_by_name(): void
    {
        [$scenario] = $this->save();

        Jurisdiction::query()->whereKey($this->jurisdiction->id)->delete();

        $replay = $this->library()->replay($scenario?->fresh() ?? new WhatIfScenario);

        self::assertFalse($replay['runnable']);
        self::assertSame('a_jurisdiction_is_gone', $replay['problems'][0]['code']);
    }

    // ───────────────────────────── the definition's own reading ──────────────────────────────

    #[Test]
    public function a_definition_with_no_date_is_unrunnable_because_every_answer_rests_on_one(): void
    {
        $definition = LegalScenarioDefinition::of(LegalScenarioType::THRESHOLD_CROSSING, [
            'jurisdiction_ids' => [1],
            'supposed_turnover' => '375000',
            'currency' => 'AED',
        ]);

        self::assertFalse($definition->isRunnable());
        self::assertSame('a_scenario_names_no_date', $definition->problems[0]['code']);
    }

    #[Test]
    public function a_definition_refuses_a_negative_amount_rather_than_taking_its_size(): void
    {
        $definition = LegalScenarioDefinition::of(LegalScenarioType::DIVIDENDS, [
            'as_of' => self::AS_OF,
            'jurisdiction_ids' => [1],
            'distribution_amount' => '-50000',
            'currency' => 'AED',
        ]);

        self::assertFalse($definition->isRunnable());
        self::assertSame('an_input_is_negative', $definition->problems[0]['code']);

        // And the parsed inputs do not carry it: a refused input is absent, not coerced.
        self::assertArrayNotHasKey('distribution_amount', $definition->inputs);
    }

    #[Test]
    public function a_definition_keeps_an_amount_as_an_exact_decimal_string(): void
    {
        // JSON hands a stored definition a float whether anybody wanted one or not. A figure that
        // will multiply money does not pass through one on its way out of a jsonb column.
        $definition = LegalScenarioDefinition::of(LegalScenarioType::DIVIDENDS, [
            'as_of' => self::AS_OF,
            'jurisdiction_ids' => [1],
            'distribution_amount' => 1234567.891,
            'currency' => 'aed',
        ]);

        self::assertTrue($definition->isRunnable(), var_export($definition->problems, true));
        self::assertIsString($definition->inputs['distribution_amount']);
        self::assertSame('1234567.891', $definition->inputs['distribution_amount']);
        self::assertSame('AED', $definition->inputs['currency']);
    }

    #[Test]
    public function a_catalogue_version_this_platform_no_longer_replays_is_named(): void
    {
        $definition = LegalScenarioDefinition::fromRow(
            LegalScenarioType::THRESHOLD_CROSSING,
            99,
            ['as_of' => self::AS_OF, 'jurisdiction_ids' => [1], 'supposed_turnover' => '1', 'currency' => 'AED'],
        );

        self::assertFalse($definition->isRunnable());
        self::assertSame('a_catalogue_version_is_no_longer_replayable', $definition->problems[0]['code']);
        self::assertStringContainsString('99', $definition->problems[0]['en']);
    }

    #[Test]
    public function pinned_ids_are_stored_sorted_and_de_duplicated(): void
    {
        // So that two runs reading the same rules store the same list, and a reader diffing two
        // scenarios is not shown an ordering difference as though it were a change.
        $pins = new PinnedRuleVersions;

        $a = $this->threshold('375000', key: 'vat.registration', packCode: 'AE.vat', publish: false);
        $b = $this->threshold('187500', key: 'vat.registration.reduced', packCode: 'AE.vat');

        $expected = [(int) $a->id, (int) $b->id];
        sort($expected);

        self::assertSame($expected, $pins->pin([$b, $a, $b]));
    }

    // ────────────────────────────────────── fixtures ─────────────────────────────────────────

    /**
     * @return array{0: WhatIfScenario|null, 1: list<string>}
     */
    private function save(
        bool $shared = false,
        ?int $entityId = null,
        string $turnover = '375000',
    ): array {
        return $this->library()->save(
            $this->author(),
            'Crossing the registration limit',
            'What happens if turnover reaches the limit',
            $shared,
            $this->financialDefinition(),
            LegalScenarioDefinition::of(
                LegalScenarioType::THRESHOLD_CROSSING,
                $this->inputs(['supposed_turnover' => $turnover]),
            ),
            $entityId,
        );
    }

    private function approve(WhatIfScenario $scenario): Approval
    {
        [$approval, $problems] = $this->library()->requestApproval($scenario, $this->author());

        self::assertSame([], $problems, 'the approval request was refused: '.var_export($problems, true));
        self::assertInstanceOf(Approval::class, $approval);

        [$decided, $decisionProblems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
            'adopted as the plan',
        );

        self::assertSame([], $decisionProblems, var_export($decisionProblems, true));
        self::assertInstanceOf(Approval::class, $decided);

        [, $applyProblems] = $this->library()->approvePlanning($scenario, $this->approver(), (int) $decided->id);

        self::assertSame([], $applyProblems, var_export($applyProblems, true));

        return $decided->fresh() ?? $decided;
    }

    /**
     * The V3 half of the row, as the what-if engine serialises one.
     *
     * Written as a literal rather than built through `ScenarioDefinition`, because this test is of
     * the Legal module and `ARCHITECTURE.md` §2 gives Legal no dependency on Intelligence. What the
     * shape has to be is fixed by `WhatIfScenario::DEFINITION_VERSION`, which the library stamps.
     *
     * @return array<string, mixed>
     */
    private function financialDefinition(): array
    {
        return [
            'version' => WhatIfScenario::DEFINITION_VERSION,
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '30']],
            'range' => ['preset' => 'last_month'],
            'currency' => 'AED',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function inputs(array $overrides = []): array
    {
        return [
            'as_of' => self::AS_OF,
            'jurisdiction_ids' => [(int) $this->jurisdiction->id],
            'supposed_turnover' => '375000',
            'currency' => 'AED',
            ...$overrides,
        ];
    }

    private function threshold(
        string $amount,
        string $key = 'vat.registration',
        string $packCode = 'AE.vat',
        string $effectiveFrom = '2026-01-01',
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            [
                'amount' => $amount,
                'unit' => 'currency:AED',
                'measured_over' => 'rolling_12_months',
            ],
            key: $key,
            packCode: $packCode,
            effectiveFrom: $effectiveFrom,
            publish: $publish,
        );
    }

    /**
     * Supersede an active rule version the way the product does: a new pack version, a successor
     * naming what it replaces, reviewed, cited, approved and published.
     *
     * Not `forceFill(['status' => 'superseded'])`, which the database would accept and which would
     * make this test green against a state the product cannot reach. `activate()` is what moves the
     * predecessor, and that is the path a real withdrawal takes.
     */
    private function supersede(LegalRuleVersion $original, string $amount): LegalRuleVersion
    {
        $rules = app(LegalRuleRegistry::class);
        $packs = app(CountryPackRegistry::class);

        /** @var CountryPack $pack */
        $pack = CountryPack::query()->whereKey($original->packVersion?->country_pack_id)->sole();

        [$packVersion, $problems] = $packs->recordVersion($pack, [
            'version_label' => '2026.12',
            'effective_from' => '2026-12-01',

            // A pack version supersedes the live one, exactly as a rule version supersedes its
            // predecessor: the registry refuses to publish a second live version of one pack, which
            // is why a withdrawal in this product is a chain of named replacements rather than a
            // status somebody edits.
            'supersedes_id' => (int) ($original->packVersion?->id ?? 0),
        ], $this->ruleCurator());

        self::assertSame([], $problems, var_export($problems, true));

        /** @var CountryPackVersion $packVersion */
        [$successor, $problems] = $rules->recordVersion($original->rule, $packVersion, [
            'version_label' => '2026.12.1',
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => [
                'amount' => $amount,
                'unit' => 'currency:AED',
                'measured_over' => 'rolling_12_months',
            ],
            'effective_from' => '2026-12-01',
            'supersedes_id' => (int) $original->id,
        ], $this->ruleCurator());

        self::assertSame([], $problems, var_export($problems, true));

        /** @var LegalRuleVersion $successor */
        $rules->markVersion($successor, LegalRuleVersion::REVIEWED, $this->ruleCurator());
        $successor = $successor->fresh() ?? $successor;

        $rules->cite($successor, (int) $this->acceptedSourceText()->id, 'Article 2');
        $successor = $successor->fresh() ?? $successor;

        [$approval] = $rules->requestActivation($successor, $this->ruleCurator());

        /** @var Approval $approval */
        [$active, $problems] = $rules->activate(
            $successor,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );

        self::assertSame([], $problems, var_export($problems, true));
        $this->publishPackVersion($packVersion);

        /** @var LegalRuleVersion $active */
        return $active->fresh() ?? $active;
    }

    /**
     * An entity the author may reach, and the second reader may not.
     *
     * The grant is the point rather than scaffolding: `LegalScenarioLibrary::save()` resolves the
     * named entity through the scoped model, so an author naming one they cannot reach is refused —
     * and refused with `legal_entity_not_found` rather than a 403, because saying which would tell
     * them that an entity they may not see exists.
     */
    private function entity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Simulator Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'AED',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->author()->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->author()->fresh());

        return $entity;
    }

    private function library(): LegalScenarioLibrary
    {
        return app(LegalScenarioLibrary::class);
    }

    private ?User $author = null;

    private ?User $approver = null;

    private function author(): User
    {
        return $this->author ??= $this->userWith([Permissions::LEGAL_VIEW]);
    }

    private function approver(): User
    {
        return $this->approver ??= $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
        ]);
    }
}

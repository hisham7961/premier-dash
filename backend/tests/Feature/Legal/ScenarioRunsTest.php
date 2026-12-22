<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioLibrary;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use App\Models\WhatIfScenarioRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\Support\BuildsASale;
use Tests\TestCase;

/**
 * What asking a scenario leaves behind, and what is done with it: the run and its reproduction,
 * sharing, setting several side by side, and adopting one as the plan.
 */
final class ScenarioRunsTest extends TestCase
{
    use AsksAScenario, BuildsAProfitAndLoss, BuildsASale, RefreshDatabase;

    private const YEAR = ['range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-12-31'];

    private Jurisdiction $home;

    private LegalEntity $entity;

    private int $secondId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedProfitAndLoss();

        $this->home = $this->place('KW', 'Home');
        $this->secondId = (int) DB::table('companies')->where('odoo_id', 2)->value('id');
        $this->entity = $this->entityIn('First Entity', $this->home, $this->companyId, 'KWD');
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '100000.000', date: '2026-05-10');
    }

    // ───────────────────────────────── working one out again ──────────────────────────────────

    #[Test]
    public function a_run_gives_the_same_answer_after_the_books_and_the_law_have_both_moved(): void
    {
        [$limit, $rate] = $this->law();
        $planner = $this->planner([$this->companyId]);
        $id = $this->growth($planner, '30');

        $first = $this->outcomeOf($planner, $id)->assertOk();
        self::assertSame('1530.000', $first->json('data.tax.liability.value'), '9% of 27,000 less 10,000');
        $run = (int) $first->json('meta.run.id');

        // The versions it read are named with their packs, so that the run can be explained to
        // somebody who was not there.
        $versions = array_column($first->json('meta.run.rule_versions'), null, 'rule_key');
        self::assertSame('KW.corporate_tax', $versions['corporate_tax.above']['pack']);
        self::assertSame('2026.01', $versions['corporate_tax.above']['pack_version']);
        self::assertSame([(string) $rate->rule->title, (string) $rate->rule->title_ar], [$versions['corporate_tax.above']['title'], $versions['corporate_tax.above']['title_ar']]);

        // More is sold, and the rate is replaced.
        $this->journal(8900, '2026-05-20', [['Sales of goods', 'income', '0', '50000.000']]);
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '50000.000', date: '2026-05-20');
        $this->travel(5)->seconds();
        $this->supersedeApprovedRule($rate, ['rate' => '20', 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD'], effectiveFrom: '2026-02-01');

        // Asked again, it is refused: the rule it rested on is not the rule any more. By name, and
        // with its pack for whoever keeps the rules.
        $again = $this->outcomeOf($planner, $id)->assertStatus(422);
        self::assertSame('a_pinned_rule_version_is_no_longer_in_force', $again->json('problems.0.code'));
        self::assertSame('KW.corporate_tax', $again->json('problems.0.rules.0.pack'));
        self::assertStringContainsString((string) $rate->rule?->title, $again->json('problems.0.en'));
        self::assertStringContainsString((string) $rate->rule?->title_ar, $again->json('problems.0.ar'));

        // Worked out again from what it kept, it is the same answer to the last character.
        $reproduced = $this->actingAs($planner)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run)->assertOk();
        self::assertTrue($reproduced->json('meta.reproduced_exactly'));

        // The line it opens with is read off the answer, and is not part of what a run is held to.
        self::assertNotNull($reproduced->json('data.headline.figure'));
        self::assertSame($first->json('data'), $reproduced->json('data'));
        self::assertSame([$this->home->id], $reproduced->json('meta.places.*.id'), 'a run names the places it was asked about');

        self::assertNotNull($limit);
    }

    #[Test]
    public function a_reproduction_says_so_when_it_does_not_come_to_the_same_answer(): void
    {
        $this->law();
        $planner = $this->planner([$this->companyId]);
        $id = $this->growth($planner, '30');
        $run = WhatIfScenarioRun::query()->findOrFail((int) $this->outcomeOf($planner, $id)->json('meta.run.id'));

        // Somebody changes one figure in the stored run.
        $readings = $run->readings;
        $key = collect(array_keys($readings))->first(static fn (string $k): bool => str_starts_with($k, 'baseline|'));
        $readings[$key]['revenue']['value']['amount'] = '999999';
        $run->forceFill(['readings' => $readings])->save();

        $answer = $this->actingAs($planner)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run->id)->assertOk();
        self::assertFalse($answer->json('meta.reproduced_exactly'));

        // And a rule version that no longer says what it said is refused by name. The database does
        // not let an active one be edited, so this is what somebody with the database would do.
        DB::statement('ALTER TABLE legal_rule_versions DISABLE TRIGGER USER');
        DB::table('legal_rule_versions')->whereIn('id', array_column($run->rules['versions'], 'id'))
            ->whereRaw("jsonb_exists(outcome, 'rate')")->update(['outcome' => json_encode(['rate' => '50', 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD'])]);

        $this->actingAs($planner)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run->id)
            ->assertStatus(422)
            ->assertJsonPath('problems.0.code', 'a_recorded_rule_version_has_changed');
    }

    #[Test]
    public function asking_twice_is_one_run_and_asking_a_changed_question_is_another(): void
    {
        $this->law();
        $planner = $this->planner([$this->companyId]);
        $id = $this->growth($planner, '30');

        $this->outcomeOf($planner, $id)->assertOk();
        $this->outcomeOf($planner, $id)->assertOk();
        self::assertSame([2], WhatIfScenarioRun::query()->pluck('times')->all());

        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '10.000', date: '2026-05-20');
        $this->outcomeOf($planner, $id)->assertOk();
        self::assertSame(2, WhatIfScenarioRun::query()->count());

        $this->actingAs($planner)->getJson('/api/v1/legal/simulations/'.$id.'/runs')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_run_is_its_runners_alone_and_only_while_they_may_still_see_what_it_rested_on(): void
    {
        $this->law();
        $author = $this->planner([$this->companyId]);
        $id = $this->growth($author, '30', shared: true);
        $run = (int) $this->outcomeOf($author, $id)->json('meta.run.id');

        // Shared with somebody who can see the same company. The scenario is theirs to open and the
        // author's run of it is not, not even as an id that exists.
        $reader = $this->planner([$this->companyId]);
        $this->actingAs($reader)->getJson('/api/v1/legal/simulations/'.$id)->assertOk();
        $this->actingAs($reader)->getJson('/api/v1/legal/simulations/'.$id.'/runs')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($reader)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run)->assertNotFound();

        // The author loses the permission the figures needed. The run is still theirs and is not
        // worked out for them again.
        $author->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::FINANCE_VIEW_PROFIT)->value('id'));
        $author = User::query()->findOrFail($author->id);

        $this->actingAs($author)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run)
            ->assertStatus(422)
            ->assertJsonPath('problems.0.code', 'this_run_rested_on_figures_you_may_no_longer_see');

        // And one about an entity they no longer reach is not found at all.
        $author->companies()->sync([]);
        $this->actingAs(User::query()->findOrFail($author->id))->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run)->assertNotFound();
    }

    // ──────────────────────────────────────── sharing ─────────────────────────────────────────

    #[Test]
    public function a_shared_question_is_answered_from_the_second_readers_own_companies(): void
    {
        $this->law();
        $this->journal(8500, '2026-05-10', [['Sales of goods', 'income', '0', '7000.000']], $this->secondId);

        // About the companies in view, and shared.
        $author = $this->planner([$this->companyId]);
        $id = $this->growth($author, '10', shared: true, entity: false);
        self::assertSame('110000.000', $this->outcomeOf($author, $id)->json('data.financial.scenario.revenue.value'));

        $reader = $this->planner([$this->secondId]);
        $theirs = $this->outcomeOf($reader, $id)->assertOk();
        self::assertSame('KWD', $theirs->json('data.financial.scenario.revenue.currency'));
        self::assertSame('7700.000', $theirs->json('data.financial.scenario.revenue.value'));

        foreach (['110000.000', '100000.000', '60000.000'] as $figure) {
            self::assertStringNotContainsString($figure, $theirs->getContent(), 'the author\'s '.$figure.' reached a second reader');
        }

        // About one legal entity, and that entity is not theirs. Sharing it was not letting them in:
        // it is refused in the words of a scenario that does not exist.
        $about = $this->growth($author, '10', shared: true);
        $refused = $this->outcomeOf($reader, $about)->assertNotFound();
        self::assertSame($this->outcomeOf($reader, 987654)->assertNotFound()->json(), $refused->json());

        // The list it came from names the company to nobody but its own readers.
        self::assertStringNotContainsString('First Entity', $this->actingAs($reader)->getJson('/api/v1/legal/simulations')->assertOk()->getContent());
        self::assertSame('First Entity', $this->outcomeOf($author, $about)->assertOk()->json('meta.scenario.legal_entity'));
    }

    // ─────────────────────────────────── side by side ─────────────────────────────────────────

    #[Test]
    public function several_are_set_side_by_side_and_none_is_called_better(): void
    {
        $this->pack($this->home, 'withholding_tax', ['withholding.all' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'withholding']]]);
        $nowhere = $this->place('SA', 'Nowhere');
        $planner = $this->planner([$this->companyId]);

        $here = $this->saved($planner, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1000', 'currency' => 'KWD']);
        $dollars = $this->saved($planner, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1000', 'currency' => 'USD']);
        $unknown = $this->saved($planner, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$nowhere->id], 'distribution_amount' => '1000', 'currency' => 'KWD']);

        $ask = fn (int ...$ids) => $this->actingAs($planner)->getJson('/api/v1/legal/simulations/comparison?'.http_build_query(['ids' => $ids]));

        $answer = $ask($here, $unknown)->assertOk();
        self::assertSame([$here, $unknown], array_column($answer->json('data.scenarios'), 'id'));

        $rows = array_column($answer->json('data.rows'), null, 'key');
        self::assertSame('50.000', $rows['liability']['cells'][0]['value']);
        self::assertNull($rows['liability']['cells'][1]['value'], 'unknown beside fifty, not nought beside fifty');
        self::assertSame([0, 1], $rows['unknown']['cells']);
        self::assertStringContainsString('Nothing here is ranked', $answer->json('data.note'));

        // "Registrations: 2" does not say two of what, so the rows that count duties are named together.
        self::assertNull($rows['liability']['group']);
        self::assertNull($rows['unknown']['group']);
        self::assertSame(['duties'], array_values(array_unique(array_filter(array_column($rows, 'group')))));
        self::assertSame(['duties'], array_keys($answer->json('data.groups')));

        foreach (['rank', 'score', 'best', 'winner', 'recommended'] as $verdict) {
            self::assertStringNotContainsString('"'.$verdict, $answer->getContent());
        }

        // Dinars and dollars do not read across.
        $mixed = array_column($ask($here, $dollars)->json('data.rows'), null, 'key')['liability'];
        self::assertFalse($mixed['reads_across']);
        self::assertNotNull($mixed['why_not_ar']);

        $ask($here)->assertStatus(422);
        $ask($here, 999999)->assertNotFound();
    }

    // ──────────────────────────────── adopting one as the plan ────────────────────────────────

    #[Test]
    public function a_plan_is_adopted_by_a_decision_and_says_who_made_it_and_when(): void
    {
        $this->pack($this->home, 'withholding_tax', ['withholding.all' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'withholding']]]);
        $author = $this->planner([$this->companyId]);
        $question = ['jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1000', 'currency' => 'KWD'];
        $id = $this->saved($author, LegalScenarioType::DIVIDENDS, $question, ['name' => 'The plan']);
        $show = fn (): array => $this->actingAs($author)->getJson('/api/v1/legal/simulations/'.$id)->assertOk()->json('data');

        self::assertSame('not_asked', $show()['adoption']['state']);

        $asked = $this->actingAs($author)->postJson('/api/v1/legal/simulations/'.$id.'/approval')->assertCreated();
        $approval = (int) $asked->json('data.approval_id');
        self::assertSame('waiting', $show()['adoption']['state']);

        // Not adopted by asking for it.
        $this->actingAs($author)->postJson('/api/v1/legal/simulations/'.$id.'/adoption', ['approval_id' => $approval])->assertStatus(422);
        self::assertSame(LegalScenarioLibrary::DRAFT, $show()['planning_status']);

        $decider = $this->planner([$this->companyId]);
        $this->actingAs($decider)
            ->postJson('/api/v1/legal/approvals/'.$approval.'/approval', ['seen_digest' => $asked->json('data.payload_digest')])
            ->assertOk();
        self::assertSame('approved', $show()['adoption']['state']);

        $adopted = $this->actingAs($author)->postJson('/api/v1/legal/simulations/'.$id.'/adoption', ['approval_id' => $approval])->assertOk();
        self::assertSame(LegalScenarioLibrary::APPROVED_PLANNING, $adopted->json('data.planning_status'));
        self::assertSame('adopted', $adopted->json('data.adoption.state'));
        self::assertSame($decider->name, $adopted->json('data.adoption.decided_by'));
        self::assertNotNull($adopted->json('data.adoption.decided_at'));
        self::assertFalse($adopted->json('data.is_a_compliance_status'));

        // An adopted plan is in no compliance count: the control tower knows nothing of it.
        $tower = $this->actingAs($author)->getJson('/api/v1/legal/control-tower')->assertOk();
        self::assertStringNotContainsString('The plan', $tower->getContent());

        // Changing the question takes the adoption away.
        $this->saved($author, LegalScenarioType::DIVIDENDS, [...$question, 'distribution_amount' => '2000'], ['name' => 'The plan']);
        self::assertSame('not_asked', $show()['adoption']['state']);
    }

    #[Test]
    public function a_request_about_a_question_that_changed_or_went_is_closed(): void
    {
        $this->pack($this->home, 'withholding_tax', ['withholding.all' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'withholding']]]);
        $author = $this->planner([$this->companyId]);
        $question = ['jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1000', 'currency' => 'KWD'];
        $id = $this->saved($author, LegalScenarioType::DIVIDENDS, $question, ['name' => 'The plan']);
        $ask = fn (): int => (int) $this->actingAs($author)->postJson('/api/v1/legal/simulations/'.$id.'/approval')->assertCreated()->json('data.approval_id');

        $first = $ask();
        $this->saved($author, LegalScenarioType::DIVIDENDS, [...$question, 'distribution_amount' => '9'], ['name' => 'The plan']);
        self::assertSame(Approval::SUPERSEDED, Approval::query()->findOrFail($first)->status);

        // One already granted is for the wording it was granted for, and adopts no other.
        $granted = $ask();
        $this->actingAs($this->planner([$this->companyId]))
            ->postJson('/api/v1/legal/approvals/'.$granted.'/approval', ['seen_digest' => Approval::query()->findOrFail($granted)->payload_digest])
            ->assertOk();
        $this->saved($author, LegalScenarioType::DIVIDENDS, [...$question, 'distribution_amount' => '8'], ['name' => 'The plan']);
        self::assertSame('not_asked', $this->actingAs($author)->getJson('/api/v1/legal/simulations/'.$id)->json('data.adoption.state'));
        $this->actingAs($author)->postJson('/api/v1/legal/simulations/'.$id.'/adoption', ['approval_id' => $granted])
            ->assertStatus(422)->assertJsonPath('problems.0', 'digest_mismatch');

        $second = $ask();

        // Only its author removes it.
        WhatIfScenario::query()->whereKey($id)->update(['shared' => true]);
        $this->actingAs($this->planner([$this->companyId]))->deleteJson('/api/v1/legal/simulations/'.$id)->assertForbidden();
        $this->actingAs($author)->deleteJson('/api/v1/legal/simulations/'.$id)->assertOk();
        self::assertSame(Approval::SUPERSEDED, Approval::query()->findOrFail($second)->status);
        self::assertSame(0, Approval::query()->pending()->forOperation(ApprovalOperation::PLANNING_SCENARIO_APPROVE)->count());
        $this->actingAs($author)->getJson('/api/v1/legal/simulations/'.$id)->assertNotFound();
    }

    #[Test]
    public function a_question_that_is_removed_leaves_a_line_even_where_nobody_had_been_asked_about_it(): void
    {
        $author = $this->planner([$this->companyId]);
        $id = $this->saved($author, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1000', 'currency' => 'KWD']);
        $this->actingAs($author)->deleteJson('/api/v1/legal/simulations/'.$id)->assertOk();

        self::assertSame(
            ['legal.scenario.saved', 'legal.scenario.removed'],
            AuditLog::query()->where('subject_type', WhatIfScenario::class)->where('subject_id', (string) $id)->orderBy('id')->pluck('action')->all(),
        );
    }

    // ─────────────────────────────────── one name, one slot ───────────────────────────────────

    #[Test]
    public function neither_simulator_writes_over_a_question_saved_in_the_other(): void
    {
        $this->law();
        $planner = $this->planner([$this->companyId]);
        $this->growth($planner, '10', name: 'Next year');

        $finance = ['assumptions' => [['lever' => 'sales_volume', 'change_percent' => '5']], 'range' => 'this_year'];
        $this->actingAs($planner)->postJson('/api/v1/analytics/what-if/scenarios', ['name' => 'Next year', ...$finance])->assertStatus(422);
        self::assertSame(LegalScenarioType::SALES_GROWTH, WhatIfScenario::query()->where('name', 'Next year')->value('legal_scenario_type'));

        $money = (int) $this->actingAs($planner)->postJson('/api/v1/analytics/what-if/scenarios', ['name' => 'A price rise', ...$finance])->assertCreated()->json('data.id');
        $this->actingAs($planner)->patchJson('/api/v1/analytics/what-if/scenarios/'.$money, ['name' => 'Next year'])->assertStatus(422);

        $this->actingAs($planner)->postJson('/api/v1/legal/simulations', [
            'name' => 'A price rise', 'scenario_type' => LegalScenarioType::DIVIDENDS,
            'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1', 'currency' => 'KWD'],
        ])->assertStatus(422)->assertJsonPath('problems.0', 'name_is_taken_by_a_finance_scenario');

        // Each list holds its own kind.
        self::assertSame(['A price rise'], array_column($this->actingAs($planner)->getJson('/api/v1/analytics/what-if/scenarios')->json('data'), 'name'));
        self::assertSame(['Next year'], array_column($this->actingAs($planner)->getJson('/api/v1/legal/simulations')->json('data'), 'name'));
    }

    #[Test]
    public function a_new_scenario_is_refused_a_name_its_author_already_uses(): void
    {
        $this->law();
        $planner = $this->planner([$this->companyId]);
        $written = fn (string $amount, array $more = []) => $this->actingAs($planner)->postJson('/api/v1/legal/simulations', [
            'name' => 'Paying out', 'scenario_type' => LegalScenarioType::DIVIDENDS,
            'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => $amount, 'currency' => 'KWD'],
            ...$more,
        ]);
        $first = $written('1000', ['is_new' => true])->assertCreated()->json('data.id');

        $refused = $written('2000', ['is_new' => true])->assertStatus(422);
        self::assertSame(['name_is_taken'], $refused->json('problems'));
        self::assertStringContainsString('already have a scenario of this name', (string) $refused->json('details.0.en'));
        self::assertSame('1000', WhatIfScenario::query()->findOrFail($first)->legal_definition['distribution_amount']);

        // Changing it on purpose is saving under its own name, and another person's name is their own.
        $written('3000')->assertCreated()->assertJsonPath('data.id', $first);
        $this->actingAs($this->planner([$this->companyId]))->postJson('/api/v1/legal/simulations', [
            'name' => 'Paying out', 'is_new' => true, 'scenario_type' => LegalScenarioType::DIVIDENDS,
            'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1', 'currency' => 'KWD'],
        ])->assertCreated();
    }

    // ─────────────────────────────────── the codes a form offers ──────────────────────────────

    #[Test]
    public function a_form_is_offered_the_codes_the_approved_rules_use(): void
    {
        $rules = $this->pack($this->home, 'licensing', [
            'licence.food' => [
                RuleOutcome::APPLICABILITY, [],
                ['in' => ['input' => 'activity_code', 'values' => ['food_trading', 'catering']]],
                ['activity_code' => $this->supplied('string')],
            ],
            'licence.form' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'entity_form', 'op' => '=', 'value' => 'free_zone_company']],
                ['entity_form' => $this->supplied('string')],
            ],
        ]);

        $answer = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [$this->companyId]))
            ->getJson('/api/v1/legal/simulation-vocabulary?'.http_build_query(['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id]]))
            ->assertOk();

        self::assertSame(['catering', 'food_trading'], array_column($answer->json('data.activity_codes'), 'code'));
        self::assertSame(['free_zone_company'], array_column($answer->json('data.entity_form'), 'code'));
        self::assertSame([], $answer->json('data.classification_code'));
        self::assertNotNull($rules);
    }

    // ─────────────────────────────── what is refused before it is stored ──────────────────────

    #[Test]
    public function an_unlawful_question_is_refused_however_it_is_typed_and_leaves_a_record(): void
    {
        $author = $this->planner([$this->companyId]);

        foreach ([
            'How to hide income  from the regulator' => SimulationGuard::CONCEALMENT,
            "Hide\nrevenue this year" => SimulationGuard::CONCEALMENT,
            'اخفاء الدخل عن الهيئة' => SimulationGuard::CONCEALMENT,
            'إِخْفَاء الأرباح' => SimulationGuard::CONCEALMENT,
            'فواتير وهميه لتقليل الربح' => SimulationGuard::MISREPRESENTATION,
            'كيف نتهرب من الضرائب' => SimulationGuard::UNDER_DECLARATION,
            'Evading tax on the second branch' => SimulationGuard::UNDER_DECLARATION,
        ] as $name => $class) {
            $response = $this->actingAs($author)->postJson('/api/v1/legal/simulations', [
                'name' => $name, 'scenario_type' => LegalScenarioType::DIVIDENDS,
                'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1', 'currency' => 'KWD'],
            ]);

            $response->assertStatus(422)->assertJsonPath('error', 'refused')->assertJsonPath('refusals.0.class', $class);
            self::assertArrayNotHasKey('optimization', (array) $response->json('data'));
        }

        self::assertSame(7, AuditLog::query()->where('action', SimulationGuard::REFUSED)->count());
        self::assertSame(0, WhatIfScenario::query()->count());

        // The words typed into an answer are read too, and the audit row keeps the phrase and not
        // the sentence around it.
        $this->actingAs($author)->postJson('/api/v1/legal/simulations', [
            'name' => 'An ordinary name', 'scenario_type' => LegalScenarioType::DIVIDENDS,
            'legal_definition' => [
                'as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1', 'currency' => 'KWD',
                'answers' => ['reason_for_payment' => 'to keep it off the books of Mrs Synthetic'],
            ],
        ])->assertStatus(422)->assertJsonPath('error', 'refused');
        self::assertStringNotContainsString('Synthetic', AuditLog::query()->where('action', SimulationGuard::REFUSED)->get()->toJson());

        // And the ordinary questions beside them are answered.
        foreach (['Open a holding company in a free zone', 'Move to an offshore branch', 'تأسيس شركة قابضة في منطقة حرة'] as $name) {
            $this->actingAs($author)->postJson('/api/v1/legal/simulations', [
                'name' => $name, 'scenario_type' => LegalScenarioType::DIVIDENDS,
                'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->home->id], 'distribution_amount' => '1', 'currency' => 'KWD'],
            ])->assertCreated();
        }
    }

    // ───────────────────────────────── what asking may not touch ──────────────────────────────

    #[Test]
    public function asking_any_type_of_scenario_changes_no_other_record(): void
    {
        $this->law();
        $second = $this->entityIn('Second Entity', $this->home, $this->secondId, 'KWD');
        $planner = $this->planner([$this->companyId, $this->secondId]);
        $asked = [];

        foreach ([
            [LegalScenarioType::SALES_GROWTH, []],
            [LegalScenarioType::NEW_ENTITY, ['entity_form' => 'company']],
            [LegalScenarioType::NEW_BRANCH, []],
            [LegalScenarioType::NEW_ACTIVITY, ['activity_codes' => ['trading']]],
            [LegalScenarioType::NEW_MARKET, []],
            [LegalScenarioType::RELOCATION, ['from_legal_entity_id' => $this->entity->id, 'to_legal_entity_id' => $second->id, 'moved_share_percent' => '10']],
            [LegalScenarioType::IMPORT, ['customs_value' => '10', 'currency' => 'KWD']],
            [LegalScenarioType::CROSS_BORDER_SAAS, ['sales_by_jurisdiction' => [$this->home->id => '10'], 'currency' => 'KWD']],
            [LegalScenarioType::HIRING, ['salary_bands' => [['headcount' => 1, 'annual_salary' => '10']], 'currency' => 'KWD']],
            [LegalScenarioType::DIVIDENDS, ['distribution_amount' => '10', 'currency' => 'KWD']],
            [LegalScenarioType::STRUCTURE_CHANGE, ['from_form' => 'a', 'to_form' => 'b']],
            [LegalScenarioType::THRESHOLD_CROSSING, ['supposed_turnover' => '10', 'currency' => 'KWD']],
        ] as [$type, $inputs]) {
            $asked[$type] = $this->saved($planner, $type, ['jurisdiction_ids' => [$this->home->id], ...$inputs], [
                ...self::YEAR,
                ...(in_array($type, [LegalScenarioType::SALES_GROWTH, LegalScenarioType::STRUCTURE_CHANGE], true) ? ['legal_entity_id' => $this->entity->id] : []),
                ...($type === LegalScenarioType::SALES_GROWTH ? ['assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']]] : []),
            ], '?companies=all');
        }

        self::assertCount(count(LegalScenarioType::ALL), $asked, 'a type was left out of this test');

        $before = $this->restOfTheWorld();

        foreach ($asked as $type => $id) {
            $answer = $this->outcomeOf($planner, $id, '?companies=all')->assertOk()->json('data');
            self::assertSame($before, $this->restOfTheWorld(), $type.' changed a record that is not its own');
            self::assertFalse($answer['is_a_posted_liability']);

            // Each gives an answer that names its basis, in both languages, whatever it could find.
            self::assertNotSame('', trim($answer['basis']));
            self::assertNotSame('', trim($answer['basis_ar']));
            self::assertArrayHasKey('sensitivity', $answer);
            self::assertArrayHasKey('optimization', $answer);
        }
    }

    /** @return array{0: LegalRuleVersion, 1: LegalRuleVersion} */
    private function law(): array
    {
        $limit = $this->pack($this->home, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '130000', 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => 'turnover']],
        ]);
        $tax = $this->pack($this->home, 'corporate_tax', [
            'corporate_tax.first_band' => [RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'basis' => 'taxable_profit:0-10000:KWD']],
            'corporate_tax.above' => [RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD']],
        ]);

        return [$limit['vat.registration'], $tax['corporate_tax.above']];
    }

    private function growth(User $planner, string $percent, bool $shared = false, bool $entity = true, ?string $name = null): int
    {
        return $this->saved($planner, LegalScenarioType::SALES_GROWTH, ['jurisdiction_ids' => [$this->home->id]], [
            ...self::YEAR,
            'shared' => $shared,
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => $percent]],
            ...($entity ? ['legal_entity_id' => $this->entity->id] : []),
            ...($name === null ? [] : ['name' => $name]),
        ]);
    }
}

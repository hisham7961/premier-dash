<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlanVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** A plan is written, handed in and approved, and what was approved stays as it was. */
final class PlansAreWrittenAndApprovedTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans();
        $this->weAre();
    }

    #[Test]
    public function a_plan_starts_from_the_figure_of_the_books_and_that_start_does_not_move_with_a_later_save(): void
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000.500');
        $plan = $this->begun();
        $told = $this->say('GET', "plans/{$plan}")->assertOk();

        $told->assertJsonPath('data.version.objectives.0.key_results.0.baseline.value', '1000.500')->assertJsonPath('data.version.objectives.0.key_results.0.baseline.currency', 'KWD')
            ->assertJsonPath('data.version.objectives.0.key_results.0.baseline_on', '2026-06-30')->assertJsonPath('data.version.objectives.0.key_results.0.target', '2000')
            ->assertJsonPath('data.version.budget.0.amount', '500.000')->assertJsonPath('data.version.withheld', false)->assertJsonPath('data.version.may.write', true);

        $this->travelTo('2026-08-15 09:00:00');
        $this->mirror('ours')->invoice('S/202607', '2026-07-10', ['untaxed' => '3000']);
        $objectives = $this->aPlan()['objectives'];
        $objectives[0]['key_results'][0]['target'] = '2500';
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'objectives' => $objectives])->assertOk()
            ->assertJsonPath('data.version.objectives.0.key_results.0.baseline.value', '1000.500')->assertJsonPath('data.version.objectives.0.key_results.0.baseline_on', '2026-06-30')->assertJsonPath('data.version.revision', 2);
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'summary' => 'Late'])->assertStatus(409)->assertJsonPath('problems.0', 'somebody_wrote_meanwhile');
    }

    #[Test]
    public function a_yes_is_given_by_somebody_else_with_a_password_to_exactly_what_was_read(): void
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $plan = $this->begun();
        $digest = $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => 1])->assertOk()->assertJsonPath('data.version.state.value', 'waiting')->json('data.version.digest');

        $this->yes($plan, 1, $digest, $this->insider)->assertForbidden();
        $this->assertNotSame(200, $this->yes($plan, 1, $digest, fresh: false)->status());
        $this->assertContains($this->yes($plan, 1, str_repeat('0', 64))->status(), [403, 422]);
        $this->assertSame('waiting', $this->stateOf($plan, 1));

        $this->yes($plan, 1, $digest)->assertOk()->assertJsonPath('data.version_in_force', 1)->assertJsonPath('data.state.value', 'in_force')->assertJsonPath('data.version.decided_by', $this->decider->name);
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'summary' => 'Afterwards'])->assertStatus(422)->assertJsonPath('problems.0', 'not_a_draft');
    }

    #[Test]
    public function what_was_approved_cannot_be_changed_in_the_database_either(): void
    {
        $plan = $this->inForce();

        $this->expectException(QueryException::class);
        $this->unattended($this->ours, static fn () => StrategyKeyResult::query()->whateverItNeeds()->whereHas('version', static fn ($its) => $its->where('strategy_plan_id', $plan))->update(['target' => '1']));
    }

    #[Test]
    public function a_change_of_a_plan_in_force_is_a_new_version_that_says_why_and_what_is_given_up(): void
    {
        $plan = $this->inForce();
        $this->say('POST', "plans/{$plan}/versions")->assertCreated()->assertJsonPath('data.version.version', 2)->assertJsonPath('data.version.written_on', 1)->assertJsonPath('data.version_in_force', 1);
        $objectives = $this->aPlan()['objectives'];
        $objectives[0]['key_results'][0]['target'] = '1500';
        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => 1, 'objectives' => $objectives])->assertOk();
        $this->assertEqualsCanonicalizing(['because_is_missing', 'trade_off_is_missing'], $this->say('POST', "plans/{$plan}/versions/2/submit", ['revision' => 2])->assertStatus(422)->json('problems'));

        $difference = $this->say('GET', "plans/{$plan}/difference?to=2")->assertOk()->assertJsonPath('data.from', 1)->assertJsonPath('data.is_material', true);
        $this->assertSame([['key' => 'sales', 'name' => 'Sales in a month', 'was' => '2000 2027-06-30', 'now' => '1500 2027-06-30']], $difference->json('data.easier_targets'));
        $this->assertSame([['part' => 'key_results', 'key' => 'sales', 'name' => 'Sales in a month', 'how' => 'changed', 'fields' => [['field' => 'target', 'was' => '2000', 'now' => '1500']], 'is_material' => true]], $difference->json('data.changes'));

        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => 2, 'because' => 'Fewer visitors', 'trade_off' => 'A smaller goal'])->assertOk();
        $this->approved($plan, 2);
        $this->assertSame(['replaced', 'in_force'], [$this->stateOf($plan, 1), $this->stateOf($plan, 2)]);
        $this->say('GET', "plans/{$plan}?version=1")->assertJsonPath('data.version.objectives.0.key_results.0.target', '2000');
    }

    #[Test]
    public function a_refusal_says_why_and_a_new_draft_can_be_written_on_what_was_refused(): void
    {
        $plan = $this->begun();
        $digest = $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => 1])->assertOk()->json('data.version.digest');
        $this->say('POST', "plans/{$plan}/versions/1/refuse", ['digest' => $digest], $this->decider)->assertStatus(422);
        $this->say('POST', "plans/{$plan}/versions/1/refuse", ['digest' => $digest, 'note' => 'Too dear'], $this->decider)->assertOk()->assertJsonPath('data.version.state.value', 'refused')->assertJsonPath('data.version.decision_note', 'Too dear');
        $this->say('POST', "plans/{$plan}/versions")->assertCreated()->assertJsonPath('data.version.version', 2)->assertJsonPath('data.version.objectives.0.key', 'more-sales');
    }

    #[Test]
    public function what_was_handed_in_can_be_taken_back_and_written_on(): void
    {
        $plan = $this->begun();
        $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => 1])->assertOk();
        $this->say('POST', "plans/{$plan}/versions/1/withdraw")->assertOk()->assertJsonPath('data.version.state.value', 'draft');
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'summary' => 'Once more'])->assertOk();
        $this->say('POST', "plans/{$plan}/versions/1/leave")->assertOk()->assertJsonPath('data.version.state.value', 'left');
    }

    #[Test]
    public function where_the_law_stands_in_the_way_nobody_can_say_yes(): void
    {
        $this->theLawSays(LegalStanding::BLOCKED);
        $plan = $this->begun();
        $digest = $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => 1])->assertOk()->json('data.version.digest');

        $this->yes($plan, 1, $digest)->assertStatus(422)->assertJsonPath('problems.0', 'law_blocks_it');
        $this->assertSame('waiting', $this->stateOf($plan, 1));
        $open = array_column($this->say('GET', "plans/{$plan}")->assertDontSee('Invented hindrance')->json('data.version.open'), 'said', 'what');
        $this->assertDoesNotMatchRegularExpression('/^[A-Z]{2}:/', $open['law_not_permitted']['text'], 'A country is called by its name.');
        $this->assertDoesNotMatchRegularExpression('/^[A-Z]{2}:/', $open['law_not_permitted']['text_ar']);
    }

    #[Test]
    public function whoever_may_not_see_a_part_is_told_so_and_can_neither_change_nor_approve_it(): void
    {
        $plan = $this->begun();
        $without = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]);
        $told = $this->say('GET', "plans/{$plan}", by: $without)->assertOk()->assertJsonPath('data.version.withheld', true)->assertJsonPath('data.version.objectives.0.key_results', []);
        $this->assertStringNotContainsString('Sales in a month', (string) $told->getContent());

        $told->assertJsonPath('data.version.budget', null)->assertJsonPath('data.version.initiatives.0.budget', null)->assertJsonPath('data.version.initiatives.0.money_is_withheld', true);
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'initiatives' => []], $without)->assertStatus(422)->assertJsonPath('problems.0', 'part_not_shown');

        $objectives = [['key' => 'other', 'name' => 'Something else']];
        $this->say('PATCH', "plans/{$plan}/versions/1", ['revision' => 1, 'objectives' => $objectives], $without)->assertStatus(422)->assertJsonPath('problems.0', 'part_not_shown');
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyKeyResult::query()->whateverItNeeds()->count()));
    }

    #[Test]
    public function what_does_not_fit_together_is_refused_and_leaves_nothing_behind(): void
    {
        $plan = $this->aPlan();
        $refused = fn (array $with): array => $this->say('POST', 'plans', [...$plan, ...$with])->assertStatus(422)->json('problems') ?? [];

        $this->assertContains('days_not_in_order', $refused(['starts_on' => '2027-07-01']));
        $this->assertContains('day_outside_the_plan', $refused(['ends_on' => '2026-09-30']));
        $this->assertSame(['waits_for_itself'], $refused(['initiatives' => [['key' => 'one', 'name' => 'One', 'waits_for' => ['two']], ['key' => 'two', 'name' => 'Two', 'waits_for' => ['one']]]]));
        $this->assertSame(['objective_not_there'], $refused(['initiatives' => [['key' => 'one', 'name' => 'One', 'objective_keys' => ['nowhere']]]]));
        $this->assertSame(['needs_a_source'], $refused(['initiatives' => [['key' => 'one', 'name' => 'One', 'budget' => ['amount' => '1', 'currency' => 'KWD', 'basis' => 'quoted']]]]));
        $this->assertSame(['person_may_not_see_it'], $refused(['owner_id' => (int) $this->userWith([], [])->id]));
        $this->assertSame(['not_in_the_profile'], $refused(['offer_keys' => ['offer:nothing']]));
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyPlanVersion::query()->whateverItNeeds()->count()));
    }

    #[Test]
    public function of_two_ways_to_one_end_one_is_followed_and_both_stand_side_by_side(): void
    {
        $first = $this->inForce();
        $second = $this->begun(['name' => 'Open a shop', 'instead_of' => $first, 'initiatives' => [['key' => 'shop', 'name' => 'Open it', 'budget' => ['amount' => '900', 'currency' => 'SAR', 'basis' => 'assumed']]]]);
        $side = $this->say('GET', "plan-comparison?plans[]={$first}&plans[]={$second}")->assertOk();
        $this->assertSame([[$first, '500.000', 'KWD'], [$second, '900.00', 'SAR']], array_map(static fn (array $one): array => [$one['id'], $one['budget'][0]['amount'], $one['budget'][0]['currency']], $side->json('data.plans')));

        $this->approved($second, 1);
        $this->say('GET', "plans/{$first}")->assertJsonPath('data.state.value', 'replaced');
        $this->say('GET', 'plans?state=in_force')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $second);
    }

    #[Test]
    public function work_with_a_calculation_shows_every_case_of_the_engine_and_a_bad_one_names_its_field(): void
    {
        $line = static fn (string $key, string $kind, array $amounts): array => ['key' => $key, 'name' => $key, 'kind' => $kind, 'currency' => 'KWD', 'basis' => 'assumed', 'amounts' => $amounts];
        $project = ['currency' => 'KWD', 'starts_on' => '2026-08-01', 'months' => 4, 'lines' => [$line('shop', 'outlay', ['1000']), $line('sold', 'revenue', ['600', '600', '600', '600']), $line('goods', 'variable_cost', ['200', '200', '200', '200'])]];
        $work = [['key' => 'shop', 'name' => 'Open a shop', 'project' => $project]];
        $first = $this->begun(['initiatives' => $work]);

        // Four months of 400 against 1000 at the start.
        $side = $this->say('GET', "plan-comparison?plans[]={$first}&plans[]=".$this->begun(['name' => 'Another way', 'instead_of' => $first]))->assertOk();
        $this->assertSame('600.000', $side->json('data.plans.0.work.0.cases.base.figures.net_cash.value'));
        // The first 400 come on the day of the start, so 600 are left for a month and a half.
        $this->assertSame(['1.50', '60.00'], [$side->json('data.plans.0.work.0.cases.base.figures.payback_months.value'), $side->json('data.plans.0.work.0.cases.base.figures.roi.value')]);
        $this->say('GET', "plans/{$first}/roadmap")->assertOk()->assertJsonPath('data.lines.0.project.months', 4);
        // The months one by one are many times the rest of a plan, so they are not told with it, and beside the days only the cases are.
        $told = $this->say('GET', 'plans/'.$side->json('data.plans.0.id'))->assertOk()->assertJsonMissingPath('data.version.initiatives.0.figures.cases.base.months');
        $this->assertNotEmpty($told->json('data.version.initiatives.0.figures.sensitivity'));
        $this->say('GET', 'plans/'.$side->json('data.plans.0.id').'/roadmap')->assertOk()->assertJsonPath('data.lines.0.figures.cases.base.figures.net_cash.value', '600.000')
            ->assertJsonMissingPath('data.lines.0.figures.sensitivity');
        $this->say('POST', 'plans', $this->aPlan(['initiatives' => [[...$work[0], 'project' => [...$project, 'months' => 0]]]]))->assertStatus(422)->assertJsonPath('errors_ar', static fn (array $told): bool => $told !== []);
    }

    #[Test]
    public function a_plan_is_held_against_the_budget_the_company_named_for_as_long_as_it_names_it(): void
    {
        // It asks for 500.
        $plan = $this->begun();
        $budget = static fn (string $amount): array => [Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => $amount, 'currency' => 'KWD'], needs: [P::STRATEGY_VIEW_FINANCE])]];

        foreach ([[[], false], [$budget('500'), false], [$budget('499.999'), true], [$budget('900'), false]] as [$more, $isMore]) {
            $this->travel(1)->minutes();
            $this->weAre(more: $more);
            $this->assertSame($isMore, in_array('more_than_the_limit', array_column($this->say('GET', "plans/{$plan}")->assertOk()->json('data.version.open'), 'what'), true), json_encode($more));
        }
    }

    #[Test]
    public function a_plan_of_another_company_is_not_there(): void
    {
        $plan = $this->begun();

        $this->actingAs($this->insider)->getJson($this->at("plans/{$plan}", $this->ownBooks))->assertNotFound();
        $this->actingAs($this->insider)->getJson($this->at('plans', $this->theirs))->assertNotFound();
        $this->say('POST', 'plans', $this->aPlan(), $this->decider)->assertForbidden();
    }

    private function stateOf(int $plan, int $version): string
    {
        return $this->unattended($this->ours, static fn (): string => StrategyPlanVersion::query()->whateverItNeeds()->where('strategy_plan_id', $plan)->where('version', $version)->value('state'));
    }
}

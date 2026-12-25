<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Planning\PlanLinks;
use App\Domain\Strategy\Planning\PlansAtWork;
use App\Domain\Strategy\Planning\PlansTold;
use App\Domain\Strategy\Planning\ReviewsPlansWeekly;
use App\Domain\Strategy\Planning\StrategicHealth;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\Budget;
use App\Models\StrategyParty;
use App\Models\StrategyPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** What the plans say on the surfaces of the center, how healthy a company stands, and what hangs on a plan. */
final class WhatPlansTellTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans([P::LEGAL_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::SALES_VIEW_SUBSCRIPTIONS, P::FINANCE_VIEW_BANK_BALANCES]);
        $this->weAre();
    }

    #[Test]
    public function health_is_worked_out_of_what_is_known_and_a_missing_part_is_no_nought(): void
    {
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2024-07-01', '2025-06-30', '1000');
        $this->weSold('2025-07-01', '2026-06-30', '1200');
        $told = $this->say('GET', 'strategic-health')->assertOk()->assertJsonPath('data.is_shown', true);
        $parts = array_column($told->json('data.score.parts'), null, 'key');

        // A fifth more than the year before is 50 and 20. The law is clear in the one place there is.
        $this->assertSame(['70.0', '100'], [$parts['growth']['value'], $parts['legal']['value']]);
        $this->assertNull($parts['competitive']['value']);
        $this->assertNotNull($parts['competitive']['missing']['text_ar'] ?? $parts['competitive']['why_missing']['text_ar'] ?? null);
        $this->assertNotNull($told->json('data.comparable.text'));
        $this->assertLessThan(100, (float) $told->json('data.score.coverage'));
    }

    /** The page shows one decimal and cuts what follows it. The control tower says the same figure. */
    #[Test]
    public function the_tower_says_how_healthy_the_company_is_with_the_figure_of_its_page(): void
    {
        $this->theLawSays(LegalStanding::CLEAR);
        $this->weSold('2024-07-01', '2025-06-30', '1000');
        $this->weSold('2025-07-01', '2026-06-30', '1200');
        $this->unattended($this->ours, fn (): bool => app(PlansAtWork::class)->weigh($this->who()));
        $worked = (array) DB::table('strategy_scores')->latest('id')->first();
        DB::table('strategy_scores')->insert(['value' => '57.98', 'coverage' => '80', 'worked_on' => '2026-07-16'] + array_diff_key($worked, ['id' => 0]));

        $cards = $this->readingAs($this->insider, fn (): array => app(PlansTold::class)->cards(new TowerAsk($this->who()->without($this->insider), $this->insider, DateRange::of('2026-07-01', '2026-07-31'))));
        $this->assertSame('It stands at 57.9 of 100.', $cards[0]->said->in('en'));

        $row = $this->readingAs($this->insider, fn () => app(PlansTold::class)->row($this->ours, $this->insider));
        $this->assertSame('57.9', $row->facts[0]->value);
    }

    #[Test]
    public function what_a_company_lives_of_is_named_in_words_beside_its_health(): void
    {
        $this->assertSame(['en' => 'Commission, Sells goods', 'ar' => 'عمولات، بيع البضائع'], StrategicHealth::kindInWords('commission+sells_goods'));
        $this->assertSame('strategy_plans.portfolio.unknown_kind', StrategicHealth::kindInWords(null)->key);
    }

    #[Test]
    public function what_stands_in_the_way_is_told_beside_any_value_and_only_to_whoever_may_see_it(): void
    {
        $this->theLawSays(LegalStanding::BLOCKED);
        $this->say('GET', 'strategic-health')->assertOk()->assertJsonPath('data.score.blockers.0.key', 'strategy_plans.health.blockers.law');
        $this->say('GET', 'strategic-health', by: $this->decider)->assertOk()->assertJsonPath('data.is_shown', false)->assertJsonPath('data.score', null);
        $this->unattended($this->ours, fn (): bool => app(PlansAtWork::class)->weigh($this->who()));
        $this->say('GET', 'strategic-health')->assertJsonPath('data.trend.points.0.on', '2026-07-15');
    }

    #[Test]
    public function what_a_reader_lacks_for_the_score_is_told_by_its_name_and_so_is_each_part(): void
    {
        $told = $this->say('GET', 'strategic-health', by: $this->decider)->assertOk()->assertJsonPath('data.names.growth.text', 'Growth')->assertJsonPath('data.names.growth.text_ar', 'النمو');
        $lacks = array_column($told->json('data.needs'), null, 'key');
        $this->assertSame(['Open the Legal & Compliance Center', true], [$lacks[P::LEGAL_VIEW]['text'], $lacks[P::LEGAL_VIEW]['text_ar'] !== '']);
    }

    #[Test]
    public function a_difference_names_people_themes_and_products_and_not_the_keys_they_are_kept_by(): void
    {
        $plan = $this->inForce();
        $revision = $this->say('POST', "plans/{$plan}/versions")->assertCreated()->json('data.version.revision');
        $goal = $this->aPlan()['objectives'][0];
        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => $revision, 'offer_keys' => ['offer:cream'], 'themes' => [['key' => 'home', 'name' => 'Stay at home']], 'objectives' => [[...$goal, 'theme_key' => 'home', 'person_id' => (int) $this->decider->id]]])->assertOk()->assertJsonPath('data.version.offers.0.text', 'Rose cream');
        $changes = array_column($this->say('GET', "plans/{$plan}/difference?to=2")->assertOk()->json('data.changes'), 'fields', 'part');
        $fields = array_column($changes['objectives'], null, 'field');

        $this->assertSame([['Growth', 'Stay at home'], [$this->insider->name, $this->decider->name]], [[$fields['theme_key']['was'], $fields['theme_key']['now']], [$fields['person_id']['was'], $fields['person_id']['now']]]);
        $this->assertSame([[], 'Rose cream'], [$changes['frame'][0]['was'], $changes['frame'][0]['now'][0]['text']]);
    }

    #[Test]
    public function an_assumption_that_watches_another_figure_tells_each_value_in_what_it_was_counted_in(): void
    {
        $this->weSold('2026-12-01', '2027-01-31', '1000');
        $line = ['key' => 'hold', 'text' => 'It stays', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'expected' => '1000', 'tolerance' => '10'];
        $plan = $this->inForce(['assumptions' => [$line]]);
        $revision = $this->say('POST', "plans/{$plan}/versions")->assertCreated()->json('data.version.revision');
        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => $revision, 'assumptions' => [['metric' => 'margin_percent', 'expected' => '40'] + $line]])->assertOk();

        $change = array_column($this->say('GET', "plans/{$plan}/difference?to=2")->assertOk()->json('data.changes'), null, 'part')['assumptions'];
        $this->assertSame(['1000', '40'], [array_column($change['fields'], 'was', 'field')['expected'], array_column($change['fields'], 'now', 'field')['expected']]);
        $this->assertSame(['was' => ['unit' => 'money', 'currency' => 'KWD'], 'now' => ['unit' => 'percent', 'currency' => null]], $change['counted_in']);
    }

    #[Test]
    public function evidence_can_be_chosen_before_it_belongs_to_anything(): void
    {
        $id = $this->say('POST', 'analyses', ['kind' => 'swot', 'name' => 'Invented analysis'])->json('data.id');
        $this->say('POST', "analyses/{$id}/items", ['place' => 'strength', 'text' => 'Customers come back', 'language' => 'en'])->assertCreated();
        $this->say('GET', 'plan-evidence?words=come+back')->assertOk()->assertJsonPath('data.0.quote', 'Customers come back')->assertJsonPath('data.0.role', null)->assertJsonPath('meta.total', 1);
        $this->say('GET', 'plan-evidence?words=nothing+like+it')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function what_a_goal_began_with_is_read_back_from_the_books_for_that_goal_alone(): void
    {
        $this->weSold('2026-06-01', '2026-06-30', '1000');
        $plan = $this->inForce();
        $this->say('GET', "plans/{$plan}/evidence")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'sales');
        $this->say('GET', "plans/{$plan}/evidence?key=sales")->assertOk()->assertJsonPath('data.rows.0.value', '1000.000')->assertJsonPath('data.rows.0.role', 'supports');
        $this->say('GET', "plans/{$plan}/evidence?key=nothing")->assertOk()->assertJsonPath('data.rows', []);
    }

    #[Test]
    public function the_surfaces_of_the_center_say_what_stands_waits_and_happened(): void
    {
        $this->assertSame([['plans.health', 'unknown'], ['plans.goals', 'unknown']], $this->cards());
        $plan = $this->begun();
        $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => 1])->assertOk();
        $waiting = fn (User $who): array => $this->readingAs($who, fn (): array => array_map(static fn ($one): array => [$one->kind, $one->isTheirs, $one->link], app(PlansTold::class)->waiting($this->ours, $who, new PutOff)));
        $this->assertSame([['plans.version', false, "/strategy/plans/{$plan}?version=1"]], $waiting($this->insider));
        $this->assertSame([['plans.version', true, "/strategy/plans/{$plan}?version=1"]], $waiting($this->decider));

        $this->yes($plan, 1, $this->say('GET', "plans/{$plan}", by: $this->decider)->json('data.version.digest'))->assertOk();
        $this->assertSame([], $waiting($this->decider));
        $this->travelTo('2026-11-02 09:00:00');
        $this->assertSame([['plans.health', 'unknown'], ['plans.goals', 'unknown'], ['plans.late', 'act']], $this->cards());

        $found = $this->readingAs($this->insider, fn (): array => array_map(static fn (Found $one): array => [$one->kind, $one->title], app(PlansTold::class)->find($this->ours, $this->insider, 'campaign', 5)));
        $this->assertSame([['initiative', 'Run a campaign']], $found);
        $part = $this->unattended($this->ours, fn () => app(PlansTold::class)->part(new BriefAsk($this->who(), DateRange::of('2026-07-01', '2026-07-31'))));
        $this->assertSame(['strategy_plans.brief.approved'], array_map(static fn ($one): string => $one->said->key, $part->facts));
        $this->assertNull($this->unattended($this->ours, fn () => app(PlansTold::class)->part(new BriefAsk($this->who(), DateRange::of('2026-10-01', '2026-10-31')))));
        $row = $this->readingAs($this->insider, fn () => app(PlansTold::class)->row($this->ours, $this->insider));
        $this->assertSame([['plans.health.unknown_kind', null], ['plans.in_force', '1'], ['plans.late', '1']], array_map(static fn ($one): array => [$one->key, $one->value], $row->facts));
    }

    #[Test]
    public function the_weekly_turn_is_taken_once_a_week_after_the_morning(): void
    {
        $turn = app(ReviewsPlansWeekly::class);

        $this->assertSame([null, '2026-W29', '2026-W30'], array_map(fn (string $at): ?string => $turn->dueSlot($this->ours, CarbonImmutable::parse($at)), ['2026-07-15 05:00', '2026-07-15 08:00', '2026-07-20 08:00']));
    }

    #[Test]
    public function a_record_of_another_piece_hangs_on_the_plan_through_every_version_of_it(): void
    {
        $this->app->bind('hanger', static fn () => new class implements HangsOnAPlan
        {
            public function kind(): string
            {
                return 'company';
            }

            public function model(): string
            {
                return StrategyParty::class;
            }

            public function tell(Knowledge $who, array $ids, User $reader): array
            {
                return StrategyParty::query()->whereKey($ids)->get()->keyBy('id')->map(static fn (StrategyParty $one): Found => new Found('company', (int) $one->id, $one->name, '/strategy/rivals/'.$one->id))->all();
            }
        });
        $this->app->tag(['hanger'], HangsOnAPlan::class);
        $plan = $this->inForce();
        $party = $this->unattended($this->ours, fn (): int => (int) StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Pier Cosmetics', 'state' => StrategyParty::SUGGESTED, 'found_by' => 'person', 'confidence' => ['level' => 'low', 'because' => ['key' => 'strategy_plans.title', 'with' => []]]])->id);
        $its = ['kind' => 'company', 'record_id' => $party, 'item' => 'theme', 'item_key' => 'growth', 'role' => 'threatens', 'because' => 'They grow too'];

        $this->say('POST', "plans/{$plan}/links", [...$its, 'item_key' => 'nowhere'])->assertStatus(422)->assertJsonPath('problems.0', 'item_not_there');
        $link = $this->say('POST', "plans/{$plan}/links", $its)->assertCreated()->assertJsonPath('data.links.0.record.title', 'Pier Cosmetics')->json('data.links.0.id');
        $this->assertSame('Growth', $this->readingAs($this->insider, fn (): array => app(PlanLinks::class)->of(StrategyParty::query()->findOrFail($party)))[0]['name']);
        $kinds = array_column($this->say('GET', 'plan-material')->assertOk()->json('data.can_hang'), 'text', 'key');
        $this->assertNotContains($kinds['company'] ?? '', ['', 'company']);
        $this->say('DELETE', "plans/{$plan}/links/{$link}")->assertOk()->assertJsonPath('data.links', []);
    }

    #[Test]
    public function what_a_plan_is_written_with_leaves_out_what_its_reader_may_not_see(): void
    {
        $all = $this->say('GET', 'plan-material')->assertOk();
        $this->assertContains('net_profit', array_column($all->json('data.figures'), 'id'));
        $this->assertEqualsCanonicalizing([(int) $this->insider->id, (int) $this->decider->id, (int) $this->owner->id], array_column($all->json('data.people'), 'id'));
        $few = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->say('GET', 'plan-material', by: $few)->assertOk()->assertJsonPath('data.figures', [])->assertJsonPath('data.budgets', []);
        $this->say('GET', 'plan-evidence')->assertOk()->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_budget_a_plan_may_rest_on_is_offered_with_its_amount_and_its_currency(): void
    {
        $behind = (int) $this->books['ours']->id;
        $budget = Budget::query()->create([
            'company_id' => $behind, 'measure' => 'operating_expenses', 'scope' => BudgetScope::COMPANY, 'member_key' => (string) $behind,
            'period_type' => 'month', 'period_start' => '2027-06-01', 'period_end' => '2027-06-30', 'amount' => '9000.000', 'currency_code' => 'KWD',
        ]);

        $offered = $this->say('GET', 'plan-material', by: $this->owner)->assertOk()->json('data.budgets');
        $this->assertSame([[(int) $budget->id, 'KWD']], array_map(static fn (array $one): array => [$one['id'], $one['currency']], $offered));
        $this->assertEqualsWithDelta(9000, (float) $offered[0]['amount'], 0.001);
    }

    #[Test]
    public function planned_work_is_given_to_somebody_who_may_open_it_and_a_plan_that_ended_says_why(): void
    {
        $plan = $this->inForce();
        $this->say('POST', "plans/{$plan}/tasks", ['initiative' => 'campaign', 'for' => (int) $this->decider->id])->assertCreated()->assertJsonPath('data.0.title', 'Run a campaign')->assertJsonPath('data.0.target_on', '2026-10-31');
        $this->say('POST', "plans/{$plan}/end", ['because' => 'The season is over'])->assertForbidden();
        $this->say('POST', "plans/{$plan}/end", ['because' => 'The season is over'], $this->decider)->assertOk()->assertJsonPath('data.state.value', 'ended')->assertJsonPath('data.ended.because', 'The season is over');
        $this->say('POST', "plans/{$plan}/versions")->assertStatus(422)->assertJsonPath('problems.0', 'plan_is_over');
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyPlan::query()->whateverItNeeds()->count()));
    }

    #[Test]
    public function without_a_provider_a_plan_has_no_words_of_a_model_and_is_whole_all_the_same(): void
    {
        $plan = $this->begun();
        $this->say('POST', "plans/{$plan}/words", ['language' => 'en'])->assertForbidden();
        $teller = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_USE_AI], [$this->books['ours']->id]);
        $this->say('POST', "plans/{$plan}/words", ['language' => 'en'], $teller)->assertOk()->assertJsonPath('data.words', null);
    }

    private function who(): Knowledge
    {
        return app(CompanyKnowledge::class)->of($this->ours);
    }

    /** @return list<array{0: string, 1: string}> */
    private function cards(): array
    {
        return $this->readingAs($this->insider, fn (): array => array_map(static fn ($one): array => [$one->key, $one->state],
            app(PlansTold::class)->cards(new TowerAsk($this->who()->without($this->insider), $this->insider, DateRange::of('2026-07-01', '2026-07-31')))));
    }
}

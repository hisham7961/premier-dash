<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Models\Approval;
use App\Models\Budget;
use App\Models\BudgetVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForAFigure;
use Tests\Support\PlansOfTheWorld;
use Tests\TestCase;

/** One person writes a budget, another approves it, a revision stands beside it, and what was measured stays measured. */
final class ABudgetHasVersionsTest extends TestCase
{
    use LooksForAFigure;
    use PlansOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans(more: [P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES]);
    }

    #[Test]
    public function nothing_is_measured_against_a_plan_nobody_approved(): void
    {
        $draft = $this->writes()->assertCreated()->assertJsonPath('data.state.value', 'draft')->assertJsonPath('data.number', 1)->json('data');
        $this->assertSame([[], []], [$this->onTheOlderPage(), $this->inForce()]);

        $this->asksFor($draft)->assertOk()->assertJsonPath('data.state.value', 'asked');
        $this->assertSame([[], []], [$this->onTheOlderPage(), $this->inForce()]);
        $this->answers($this->insider)->assertUnprocessable()->assertJsonPath('problems.0', 'needs_a_second_person');
        $this->answers($this->owner)->assertOk();

        $this->assertSame(array_fill(0, 12, '300'), array_values($this->onTheOlderPage()));
        $shown = $this->actingAs($this->insider)->getJson($this->at((string) $draft['id']))->assertOk()->json('data');
        $this->assertSame(['approved', $this->insider->name, $this->owner->name, '2026-01-01'], [$shown['state']['value'], $shown['written_by'], $shown['decided_by'], $shown['holds_from']]);
        $this->assertSame(['enterprise.budget.approved', 'enterprise.budget.drafted'], DB::table('audit_logs')->where('action', 'like', 'enterprise.budget.%')->orderBy('action')->pluck('action')->all());
        self::assertFigureNowhere('3600', DB::table('audit_logs')->where('action', 'like', 'enterprise.budget.%')->get()->toArray(), 'The trail is read by more people than the budget is.');
        self::assertFigureNowhere('3600', Approval::query()->withoutGlobalScopes()->latest('id')->value('payload'), 'And so is a request.');
    }

    #[Test]
    public function whoever_wrote_any_of_a_draft_does_not_approve_it(): void
    {
        $draft = $this->writes()->assertCreated()->json('data');
        $changed = $this->actingAs($this->owner)->putJson($this->at((string) $draft['id']), ['currency' => 'KWD', 'spread' => 'even', 'total' => '2400', 'why' => 'Less than that.', 'lock_version' => $draft['lock_version']])->assertOk()->json('data');
        $this->actingAs($this->insider)->putJson($this->at((string) $draft['id']), ['currency' => 'KWD', 'spread' => 'even', 'total' => '100', 'why' => 'Written over.', 'lock_version' => $draft['lock_version']])->assertConflict()->assertJsonPath('problems.0', 'changed_meanwhile');
        $this->asksFor($changed)->assertOk();
        $this->answers($this->owner)->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->assertSame([], $this->onTheOlderPage());
    }

    #[Test]
    public function a_revision_of_june_leaves_what_may_was_measured_against(): void
    {
        $first = $this->planned();
        $this->travelTo(CarbonImmutable::parse('2026-06-20 09:00', 'Asia/Kuwait'));
        $second = $this->planned(['total' => '6000', 'why' => 'A second season was added.']);

        $this->assertSame([2, 'approved', '2026-06-01'], [$second->number, $second->state, $second->holds_from->toDateString()]);
        $this->assertSame(['replaced', '3600.000000'], [$first->refresh()->state, (string) $first->total], 'What was approved stands as it was.');
        $this->assertSame(['300', '300', '300', '300', '300', '500', '500'], array_slice(array_values($this->onTheOlderPage()), 0, 7));

        // Asked for the day before the revision, June is what it was then as well.
        $this->assertSame(['300.000000', '500.000000'], array_column($this->inForce('2026-05-01', '2026-06-30')[0]->within('2026-05-01', '2026-06-30'), 'amount'));
        $this->assertSame(['300.000000', '300.000000'], array_column($this->inForce('2026-05-01', '2026-06-30', '2026-06-15')[0]->within('2026-05-01', '2026-06-30'), 'amount'));

        $both = $this->actingAs($this->insider)->getJson($this->at((string) $second->id))->assertOk()->json('data');
        $this->assertSame([[1, 'replaced', '3600.000000'], [2, 'approved', '6000.000000']], array_map(static fn (array $one): array => [$one['number'], $one['state']['value'], $one['total']], $both['versions']));
        $this->assertSame([['300.000000', 1], ['500.000000', 2]], [array_values($both['periods'][4]['holds']), array_values($both['periods'][5]['holds'])]);
    }

    #[Test]
    public function a_budget_set_by_hand_becomes_the_first_version_of_itself(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/budgets/plans', ['company_id' => $this->books['ours']->id, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => (string) $this->books['ours']->id, 'name' => 'Advertising', 'cadence' => 'monthly', 'amount' => '100', 'fiscal_year' => 2026, 'currency_code' => 'KWD'])->assertSuccessful();
        $before = DB::table('budgets')->orderBy('id')->get()->toJson();
        $this->assertSame(['1200.000000'], array_column($this->actingAs($this->insider)->getJson($this->at())->assertOk()->json('meta.by_hand'), 'total'));

        $draft = $this->writes(['total' => '2400'])->assertCreated()->assertJsonPath('data.number', 2)->json('data');
        $this->assertSame($before, DB::table('budgets')->orderBy('id')->get()->toJson(), 'A draft changes nothing of what stands.');
        $this->asksFor($draft)->assertOk();
        $this->answers($this->owner)->assertOk();

        $first = BudgetVersion::query()->withoutGlobalScopes()->where('number', 1)->sole();
        $this->assertSame(['was_there', 'replaced', '1200.000000', null], [$first->origin, $first->state, (string) $first->total, $first->decided_by]);
        $this->assertSame(['100', '200'], array_slice(array_values($this->onTheOlderPage()), 4, 2));

        // One person does not write over what two agreed on.
        $row = Budget::query()->withoutGlobalScopes()->where('period_start', '2026-08-01')->sole();
        $this->actingAs($this->owner)->patchJson("/api/v1/budgets/{$row->id}", ['amount' => '9'])->assertConflict()->assertJsonPath('error', 'budget_is_approved');
        $this->deleteJson("/api/v1/budgets/{$row->id}")->assertConflict();
        $plan = (int) DB::table('budget_plans')->value('id');
        $this->deleteJson("/api/v1/budgets/plans/{$plan}")->assertConflict();
        $this->patchJson("/api/v1/budgets/plans/{$plan}", ['amount' => '9000']);
        $this->assertSame('200', $this->onTheOlderPage()['2026-08-01']);
    }

    #[Test]
    public function a_refused_or_withdrawn_one_is_a_draft_again_and_may_be_thrown_away(): void
    {
        $draft = $this->writes()->assertCreated()->json('data');
        $this->writes()->assertConflict()->assertJsonPath('problems.0', 'in_work_already');
        $this->asksFor($draft)->assertOk();
        $this->actingAs($this->insider)->deleteJson($this->at((string) $draft['id']), ['lock_version' => 2])->assertConflict();
        $this->answers($this->owner, 'refusal')->assertOk();
        $again = $this->actingAs($this->insider)->getJson($this->at((string) $draft['id']))->assertOk()->assertJsonPath('data.last_answer.value', 'refused')->assertJsonPath('data.state.value', 'draft')->json('data');
        $this->deleteJson($this->at((string) $draft['id']), ['lock_version' => $again['lock_version']])->assertOk();
        $this->assertSame([0, 0], [BudgetVersion::query()->withoutGlobalScopes()->count(), DB::table('budget_version_periods')->count()]);
    }

    #[Test]
    public function what_the_release_before_wrote_over_an_approved_one_is_put_right_again(): void
    {
        $this->planned();
        $before = $this->onTheOlderPage();
        // A release that knows no versions fills in the columns it knows, and leaves this one empty in what it writes anew.
        DB::table('budgets')->where('period_start', '2026-07-01')->update(['amount' => '1', 'note' => 'Said by hand.']);
        DB::table('budgets')->where('period_start', '2026-08-01')->delete();
        DB::table('budgets')->insert([...(array) DB::table('budgets')->where('period_start', '2026-09-01')->first(['company_id', 'measure', 'scope', 'member_key', 'member_label', 'period_type', 'currency_code']), 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'amount' => '7']);

        $this->artisan('premier:budgets-look')->expectsOutputToContain('approved: 2.')->assertSuccessful();
        $this->assertSame($before, $this->onTheOlderPage());
        $this->assertSame('Said by hand.', DB::table('budgets')->where('period_start', '2026-07-01')->value('note'), 'Words are not an amount.');
        $this->artisan('premier:budgets-look')->expectsOutputToContain('approved: 0.')->assertSuccessful();
    }

    #[Test]
    public function the_database_itself_keeps_what_was_approved(): void
    {
        $one = $this->planned();

        foreach (['update budget_versions set total = 1 where id = ?', 'update budget_version_periods set amount = 1 where budget_version_id = ?', 'update budget_versions set currency_code = \'EUR\' where id = ?',
            'delete from budget_version_periods where budget_version_id = ?', "insert into budget_version_periods (legal_entity_id, budget_version_id, period_start, period_end, amount) select legal_entity_id, id, '2027-05-01', '2027-05-31', 9 from budget_versions where id = ?"] as $written) {
            try {
                DB::transaction(static fn (): int => DB::affectingStatement($written, [$one->id]));
                $this->fail('It was written over: '.$written);
            } catch (QueryException $refused) {
                $this->assertStringContainsString('approved', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function a_year_is_spread_as_the_last_one_went_or_not_at_all(): void
    {
        $this->writes(['spread' => 'last_year'])->assertUnprocessable()->assertJsonPath('problems.0', 'last_year_is_not_known');

        foreach (range(1, 12) as $month) {
            $first = CarbonImmutable::create(2025, $month, 1);
            $this->advertised($this->of['ads'], 'c-1', $first->toDateString(), $first->toDateString(), ['spend' => $month === 12 ? '900' : '100']);
        }

        $this->everythingIsReadSince('2024-12-01');
        $draft = $this->writes(['spread' => 'last_year', 'total' => '4000'])->assertCreated()->json('data');
        $shown = $this->actingAs($this->insider)->getJson($this->at((string) $draft['id']))->assertOk()->json('data');
        $this->assertSame([...array_fill(0, 11, '200.000000'), '1800.000000'], array_column($shown['periods'], 'amount'));
        $this->assertSame(['2025-01-01', '2025-12-31'], [$shown['ground']['from'], $shown['ground']['to']]);
    }

    #[Test]
    public function what_a_reader_may_not_see_is_no_budget_to_them(): void
    {
        $one = $this->planned();
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::TARGETS_VIEW], [$this->books['ours']->id]);
        $this->actingAs($reader)->getJson($this->at())->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.not_yours', 1);
        $this->getJson($this->at((string) $one->id))->assertForbidden();
        $this->postJson($this->at(), [])->assertForbidden();

        $this->actingAs($this->stranger)->getJson($this->at())->assertNotFound();
        $this->getJson($this->at((string) $one->id, $this->theirs))->assertNotFound();
        $this->assertSame([], $this->getJson($this->at(of: $this->theirs))->assertOk()->json('data'));
    }

    #[Test]
    public function two_departments_do_not_hold_the_same_campaign(): void
    {
        $this->advertisesDaily('2026-05-01', '2026-05-31');
        $this->advertisesDaily('2026-05-01', '2026-05-31', campaign: 'c-2');
        $this->everythingIsReadSince('2025-01-01');
        $keys = array_column($this->actingAs($this->insider)->getJson($this->at('choices?measure=ad_spend&scope=department&dimension=campaign'))->assertOk()->json('data.members'), 'value');
        $this->assertCount(2, $keys);
        $as = ['scope' => 'department', 'dimension' => 'campaign'];

        $this->writes([...$as, 'member' => 'Online', 'members' => ['1/nobody']])->assertUnprocessable()->assertJsonPath('problems.0', 'says_no_members');
        $this->planned([...$as, 'member' => 'Online', 'members' => $keys]);
        $second = $this->writes([...$as, 'member' => 'Shops', 'members' => [$keys[0]]])->assertCreated()->json('data');
        $this->asksFor($second)->assertConflict()->assertJsonPath('problems.0', 'covered_already');
        $this->assertSame([], $this->onTheOlderPage(), 'The release before would measure it against the whole company, so it is not told of it.');
    }

    #[Test]
    public function one_figure_is_planned_once_for_the_same_days_whatever_its_periods_and_its_first_month_are(): void
    {
        $this->planned(['total' => '1200']);
        $april = $this->writes(['total' => '12000', 'starts_on' => '2026-04-01'])->assertCreated()->json('data');
        $this->asksFor($april)->assertConflict()->assertJsonPath('problems.0', 'covered_already');
        $year = $this->writes(['total' => '1200', 'period_type' => 'year'])->assertCreated()->json('data');
        $this->asksFor($year)->assertConflict()->assertJsonPath('problems.0', 'covered_already');
        $this->asksFor($this->writes(['total' => '1200', 'starts_on' => '2027-01-01'])->assertCreated()->json('data'))->assertOk();
        $this->answers($this->owner)->assertOk();

        $this->assertCount(1, $this->inForce());
        $this->assertSame(array_fill(0, 24, '100'), array_values($this->onTheOlderPage()));
        $this->artisan('premier:budgets-look')->expectsOutputToContain('approved: 0.')->assertSuccessful();
    }

    #[Test]
    public function of_two_that_wait_for_the_same_days_the_first_answer_holds(): void
    {
        [$months, $year] = [$this->writes(['total' => '1200'])->assertCreated()->json('data'), $this->writes(['total' => '2400', 'period_type' => 'year'])->assertCreated()->json('data')];
        $this->asksFor($months)->assertOk();
        $first = Approval::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->asksFor($year)->assertOk();
        $this->answers($this->owner)->assertOk();

        $this->actingAs($this->owner)->postJson("/api/v1/legal/approvals/{$first->id}/approval", ['note' => 'I read every amount.', 'seen_digest' => (string) $first->payload_digest])->assertUnprocessable()->assertJsonPath('problems', ['state_moved']);
        $this->assertSame(['asked', 'approved'], [BudgetVersion::query()->withoutGlobalScopes()->findOrFail($months['id'])->state, BudgetVersion::query()->withoutGlobalScopes()->findOrFail($year['id'])->state]);
    }

    #[Test]
    public function what_was_set_by_hand_while_a_draft_waited_becomes_version_one_and_stays_for_the_months_that_are_over(): void
    {
        $draft = $this->writes(['total' => '2400'])->assertCreated()->assertJsonPath('data.number', 1)->json('data');
        $this->asksFor($draft)->assertOk();
        $this->setsByHand('100');
        $this->answers($this->owner)->assertUnprocessable()->assertJsonPath('problems', ['state_moved']);
        $this->assertSame(array_fill(0, 12, '100'), array_values($this->onTheOlderPage()));

        $this->answers($this->owner, 'refusal')->assertOk();
        $again = $this->actingAs($this->insider)->getJson($this->at((string) $draft['id']))->assertOk()->json('data');
        $this->asksFor($again)->assertOk()->assertJsonPath('data.number', 2);
        $this->answers($this->owner)->assertOk();
        $this->assertSame(['100', '200'], array_slice(array_values($this->onTheOlderPage()), 4, 2));
        $this->assertSame([[1, 'was_there', 'replaced'], [2, 'planned', 'approved']], BudgetVersion::query()->withoutGlobalScopes()->orderBy('number')->get()->map(static fn (BudgetVersion $one): array => [$one->number, $one->origin, $one->state])->all());
        $this->assertSame(12, DB::table('budget_version_periods')->where('amount', '100')->count());
    }

    #[Test]
    public function a_budget_set_by_hand_in_another_currency_is_not_written_over(): void
    {
        $draft = $this->writes(['total' => '2400'])->assertCreated()->json('data');
        $this->asksFor($draft)->assertOk();
        $this->setsByHand('100', 'USD');
        $this->answers($this->owner)->assertUnprocessable()->assertJsonPath('problems', ['state_moved']);
        $this->answers($this->owner, 'refusal')->assertOk();
        $again = $this->actingAs($this->insider)->getJson($this->at((string) $draft['id']))->json('data');
        $this->asksFor($again)->assertUnprocessable()->assertJsonPath('problems.0', 'another_currency');
        $this->assertSame(['USD'], DB::table('budgets')->distinct()->pluck('currency_code')->map(trim(...))->all());
    }

    #[Test]
    public function what_a_source_tells_is_planned_once_for_a_company_with_several_books(): void
    {
        $this->turnTheEnterprise(true, $this->twoBooks);
        $figures = array_column($this->actingAs($this->owner)->getJson($this->at('choices', $this->twoBooks))->assertOk()->json('data.measures'), 'asks_which_books', 'value');
        $this->assertSame([false, true], [$figures['ad_spend'], $figures['operating_expenses']], 'Books are asked for only where they matter, and what is read from them is offered before one is chosen.');

        $first = $this->planned(['total' => '1200', 'books' => $this->books['gulf']->id], $this->twoBooks);
        $this->assertSame([null, 'whole'], [$first->company_id, $first->member_key]);
        $second = $this->planned(['total' => '2400', 'books' => $this->books['riyadh']->id], $this->twoBooks);
        $this->assertSame([$first->series, 2], [$second->series, $second->number], 'Said of the other books it is another version of the same budget.');
        $this->writes(['measure' => 'operating_expenses'], $this->owner, $this->twoBooks)->assertUnprocessable()->assertJsonPath('problems.0', 'which_books');

        // Set by hand for each of the books, on the page that knows no company with two, they are one beside the other.
        foreach (['gulf', 'riyadh'] as $book) {
            $this->setsByHand('70', book: $book, year: 2028);
        }

        $books = [(int) $this->books['gulf']->id, (int) $this->books['riyadh']->id];
        $this->assertSame([false, true], array_map(static fn (HeldPlan $one): bool => $one->isBeside, PlansInForce::of([(int) $this->twoBooks->id => $books], '2028-01-01', '2028-12-31')));
    }

    #[Test]
    public function a_budget_goes_on_where_it_was_written_when_the_company_gets_more_books(): void
    {
        $first = $this->planned(['total' => '1200']);
        $more = $this->books['ours']->replicate()->fill(['odoo_id' => 7001, 'name' => 'Invented second books']);
        $more->save();
        $this->linkCompany($this->ours, $more);
        $writer = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::TARGETS_VIEW, P::TARGETS_MANAGE, P::ENTERPRISE_PLAN_BUDGETS, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id, $more->id]);
        $second = $this->planned(['total' => '2400'], $this->ours, $writer);
        $this->assertSame([$first->series, 2, $first->company_id], [$second->series, $second->number, $second->company_id]);
    }

    #[Test]
    public function the_pages_of_before_name_the_version_and_let_nobody_say_another_amount_beside_it(): void
    {
        $about = ['measure' => 'operating_expenses', 'scope' => 'expense_category'];
        $plan = $this->setsByHand('100', about: $about + ['member_key' => 'legal_and_compliance']);
        $version = $this->planned($about + ['member' => 'legal_and_compliance', 'total' => '2400']);

        $legal = $this->actingAs($this->owner)->getJson("/api/v1/legal/entities/{$this->ours->id}/cost-budget?year=2026")->assertOk()->json('data.books.0.budgets.0');
        $this->assertSame([null, ['number' => 1], ['number' => 2]], [$legal['set'], ...array_map(static fn (int $at): array => array_intersect_key($legal['periods'][$at]['version'], ['number' => 1]), [0, 11])]);
        $this->assertSame((int) $version->id, $this->getJson('/api/v1/budgets/plans')->assertOk()->json('data.0.version.id'));

        $this->patchJson("/api/v1/budgets/plans/{$plan}", ['amount' => '9000'])->assertConflict()->assertJsonPath('error', 'budget_is_approved')->assertJsonPath('center_is_off', false);
        $this->assertSame('100.000000', DB::table('budget_plans')->value('amount'));

        // With the center off a revision has no door, and the answer says which one it is.
        $this->turnTheEnterprise(false);
        $this->patchJson("/api/v1/budgets/plans/{$plan}", ['amount' => '9000'])->assertConflict()->assertJsonPath('center_is_off', true);
    }

    #[Test]
    public function no_recurring_plan_is_begun_over_months_that_were_approved(): void
    {
        $this->planned(['total' => '2400']);
        $this->actingAs($this->owner)->postJson('/api/v1/budgets/plans', $this->byHand('100'))->assertConflict()->assertJsonPath('error', 'budget_is_approved');
        $this->assertSame(0, DB::table('budget_plans')->count());
    }

    /**
     * @param  array<string, string>  $about
     * @return array<string, mixed>
     */
    private function byHand(string $amount, string $currency = 'KWD', string $book = 'ours', int $year = 2026, array $about = []): array
    {
        return $about + ['company_id' => $this->books[$book]->id, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => (string) $this->books[$book]->id, 'name' => 'Set by hand', 'cadence' => 'monthly', 'amount' => $amount, 'fiscal_year' => $year, 'currency_code' => $currency];
    }

    /** @param  array<string, string>  $about */
    private function setsByHand(string $amount, string $currency = 'KWD', string $book = 'ours', int $year = 2026, array $about = []): int
    {
        return (int) $this->actingAs($this->owner)->postJson('/api/v1/budgets/plans?companies='.$this->books[$book]->id, $this->byHand($amount, $currency, $book, $year, $about))->assertCreated()->json('data.id');
    }

    /** @return list<HeldPlan> */
    private function inForce(string $from = '2026-01-01', string $to = '2026-12-31', ?string $asOf = null): array
    {
        return PlansInForce::of([(int) $this->ours->id => [(int) $this->books['ours']->id]], $from, $to, $asOf);
    }
}

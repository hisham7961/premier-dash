<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Business\ExpenseCategory;
use App\Models\Budget;
use App\Models\ProductCategory;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * V3 §37: a plan measured against the records, and never confused with them.
 *
 * The fixture is nine months of one small company, frozen on 17 September 2026 — see
 * {@see BuildsABudgetLedger} for the figures. Every expectation below is arithmetic over it rather
 * than a number read back out of the code.
 *
 * The tests are in the order the risks matter. First, that the actual beside a plan is the figure
 * the rest of the platform publishes and not a second opinion — the test that would catch a budget
 * screen drifting away from the expense screen. Second, that nothing missing is ever reported as
 * nought and nothing planned is ever reported as recorded. Third, the arithmetic.
 */
final class BudgetProgressTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private User $user;

    private BudgetProgress $progress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->progress = app(BudgetProgress::class);
    }

    // ------------------------------------------------------- the actual is the platform's figure

    #[Test]
    public function a_marketing_budget_is_measured_against_the_marketing_the_ledger_records(): void
    {
        $budget = $this->budget(
            measure: 'operating_expenses',
            scope: BudgetScope::EXPENSE_CATEGORY,
            member: ExpenseCategory::SELLING_AND_MARKETING,
            month: 9,
            amount: '1000.000',
        );

        $period = $this->periodFor($budget);

        // September's marketing is 900 of a 1,000 budget: 90% consumed, 100 left, variance −100.
        self::assertSame('1000.000000', $period['budget']->money()?->toDecimalString());
        self::assertSame('900.000000', $period['actual']->money()?->toDecimalString());
        self::assertSame('-100.000000', $period['variance']->money()?->toDecimalString());
        self::assertSame('100.000000', $period['remaining']->money()?->toDecimalString());
        self::assertSame('90.00', $period['consumption_percent']->decimal());
        self::assertSame('-10.00', $period['variance_percent']->decimal());
    }

    #[Test]
    public function a_product_category_budget_measures_the_money_in_that_category(): void
    {
        // A throwaway category first, so the Premier primary key and the Odoo id cannot coincide
        // and a test that keys on the wrong one cannot pass by accident. This is the whole of the
        // defect: `BudgetScope::members()` hands out `(string) $category->id` — the Premier key —
        // while the `category` dimension grouped on `dim_cat.odoo_id`. Every product-category
        // budget therefore measured 0.000 actual with `records: 0` and state `ok`, whatever was
        // sold, and `alert_at_percent` fired on it. The other five budget scopes agree on both
        // sides, which is why this one slipped: it is a mismatch, not a design.
        ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 99,
            'name' => 'Throwaway', 'complete_name' => 'All / Throwaway',
            'active' => true, 'synced_at' => now(),
        ]);

        $category = ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 7,
            'name' => 'Consumables', 'complete_name' => 'All / Consumables',
            'active' => true, 'synced_at' => now(),
        ]);

        self::assertNotSame((int) $category->odoo_id, $category->id, 'the two keys must differ for this test to mean anything');

        $this->sellInCategory($category->odoo_id, '100.000');

        // The key the catalogue endpoint itself offers, not one this test chose.
        $offered = collect(BudgetScope::members(BudgetScope::PRODUCT_CATEGORY, [$this->companyId]))
            ->firstWhere('label', 'All / Consumables');

        self::assertNotNull($offered, 'the catalogue did not offer the category at all');

        $budget = $this->budget(
            measure: 'revenue',
            scope: BudgetScope::PRODUCT_CATEGORY,
            member: (string) $offered['key'],
            month: 9,
            amount: '1000.000',
        );

        $period = $this->periodFor($budget);

        self::assertSame('100.000000', $period['actual']->money()?->toDecimalString());
        self::assertSame('10.00', $period['achievement_percent']->decimal());
    }

    #[Test]
    public function the_whole_company_expense_budget_is_the_three_categories_added_up(): void
    {
        $budget = $this->budget(
            measure: 'operating_expenses',
            scope: BudgetScope::COMPANY,
            member: (string) $this->companyId,
            month: 9,
            amount: '5000.000',
        );

        // Rent 1,000 + salaries 3,000 + marketing 900 = 4,900 of a 5,000 budget.
        self::assertSame('4900.000000', $this->periodFor($budget)['actual']->money()?->toDecimalString());
    }

    #[Test]
    public function a_budget_never_sees_another_company_s_spending(): void
    {
        // Second Company posted 8,000 of rent in the same month. First Company's rent budget must
        // read 1,000 and not 9,000, and this is the assertion that says so rather than a comment.
        $budget = $this->budget(
            measure: 'operating_expenses',
            scope: BudgetScope::EXPENSE_CATEGORY,
            member: ExpenseCategory::RENT,
            month: 9,
            amount: '1000.000',
        );

        self::assertSame('1000.000000', $this->periodFor($budget)['actual']->money()?->toDecimalString());
    }

    // ------------------------------------------------------------- a plan is never a measurement

    #[Test]
    public function every_answer_says_that_a_budget_is_a_plan_and_not_a_record(): void
    {
        $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');

        $answer = $this->measure();
        $codes = array_column($answer['warnings'], 'code');

        self::assertContains('a_budget_is_a_plan_and_not_a_record', $codes);

        foreach ($answer['warnings'] as $warning) {
            self::assertNotSame('', trim((string) $warning['message_ar']), 'every warning is bilingual');
        }
    }

    #[Test]
    public function a_month_the_mirror_has_not_reached_is_withheld_and_not_read_as_nothing_spent(): void
    {
        // The backfill has reached January 2026 and no further back. A budget for December 2025 is
        // therefore outside the imported history: there are no postings in that month and nobody
        // has read it either, and the two are not the same answer. Reading it as nought would say
        // the business spent nothing and saved its whole budget, which is a fabricated figure and
        // the one §58 names outright.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'backfill_complete' => false,
            'backfill_oldest_date' => '2026-01-01',
            'interval_seconds' => 900,
        ]);

        $budget = $this->budget(
            'operating_expenses',
            BudgetScope::COMPANY,
            (string) $this->companyId,
            12,
            '5000.000',
            year: 2025,
        );
        $period = $this->periodFor($budget, from: '2025-12-01', to: '2025-12-31');

        self::assertFalse($period['actual']->isAvailable());
        self::assertSame(Unavailable::BEFORE_COVERAGE, $period['actual']->reason);

        // And everything derived from it carries that same reason, rather than a softer one.
        foreach (['variance', 'variance_percent', 'consumption_percent', 'remaining'] as $key) {
            self::assertFalse($period[$key]->isAvailable(), $key.' cannot be computed from a figure nobody has read');
            self::assertSame(Unavailable::BEFORE_COVERAGE, $period[$key]->reason, $key.' says which part is missing');
        }

        self::assertSame('unknown', $period['status']);
        self::assertNull($period['favourable']);
    }

    #[Test]
    public function a_reader_without_the_figure_s_own_permission_is_told_so_and_shown_no_amount(): void
    {
        $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');

        // Everything a budget screen needs, and nothing that opens the expense figures.
        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]);

        $answer = $this->measure(user: $watcher);
        $period = $answer['groups'][0]['periods'][0];

        self::assertFalse($period['budget']->isAvailable());
        self::assertSame(Unavailable::NOT_PERMITTED, $period['budget']->reason);
        self::assertFalse($period['actual']->isAvailable());
        self::assertNull($period['set_in'], 'the amount the budget was set in is withheld as well as the converted one');
    }

    #[Test]
    public function a_payroll_budget_needs_the_payroll_permission_as_well(): void
    {
        $this->budget(
            'operating_expenses',
            BudgetScope::EXPENSE_CATEGORY,
            ExpenseCategory::PAYROLL,
            9,
            '3000.000',
        );

        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $period = $this->measure(user: $watcher)['groups'][0]['periods'][0];

        self::assertFalse($period['actual']->isAvailable());
        self::assertSame(Unavailable::NOT_PERMITTED, $period['actual']->reason);

        // The same reader, granted the payroll permission, sees the salaries.
        $payroll = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
        ], [$this->companyId]);

        self::assertSame(
            '3000.000000',
            $this->measure(user: $payroll)['groups'][0]['periods'][0]['actual']->money()?->toDecimalString(),
        );
    }

    // ------------------------------------------------- achievement and consumption, not both

    #[Test]
    public function a_spending_budget_is_consumed_and_an_earning_budget_is_achieved(): void
    {
        $spend = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');
        $earn = $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '20000.000');

        $spendPeriod = $this->periodFor($spend);
        $earnPeriod = $this->periodFor($earn);

        self::assertArrayHasKey('consumption_percent', $spendPeriod);
        self::assertArrayNotHasKey('achievement_percent', $spendPeriod);

        self::assertArrayHasKey('achievement_percent', $earnPeriod);
        self::assertArrayNotHasKey('consumption_percent', $earnPeriod);

        // September invoiced 11,000 of a 20,000 budget.
        self::assertSame('55.00', $earnPeriod['achievement_percent']->decimal());
    }

    #[Test]
    public function falling_short_of_a_plan_to_spend_is_favourable_and_of_a_plan_to_earn_is_not(): void
    {
        $spend = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');
        $earn = $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '12000.000');

        // 4,900 spent of 5,000 and 11,000 invoiced of 12,000: both are under, and one of them is welcome.
        self::assertSame(['-100.000000', true], [$this->periodFor($spend)['variance']->money()?->toDecimalString(), $this->periodFor($spend)['favourable']]);
        self::assertSame(['-1000.000000', false], [$this->periodFor($earn)['variance']->money()?->toDecimalString(), $this->periodFor($earn)['favourable']]);
    }

    #[Test]
    public function the_same_overrun_is_favourable_for_revenue_and_not_for_spending(): void
    {
        $spend = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '4000.000');
        $earn = $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '10000.000');

        // Spending 4,900 against 4,000 is 900 over and unwelcome.
        self::assertSame('900.000000', $this->periodFor($spend)['variance']->money()?->toDecimalString());
        self::assertFalse($this->periodFor($spend)['favourable']);

        // Invoicing 11,000 against 10,000 is 1,000 over and welcome.
        self::assertSame('1000.000000', $this->periodFor($earn)['variance']->money()?->toDecimalString());
        self::assertTrue($this->periodFor($earn)['favourable']);
    }

    #[Test]
    public function a_budget_of_nothing_has_no_share_of_itself_to_report(): void
    {
        // Not reachable through the endpoint, which refuses a budget of nought. Reachable by an
        // owner who edits the row, and an engine that divided by it would publish an infinity.
        $budget = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');
        $budget->forceFill(['amount' => '0'])->save();

        $period = $this->periodFor($budget);

        self::assertSame(Unavailable::NO_TARGET_SET, $period['consumption_percent']->reason);
        self::assertSame(Unavailable::NO_TARGET_SET, $period['variance_percent']->reason);
        // The money figures still hold: 4,900 was spent against a budget of nothing.
        self::assertSame('4900.000000', $period['variance']->money()?->toDecimalString());
    }

    // ------------------------------------------------------------- the period that is still running

    #[Test]
    public function a_running_period_is_judged_against_an_even_run_rate_and_says_so(): void
    {
        $budget = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '3000.000');
        $period = $this->periodFor($budget);

        self::assertSame(17, $period['period']['days_elapsed']);
        self::assertSame(30, $period['period']['days_total']);
        self::assertFalse($period['period']['is_complete']);

        // 3,000 × 17 ÷ 30 = 1,700.
        self::assertSame('1700.000000', $period['expected_to_date']->money()?->toDecimalString());
        self::assertTrue($period['expected_to_date']->isEstimated(), 'a run rate is an estimate, not a measurement');
        self::assertStringContainsString('Straight-line', (string) $period['expected_to_date']->basis);
        self::assertStringContainsString('خطّي', (string) $period['expected_to_date']->basisAr);
    }

    #[Test]
    public function a_finished_period_expects_the_whole_budget_rather_than_a_share_of_it(): void
    {
        $budget = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 7, '5000.000');
        $period = $this->periodFor($budget, from: '2026-07-01', to: '2026-07-31');

        self::assertTrue($period['period']['is_complete']);
        self::assertSame('5000.000000', $period['expected_to_date']->money()?->toDecimalString());
        self::assertFalse($period['expected_to_date']->isEstimated());
    }

    #[Test]
    public function a_period_that_has_not_begun_has_nothing_to_expect_yet(): void
    {
        $budget = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 12, '5000.000');
        $period = $this->periodFor($budget, from: '2026-12-01', to: '2026-12-31');

        self::assertTrue($period['period']['is_future']);
        self::assertSame(0, $period['period']['days_elapsed']);
        self::assertSame(Unavailable::NO_ACTIVITY, $period['expected_to_date']->reason);
        // Nothing has been spent, which is a measurement and not a gap: December is inside the
        // imported history and the ledger has no September-to-December postings in it.
        self::assertSame('0.000000', $period['actual']->money()?->toDecimalString());
        self::assertSame('on_track', $period['status']);
    }

    // ------------------------------------------------------------------------ what it is called

    #[Test]
    public function a_spending_budget_is_over_the_moment_it_is_spent_and_not_a_fils_later(): void
    {
        // 4,900 spent. A budget of exactly that is spent, not nearly spent.
        $exact = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '4900.000');
        self::assertSame('100.00', $this->periodFor($exact)['consumption_percent']->decimal());
        self::assertSame('over', $this->periodFor($exact)['status']);
    }

    #[Test]
    public function a_budget_past_its_own_warning_share_is_at_risk_and_one_below_it_is_on_track(): void
    {
        $budget = $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000');

        // 4,900 of 5,000 is 98%.
        $budget->forceFill(['alert_at_percent' => 90])->save();
        self::assertSame('at_risk', $this->periodFor($budget->refresh())['status']);

        $budget->forceFill(['alert_at_percent' => 99])->save();
        self::assertSame('on_track', $this->periodFor($budget->refresh())['status']);
    }

    #[Test]
    public function an_earning_budget_already_reached_is_met(): void
    {
        $budget = $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '10000.000');

        self::assertSame('met', $this->periodFor($budget)['status']);
    }

    #[Test]
    public function an_earning_budget_far_behind_an_even_run_rate_is_at_risk_once_the_period_is_half_gone(): void
    {
        // 11,000 invoiced of 40,000, with 17 of 30 days gone: an even rate would have reached
        // 22,666.666667, so this is half of where it should be.
        $budget = $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '40000.000');

        self::assertSame('at_risk', $this->periodFor($budget)['status']);
    }

    // --------------------------------------------------------------- the year, and the run rate

    #[Test]
    public function the_year_adds_the_months_planned_and_reads_the_year_to_date_from_the_records(): void
    {
        foreach (range(1, 9) as $month) {
            $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, $month, '5000.000');
        }

        $year = $this->measure(from: '2026-01-01', to: '2026-12-31')['groups'][0]['year'];

        self::assertSame(2026, $year['fiscal_year']);
        self::assertSame(9, $year['periods_budgeted']);
        self::assertSame(260, $year['days_elapsed'], '1 January to 17 September inclusive');
        self::assertSame(365, $year['days_total']);

        // Nine months at 5,000 is 45,000 planned; 40,900 actually spent in the nine months.
        self::assertSame('45000.000000', $year['budget']->money()?->toDecimalString());
        self::assertSame('40900.000000', $year['actual_to_date']->money()?->toDecimalString());
        self::assertSame('4100.000000', $year['remaining']->money()?->toDecimalString());
    }

    #[Test]
    public function the_year_end_figure_is_a_run_rate_and_is_labelled_as_an_estimate(): void
    {
        foreach (range(1, 9) as $month) {
            $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, $month, '5000.000');
        }

        $year = $this->measure(from: '2026-01-01', to: '2026-12-31')['groups'][0]['year'];

        // 40,900 × 365 ÷ 260 = 57,417.307692 at six places.
        self::assertTrue($year['forecast']->isEstimated());
        self::assertSame('57417.307692', $year['forecast']->money()?->toDecimalString());
        self::assertStringContainsString('run rate', (string) $year['forecast']->basis);
        self::assertStringContainsString('وتيرة خطية', (string) $year['forecast']->basisAr);

        // Against a 45,000 plan that is 12,417.307692 over, and that figure is an estimate too.
        self::assertTrue($year['forecast_variance']->isEstimated());
        self::assertSame('12417.307692', $year['forecast_variance']->money()?->toDecimalString());
        // It is over a plan to spend, so it is not welcome.
        self::assertFalse($year['forecast_favourable']);
    }

    #[Test]
    public function a_year_barely_begun_gets_no_run_rate_at_all(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-10 09:00:00', 'Asia/Kuwait'));

        $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 1, '5000.000');

        $year = $this->measure(from: '2026-01-01', to: '2026-12-31')['groups'][0]['year'];

        self::assertSame(10, $year['days_elapsed']);
        self::assertFalse($year['forecast']->isAvailable());
        self::assertSame(Unavailable::INSUFFICIENT_HISTORY, $year['forecast']->reason);
        self::assertStringContainsString('10 of 365', (string) $year['forecast']->detail);
    }

    // ----------------------------------------------------------------------------- the grouping

    #[Test]
    public function one_subject_s_twelve_months_are_one_group_with_twelve_periods(): void
    {
        foreach (range(1, 9) as $month) {
            $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, $month, '5000.000');
        }

        $groups = $this->measure(from: '2026-01-01', to: '2026-12-31')['groups'];

        self::assertCount(1, $groups);
        self::assertCount(9, $groups[0]['periods']);
    }

    #[Test]
    public function two_categories_of_the_same_figure_are_two_groups(): void
    {
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::RENT, 9, '1000.000');
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::PAYROLL, 9, '3000.000');

        $groups = $this->measure()['groups'];

        self::assertCount(2, $groups);
        self::assertEqualsCanonicalizing(
            [ExpenseCategory::RENT, ExpenseCategory::PAYROLL],
            array_column(array_column($groups, 'subject'), 'member_key'),
        );
    }

    #[Test]
    public function too_many_budgets_at_once_is_refused_by_name_rather_than_answered_slowly(): void
    {
        $budgets = array_fill(
            0,
            BudgetProgress::MAX_BUDGETS + 1,
            $this->budget('operating_expenses', BudgetScope::COMPANY, (string) $this->companyId, 9, '5000.000'),
        );

        $answer = $this->progress->measure($budgets, $this->context(), $this->user);

        self::assertSame([], $answer['groups']);
        self::assertContains('too_many_budgets_to_measure_at_once', array_column($answer['warnings'], 'code'));
    }

    // -------------------------------------------------------------------------- what can be set

    #[Test]
    public function a_figure_can_carry_a_budget_exactly_when_it_is_money_that_adds_up(): void
    {
        foreach (BudgetMeasure::all() as $measure) {
            $definition = BudgetMeasure::definition($measure);

            self::assertTrue($definition->isMoney(), $measure.' is not money');
            self::assertSame('additive', $definition->aggregation, $measure.' does not add up over a period');
        }

        // The balances and the ratios are out, and named so that a change to the rule is caught
        // here rather than by an owner budgeting a stock level.
        self::assertFalse(BudgetMeasure::has('inventory_value'), 'a balance is not the same question as a period total');
        self::assertFalse(BudgetMeasure::has('outstanding_balance'));
        self::assertFalse(BudgetMeasure::has('margin_percent'), 'a percentage is not an amount of money');
        self::assertFalse(BudgetMeasure::has('customer_count'));
    }

    #[Test]
    public function buying_more_than_planned_is_never_reported_as_good_news(): void
    {
        // The registry left `higherIsBetter` at its default on the purchasing figures, which made
        // a 40% rise in what suppliers are owed a green arrow. A budget reads its direction from
        // the same place, so the omission would have made a purchase budget something to achieve.
        foreach (['purchase_cost', 'purchase_cost_incl_tax', 'purchase_total'] as $measure) {
            self::assertSame(
                BudgetMeasure::DIRECTION_SPEND,
                BudgetMeasure::direction($measure),
                $measure.' is money going out',
            );
        }
    }

    #[Test]
    public function a_figure_is_only_offered_on_the_scopes_its_own_records_carry(): void
    {
        // Journal lines carry no brand, so an expense budget by brand cannot be measured.
        self::assertFalse(BudgetMeasure::supportsScope('operating_expenses', BudgetScope::BRAND));
        self::assertTrue(BudgetMeasure::supportsScope('operating_expenses', BudgetScope::EXPENSE_CATEGORY));

        // Order lines carry a brand and no expense category.
        self::assertTrue(BudgetMeasure::supportsScope('revenue', BudgetScope::BRAND));
        self::assertFalse(BudgetMeasure::supportsScope('revenue', BudgetScope::EXPENSE_CATEGORY));

        // Every figure can be budgeted for a whole company, because every record carries one.
        foreach (BudgetMeasure::all() as $measure) {
            self::assertTrue(
                BudgetMeasure::supportsScope($measure, BudgetScope::COMPANY),
                $measure.' must be budgetable for a company as a whole',
            );
        }
    }

    // ----------------------------------------------------------------------------- the helpers

    private function budget(
        string $measure,
        string $scope,
        string $member,
        int $month,
        string $amount,
        string $currency = 'KWD',
        int $year = 2026,
    ): Budget {
        $start = sprintf('%04d-%02d-01', $year, $month);

        return Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => $measure,
            'scope' => $scope,
            'member_key' => $member,
            'member_label' => $member,
            'period_type' => 'month',
            'period_start' => $start,
            'period_end' => CarbonImmutable::parse($start)->endOfMonth()->toDateString(),
            'amount' => $amount,
            'currency_code' => $currency,
            'alert_at_percent' => 100,
        ]);
    }

    /** @return array<string, mixed> */
    private function periodFor(Budget $budget, string $from = '2026-09-01', string $to = '2026-09-30'): array
    {
        $answer = $this->progress->measure([$budget], $this->context($from, $to), $this->user);

        return $answer['groups'][0]['periods'][0];
    }

    /** @return array{groups: list<array<string, mixed>>, warnings: list<array<string, string>>} */
    private function measure(
        string $from = '2026-09-01',
        string $to = '2026-09-30',
        ?User $user = null,
    ): array {
        $user ??= $this->user;

        return $this->progress->measure(
            // `withoutCompanyScope` because this is a test reading the rows it has just written,
            // with no request to have resolved a scope. The engine's own isolation is asserted
            // separately, through the endpoint, where the scope is real.
            Budget::query()->withoutCompanyScope()->orderBy('member_key')->orderBy('period_start')->get()->all(),
            $this->context($from, $to, $user),
            $user,
        );
    }

    private function context(string $from = '2026-09-01', string $to = '2026-09-30', ?User $user = null): MetricContext
    {
        return MetricContext::from(
            $this->contextFor($user ?? $this->user),
            DateRange::of($from, $to, 'custom'),
        );
    }
}

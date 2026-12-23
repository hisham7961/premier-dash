<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\RevenueCategory;
use App\Models\Budget;
use App\Models\BudgetPlan;
use App\Models\CompanyBusinessActivity;
use App\Models\ReportExport;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * V3 §37 over HTTP: setting a budget, planning a year, and reading how it is going.
 *
 * The fixture is {@see BuildsABudgetLedger} — nine months of one small company, frozen on
 * 17 September 2026.
 *
 * What these tests are for, in order: that a budget nobody is entitled to see cannot be reached by
 * any of these routes; that a budget that cannot be measured is refused when it is set rather than
 * stored and silently ignored; and that a year's plan writes the months it promises and does not
 * quietly overwrite the ones an owner has since changed.
 */
final class BudgetApiTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private const INDEX = '/api/v1/budgets?range=custom&start=2026-09-01&end=2026-09-30';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();

        $this->owner = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->owner);
    }

    // ------------------------------------------------------------------------- the catalogue

    #[Test]
    public function the_catalogue_offers_only_figures_this_reader_may_see(): void
    {
        $response = $this->getJson('/api/v1/budgets/measures')->assertOk();

        $measures = array_column($response->json('data.measures'), 'measure');
        self::assertContains('operating_expenses', $measures);
        self::assertContains('invoiced_total', $measures);

        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]);

        $narrower = array_column(
            $this->actingAs($watcher)->getJson('/api/v1/budgets/measures')->assertOk()->json('data.measures'),
            'measure',
        );

        self::assertContains('invoiced_total', $narrower, 'finance.view opens the invoiced figures');
        self::assertNotContains('operating_expenses', $narrower, 'and does not open the expense ones');
        self::assertNotContains('gross_profit', $narrower);
    }

    #[Test]
    public function all_six_of_the_scopes_section_37_names_are_offered_with_their_own_members(): void
    {
        $scopes = collect($this->getJson('/api/v1/budgets/measures')->assertOk()->json('data.scopes'))
            ->keyBy('scope');

        // §37 asks for all six, and all six can now be measured. `revenue_category` shipped
        // declared and refused by name, because income accounts had no classification behind them;
        // this assertion is the one that changed when they got one.
        self::assertCount(6, $scopes);

        foreach ($scopes as $scope => $spec) {
            self::assertTrue($spec['supported'], "{$scope} is not supported");
            self::assertNull($spec['reason'], "{$scope} carries a refusal it should not");
        }

        // The two classified scopes carry their vocabulary; the member list is where an owner
        // chooses what to budget.
        self::assertNotSame([], $scopes[BudgetScope::EXPENSE_CATEGORY]['members']);

        $revenue = array_column($scopes[BudgetScope::REVENUE_CATEGORY]['members'], 'label', 'key');
        self::assertArrayHasKey(RevenueCategory::PRODUCT_SALES, $revenue);
        self::assertSame('Product sales', $revenue[RevenueCategory::PRODUCT_SALES]);
        self::assertArrayHasKey(RevenueCategory::OTHER, $revenue, 'the unclassified default is a member too');
    }

    // --------------------------------------------------------------------------- setting one

    #[Test]
    public function a_budget_is_set_and_read_back_with_the_figure_it_is_measured_against(): void
    {
        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();

        $group = $this->getJson(self::INDEX)->assertOk()->json('data.0');

        self::assertSame('operating_expenses', $group['subject']['measure']);
        self::assertSame('spend', $group['subject']['direction']);
        self::assertSame('Selling and marketing', $group['subject']['member_label']);
        self::assertSame('First Company', $group['subject']['company']);

        // 900 spent of a 1,000 budget. Published at the dinar's own three places, as every
        // money figure in a response is.
        self::assertSame('1000.000', $group['periods'][0]['budget']['value']);
        self::assertSame('900.000', $group['periods'][0]['actual']['value']);
        self::assertSame('90.00', $group['periods'][0]['consumption_percent']['value']);
    }

    #[Test]
    public function the_date_a_budget_is_entered_on_is_snapped_to_the_whole_period(): void
    {
        $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'period_start' => '2026-09-14',
        ])->assertCreated();

        $budget = Budget::query()->withoutCompanyScope()->firstOrFail();

        self::assertSame('2026-09-01', $budget->period_start->toDateString());
        self::assertSame('2026-09-30', $budget->period_end->toDateString());
    }

    #[Test]
    public function the_same_budget_twice_is_refused_with_the_one_already_there(): void
    {
        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();

        $again = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'period_start' => '2026-09-20',
            'amount' => '2000.000',
        ])->assertStatus(422);

        self::assertSame('budget_exists', $again->json('error'));
        self::assertNotNull($again->json('existing_id'));
        self::assertSame(1, Budget::query()->withoutCompanyScope()->count());
    }

    #[Test]
    public function an_expense_budget_cannot_be_set_on_a_brand_because_journal_lines_carry_none(): void
    {
        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'scope' => BudgetScope::BRAND,
            'member_key' => '1',
        ])->assertStatus(422);

        self::assertStringContainsString(
            'is not recorded against brand',
            $this->errorOn($response, 'scope'),
        );
        self::assertStringContainsString('It can be budgeted by: company', $this->errorOn($response, 'scope'));
    }

    /** The sentence stands under the field as it comes, so it is written for whoever filled the form in. */
    #[Test]
    public function why_a_budget_cannot_be_set_is_said_in_the_language_of_the_reader(): void
    {
        $ask = fn (array $of): string => $this->errorOn(
            $this->postJson('/api/v1/budgets', [...$this->marketingBudget(), ...$of], ['X-Locale' => 'ar'])->assertStatus(422),
            'scope',
        );

        self::assertStringContainsString('«العلامة التجارية»', $ask(['scope' => BudgetScope::BRAND, 'member_key' => '1']));
        self::assertSame('تُوضع ميزانية الشركة على الشركة التي تخصها.', $ask(['scope' => BudgetScope::COMPANY, 'member_key' => '999999']));
        self::assertStringNotContainsString('crypto_mining', $ask([
            'measure' => 'ledger_revenue', 'scope' => BudgetScope::REVENUE_CATEGORY, 'member_key' => 'crypto_mining',
        ]));
    }

    /**
     * A revenue-category budget is measured against the ledger, so it needs the ledger's own figure.
     *
     * `invoiced_total` is read from invoices, which carry no account and therefore no revenue
     * category. The refusal names the scopes that measure does support rather than saying no:
     * the owner's mistake is choosing the wrong figure, not wanting the wrong thing.
     */
    #[Test]
    public function a_revenue_category_budget_on_an_invoice_figure_is_refused_naming_what_it_can_be_cut_by(): void
    {
        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'measure' => 'invoiced_total',
            'scope' => BudgetScope::REVENUE_CATEGORY,
            'member_key' => RevenueCategory::PRODUCT_SALES,
        ])->assertStatus(422);

        self::assertStringContainsString(
            'is not recorded against revenue category',
            $this->errorOn($response, 'scope'),
        );
        self::assertSame(0, Budget::query()->withoutCompanyScope()->count());
    }

    #[Test]
    public function a_revenue_category_that_does_not_exist_is_refused_by_name(): void
    {
        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'measure' => 'ledger_revenue',
            'scope' => BudgetScope::REVENUE_CATEGORY,
            'member_key' => 'crypto_mining',
        ])->assertStatus(422);

        self::assertStringContainsString("'crypto_mining' is not a revenue category", $this->errorOn($response, 'scope'));
        self::assertSame(0, Budget::query()->withoutCompanyScope()->count());
    }

    /**
     * The scope §37 named and this platform could not answer until the income half of §26's
     * mapping existed. The figure here is the ledger's own, classified by the company's own chart.
     */
    #[Test]
    public function a_revenue_category_budget_is_set_and_measured_against_the_classified_ledger(): void
    {
        $this->classifyRevenue($this->salesAccount, RevenueCategory::PRODUCT_SALES);

        $this->postJson('/api/v1/budgets', [
            'company_id' => $this->companyId,
            'measure' => 'ledger_revenue',
            'scope' => BudgetScope::REVENUE_CATEGORY,
            'member_key' => RevenueCategory::PRODUCT_SALES,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'amount' => '10000.000',
            'currency_code' => 'KWD',
        ])->assertCreated();

        $group = $this->getJson(self::INDEX)->assertOk()->json('data.0');

        self::assertSame(BudgetScope::REVENUE_CATEGORY, $group['subject']['scope']);
        self::assertSame('Product sales', $group['subject']['member_label']);
        self::assertSame('earn', $group['subject']['direction']);

        $period = $group['periods'][0];
        self::assertSame('10000.000', $period['budget']['value']);
        // September's invoice posts 11,000 of revenue to the classified account, and the ledger is
        // where this figure is read from — the same credits-less-debits the dashboard publishes.
        self::assertSame('11000.000', $period['actual']['value']);
        self::assertSame('110.00', $period['achievement_percent']['value']);
        self::assertSame('met', $period['status']);
    }

    /** Revenue posted to an account nobody has classified is not product sales. */
    #[Test]
    public function an_unclassified_income_account_is_not_counted_in_a_classified_budget(): void
    {
        $this->postJson('/api/v1/budgets', [
            'company_id' => $this->companyId,
            'measure' => 'ledger_revenue',
            'scope' => BudgetScope::REVENUE_CATEGORY,
            'member_key' => RevenueCategory::PRODUCT_SALES,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'amount' => '10000.000',
            'currency_code' => 'KWD',
        ])->assertCreated();

        $period = $this->getJson(self::INDEX)->assertOk()->json('data.0.periods.0');

        // Nothing is classified in this test, so the whole 11,000 is `other` and nobody has said how
        // much of it is product sales. Not known, which is not the same as nothing sold.
        self::assertNull($period['actual']['value']);
        self::assertSame(['unavailable', Unavailable::ACCOUNTS_NOT_CLASSIFIED], [$period['actual']['state'], $period['actual']['reason']]);
        self::assertSame(['unknown', null], [$period['status'], $period['favourable']]);

        // Once an account is given to it, what the others earned is still not counted, and nothing is an answer.
        $this->classifyRevenue($this->budgetAccount(6002, '4100', 'Sales by post', 'income'), RevenueCategory::PRODUCT_SALES);
        $period = $this->getJson(self::INDEX)->assertOk()->json('data.0.periods.0');
        self::assertSame(['ok', '0.000'], [$period['actual']['state'], $period['actual']['value']]);
    }

    #[Test]
    public function a_budget_on_a_figure_the_role_does_not_open_is_refused_by_name(): void
    {
        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::TARGETS_MANAGE,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]);

        $response = $this->actingAs($watcher)
            ->postJson('/api/v1/budgets', $this->marketingBudget())
            ->assertStatus(422);

        self::assertStringContainsString(
            'Your role does not open Operating expenses',
            $this->errorOn($response, 'measure'),
        );
    }

    #[Test]
    public function a_payroll_budget_is_refused_without_the_payroll_permission(): void
    {
        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::TARGETS_MANAGE,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $response = $this->actingAs($watcher)->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'member_key' => ExpenseCategory::PAYROLL,
        ])->assertStatus(422);

        self::assertStringContainsString(
            'does not open that category of spending',
            $this->errorOn($response, 'member_key'),
        );
    }

    #[Test]
    public function a_budget_of_nothing_is_refused(): void
    {
        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'amount' => '0',
        ])->assertStatus(422);

        self::assertStringContainsString('A budget of nothing is not a budget', $this->errorOn($response, 'amount'));
    }

    #[Test]
    public function a_currency_that_does_not_exist_here_is_refused(): void
    {
        $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'currency_code' => 'JPY',
        ])->assertStatus(422)->assertJsonValidationErrors('currency_code');
    }

    #[Test]
    public function a_lower_case_currency_is_accepted_and_stored_as_the_table_keeps_it(): void
    {
        $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'currency_code' => 'kwd',
        ])->assertCreated();

        self::assertSame('KWD', Budget::query()->withoutCompanyScope()->firstOrFail()->currency_code);
    }

    // ------------------------------------------------------------------- budgets by activity

    #[Test]
    public function a_company_doing_one_kind_of_business_can_have_a_budget_headed_by_it(): void
    {
        CompanyBusinessActivity::query()->create([
            'company_id' => $this->companyId,
            'activity' => ActivityRegistry::TRADING,
        ]);

        $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'scope' => BudgetScope::BUSINESS_ACTIVITY,
            'member_key' => ActivityRegistry::TRADING,
            'amount' => '5000.000',
        ])->assertCreated();

        // The figure is the company's whole spending, which is exact for a company that does one
        // thing: rent 1,000 + salaries 3,000 + marketing 900.
        $group = $this->getJson(self::INDEX)->assertOk()->json('data.0');
        self::assertSame('4900.000', $group['periods'][0]['actual']['value']);
        self::assertSame('Product trading and distribution', $group['subject']['member_label']);
    }

    #[Test]
    public function a_company_doing_three_kinds_of_business_cannot_and_is_told_why(): void
    {
        foreach ([ActivityRegistry::TRADING, ActivityRegistry::SERVICES, ActivityRegistry::PROJECTS] as $activity) {
            CompanyBusinessActivity::query()->create([
                'company_id' => $this->companyId,
                'activity' => $activity,
            ]);
        }

        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'scope' => BudgetScope::BUSINESS_ACTIVITY,
            'member_key' => ActivityRegistry::SERVICES,
        ])->assertStatus(422);

        $problem = $this->errorOn($response, 'scope');
        self::assertStringContainsString('more than one kind of business', $problem);
        self::assertStringContainsString('no imported record says which activity', $problem);
    }

    #[Test]
    public function an_activity_the_company_does_not_do_is_refused(): void
    {
        CompanyBusinessActivity::query()->create([
            'company_id' => $this->companyId,
            'activity' => ActivityRegistry::TRADING,
        ]);

        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'scope' => BudgetScope::BUSINESS_ACTIVITY,
            'member_key' => ActivityRegistry::SAAS,
        ])->assertStatus(422);

        self::assertStringContainsString('is not recorded as doing', $this->errorOn($response, 'scope'));
    }

    #[Test]
    public function a_company_with_no_profile_cannot_have_a_budget_headed_by_an_activity(): void
    {
        $response = $this->postJson('/api/v1/budgets', [
            ...$this->marketingBudget(),
            'scope' => BudgetScope::BUSINESS_ACTIVITY,
            'member_key' => ActivityRegistry::TRADING,
        ])->assertStatus(422);

        self::assertStringContainsString('has not been told what kind of business', $this->errorOn($response, 'scope'));
    }

    // ------------------------------------------------------------------------------ isolation

    #[Test]
    public function another_company_s_budget_cannot_be_read_amended_or_deleted(): void
    {
        $theirs = Budget::query()->create([
            'company_id' => $this->secondCompanyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $this->secondCompanyId,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'amount' => '9000.000',
            'currency_code' => 'KWD',
        ]);

        // The reader can see First Company only. Nothing about Second Company's plan is reachable,
        // and the refusal is "no such budget" rather than "not yours" — confirming it exists is
        // itself a disclosure.
        $this->getJson(self::INDEX)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/budgets/'.$theirs->id, ['amount' => '1.000'])->assertNotFound();
        $this->deleteJson('/api/v1/budgets/'.$theirs->id)->assertNotFound();

        self::assertSame('9000.000000', Budget::query()->withoutCompanyScope()->findOrFail($theirs->id)->amount);
    }

    #[Test]
    public function setting_a_budget_needs_the_managing_permission_and_watching_does_not(): void
    {
        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $this->actingAs($watcher)->getJson(self::INDEX)->assertOk();
        $this->actingAs($watcher)->postJson('/api/v1/budgets', $this->marketingBudget())->assertForbidden();

        $stranger = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $this->actingAs($stranger)->getJson(self::INDEX)->assertForbidden();
    }

    // ----------------------------------------------------------------------------- amending

    #[Test]
    public function the_amount_can_be_amended_and_the_subject_cannot(): void
    {
        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();
        $id = (int) Budget::query()->withoutCompanyScope()->firstOrFail()->id;

        $this->patchJson('/api/v1/budgets/'.$id, [
            'amount' => '2000.000',
            'note' => 'Doubled for the autumn campaign.',
            // Sent and ignored: the measure and the period are what a budget is.
            'measure' => 'invoiced_total',
            'period_start' => '2026-01-01',
        ])->assertOk();

        $budget = Budget::query()->withoutCompanyScope()->findOrFail($id);

        self::assertSame('2000.000000', $budget->amount);
        self::assertSame('Doubled for the autumn campaign.', $budget->note);
        self::assertSame('operating_expenses', $budget->measure);
        self::assertSame('2026-09-01', $budget->period_start->toDateString());
    }

    /** The note and the amount say what a company plans, and the trail is read by the companies of its reader. */
    #[Test]
    public function a_change_of_a_budget_or_a_plan_is_on_the_trail_of_its_own_company_only(): void
    {
        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();
        $this->patchJson('/api/v1/budgets/'.Budget::query()->withoutCompanyScope()->sole()->id, ['note' => 'Doubled for the campaign'])->assertOk();
        $this->postJson('/api/v1/budgets/plans', ['member_key' => ExpenseCategory::RENT] + $this->marketingPlan())->assertCreated();
        $this->patchJson('/api/v1/budgets/plans/'.BudgetPlan::query()->withoutCompanyScope()->sole()->id, ['amount' => '1500.000'])->assertOk();

        $trail = fn (int $companyId): TestResponse => $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], [$companyId]))
            ->getJson('/api/v1/admin/audit-log')->assertOk();

        $theirs = $trail($this->companyId);
        self::assertEqualsCanonicalizing(['budget_created', 'budget_updated', 'budget_plan_created', 'budget_plan_updated'], $theirs->json('meta.actions'));
        self::assertStringContainsString('Doubled for the campaign', $theirs->getContent());
        self::assertSame([], $trail($this->secondCompanyId)->json('meta.actions'));
    }

    #[Test]
    public function a_budget_can_be_deleted(): void
    {
        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();
        $id = (int) Budget::query()->withoutCompanyScope()->firstOrFail()->id;

        $this->deleteJson('/api/v1/budgets/'.$id)->assertOk();

        self::assertSame(0, Budget::query()->withoutCompanyScope()->count());
    }

    // -------------------------------------------------------------------------------- plans

    #[Test]
    public function a_monthly_plan_writes_twelve_months_of_the_same_amount(): void
    {
        $response = $this->postJson('/api/v1/budgets/plans', [
            ...$this->marketingPlan(),
            'cadence' => BudgetPlan::CADENCE_MONTHLY,
            'amount' => '1000.000',
        ])->assertCreated();

        self::assertSame(12, $response->json('meta.created'));
        self::assertSame([], $response->json('meta.kept'));

        $months = Budget::query()->withoutCompanyScope()->orderBy('period_start')->get();

        self::assertCount(12, $months);
        self::assertSame('2026-01-01', $months->first()->period_start->toDateString());
        self::assertSame('2026-12-31', $months->last()->period_end->toDateString());

        foreach ($months as $month) {
            self::assertSame('1000.000000', $month->amount);
            self::assertSame('month', $month->period_type);
        }
    }

    #[Test]
    public function an_annual_plan_divides_its_total_and_the_twelve_months_add_back_exactly(): void
    {
        // 10,000 does not divide by twelve. Eleven months of 833.333333 and a December of
        // 833.333337 add back to exactly 10,000; twelve rounded twelfths would not.
        $this->postJson('/api/v1/budgets/plans', [
            ...$this->marketingPlan(),
            'cadence' => BudgetPlan::CADENCE_ANNUAL,
            'amount' => '10000.000',
        ])->assertCreated();

        $months = Budget::query()->withoutCompanyScope()->orderBy('period_start')->get();

        self::assertCount(12, $months);
        self::assertSame('833.333333', $months->first()->amount);
        self::assertSame('833.333337', $months->last()->amount);

        $total = $months->reduce(
            static fn (BigDecimal $carry, Budget $month): BigDecimal => $carry->plus((string) $month->amount),
            BigDecimal::zero(),
        );

        self::assertSame(0, $total->compareTo(BigDecimal::of('10000')));
    }

    #[Test]
    public function changing_the_plan_rewrites_its_own_months_and_keeps_the_ones_set_by_hand(): void
    {
        $this->postJson('/api/v1/budgets/plans', [
            ...$this->marketingPlan(),
            'cadence' => BudgetPlan::CADENCE_MONTHLY,
            'amount' => '1000.000',
        ])->assertCreated();

        $plan = BudgetPlan::query()->withoutCompanyScope()->firstOrFail();

        // The owner decides January's campaign is worth three times the usual.
        $january = Budget::query()->withoutCompanyScope()->orderBy('period_start')->firstOrFail();
        $this->patchJson('/api/v1/budgets/'.$january->id, ['amount' => '3000.000'])->assertOk();

        $response = $this->patchJson('/api/v1/budgets/plans/'.$plan->id, ['amount' => '1500.000'])->assertOk();

        self::assertSame(11, $response->json('meta.updated'));
        self::assertCount(1, $response->json('meta.kept'));
        self::assertSame('2026-01-01', $response->json('meta.kept.0.period_start'));
        self::assertStringContainsString('set by hand', (string) $response->json('meta.kept.0.reason'));

        self::assertSame('3000.000000', Budget::query()->withoutCompanyScope()->findOrFail($january->id)->amount);
        self::assertSame(
            '1500.000000',
            Budget::query()->withoutCompanyScope()->orderByDesc('period_start')->firstOrFail()->amount,
        );
    }

    #[Test]
    public function deleting_a_plan_takes_its_months_with_it(): void
    {
        $this->postJson('/api/v1/budgets/plans', [
            ...$this->marketingPlan(),
            'cadence' => BudgetPlan::CADENCE_MONTHLY,
            'amount' => '1000.000',
        ])->assertCreated();

        $plan = BudgetPlan::query()->withoutCompanyScope()->firstOrFail();

        $this->deleteJson('/api/v1/budgets/plans/'.$plan->id)->assertOk();

        self::assertSame(0, BudgetPlan::query()->withoutCompanyScope()->count());
        self::assertSame(0, Budget::query()->withoutCompanyScope()->count());
    }

    #[Test]
    public function the_same_plan_twice_is_refused_with_the_one_already_there(): void
    {
        $this->postJson('/api/v1/budgets/plans', $this->marketingPlan())->assertCreated();

        $again = $this->postJson('/api/v1/budgets/plans', $this->marketingPlan())->assertStatus(422);

        self::assertSame('plan_exists', $again->json('error'));
        self::assertSame(1, BudgetPlan::query()->withoutCompanyScope()->count());
    }

    #[Test]
    public function a_plan_is_listed_with_the_months_it_wrote(): void
    {
        $this->postJson('/api/v1/budgets/plans', $this->marketingPlan())->assertCreated();

        $listed = $this->getJson('/api/v1/budgets/plans')->assertOk()->json('data.0');

        self::assertSame('Marketing 2026', $listed['name']);
        self::assertSame(12, $listed['months_written']);
        self::assertCount(12, $listed['monthly_amounts']);
    }

    // ------------------------------------------------------------------------------- export

    #[Test]
    public function the_export_carries_plan_and_actual_in_separate_columns_and_says_the_plan_is_not_a_record(): void
    {
        Storage::fake('local');

        $this->postJson('/api/v1/budgets', $this->marketingBudget())->assertCreated();

        $this->postJson('/api/v1/budgets/export?range=custom&start=2026-09-01&end=2026-09-30', [
            'format' => 'csv',
        ])->assertCreated();

        $file = ReportExport::query()->latest('id')->firstOrFail()->file()?->contents();

        $table = $this->table((string) $file);
        $header = $table[0];
        $row = $table[1];

        $budget = array_search('Budget (plan)', $header, true);
        $actual = array_search('Actual (records)', $header, true);
        $variance = array_search('Variance', $header, true);

        self::assertNotFalse($budget);
        self::assertSame('1000.000', $row[$budget]);
        self::assertSame('900.000', $row[$actual]);
        self::assertSame('-100.000', $row[$variance]);

        self::assertStringContainsString('own management plan', (string) $file);
        self::assertStringContainsString('never written to Odoo', (string) $file);
        self::assertStringContainsString('An empty cell is not a nought', (string) $file);
    }

    #[Test]
    public function the_export_leaves_a_withheld_figure_empty_rather_than_writing_a_nought(): void
    {
        Storage::fake('local');

        // A budget for a month the mirror has never read. Its actual cannot be known, and the
        // file must not claim the whole budget was saved.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'backfill_complete' => false,
            'backfill_oldest_date' => '2026-01-01',
            'interval_seconds' => 900,
        ]);

        Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $this->companyId,
            'period_type' => 'month',
            'period_start' => '2025-12-01',
            'period_end' => '2025-12-31',
            'amount' => '5000.000',
            'currency_code' => 'KWD',
        ]);

        $this->postJson('/api/v1/budgets/export?range=custom&start=2025-12-01&end=2025-12-31', [
            'format' => 'csv',
        ])->assertCreated();

        $file = (string) ReportExport::query()->latest('id')->firstOrFail()->file()?->contents();

        $table = $this->table($file);
        $header = $table[0];
        $row = $table[1];

        foreach (['Actual (records)', 'Variance', 'Remaining'] as $column) {
            $at = array_search($column, $header, true);
            self::assertNotFalse($at, $column.' is a column of this file');
            self::assertSame('', $row[$at], $column.' is empty, not nought');
        }

        // The budget itself is known, and the reason the rest is not is in the row.
        self::assertSame('5000.000', $row[array_search('Budget (plan)', $header, true)]);
        self::assertNotSame('', $row[array_search('What could not be read', $header, true)]);
    }

    #[Test]
    public function exporting_needs_the_export_permission_as_well_as_the_figures(): void
    {
        $watcher = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $this->actingAs($watcher)
            ->postJson('/api/v1/budgets/export?range=custom&start=2026-09-01&end=2026-09-30', ['format' => 'csv'])
            ->assertForbidden();
    }

    // ------------------------------------------------------------------------------ helpers

    /** @return array<string, string> */
    private function marketingBudget(): array
    {
        return [
            'company_id' => $this->companyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::EXPENSE_CATEGORY,
            'member_key' => ExpenseCategory::SELLING_AND_MARKETING,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'amount' => '1000.000',
            'currency_code' => 'KWD',
        ];
    }

    /** @return array<string, string> */
    private function marketingPlan(): array
    {
        return [
            'company_id' => $this->companyId,
            'name' => 'Marketing 2026',
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::EXPENSE_CATEGORY,
            'member_key' => ExpenseCategory::SELLING_AND_MARKETING,
            'fiscal_year' => 2026,
            'cadence' => BudgetPlan::CADENCE_MONTHLY,
            'amount' => '1000.000',
            'currency_code' => 'KWD',
        ];
    }

    /**
     * A validation message on one field.
     *
     * Laravel keys an error on `scope` under exactly that string, and `json('errors.scope')`
     * reads it as a path rather than a key, so it is read out of the whole bag instead.
     */
    private function errorOn(TestResponse $response, string $key): string
    {
        $errors = $response->json('errors') ?? [];

        return implode(' ', (array) ($errors[$key] ?? []));
    }

    /**
     * The rows of a CSV export, without its comment lines.
     *
     * Parsed before the comment check, not after: the notes are quoted fields, so a raw line
     * carrying one starts with a quotation mark and not with the hash.
     *
     * @return list<list<string>>
     */
    private function table(string $file): array
    {
        $rows = [];

        foreach (explode("\n", $file) as $line) {
            $line = trim(str_replace("\xEF\xBB\xBF", '', $line));

            if ($line === '') {
                continue;
            }

            $fields = str_getcsv($line, ',', '"', '');

            if (($fields[0] ?? null) === null || str_starts_with((string) $fields[0], '#')) {
                continue;
            }

            $rows[] = $fields;
        }

        self::assertGreaterThanOrEqual(2, count($rows), 'the file has a header and at least one row');

        return $rows;
    }
}

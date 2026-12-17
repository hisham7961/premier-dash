<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Models\AccountingAccount;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §36: the period that happened, under assumptions that did not.
 *
 * The fixture is one month small enough to add up on paper, and every expectation below is
 * arithmetic over it rather than a figure read back from the code:
 *
 *   revenue              100,000.000     income credited
 *   cost of sales         60,000.000     cost of revenue debited
 *                      ──────────────
 *   gross profit          40,000.000     margin 40.00%
 *   operating expenses    25,000.000     administrative, debited
 *                      ──────────────
 *   net profit            15,000.000
 *
 * and break-even, at that margin, is 25,000 ÷ 0.40 = 62,500.000, which is 37,500.000 below what
 * the month actually sold.
 *
 * Three things are being tested, in this order of importance. First, that the baseline column is
 * the dashboard's own figures and not a second opinion — the test that would catch a simulator
 * drifting away from the books. Second, that a simulated figure can never be mistaken for a
 * measured one, in any state, for any reader. Third, the arithmetic itself.
 */
final class WhatIfSimulationTest extends TestCase
{
    use RefreshDatabase;

    private const REVENUE = '100000.000';

    private const COST = '60000.000';

    private const EXPENSES = '25000.000';

    private const URL = '/api/v1/analytics/what-if?range=custom&start=2026-05-01&end=2026-05-31';

    private int $connectionId;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first;

        foreach ([
            [5001, '4000', 'Sales of goods', 'income'],
            [5002, '5000', 'Cost of goods sold', 'expense_direct_cost'],
            [5003, '6000', 'Administrative expenses', 'expense'],
        ] as [$odooId, $code, $name, $type]) {
            AccountingAccount::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId,
                'company_id' => $this->company->id,
                'code' => $code,
                'name' => $name,
                'account_type' => $type,
                'synced_at' => now(),
            ]);
        }

        $this->journal(8001, '2026-05-10', [
            ['Sales of goods', 'income', '0', self::REVENUE],
            ['Cost of goods sold', 'expense_direct_cost', self::COST, '0'],
        ]);

        $this->journal(8002, '2026-05-11', [
            ['Administrative expenses', 'expense', self::EXPENSES, '0'],
        ]);

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
    }

    // ---------------------------------------------------------------- the baseline is the books

    #[Test]
    public function the_baseline_is_the_same_six_figures_the_finance_screen_shows(): void
    {
        // The test that matters most. An owner who opens the simulator and sees a baseline that
        // disagrees with their dashboard has learnt only that one of the two is wrong, and will
        // trust neither again. So the baseline is read from FinanceMetrics and compared against
        // FinanceMetrics called directly, figure for figure.
        $context = MetricContext::from(
            $this->contextFor($this->user, [$this->company->id]),
            DateRange::of('2026-05-01', '2026-05-31'),
        );
        $finance = app(FinanceMetrics::class);

        $baseline = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]])
            ->json('data.baseline');

        self::assertSame($finance->ledgerRevenue($context)->decimal(), $baseline['revenue']['value']);
        self::assertSame($finance->costOfSales($context)->decimal(), $baseline['cost_of_sales']['value']);
        self::assertSame($finance->grossProfit($context)->decimal(), $baseline['gross_profit']['value']);
        self::assertSame($finance->grossMarginPercent($context)->decimal(), $baseline['gross_margin_percent']['value']);
        self::assertSame($finance->operatingExpenses($context)->decimal(), $baseline['operating_expenses']['value']);
        self::assertSame($finance->netProfit($context)->decimal(), $baseline['net_profit']['value']);

        // And those figures are the fixture, so a change to either side of the comparison shows.
        self::assertSame(self::REVENUE, $baseline['revenue']['value']);
        self::assertSame(self::COST, $baseline['cost_of_sales']['value']);
        self::assertSame('40000.000', $baseline['gross_profit']['value']);
        self::assertSame('40.00', $baseline['gross_margin_percent']['value']);
        self::assertSame(self::EXPENSES, $baseline['operating_expenses']['value']);
        self::assertSame('15000.000', $baseline['net_profit']['value']);
    }

    #[Test]
    public function a_measured_baseline_figure_is_ok_and_every_simulated_one_is_estimated(): void
    {
        // §36: "Do not combine simulated numbers with actual business metrics without clear
        // labeling." The label is the metric state itself, which both clients already badge, so
        // nothing simulated can be rendered as though it were recorded.
        $data = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]])->json('data');

        foreach (['revenue', 'cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'net_profit'] as $key) {
            self::assertSame('ok', $data['baseline'][$key]['state'], $key.' measured');
            self::assertSame('estimated', $data['scenario'][$key]['state'], $key.' simulated');
            self::assertStringContainsString('Simulated', $data['scenario'][$key]['basis']);
            self::assertStringContainsString('محاكاة', $data['scenario'][$key]['basis_ar']);
        }
    }

    #[Test]
    public function the_answer_says_it_is_simulated_before_any_figure_is_read(): void
    {
        $response = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]]);

        self::assertTrue($response->json('meta.is_simulated'));
        self::assertSame('these_figures_are_simulated', $response->json('data.warnings.0.code'));
        self::assertStringContainsString('supposed, not recorded', $response->json('data.warnings.0.message'));
    }

    #[Test]
    public function a_simulation_writes_nothing(): void
    {
        // §36: "Do not modify historical data. Do not modify Odoo." There is no write path in the
        // module at all, and this is the test that keeps it that way.
        $before = DB::table('accounting_entry_lines')->orderBy('id')->get(['id', 'debit', 'credit'])->toArray();

        $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 25],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => -10],
            ['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 40],
        ])->assertOk();

        self::assertEquals($before, DB::table('accounting_entry_lines')->orderBy('id')->get(['id', 'debit', 'credit'])->toArray());
        self::assertSame(3, DB::table('accounting_entry_lines')->count());
        self::assertSame(2, DB::table('accounting_entries')->count());
    }

    // ---------------------------------------------------------------------------- the arithmetic

    #[Test]
    public function a_price_rise_lifts_revenue_and_leaves_cost_where_it_was(): void
    {
        // 100,000 × 1.10 = 110,000, cost untouched at 60,000, so gross 50,000 and net 25,000.
        // Margin 50,000 ÷ 110,000 = 45.45%.
        $scenario = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.scenario');

        self::assertSame('110000.000', $scenario['revenue']['value']);
        self::assertSame(self::COST, $scenario['cost_of_sales']['value']);
        self::assertSame('50000.000', $scenario['gross_profit']['value']);
        self::assertSame('45.45', $scenario['gross_margin_percent']['value']);
        self::assertSame(self::EXPENSES, $scenario['operating_expenses']['value']);
        self::assertSame('25000.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function volume_moves_both_sides_together_so_the_margin_does_not_move(): void
    {
        // The check that volume is not being applied to revenue alone. Selling a tenth more means
        // buying a tenth more: revenue 110,000, cost 66,000, gross 44,000 — and 44,000 ÷ 110,000
        // is 40.00% again, exactly the measured margin. Net profit still rises, because operating
        // expenses did not.
        $scenario = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]])
            ->json('data.scenario');

        self::assertSame('110000.000', $scenario['revenue']['value']);
        self::assertSame('66000.000', $scenario['cost_of_sales']['value']);
        self::assertSame('44000.000', $scenario['gross_profit']['value']);
        self::assertSame('40.00', $scenario['gross_margin_percent']['value']);
        self::assertSame('19000.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function a_discount_runs_the_other_way(): void
    {
        // Giving away five per cent more of the price leaves 95 per cent of the revenue. This is
        // the one lever whose sign is inverted, and the one most likely to be got wrong.
        $scenario = $this->simulate([
            ['lever' => Lever::DISCOUNT, 'change_percent' => 5],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.scenario');

        self::assertSame('95000.000', $scenario['revenue']['value']);
        self::assertSame('35000.000', $scenario['gross_profit']['value']);
        self::assertSame('10000.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function a_purchase_cost_rise_moves_cost_alone(): void
    {
        $scenario = $this->simulate([['lever' => Lever::PURCHASE_COST, 'change_percent' => 10]])
            ->json('data.scenario');

        self::assertSame(self::REVENUE, $scenario['revenue']['value']);
        self::assertSame('66000.000', $scenario['cost_of_sales']['value']);
        self::assertSame('34000.000', $scenario['gross_profit']['value']);
        self::assertSame('34.00', $scenario['gross_margin_percent']['value']);
        self::assertSame('9000.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function an_expense_rise_leaves_the_gross_chain_alone(): void
    {
        // Operating expenses sit below gross profit, so a fifth more of them moves net profit and
        // nothing above it. 25,000 × 1.20 = 30,000, so net is 40,000 − 30,000 = 10,000.
        $scenario = $this->simulate([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 20]])
            ->json('data.scenario');

        self::assertSame(self::REVENUE, $scenario['revenue']['value']);
        self::assertSame('40000.000', $scenario['gross_profit']['value']);
        self::assertSame('40.00', $scenario['gross_margin_percent']['value']);
        self::assertSame('30000.000', $scenario['operating_expenses']['value']);
        self::assertSame('10000.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function several_assumptions_compound_in_one_scenario(): void
    {
        // Price up a tenth, volume down a twentieth, cost up a twentieth, expenses down a tenth:
        //   revenue 100,000 × 1.10 × 0.95            = 104,500.000
        //   cost     60,000 × 0.95 × 1.05            =  59,850.000
        //   gross                                     44,650.000
        //   opex     25,000 × 0.90                   =  22,500.000
        //   net                                       22,150.000
        $scenario = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => -5],
            ['lever' => Lever::PURCHASE_COST, 'change_percent' => 5],
            ['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => -10],
        ])->json('data.scenario');

        self::assertSame('104500.000', $scenario['revenue']['value']);
        self::assertSame('59850.000', $scenario['cost_of_sales']['value']);
        self::assertSame('44650.000', $scenario['gross_profit']['value']);
        self::assertSame('22500.000', $scenario['operating_expenses']['value']);
        self::assertSame('22150.000', $scenario['net_profit']['value']);
    }

    #[Test]
    public function a_fractional_assumption_is_exact(): void
    {
        // 2.5 per cent of 100,000 is 2,500 exactly, and a simulation that rounded its own inputs
        // would answer two owners differently. §36 asks for deterministic calculation services.
        $scenario = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => '2.5'],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.scenario');

        self::assertSame('102500.000', $scenario['revenue']['value']);
    }

    // -------------------------------------------------------------------------------- the impact

    #[Test]
    public function the_impact_is_the_money_and_the_share_of_itself(): void
    {
        $impact = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.impact');

        self::assertSame('10000.000', $impact['revenue']['change']['value']);
        self::assertSame('10.00', $impact['revenue']['change_percent']['value']);

        // The same ten thousand is a quarter of the gross profit and two thirds of the net.
        self::assertSame('10000.000', $impact['gross_profit']['change']['value']);
        self::assertSame('25.00', $impact['gross_profit']['change_percent']['value']);
        self::assertSame('10000.000', $impact['net_profit']['change']['value']);
        self::assertSame('66.67', $impact['net_profit']['change_percent']['value']);

        // Nothing moved cost or expenses, so their impact is a recorded nought rather than a gap.
        self::assertSame('0.000', $impact['cost_of_sales']['change']['value']);
        self::assertSame('0.00', $impact['operating_expenses']['change_percent']['value']);
    }

    #[Test]
    public function a_margin_moves_in_percentage_points_and_not_in_per_cent(): void
    {
        // 40.00% to 45.45% is 5.45 percentage points. Reporting it as "up 13.6%" would be true of
        // the number and misleading about the business, so the percentage of a percentage is
        // refused by name rather than published.
        $margin = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.impact.gross_margin_percent');

        self::assertSame('5.45', $margin['change']['value']);
        self::assertSame('percentage_points', $margin['change']['meta']['unit']);
        self::assertSame('unavailable', $margin['change_percent']['state']);
        self::assertStringContainsString('percentage points', $margin['change_percent']['detail']);
    }

    // ----------------------------------------------------------------------------- the break-even

    #[Test]
    public function break_even_is_the_expenses_over_the_margin_with_its_assumption_beside_it(): void
    {
        // 25,000 ÷ 0.40 = 62,500.000, and the month sold 100,000, so it cleared break-even by
        // 37,500.000. The assumption behind the division is published with it, because treating
        // every operating expense as fixed and every cost of sale as variable is an approximation
        // and an owner cannot judge the figure without knowing that.
        $breakEven = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]])
            ->json('data.break_even');

        self::assertSame('62500.000', $breakEven['revenue']['value']);
        self::assertSame('37500.000', $breakEven['distance']['value']);
        self::assertStringContainsString('cost of sales moves with revenue', $breakEven['assumes']);
        self::assertNotSame('', (string) $breakEven['assumes_ar']);
    }

    #[Test]
    public function break_even_follows_the_scenario_rather_than_the_measured_month(): void
    {
        // Expenses up a fifth at the same margin: 30,000 ÷ 0.40 = 75,000.000.
        $breakEven = $this->simulate([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 20]])
            ->json('data.break_even');

        self::assertSame('75000.000', $breakEven['revenue']['value']);
        self::assertSame('25000.000', $breakEven['distance']['value']);
    }

    #[Test]
    public function at_a_negative_margin_there_is_no_break_even_and_it_says_so(): void
    {
        // Cost up 70 per cent is 102,000 against revenue of 100,000: every further sale widens the
        // loss, so no amount of revenue reaches break-even. That is a statement, not a gap, and it
        // is made rather than left blank.
        $breakEven = $this->simulate([['lever' => Lever::PURCHASE_COST, 'change_percent' => 70]])
            ->json('data.break_even');

        self::assertSame('unavailable', $breakEven['revenue']['state']);
        self::assertStringContainsString('every further sale adds to the loss', $breakEven['revenue']['detail']);
    }

    #[Test]
    public function at_a_margin_of_exactly_nothing_there_is_no_break_even_either(): void
    {
        // The boundary the sign check turns on. A business selling at exactly cost contributes
        // nothing towards its expenses, so there is no revenue at which it breaks even, and
        // dividing by that margin would be a division by zero. 40,000 more of cost makes cost of
        // sales 100,000 against revenue of 100,000: gross profit nought, margin 0.00%.
        $this->journal(8003, '2026-05-13', [['Cost of goods sold', 'expense_direct_cost', '40000.000', '0']]);

        $data = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]])->json('data');

        self::assertSame('0.00', $data['scenario']['gross_margin_percent']['value']);
        self::assertSame('unavailable', $data['break_even']['revenue']['state']);
        self::assertStringContainsString('every further sale adds to the loss', $data['break_even']['revenue']['detail']);
    }

    // ---------------------------------------------------------------------------- the cash answer

    #[Test]
    public function the_cash_effect_is_published_without_a_date_and_says_why(): void
    {
        // §36 asks for cash flow impact and the honest answer has no date in it: a supposed sale
        // writes no invoice, so there is nothing for the forecast to schedule. The magnitude is
        // the change in net profit, labelled as undated, and the answer points at §35 for dates.
        $cash = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.cash_flow_impact');

        self::assertSame('10000.000', $cash['eventual_cash_change']['value']);
        self::assertSame('estimated', $cash['eventual_cash_change']['state']);
        self::assertStringContainsString('Undated', $cash['eventual_cash_change']['basis']);
        self::assertStringContainsString('بلا تاريخ', $cash['eventual_cash_change']['basis_ar']);
        self::assertFalse($cash['is_dated']);
        self::assertStringContainsString('cash flow forecast', $cash['why']);
    }

    // ---------------------------------------------------------------------------- the sensitivity

    #[Test]
    public function each_assumption_gets_a_row_showing_what_the_answer_rests_on(): void
    {
        // Price asked at +10, so the row runs 5, 10, 15 — half the requested change either side.
        // Revenue at those points is 105,000, 110,000 and 115,000, and net profit 20,000, 25,000
        // and 30,000: the gradient an owner needs to see how much of the answer is the assumption.
        $rows = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ])->json('data.sensitivity');

        self::assertCount(2, $rows);
        self::assertSame(Lever::SELLING_PRICE, $rows[0]['lever']);
        self::assertSame('5.00', $rows[0]['step_percentage_points']);
        self::assertSame(['5.00', '10', '15.00'], array_column($rows[0]['points'], 'change_percent'));
        self::assertSame([false, true, false], array_column($rows[0]['points'], 'is_the_assumption'));
        self::assertSame(
            ['105000.000', '110000.000', '115000.000'],
            array_map(static fn (array $p): string => $p['revenue']['value'], $rows[0]['points']),
        );
        self::assertSame(
            ['20000.000', '25000.000', '30000.000'],
            array_map(static fn (array $p): string => $p['net_profit']['value'], $rows[0]['points']),
        );
    }

    #[Test]
    public function a_lever_held_at_nothing_is_tested_five_points_either_side(): void
    {
        // Half of nothing is nothing, and a lever explicitly held is exactly the one worth
        // testing, so the step falls back to five percentage points: −5, 0, +5.
        $rows = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]])
            ->json('data.sensitivity');

        self::assertSame(['-5.00', '0', '5.00'], array_column($rows[0]['points'], 'change_percent'));
        self::assertSame(
            ['95000.000', '100000.000', '105000.000'],
            array_map(static fn (array $p): string => $p['revenue']['value'], $rows[0]['points']),
        );
    }

    #[Test]
    public function a_sensitivity_row_holds_the_other_assumptions_where_the_owner_put_them(): void
    {
        // Expenses are asked up a fifth and stay up a fifth across the price row, otherwise the
        // row would answer a different question at every point.
        $rows = $this->simulate([
            ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
            ['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 20],
        ])->json('data.sensitivity');

        // Price at +5: revenue 105,000, gross 45,000, expenses 30,000, so net 15,000.
        self::assertSame('15000.000', $rows[0]['points'][0]['net_profit']['value']);
    }

    #[Test]
    public function a_lever_is_modelled_exactly_when_it_carries_no_reason_not_to_be(): void
    {
        // Two lists that can disagree about what is modelled would eventually produce the worst
        // kind of defect: a lever the validator accepts and the arithmetic ignores. The catalogue
        // reads its flag from one list, and this holds the other half of the bargain — a lever that
        // is not modelled must say why, and a modelled one must not pretend there is a reason.
        foreach (Lever::catalogue() as $key => $spec) {
            self::assertSame(
                Lever::modelled($key),
                $spec['reason'] === null,
                $key.' disagrees with itself about whether it is modelled',
            );
        }

        self::assertSame(Lever::ALL, array_keys(Lever::catalogue()), 'the catalogue reads in §36\'s order');
        self::assertSame(count(Lever::MODELLED), count(array_filter(
            Lever::catalogue(),
            static fn (array $spec): bool => $spec['modelled'],
        )));
    }

    // ------------------------------------------------------------------- what may not be supposed

    #[Test]
    public function an_assumption_this_platform_cannot_model_is_refused_with_its_reason(): void
    {
        // §58: "Never invent unsupported Odoo capabilities." Accepting an exchange-rate assumption
        // and ignoring it would return an answer to a question nobody asked, under the name of the
        // question they did ask. So it is refused, and the refusal is the reason.
        $response = $this->simulate([['lever' => Lever::EXCHANGE_RATE, 'change_percent' => 10]]);

        $response->assertStatus(422);
        self::assertStringContainsString('invoiced in another currency', $this->errorOn($response, 'assumptions.0.lever'));
    }

    #[Test]
    public function a_subscription_assumption_is_refused_because_nothing_records_a_subscription(): void
    {
        $response = $this->simulate([['lever' => Lever::SUBSCRIPTION_CHURN, 'change_percent' => -5]]);

        $response->assertStatus(422);
        self::assertStringContainsString('subscription', $this->errorOn($response, 'assumptions.0.lever'));
    }

    #[Test]
    public function a_timing_assumption_is_refused_and_points_at_the_cash_flow_forecast(): void
    {
        // Not because it is unreasonable — because it moves dates and not amounts, and §35 already
        // answers it from measured behaviour rather than a supposition.
        $response = $this->simulate([['lever' => Lever::CUSTOMER_PAYMENT_DELAY, 'change_percent' => 15]]);

        $response->assertStatus(422);
        self::assertStringContainsString('cash flow forecast', $this->errorOn($response, 'assumptions.0.lever'));
    }

    #[Test]
    public function a_price_assumption_may_not_arrive_without_a_volume_assumption(): void
    {
        // §36: "Do not assume sales volume remains unchanged unless explicitly selected." This is
        // the rule that stops the oldest fantasy in business planning — raise the price a tenth,
        // keep every customer, book the difference as profit.
        $response = $this->simulate([['lever' => Lever::SELLING_PRICE, 'change_percent' => 10]]);

        $response->assertStatus(422);
        $message = $this->errorOn($response, 'assumptions');
        self::assertStringContainsString('needs a sales volume assumption', $message);
        self::assertStringContainsString('change_percent of 0', $message);
    }

    #[Test]
    public function a_discount_assumption_needs_one_too_and_nought_is_an_answer(): void
    {
        $this->simulate([['lever' => Lever::DISCOUNT, 'change_percent' => 5]])->assertStatus(422);

        // Saying so explicitly is accepted, which is the whole point: the supposition is now on
        // the record and published in the assumptions the answer carries.
        $response = $this->simulate([
            ['lever' => Lever::DISCOUNT, 'change_percent' => 5],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
        ]);

        $response->assertOk();
        self::assertSame(
            [Lever::DISCOUNT, Lever::SALES_VOLUME],
            array_column($response->json('data.assumptions'), 'lever'),
        );
    }

    #[Test]
    public function a_cost_assumption_needs_no_volume_assumption(): void
    {
        // What a business pays its suppliers is invisible to its customers, so holding volume
        // there supposes nothing. The rule is not a tax on every lever.
        $this->simulate([['lever' => Lever::PURCHASE_COST, 'change_percent' => 10]])->assertOk();
        $this->simulate([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 10]])->assertOk();
    }

    #[Test]
    public function one_lever_may_be_supposed_once(): void
    {
        $response = $this->simulate([
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => 10],
            ['lever' => Lever::SALES_VOLUME, 'change_percent' => -10],
        ]);

        $response->assertStatus(422);
        self::assertStringContainsString('more than once', $this->errorOn($response, 'assumptions.1.lever'));
    }

    #[Test]
    public function an_assumption_wider_than_the_limit_is_refused(): void
    {
        $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 501]])->assertStatus(422);
        $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => -501]])->assertStatus(422);
        $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 500]])->assertOk();
    }

    #[Test]
    public function a_simulation_needs_at_least_one_assumption(): void
    {
        $this->postJson(self::URL, [])->assertStatus(422);
    }

    #[Test]
    public function the_lever_list_declares_all_thirteen_and_marks_the_five_that_are_modelled(): void
    {
        $response = $this->getJson('/api/v1/analytics/what-if/levers');

        $response->assertOk();
        $levers = $response->json('data');

        self::assertCount(13, $levers);
        self::assertSame(Lever::ALL, array_column($levers, 'lever'));
        self::assertCount(5, array_filter($levers, static fn (array $l): bool => $l['modelled']));

        // Every lever that is not modelled carries its reason in both languages, because a client
        // that can only say "unsupported" leaves an owner with nothing to act on.
        foreach ($levers as $lever) {
            if (! $lever['modelled']) {
                self::assertNotNull($lever['reason'], $lever['lever']);
                self::assertNotNull($lever['reason_ar'], $lever['lever']);
            }
        }

        self::assertSame(Lever::MODELLED, $response->json('meta.modelled'));
        self::assertSame(SimulationEngine::REQUIRES_VOLUME, $response->json('meta.requires_volume'));
    }

    // ------------------------------------------------------------------------- holes and refusals

    #[Test]
    public function a_reader_without_the_profit_grant_gets_a_simulated_revenue_and_no_profit(): void
    {
        // The route is behind finance.view alone, because the profit chain guards itself figure by
        // figure. Gating the route on the profit grant would hide the revenue simulation from
        // somebody entitled to revenue; gating it on nothing would hand profit to everybody.
        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->company->id]);

        $data = $this->actingAs($reader)
            ->postJson(self::URL, ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]]])
            ->assertOk()
            ->json('data');

        self::assertSame('110000.000', $data['scenario']['revenue']['value']);
        self::assertSame('estimated', $data['scenario']['revenue']['state']);

        foreach (['gross_profit', 'gross_margin_percent', 'net_profit'] as $key) {
            self::assertSame('unavailable', $data['baseline'][$key]['state'], $key.' measured');
            self::assertSame('unavailable', $data['scenario'][$key]['state'], $key.' simulated');
            self::assertSame(Unavailable::NOT_PERMITTED, $data['scenario'][$key]['reason'], $key);
        }

        // The hole keeps its name through the impact and the break-even as well, rather than
        // becoming a different reason or a nought on the way.
        self::assertSame(Unavailable::NOT_PERMITTED, $data['impact']['net_profit']['change']['reason']);
        self::assertSame(Unavailable::NOT_PERMITTED, $data['break_even']['revenue']['reason']);
        self::assertSame('unavailable', $data['cash_flow_impact']['eventual_cash_change']['state']);
        self::assertFalse($data['cash_flow_impact']['is_dated']);
    }

    #[Test]
    public function a_reader_without_the_expenses_grant_keeps_the_gross_chain(): void
    {
        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PROFIT,
        ], [$this->company->id]);

        $data = $this->actingAs($reader)
            ->postJson(self::URL, ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]]])
            ->assertOk()
            ->json('data');

        self::assertSame('44000.000', $data['scenario']['gross_profit']['value']);
        self::assertSame('40.00', $data['scenario']['gross_margin_percent']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $data['scenario']['operating_expenses']['reason']);
        self::assertSame(Unavailable::NOT_PERMITTED, $data['scenario']['net_profit']['reason']);
        self::assertSame(Unavailable::NOT_PERMITTED, $data['break_even']['revenue']['reason']);
    }

    #[Test]
    public function a_withheld_measured_figure_is_named_in_the_warnings(): void
    {
        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->company->id]);

        $warnings = $this->actingAs($reader)
            ->postJson(self::URL, ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]]])
            ->json('data.warnings');

        $missing = array_values(array_filter(
            $warnings,
            static fn (array $w): bool => $w['code'] === 'a_measured_figure_is_missing_so_its_scenario_is_too',
        ));

        self::assertNotSame([], $missing);
        self::assertContains('gross_profit', array_column($missing, 'figure'));
        self::assertSame(Unavailable::NOT_PERMITTED, $missing[0]['reason']);
    }

    #[Test]
    public function a_company_with_no_cost_posted_gets_no_simulated_cost_and_no_stand_in_zero(): void
    {
        // §58: "Never treat missing data as zero." A month with revenue and no cost of sales is
        // not a month of pure profit, and a simulation cannot invent the cost it would multiply.
        DB::table('accounting_entry_lines')->where('account_type', 'expense_direct_cost')->delete();

        $data = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]])->json('data');

        self::assertSame('110000.000', $data['scenario']['revenue']['value']);
        self::assertSame(Unavailable::NO_COST_BASIS, $data['baseline']['cost_of_sales']['reason']);
        self::assertSame(Unavailable::NO_COST_BASIS, $data['scenario']['cost_of_sales']['reason']);
        self::assertSame(Unavailable::NO_COST_BASIS, $data['scenario']['gross_profit']['reason']);
        self::assertSame(Unavailable::NO_COST_BASIS, $data['scenario']['net_profit']['reason']);
    }

    #[Test]
    public function a_month_that_sold_nothing_has_no_margin_to_simulate(): void
    {
        // Not 0%, which would read as selling at cost. The revenue and the cost are both a
        // recorded nought, and the margin is a refusal.
        DB::table('accounting_entry_lines')->where('account_type', 'income')->delete();

        $data = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]])->json('data');

        self::assertSame('0.000', $data['scenario']['revenue']['value']);
        self::assertSame(Unavailable::NO_ACTIVITY, $data['scenario']['gross_margin_percent']['reason']);
        self::assertSame('unavailable', $data['impact']['revenue']['change_percent']['state']);
        self::assertStringContainsString('zero', $data['impact']['revenue']['change_percent']['detail']);
    }

    #[Test]
    public function the_route_is_closed_to_a_reader_without_the_finance_grant(): void
    {
        $outsider = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->company->id]);

        $this->actingAs($outsider)
            ->postJson(self::URL, ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 10]]])
            ->assertStatus(403);

        $this->actingAs($outsider)->getJson('/api/v1/analytics/what-if/levers')->assertStatus(403);
    }

    #[Test]
    public function a_ledger_in_another_company_is_not_in_this_simulation(): void
    {
        // The isolation rule, tested where it is easiest to lose: a figure that is multiplied
        // before anybody looks at it.
        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();

        AccountingAccount::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5101,
            'company_id' => $other->id,
            'code' => '4000',
            'name' => 'Sales of goods',
            'account_type' => 'income',
            'synced_at' => now(),
        ]);

        $this->journal(8101, '2026-05-12', [['Sales of goods', 'income', '0', '77000.000']], $other->id);

        $scoped = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->company->id]);

        $data = $this->actingAs($scoped)
            ->postJson(self::URL, ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]]])
            ->json('data');

        self::assertSame(self::REVENUE, $data['baseline']['revenue']['value']);
        self::assertSame(self::REVENUE, $data['scenario']['revenue']['value']);
    }

    #[Test]
    public function the_same_question_may_be_asked_by_get_or_by_post(): void
    {
        // A set of levers does not fit comfortably in a query string, so the body is the usual
        // way; GET stays open so a simulation can be linked to.
        $get = $this->getJson(self::URL.'&assumptions[0][lever]='.Lever::SALES_VOLUME.'&assumptions[0][change_percent]=10');

        $get->assertOk();
        self::assertSame('110000.000', $get->json('data.scenario.revenue.value'));
    }

    #[Test]
    public function the_answer_carries_the_period_the_companies_and_the_currency_it_used(): void
    {
        $meta = $this->simulate([['lever' => Lever::SALES_VOLUME, 'change_percent' => 0]])->json('meta');

        self::assertSame([$this->company->id], $meta['companies']);
        self::assertSame('KWD', $meta['currency']);
        self::assertSame('2026-05-01', $meta['range']['start']);
        self::assertSame('2026-05-31', $meta['range']['end']);
        self::assertTrue($meta['permissions'][Permissions::FINANCE_VIEW_PROFIT]);
    }

    /** Validation keys carry dots of their own, so the bag is read as a flat map. */
    private function errorOn(TestResponse $response, string $key): string
    {
        /** @var array<string, array<int, string>> $errors */
        $errors = $response->json('errors') ?? [];

        self::assertArrayHasKey($key, $errors, 'no validation error on '.$key.', got: '.implode(', ', array_keys($errors)));

        return implode(' ', $errors[$key]);
    }

    /** @param array<int, array<string, mixed>> $assumptions */
    private function simulate(array $assumptions): TestResponse
    {
        return $this->postJson(self::URL, ['assumptions' => $assumptions]);
    }

    /** @param array<int, array{0: string, 1: string, 2: string, 3: string}> $lines */
    private function journal(int $odooId, string $date, array $lines, ?int $companyId = null): void
    {
        $companyId ??= $this->company->id;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'JE/'.$odooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId * 100 + $index,
                'company_id' => $companyId,
                'move_odoo_id' => $odooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => str_starts_with($accountType, 'income') ? '4000' : ($accountType === 'expense_direct_cost' ? '5000' : '6000'),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income' : 'expense',
                'journal_type' => 'general',
                'date' => $date,
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
                'synced_at' => now(),
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Models\CashFlowAssumption;
use App\Models\CurrencyRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * V3 §35's local approved planning assumptions: money whose only evidence is two people's names.
 *
 * The same ledger as `CashFlowStatementTest`, with no recurring cost in it — the receivable and
 * payable legs sit outside the expense group, so nothing here is inferred and every assumed figure
 * in this file is one somebody typed. As at 2026-07-15, thirty days by month, two buckets:
 *
 *   2026-07-01   opening 25,000.000   in 16,000.000   out 2,600.000   closing 38,400.000
 *   2026-08-01   opening 38,400.000   in  3,000.000   out 8,000.000   closing 33,400.000
 *
 * An approved outflow of 5,000 on 20 July therefore leaves the recorded chain exactly as it is and
 * moves the assumed one to 33,400 and 28,400. That difference, and the fact that it lives only in
 * the second chain, is the whole of what §35 asks for when it says assumed cash flow must be
 * distinguished from the confirmed and expected kind.
 */
final class CashFlowPlanningAssumptionTest extends TestCase
{
    use BuildsACashLedger;
    use RefreshDatabase;

    private const URL = '/api/v1/analytics/cash-flow';

    private const PLANS = '/api/v1/analytics/cash-flow/assumptions';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCashLedger();
    }

    // ── What an approved plan does to the two chains ──────────────────────────────────────────

    #[Test]
    public function an_approved_plan_is_in_the_assumed_chain_and_in_no_recorded_closing(): void
    {
        $this->plan(['amount' => '5000', 'expected_on' => '2026-07-20']);

        $data = $this->statement();

        self::assertSame('38400.000', $data['buckets'][0]['closing']['value']);
        self::assertSame('33400.000', $data['buckets'][1]['closing']['value']);

        self::assertSame('5000.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame('0.000', $data['buckets'][1]['planned_outflow']['value']);
        self::assertSame('33400.000', $data['buckets'][0]['closing_with_assumptions']['value']);
        self::assertSame('28400.000', $data['buckets'][1]['closing_with_assumptions']['value']);

        self::assertSame('33400.000', $data['closing_cash']['value']);
        self::assertSame('28400.000', $data['closing_cash_with_assumptions']['value']);
        self::assertTrue($data['has_assumptions']);
    }

    #[Test]
    public function a_planned_receipt_raises_the_assumed_balance_and_no_recorded_one(): void
    {
        $this->plan([
            'direction' => CashFlowAssumption::INFLOW,
            'amount' => '2000',
            'expected_on' => '2026-08-05',
        ]);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_inflow']['value']);
        self::assertSame('2000.000', $data['buckets'][1]['planned_inflow']['value']);

        // July is untouched by a plan dated in August, in both chains.
        self::assertSame('38400.000', $data['buckets'][0]['closing_with_assumptions']['value']);
        self::assertSame('35400.000', $data['buckets'][1]['closing_with_assumptions']['value']);
        self::assertSame('33400.000', $data['closing_cash']['value']);
    }

    #[Test]
    public function an_inferred_cost_and_an_entered_plan_are_two_figures_and_one_chain(): void
    {
        // The assumed chain carries both kinds. They are published apart because they are worth
        // different amounts — a history against somebody's word — and summed because a balance is
        // a balance.
        $this->expenseAccount(5100, '5100', 'Rent');
        $this->monthlySeries(1, ['2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01'], '1000');
        $this->plan(['amount' => '500', 'expected_on' => '2026-07-20']);

        $data = $this->statement();

        self::assertSame('1000.000', $data['buckets'][0]['assumed_outflow']['value']);
        self::assertSame('500.000', $data['buckets'][0]['planned_outflow']['value']);

        // Six paid rents took 6,000 out of the opening cash, so the recorded chain closes at 32,400
        // in July; the assumed one is that less the inferred rent and the planned payment.
        self::assertSame('32400.000', $data['buckets'][0]['closing']['value']);
        self::assertSame('30900.000', $data['buckets'][0]['closing_with_assumptions']['value']);
    }

    #[Test]
    public function with_no_plan_and_nothing_recurring_the_two_chains_are_the_same(): void
    {
        $data = $this->statement();

        self::assertFalse($data['has_assumptions']);
        self::assertSame('33400.000', $data['closing_cash']['value']);
        self::assertSame('33400.000', $data['closing_cash_with_assumptions']['value']);
        self::assertSame([], $data['inputs']['planning_assumptions']['approved']);
    }

    #[Test]
    public function a_plan_can_be_the_difference_between_a_shortfall_and_none(): void
    {
        // Recorded, this business never goes short. On the owner's own plan, August does.
        $this->plan(['amount' => '34000', 'expected_on' => '2026-08-03']);

        $data = $this->statement();

        self::assertSame([], $data['shortfalls']);
        self::assertCount(1, $data['shortfalls_with_assumptions']);
        self::assertSame('2026-08-01', $data['shortfalls_with_assumptions'][0]['bucket']);
        self::assertSame('-600.000', $data['shortfalls_with_assumptions'][0]['closing']);
        self::assertTrue($data['shortfall_only_with_assumptions']);
    }

    // ── Which rows count ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_proposed_plan_is_in_no_figure_and_is_counted_out_loud(): void
    {
        $this->plan(['amount' => '5000', 'status' => CashFlowAssumption::PROPOSED]);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame('33400.000', $data['closing_cash_with_assumptions']['value']);
        self::assertSame([], $data['inputs']['planning_assumptions']['approved']);
        self::assertSame(1, $data['inputs']['planning_assumptions']['awaiting_decision']);

        $warning = $this->warning($data, 'planning_assumptions_await_approval');

        self::assertNotNull($warning, 'an entry nobody can see in the figures needs a reason');
        self::assertSame(1, $warning['assumptions']);
    }

    #[Test]
    public function a_rejected_or_withdrawn_plan_is_counted_nowhere_and_waits_for_nothing(): void
    {
        $this->plan(['amount' => '5000', 'status' => CashFlowAssumption::REJECTED]);
        $this->plan(['amount' => '6000', 'status' => CashFlowAssumption::WITHDRAWN]);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame(0, $data['inputs']['planning_assumptions']['awaiting_decision']);
        self::assertNull($this->warning($data, 'planning_assumptions_await_approval'));
    }

    #[Test]
    public function a_plan_dated_beyond_the_horizon_is_reported_beside_the_statement(): void
    {
        $this->plan(['amount' => '5000', 'expected_on' => '2026-10-01']);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame('0.000', $data['buckets'][1]['planned_outflow']['value']);
        // Reported as money and a count, the way every other schedule reports what falls outside
        // the window, and not itemised: a reader looking at thirty days is not looking at October,
        // and an install that has been planning for years would carry its whole future here.
        self::assertSame('5000.000', $data['inputs']['planning_assumptions']['due_beyond_horizon']['value']);
        self::assertSame(1, $data['inputs']['planning_assumptions']['beyond_count']);
        self::assertSame([], $data['inputs']['planning_assumptions']['approved']);
    }

    #[Test]
    public function a_plan_whose_day_has_passed_is_reported_and_put_in_no_bucket(): void
    {
        // Entered a fortnight ago for a day that has now been and gone, with no document to show
        // for it. Unlike an overdue invoice, nothing here proves it did not happen.
        $this->plan(['amount' => '5000', 'expected_on' => '2026-07-02']);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame(
            '5000.000',
            $data['inputs']['planning_assumptions']['expected_before_the_as_of_date']['value'],
        );
        self::assertSame(
            'expected_before_the_as_of_date',
            $data['inputs']['planning_assumptions']['approved'][0]['placement'],
        );

        $warning = $this->warning($data, 'planned_cash_due_before_the_statement_begins');

        self::assertNotNull($warning);
        self::assertSame(1, $warning['assumptions']);
        self::assertSame('5000.000', $warning['figure']['value']);
    }

    #[Test]
    public function another_companys_plans_are_not_in_this_statement(): void
    {
        $this->plan(['amount' => '9000', 'company_id' => $this->otherCompanyId, 'expected_on' => '2026-07-20']);

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame([], $data['inputs']['planning_assumptions']['approved']);
        self::assertSame(0, $data['inputs']['planning_assumptions']['awaiting_decision']);
    }

    // ── Currency ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_plan_in_another_currency_is_converted_at_the_as_of_dates_rate(): void
    {
        $this->rate('USD', 'KWD', '2026-07-15', '3.25');

        $this->plan([
            'amount' => '1000',
            'currency' => 'USD',
            'expected_on' => '2026-07-20',
        ]);

        $data = $this->statement();

        // A rate row is quoted Odoo's way round: 3.25 units of USD to one of the base, which is
        // KWD here, so 1,000 USD is 1000 ÷ 3.25. The rate used is the as-of date's, because 20 July
        // has not happened and no rate exists for it.
        self::assertSame('307.692', $data['buckets'][0]['planned_outflow']['value']);
        self::assertSame('2026-07-15', $data['inputs']['planning_assumptions']['converted_on']);

        $item = $data['inputs']['planning_assumptions']['approved'][0];

        self::assertSame('1000.000000', $item['entered_amount']);
        self::assertSame('USD', $item['entered_currency']);
        self::assertSame('307.692', $item['amount']);
        self::assertSame('KWD', $item['currency']);
    }

    #[Test]
    public function a_plan_far_in_the_future_is_still_valued_at_the_as_of_dates_rate(): void
    {
        // The only rate on file is today's. A conversion dated at the expected day would be two
        // months past it, outside the tolerance the converter allows, and would fail — which is
        // exactly why the as-of date is the one used. There is no rate for a day that has not come.
        $this->rate('USD', 'KWD', '2026-07-15', '3.25');

        $this->plan([
            'amount' => '1000',
            'currency' => 'USD',
            'expected_on' => '2026-09-13',
        ]);

        $data = $this->statement(['horizon' => 90]);

        self::assertSame('307.692', $data['buckets'][2]['planned_outflow']['value']);
        self::assertSame('2026-09-01', $data['buckets'][2]['bucket']);
    }

    #[Test]
    public function a_plan_in_a_currency_with_no_rate_withholds_the_whole_planned_layer(): void
    {
        $this->plan(['amount' => '1000', 'currency' => 'JPY', 'expected_on' => '2026-07-20']);

        $data = $this->statement();

        self::assertSame(
            Unavailable::MISSING_EXCHANGE_RATE,
            $data['buckets'][0]['planned_outflow']['reason'],
        );

        // The recorded chain is untouched: a plan nobody can value says nothing about the records.
        self::assertSame('38400.000', $data['buckets'][0]['closing']['value']);
        self::assertSame('33400.000', $data['closing_cash']['value']);

        // The assumed one stops, rather than publishing a balance short by an unknown amount.
        self::assertSame(
            Unavailable::MISSING_EXCHANGE_RATE,
            $data['closing_cash_with_assumptions']['reason'],
        );
        self::assertTrue($data['has_assumptions']);
    }

    // ── The list ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_list_holds_every_plan_with_the_names_that_are_its_evidence(): void
    {
        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->postJson(self::PLANS, [
            'company' => $this->companyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Loan instalment',
            'amount' => '1500.50',
            'amount_currency' => 'KWD',
            'expected_on' => '2026-07-20',
            'note' => 'Quarterly, from the bank',
        ])->assertCreated();

        $rows = $this->getJson(self::PLANS)->assertOk()->json('data');

        self::assertCount(1, $rows);
        self::assertSame('Loan instalment', $rows[0]['label']);
        self::assertSame('1500.500000', $rows[0]['amount']);
        self::assertSame('KWD', $rows[0]['currency']);
        self::assertSame(CashFlowAssumption::PROPOSED, $rows[0]['status']);
        self::assertFalse($rows[0]['counted_in_the_statement']);
        self::assertSame($user->name, $rows[0]['entered_by']);
        self::assertNull($rows[0]['decided_by']);
        self::assertSame('Quarterly, from the bank', $rows[0]['note']);
    }

    #[Test]
    public function the_list_keeps_a_decision_somebody_took_rather_than_hiding_it(): void
    {
        $this->plan(['status' => CashFlowAssumption::REJECTED]);
        $this->plan(['status' => CashFlowAssumption::APPROVED]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $rows = $this->getJson(self::PLANS)->assertOk()->json('data');

        self::assertCount(2, $rows);
        self::assertSame(
            [false, true],
            array_column($rows, 'counted_in_the_statement'),
        );
    }

    #[Test]
    public function another_companys_plans_are_not_in_the_list(): void
    {
        $this->plan(['company_id' => $this->otherCompanyId]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        self::assertSame([], $this->getJson(self::PLANS)->assertOk()->json('data'));
    }

    // ── Deciding ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function approving_a_plan_puts_it_in_the_statement_with_the_deciders_name_on_it(): void
    {
        $plan = $this->plan([
            'amount' => '5000',
            'expected_on' => '2026-07-20',
            'status' => CashFlowAssumption::PROPOSED,
        ]);

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $decided = $this->patchJson(self::PLANS.'/'.$plan->id, [
            'status' => CashFlowAssumption::APPROVED,
        ])->assertOk()->json('data');

        self::assertSame(CashFlowAssumption::APPROVED, $decided['status']);
        self::assertTrue($decided['counted_in_the_statement']);
        self::assertSame($user->name, $decided['decided_by']);
        self::assertNotNull($decided['decided_at']);

        self::assertSame('5000.000', $this->statement()['buckets'][0]['planned_outflow']['value']);
    }

    #[Test]
    public function an_approved_plan_can_be_withdrawn_and_leaves_the_statement(): void
    {
        $plan = $this->plan(['amount' => '5000', 'expected_on' => '2026-07-20']);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->patchJson(self::PLANS.'/'.$plan->id, [
            'status' => CashFlowAssumption::WITHDRAWN,
        ])->assertOk();

        self::assertSame('0.000', $this->statement()['buckets'][0]['planned_outflow']['value']);
    }

    #[Test]
    public function a_decided_plan_is_not_decided_on_again(): void
    {
        $rejected = $this->plan(['status' => CashFlowAssumption::REJECTED]);
        $approved = $this->plan(['status' => CashFlowAssumption::APPROVED]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        // A rejected plan is entered again, not revived: the figure somebody rejected stays
        // attached to the rejection.
        $this->patchJson(self::PLANS.'/'.$rejected->id, [
            'status' => CashFlowAssumption::APPROVED,
        ])->assertNotFound();

        // And an approved one is not approved twice, which would overwrite whose approval it was.
        $this->patchJson(self::PLANS.'/'.$approved->id, [
            'status' => CashFlowAssumption::APPROVED,
        ])->assertNotFound();
    }

    #[Test]
    public function a_decision_cannot_change_the_money_it_is_about(): void
    {
        $plan = $this->plan([
            'amount' => '5000',
            'expected_on' => '2026-07-20',
            'status' => CashFlowAssumption::PROPOSED,
        ]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->patchJson(self::PLANS.'/'.$plan->id, [
            'status' => CashFlowAssumption::APPROVED,
            'amount' => '999999',
            'expected_on' => '2026-08-09',
            'direction' => CashFlowAssumption::INFLOW,
            'label' => 'Something else entirely',
        ])->assertOk();

        $plan->refresh();

        self::assertSame('5000.000000', (string) $plan->amount);
        self::assertSame('2026-07-20', $plan->expected_on->toDateString());
        self::assertSame(CashFlowAssumption::OUTFLOW, $plan->direction);
        self::assertSame('Rent top-up', $plan->label);
    }

    #[Test]
    public function a_plan_in_another_company_cannot_be_decided_on(): void
    {
        $plan = $this->plan([
            'company_id' => $this->otherCompanyId,
            'status' => CashFlowAssumption::PROPOSED,
        ]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->patchJson(self::PLANS.'/'.$plan->id, [
            'status' => CashFlowAssumption::APPROVED,
        ])->assertNotFound();

        self::assertSame(CashFlowAssumption::PROPOSED, $plan->refresh()->status);
    }

    // ── Entering ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_plan_for_a_company_outside_the_readers_scope_is_not_found(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->postJson(self::PLANS, [
            'company' => $this->otherCompanyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Not mine to plan',
            'amount' => '100',
            'amount_currency' => 'KWD',
            'expected_on' => '2026-07-20',
        ])->assertNotFound();

        self::assertSame(0, CashFlowAssumption::query()->count());
    }

    #[Test]
    public function a_plan_about_a_day_that_has_gone_is_refused_at_the_form(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->postJson(self::PLANS, [
            'company' => $this->companyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Last week',
            'amount' => '100',
            'amount_currency' => 'KWD',
            'expected_on' => '2026-07-08',
        ])->assertStatus(422)->assertJsonValidationErrors('expected_on');
    }

    #[Test]
    public function an_amount_that_is_not_plain_positive_money_is_refused(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        foreach (['-100', '0', 'lots', '1,000'] as $amount) {
            $this->postJson(self::PLANS, [
                'company' => $this->companyId,
                'direction' => CashFlowAssumption::OUTFLOW,
                'label' => 'Bad money',
                'amount' => $amount,
                'amount_currency' => 'KWD',
                'expected_on' => '2026-07-20',
            ])->assertStatus(422)->assertJsonValidationErrors('amount');
        }
    }

    #[Test]
    public function an_unknown_direction_or_decision_is_refused(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->postJson(self::PLANS, [
            'company' => $this->companyId,
            'direction' => 'sideways',
            'label' => 'Neither in nor out',
            'amount' => '100',
            'amount_currency' => 'KWD',
            'expected_on' => '2026-07-20',
        ])->assertStatus(422)->assertJsonValidationErrors('direction');

        $plan = $this->plan(['status' => CashFlowAssumption::PROPOSED]);

        $this->patchJson(self::PLANS.'/'.$plan->id, ['status' => 'proposed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    // ── Permissions ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function entering_or_deciding_needs_the_planning_grant(): void
    {
        $plan = $this->plan(['status' => CashFlowAssumption::PROPOSED]);

        // Everything the statement needs, and not the authority to add to it.
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]));

        $this->postJson(self::PLANS, [
            'company' => $this->companyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Not mine to enter',
            'amount' => '100',
            'amount_currency' => 'KWD',
            'expected_on' => '2026-07-20',
        ])->assertForbidden();

        $this->patchJson(self::PLANS.'/'.$plan->id, [
            'status' => CashFlowAssumption::APPROVED,
        ])->assertForbidden();

        // Reading is a different matter, and this reader may.
        $this->getJson(self::PLANS)->assertOk();
    }

    #[Test]
    public function the_list_is_closed_without_finance_view(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_PLAN_CASH,
        ], [$this->companyId]));

        $this->getJson(self::PLANS)->assertForbidden();
    }

    #[Test]
    public function the_payload_says_whether_this_reader_may_plan(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]));

        self::assertFalse($this->fetch()->json('meta.permissions')[Permissions::FINANCE_PLAN_CASH]);

        $this->actingAs($this->userWithEverything([$this->companyId]));

        self::assertTrue($this->fetch()->json('meta.permissions')[Permissions::FINANCE_PLAN_CASH]);

        // And the list says the same thing, because that is the screen the form is on.
        self::assertTrue(
            $this->getJson(self::PLANS)->assertOk()->json('meta.permissions')[Permissions::FINANCE_PLAN_CASH],
        );
    }

    // ── Saying so ─────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_entered_plan_is_never_passed_off_as_a_record(): void
    {
        $this->plan(['amount' => '5000', 'expected_on' => '2026-07-20']);

        $data = $this->statement();

        self::assertSame(Stratum::ASSUMED, $data['inputs']['planning_assumptions']['stratum']);
        self::assertSame(Stratum::ASSUMED, $data['stratum']);

        $warning = $this->warning($data, 'planning_assumptions_are_entered_by_hand');

        self::assertNotNull($warning);
        self::assertSame(1, $warning['assumptions']);
        self::assertStringContainsString('no record in odoo', strtolower($warning['en']));
    }

    #[Test]
    public function every_planning_warning_is_written_in_both_languages(): void
    {
        $this->plan(['amount' => '5000', 'expected_on' => '2026-07-02']);
        $this->plan(['amount' => '1000', 'status' => CashFlowAssumption::PROPOSED]);

        foreach ($this->statement()['warnings'] as $warning) {
            self::assertArrayHasKey('en', $warning, $warning['code']);
            self::assertArrayHasKey('ar', $warning, $warning['code']);
            self::assertNotSame('', trim($warning['ar']), $warning['code']);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $attributes */
    private function plan(array $attributes = []): CashFlowAssumption
    {
        return CashFlowAssumption::query()->create([
            'company_id' => $this->companyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Rent top-up',
            'amount' => '1000',
            'currency' => 'KWD',
            'expected_on' => '2026-07-20',
            'status' => CashFlowAssumption::APPROVED,
            ...$attributes,
        ]);
    }

    private function rate(string $currency, string $base, string $on, string $rate): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'rate_date' => $on,
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }

    /** @param  array<string, mixed>  $query */
    private function fetch(array $query = []): TestResponse
    {
        if (auth()->user() === null) {
            $this->actingAs($this->userWithEverything([$this->companyId]));
        }

        return $this->getJson(self::URL.'?'.http_build_query([
            'horizon' => 30,
            'grain' => 'month',
            'basis' => Stratum::CONFIRMED,
            ...$query,
        ]))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function statement(array $query = []): array
    {
        return $this->fetch($query)->json('data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function warning(array $data, string $code): ?array
    {
        foreach ($data['warnings'] as $warning) {
            if ($warning['code'] === $code) {
                return $warning;
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Cadence;
use App\Domain\Intelligence\CashFlow\Stratum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * V3 §35's recurring expenses: the one figure in the module that is on no document.
 *
 * The same ledger as `CashFlowStatementTest`, with costs added. As at 2026-07-15, thirty days by
 * month, so there are two buckets — 2026-07-01 and 2026-08-01 — and a window that ends on
 * 2026-08-13.
 *
 * Without any cost, the recorded statement is:
 *
 *   2026-07-01   opening 25,000.000   in 16,000.000   out 2,600.000   closing 38,400.000
 *   2026-08-01   opening 38,400.000   in  3,000.000   out 8,000.000   closing 33,400.000
 *
 * A cost in these tests is an expense debit against a cash credit, paid the day it was incurred, so
 * it never appears as an open payable as well. Six monthly payments of 1,000 therefore take 6,000
 * out of the opening cash and leave 19,000, and the recorded statement becomes:
 *
 *   2026-07-01   opening 19,000.000   in 16,000.000   out 2,600.000   closing 32,400.000
 *   2026-08-01   opening 32,400.000   in  3,000.000   out 8,000.000   closing 27,400.000
 *
 * The assumption is that the rent keeps coming. Stepping thirty days on from the last recorded
 * occurrence on 1 July puts one more on 31 July, inside the July bucket, and the next on 30 August,
 * outside the window. So the assumed chain is the recorded one less 1,000 from July onward — and
 * **only in the assumed chain**, which is the whole point of there being two.
 */
final class CashFlowRecurringCostTest extends TestCase
{
    use BuildsACashLedger;
    use RefreshDatabase;

    private const URL = '/api/v1/analytics/cash-flow';

    /** The first of each month from February to July: six occurrences, five intervals, all monthly. */
    private const RENT = ['2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCashLedger();
        $this->expenseAccount(5100, '5100', 'Rent');
    }

    // ── Detection ─────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_cost_that_has_repeated_monthly_is_expected_to_repeat_again(): void
    {
        $this->monthlySeries(1, self::RENT, '1000');

        $data = $this->statement();

        self::assertCount(1, $data['inputs']['recurring_costs']['series']);

        $series = $data['inputs']['recurring_costs']['series'][0];

        self::assertSame(Cadence::MONTHLY, $series['cadence']);
        self::assertSame(30, $series['period_days']);
        self::assertSame(6, $series['occurrences']);
        self::assertSame('2026-02-01', $series['first_seen']);
        self::assertSame('2026-07-01', $series['last_seen']);
        self::assertSame('1000.000', $series['amount']);
        self::assertSame('1000.000', $series['last_amount']);
        self::assertFalse($series['varies']);
        self::assertSame(1, $series['expected_in_window']);
        self::assertSame(Stratum::ASSUMED, $series['stratum']);
        self::assertSame('5100', $series['account_code']);
        self::assertSame('Rent', $series['account_name']);
    }

    #[Test]
    public function the_assumed_cost_is_in_a_chain_of_its_own_and_in_no_closing_balance(): void
    {
        $this->monthlySeries(1, self::RENT, '1000');

        $data = $this->statement();

        [$july, $august] = $data['buckets'];

        // The recorded chain. Six rents already paid have left 19,000 in the bank; nothing further
        // is on any document, so these are the same figures the statement would publish with the
        // recurring reader switched off entirely.
        self::assertSame('19000.000', $data['opening_cash']['value']);
        self::assertSame('2600.000', $july['outflow']['value']);
        self::assertSame('32400.000', $july['closing']['value']);
        self::assertSame('27400.000', $august['closing']['value']);
        self::assertSame('27400.000', $data['closing_cash']['value']);

        // The assumed chain, beside it. One more rent falls on 31 July.
        self::assertSame('1000.000', $july['assumed_outflow']['value']);
        self::assertSame('0.000', $august['assumed_outflow']['value']);
        self::assertSame('31400.000', $july['closing_with_assumptions']['value']);
        self::assertSame('26400.000', $august['closing_with_assumptions']['value']);
        self::assertSame('26400.000', $data['closing_cash_with_assumptions']['value']);

        self::assertTrue($data['has_assumptions']);
        self::assertSame(Stratum::ASSUMED, $data['stratum']);
    }

    #[Test]
    public function with_nothing_recurring_the_two_chains_are_the_same_and_say_so(): void
    {
        $data = $this->statement();

        self::assertFalse($data['has_assumptions']);
        self::assertSame($data['closing_cash']['value'], $data['closing_cash_with_assumptions']['value']);
        self::assertSame($data['minimum_cash']['value'], $data['minimum_cash_with_assumptions']['value']);
        self::assertSame(Stratum::CONFIRMED, $data['stratum']);
        self::assertNotNull($this->warning($data, 'no_recurring_cost_was_found'));
    }

    #[Test]
    public function a_series_is_never_projected_onto_a_date_a_bill_already_covers(): void
    {
        // The projection steps forward from the most recent record, so the first expected date is
        // always after the last recorded one. There is nothing to reconcile and no tolerance window
        // to tune: that is the whole of this module's defence against counting a cost twice.
        $this->monthlySeries(1, self::RENT, '1000');

        $series = $this->statement()['inputs']['recurring_costs']['series'][0];

        self::assertSame('2026-07-01', $series['last_seen']);
        // One expected occurrence in a window that runs 15 July to 13 August: 31 July.
        self::assertSame(1, $series['expected_in_window']);
        self::assertSame(0, $series['expected_before_the_as_of_date']);
    }

    // ── The four conditions ───────────────────────────────────────────────────────────────────

    #[Test]
    public function three_occurrences_are_not_yet_a_habit(): void
    {
        $this->monthlySeries(1, ['2026-05-01', '2026-06-01', '2026-07-01'], '1000');

        $data = $this->statement();

        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        self::assertSame(0, $data['inputs']['recurring_costs']['irregular_series']);
        self::assertNotNull($this->warning($data, 'no_recurring_cost_was_found'));
    }

    #[Test]
    public function a_cost_that_skipped_a_month_is_reported_as_irregular_and_projected_nowhere(): void
    {
        // Monthly, monthly, monthly, then a gap of two months. An average interval would call this
        // monthly-ish and put money in a bucket on it.
        $this->monthlySeries(1, ['2026-02-01', '2026-03-01', '2026-04-01', '2026-07-01'], '1000');

        $data = $this->statement();

        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        self::assertSame(1, $data['inputs']['recurring_costs']['irregular_series']);
        self::assertNotNull($this->warning($data, 'irregular_costs_not_projected'));
        self::assertSame('0.000', $data['buckets'][0]['assumed_outflow']['value']);
    }

    #[Test]
    public function a_cost_that_has_stopped_is_not_expected_again(): void
    {
        // Six monthly occurrences that ended in February: the last is 164 days before the as-of
        // date, well past a monthly series' grace of 45.
        $this->monthlySeries(1, [
            '2025-09-01', '2025-10-01', '2025-11-01', '2025-12-01', '2026-01-01', '2026-02-01',
        ], '1000');

        $data = $this->statement();

        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        // Not irregular either: the intervals were fine, the contract ended.
        self::assertSame(0, $data['inputs']['recurring_costs']['irregular_series']);
    }

    #[Test]
    public function a_cost_still_inside_its_grace_period_is_expected_again(): void
    {
        // Monthly on the 10th, last seen 5 June: 40 days before the as-of date, inside the 45 a
        // monthly series is given. The next is expected on 5 July, which is in the past and in no
        // bucket, and the one after on 4 August.
        $this->monthlySeries(1, [
            '2026-02-05', '2026-03-05', '2026-04-05', '2026-05-05', '2026-06-05',
        ], '1000');

        $data = $this->statement();

        $series = $data['inputs']['recurring_costs']['series'][0];

        self::assertSame('2026-06-05', $series['last_seen']);
        self::assertSame(1, $series['expected_before_the_as_of_date']);
        self::assertSame(1, $series['expected_in_window']);

        // The missed one is reported and put in no bucket. An overdue invoice is a recorded debt
        // whose residual proves it unpaid; a missing occurrence is not recorded at all.
        self::assertSame(
            '1000.000',
            $data['inputs']['recurring_costs']['expected_before_the_as_of_date']['value'],
        );
        self::assertSame('0.000', $data['buckets'][0]['assumed_outflow']['value']);
        self::assertSame('1000.000', $data['buckets'][1]['assumed_outflow']['value']);
        self::assertNotNull($this->warning($data, 'recurring_cost_due_before_the_statement_begins'));
    }

    // ── The amount ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_figure_used_is_the_typical_charge_and_the_latest_is_published_beside_it(): void
    {
        // Five months at 1,000 and one unusual month at 4,000. The median is 1,000; an average
        // would be 1,500 and would carry that one month across the whole horizon.
        $this->cost(1, '2026-02-01', '1000');
        $this->cost(2, '2026-03-01', '1000');
        $this->cost(3, '2026-04-01', '4000');
        $this->cost(4, '2026-05-01', '1000');
        $this->cost(5, '2026-06-01', '1000');
        $this->cost(6, '2026-07-01', '1000');

        $series = $this->statement()['inputs']['recurring_costs']['series'][0];

        self::assertSame('1000.000', $series['amount']);
        self::assertSame('1000.000', $series['last_amount']);
        self::assertFalse($series['varies']);
    }

    #[Test]
    public function a_cost_that_has_gone_up_is_flagged_as_varying(): void
    {
        $this->cost(1, '2026-02-01', '1000');
        $this->cost(2, '2026-03-01', '1000');
        $this->cost(3, '2026-04-01', '1000');
        $this->cost(4, '2026-05-01', '1000');
        $this->cost(5, '2026-06-01', '1000');
        $this->cost(6, '2026-07-01', '1500');

        $data = $this->statement();
        $series = $data['inputs']['recurring_costs']['series'][0];

        self::assertSame('1000.000', $series['amount']);
        self::assertSame('1500.000', $series['last_amount']);
        self::assertTrue($series['varies']);
        self::assertNotNull($this->warning($data, 'recurring_cost_amount_varies'));
    }

    #[Test]
    public function a_date_that_nets_to_nothing_is_not_an_occurrence(): void
    {
        // Six monthly rents, one of them reversed in full on the same day by a correction. A date
        // summing to nought is not an occurrence of a cost, and counting it as one would leave the
        // series with an interval nobody paid anything across.
        $this->monthlySeries(1, self::RENT, '1000');
        $this->entry(750001, '2026-04-01', [
            [1, 'expense', 'purchase', '0', '1000', null, 5100, 800],
            [2, 'asset_cash', 'bank', '1000', '0', null],
        ]);

        $data = $this->statement();

        // Five occurrences left, and the gap from March to May is two months, so what remains is
        // not monthly. Reported as irregular rather than quietly projected on the other four.
        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        self::assertSame(1, $data['inputs']['recurring_costs']['irregular_series']);
    }

    #[Test]
    public function a_draft_entry_is_not_part_of_the_history(): void
    {
        // Six monthly rents, plus two unposted entries on the same account that would break the
        // series into something irregular if they counted. A draft is a cost somebody is thinking
        // about, not one the business has incurred.
        $this->monthlySeries(1, self::RENT, '1000');

        foreach (['2026-04-07', '2026-04-20'] as $i => $date) {
            $this->entry(770000 + $i, $date, [
                [1, 'expense', 'purchase', '1000', '0', null, 5100, 800],
                [2, 'asset_cash', 'bank', '0', '1000', null],
            ], null, null, 'draft');
        }

        $data = $this->statement();

        self::assertCount(1, $data['inputs']['recurring_costs']['series']);
        self::assertSame(6, $data['inputs']['recurring_costs']['series'][0]['occurrences']);
        self::assertSame(0, $data['inputs']['recurring_costs']['irregular_series']);
    }

    #[Test]
    public function money_outside_the_expense_group_is_not_a_recurring_cost(): void
    {
        // The ledger behind every one of these tests already holds five dated receivable lines on
        // one account for one customer. They are not a cost, and a reader that took the whole
        // ledger rather than the expense group would find them and call them irregular.
        $data = $this->statement();

        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        self::assertSame(0, $data['inputs']['recurring_costs']['irregular_series']);
    }

    // ── Keying ────────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function two_partners_on_one_account_are_two_series(): void
    {
        $this->monthlySeries(1, self::RENT, '1000', 5100, 800);
        $this->monthlySeries(20, self::RENT, '300', 5100, 801);

        $data = $this->statement();

        self::assertCount(2, $data['inputs']['recurring_costs']['series']);
        self::assertSame('1300.000', $data['buckets'][0]['assumed_outflow']['value']);
    }

    #[Test]
    public function a_cost_with_no_partner_is_its_own_series(): void
    {
        // A utility bill posted without a partner, on the same account as the rent. Folding the two
        // together would produce twelve dates across six months, which is monthly in neither sense.
        $this->monthlySeries(1, self::RENT, '1000', 5100, 800);
        $this->monthlySeries(20, ['2026-02-15', '2026-03-15', '2026-04-15', '2026-05-15', '2026-06-15', '2026-07-15'], '200', 5100, null);

        $data = $this->statement();

        self::assertCount(2, $data['inputs']['recurring_costs']['series']);
    }

    #[Test]
    public function another_companys_recurring_costs_are_not_in_this_statement(): void
    {
        $this->monthlySeries(1, self::RENT, '1000', 5100, 800);
        $this->monthlySeries(40, self::RENT, '9000', 5100, 800, $this->otherCompanyId);

        $data = $this->statement();

        self::assertCount(1, $data['inputs']['recurring_costs']['series']);
        self::assertSame('1000.000', $data['buckets'][0]['assumed_outflow']['value']);
    }

    #[Test]
    public function cost_of_sales_is_not_a_recurring_cost(): void
    {
        // It moves with what was sold rather than on a cadence, which is why `operatingExpenses`
        // excludes it too. A pharmacy buying stock every month would otherwise have its whole cost
        // of goods projected forward as though it were rent.
        foreach (self::RENT as $i => $date) {
            $this->entry(760000 + $i, $date, [
                [1, 'expense_direct_cost', 'purchase', '5000', '0', null, 5200, 800],
                [2, 'asset_cash', 'bank', '0', '5000', null],
            ]);
        }

        self::assertSame([], $this->statement()['inputs']['recurring_costs']['series']);
    }

    // ── Permissions ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function without_the_expenses_permission_the_assumed_chain_is_refused_and_the_other_is_not(): void
    {
        $this->monthlySeries(1, self::RENT, '1000');

        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]));

        $data = $this->statement();

        // The recorded chain is untouched: this reader may see every document it is built from.
        self::assertSame('19000.000', $data['opening_cash']['value']);
        self::assertSame('32400.000', $data['buckets'][0]['closing']['value']);
        self::assertSame('27400.000', $data['closing_cash']['value']);

        // The assumed chain is refused by name, and no balance is published for it.
        self::assertSame(Unavailable::NOT_PERMITTED, $data['buckets'][0]['assumed_outflow']['reason']);
        self::assertNull($data['buckets'][0]['closing_with_assumptions']['value'] ?? null);
        self::assertNull($data['closing_cash_with_assumptions']['value'] ?? null);
        self::assertSame(
            Unavailable::NOT_PERMITTED,
            $data['inputs']['recurring_costs']['in_window']['reason'],
        );
    }

    #[Test]
    public function a_hole_in_the_recorded_chain_is_a_hole_in_the_assumed_one_too(): void
    {
        $this->monthlySeries(1, self::RENT, '1000');

        // This reader may see the rent and may not see the receivables. The recorded chain breaks at
        // the first bucket for want of an inflow, and the assumed chain cannot be computed either: a
        // balance that could not be reached without an assumption cannot be reached with it.
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]));

        $data = $this->statement();

        // The rent itself is visible, because this reader holds the grant it needs.
        self::assertSame('1000.000', $data['buckets'][0]['assumed_outflow']['value']);

        // Neither balance is published past the hole.
        self::assertSame(Unavailable::NOT_PERMITTED, $data['buckets'][0]['inflow']['reason']);
        self::assertNull($data['buckets'][0]['closing']['value'] ?? null);
        self::assertNull($data['buckets'][0]['closing_with_assumptions']['value'] ?? null);
        self::assertNull($data['closing_cash_with_assumptions']['value'] ?? null);
        self::assertSame(
            Unavailable::NOT_PERMITTED,
            $data['closing_cash_with_assumptions']['reason'],
        );
    }

    #[Test]
    public function the_payload_says_whether_the_reader_holds_the_expenses_grant(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]));

        $meta = $this->fetch()->json('meta');

        self::assertFalse($meta['permissions'][Permissions::FINANCE_VIEW_EXPENSES]);
    }

    // ── What the two chains are for ───────────────────────────────────────────────────────────

    #[Test]
    public function a_statement_that_holds_up_on_records_and_not_on_assumptions_says_so(): void
    {
        // A 27,000 bill due on 19 July against the same cash and the same rent. On the records
        // alone the statement never goes under: July closes at 5,400 and August at 400. Add the one
        // more rent the ledger says is coming and August closes at −600. "You are fine unless the
        // rent keeps coming" is a different answer from either chain on its own, which is the whole
        // reason both are published.
        $this->monthlySeries(1, self::RENT, '1000');
        $this->payable(70, '2026-07-02', '2026-07-19', '27000');

        $data = $this->statement();

        self::assertSame('5400.000', $data['buckets'][0]['closing']['value']);
        self::assertSame('400.000', $data['buckets'][1]['closing']['value']);
        self::assertSame([], $data['shortfalls']);
        self::assertNull($data['first_shortfall']);

        self::assertSame('4400.000', $data['buckets'][0]['closing_with_assumptions']['value']);
        self::assertSame('-600.000', $data['buckets'][1]['closing_with_assumptions']['value']);
        self::assertSame('2026-08-01', $data['first_shortfall_with_assumptions']);
        self::assertTrue($data['shortfall_only_with_assumptions']);

        self::assertFalse($this->fetch()->json('meta.has_shortfall'));
        self::assertTrue($this->fetch()->json('meta.has_shortfall_only_with_assumptions'));
    }

    #[Test]
    public function every_recurring_warning_is_written_in_both_languages(): void
    {
        $this->monthlySeries(1, self::RENT, '1000');
        $this->monthlySeries(20, ['2026-02-01', '2026-03-01', '2026-04-01', '2026-07-01'], '500', 5300, 802);

        foreach ($this->statement()['warnings'] as $warning) {
            self::assertArrayHasKey('en', $warning, $warning['code']);
            self::assertArrayHasKey('ar', $warning, $warning['code']);
            self::assertNotSame('', trim((string) $warning['ar']), $warning['code']);
        }
    }

    // ── Fixture ───────────────────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $query
     */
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

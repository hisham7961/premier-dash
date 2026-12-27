<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * V3 §35's statement, on a ledger small enough to add up by hand.
 *
 * As at 2026-07-15, in KWD — the company's own currency, so no rate is involved anywhere and every
 * figure below is the figure in the database.
 *
 * ## Cash
 *
 *   opening entry   +20,000.000  2026-01-02  bank
 *   receipt          +5,000.000  2026-07-01  bank, settling INV-5
 *                   ───────────
 *                    25,000.000  opening cash
 *
 * ## Open receivables
 *
 *   R-1    6,000.000  due 2026-07-20  → in the horizon
 *   R-2    3,000.000  due 2026-08-05  → in the horizon
 *   R-3   10,000.000  due 2026-06-10  → already overdue, so in the FIRST bucket
 *   R-4    4,000.000  due 2026-10-01  → beyond a 30-day horizon
 *   R-5    5,000.000  due 2026-07-25  → settled on 2026-07-01, so not owed at all
 *
 * ## Open payables
 *
 *   P-1    2,000.000  due 2026-07-18  → in the horizon
 *   P-2    1,000.000  due 2026-09-01  → beyond
 *
 * ## Confirmed purchase orders, unbilled part only
 *
 *   PO-1   8,000.000  planned 2026-08-10, nothing invoiced        → 8,000.000
 *   PO-2   1,000.000  planned 2026-07-20, 4 of 10 invoiced        →   600.000
 *   PO-3   7,000.000  no planned date anywhere                    → not in any bucket
 *
 * ## The statement, 30 days by month, so there are two buckets to check rather than thirty
 *
 *   2026-07-01   opening 25,000.000   in 16,000.000   out 2,600.000   closing 38,400.000
 *   2026-08-01   opening 38,400.000   in  3,000.000   out 8,000.000   closing 33,400.000
 *
 * Everything here is a document that exists. No sale is forecast, which is the point of §35 and the
 * first warning on every statement.
 */
final class CashFlowStatementTest extends TestCase
{
    use BuildsACashLedger;
    use RefreshDatabase;

    private const URL = '/api/v1/analytics/cash-flow';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCashLedger();
    }

    // ── The arithmetic ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_statement_walks_opening_cash_forward_through_every_bucket(): void
    {
        $data = $this->statement();

        self::assertSame('25000.000', $data['opening_cash']['value']);
        self::assertCount(2, $data['buckets']);

        [$july, $august] = $data['buckets'];

        self::assertSame('2026-07-01', $july['bucket']);
        self::assertSame('25000.000', $july['opening']['value']);
        self::assertSame('16000.000', $july['inflow']['value']);
        self::assertSame('2600.000', $july['outflow']['value']);
        self::assertSame('38400.000', $july['closing']['value']);

        self::assertSame('2026-08-01', $august['bucket']);
        self::assertSame('38400.000', $august['opening']['value']);
        self::assertSame('3000.000', $august['inflow']['value']);
        self::assertSame('8000.000', $august['outflow']['value']);
        self::assertSame('33400.000', $august['closing']['value']);

        self::assertSame('33400.000', $data['closing_cash']['value']);
    }

    #[Test]
    public function each_buckets_opening_balance_is_the_one_before_it_closing(): void
    {
        $buckets = $this->statement(['horizon' => 90, 'grain' => 'week'])['buckets'];

        $previous = null;

        foreach ($buckets as $bucket) {
            if ($previous !== null) {
                self::assertSame(
                    $previous['closing']['value'],
                    $bucket['opening']['value'],
                    'A bucket opened on something other than the previous bucket\'s closing balance, '
                        .'which means the chain does not add up.',
                );
            }

            $previous = $bucket;
        }
    }

    #[Test]
    public function the_minimum_is_the_lowest_closing_balance_and_names_its_bucket(): void
    {
        $data = $this->statement();

        // July closes at 38,400 and August at 33,400, so the minimum is August's.
        self::assertSame('33400.000', $data['minimum_cash']['value']);
        self::assertSame('2026-08-01', $data['minimum_on']);
        self::assertSame([], $data['shortfalls']);
        self::assertNull($data['first_shortfall']);
    }

    #[Test]
    public function a_horizon_with_no_movement_in_it_still_has_a_row_for_every_bucket(): void
    {
        $buckets = $this->statement(['horizon' => 90, 'grain' => 'month'])['buckets'];

        // July, August, September, October — four months, whatever falls in them.
        self::assertSame(
            ['2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01'],
            array_column($buckets, 'bucket'),
        );

        // Nothing is owed to the business in September and nothing is owed by it in October. Both
        // rows exist and say nought, rather than being absent and leaving a reader to decide what
        // a gap means.
        self::assertSame(
            [['16000.000', '2600.000'], ['3000.000', '8000.000'], ['0.000', '1000.000'], ['4000.000', '0.000']],
            array_map(
                static fn (array $bucket): array => [$bucket['inflow']['value'], $bucket['outflow']['value']],
                $buckets,
            ),
        );
    }

    // ── What is and is not in the window ──────────────────────────────────────────────────────

    #[Test]
    public function money_already_overdue_lands_in_the_first_bucket_and_is_reported_apart(): void
    {
        $data = $this->statement();

        // R-3 was due on 10 June. It is in the first bucket because the business is still owed it.
        self::assertSame('10000.000', $data['inputs']['receivables']['already_overdue']['value']);

        $warning = $this->warning($data, 'overdue_receivables_in_first_bucket');
        self::assertNotNull($warning);
        self::assertSame('10000.000', $warning['figure']['value']);
    }

    #[Test]
    public function money_due_after_the_horizon_is_reported_beside_the_statement_not_inside_it(): void
    {
        $data = $this->statement();

        // R-4, due 1 October, is outside a 30-day window.
        self::assertSame('4000.000', $data['inputs']['receivables']['due_beyond_horizon']['value']);
        self::assertSame('19000.000', $data['inputs']['receivables']['in_window']['value']);

        // P-2, due 1 September, likewise.
        self::assertSame('1000.000', $data['inputs']['payables']['due_beyond_horizon']['value']);
        self::assertSame('2000.000', $data['inputs']['payables']['in_window']['value']);
    }

    #[Test]
    public function a_settled_invoice_is_not_in_the_forecast_at_all(): void
    {
        // INV-5 was for 5,000 due on 25 July — inside the horizon — and was paid on 1 July. Its
        // receivable line and the receipt's credit line are both dated before the as-of date and
        // both sit on the receivable account, so summing `debit - credit` would count the invoice
        // in the 25 July bucket and the payment in the 1 July one: two entries for one piece of
        // money, on two different dates, which is exactly the double count §35 forbids.
        $data = $this->statement();

        $inflows = array_sum(array_map(
            static fn (array $bucket): float => (float) $bucket['inflow']['value'],
            $data['buckets'],
        ));

        self::assertSame(19000.0, $inflows);

        // And the cash it became is in the opening balance instead, exactly once.
        self::assertSame('25000.000', $data['opening_cash']['value']);
    }

    #[Test]
    public function only_the_unbilled_part_of_a_purchase_order_is_a_commitment(): void
    {
        $data = $this->statement();

        // PO-2 is 1,000 for ten units, four of them already invoiced. The 400 that was billed is on
        // the payables schedule as a supplier bill, so counting the whole 1,000 here would count it
        // twice — on two different dates, which is the form of double count nobody notices.
        self::assertSame('8600.000', $data['inputs']['commitments']['in_window']['value']);
    }

    #[Test]
    public function a_commitment_with_no_planned_date_is_reported_rather_than_guessed_at(): void
    {
        $data = $this->statement();

        self::assertSame('7000.000', $data['inputs']['commitments']['no_planned_date']['value']);

        $warning = $this->warning($data, 'commitments_with_no_planned_date');
        self::assertNotNull($warning);
        self::assertSame('7000.000', $warning['figure']['value']);

        // And it is in no bucket, so the statement's outflows do not include it.
        $outflows = array_sum(array_map(
            static fn (array $bucket): float => (float) $bucket['outflow']['value'],
            $data['buckets'],
        ));

        self::assertSame(10600.0, $outflows);
    }

    #[Test]
    public function a_commitment_is_counted_before_tax_and_the_statement_says_so(): void
    {
        // PO-1 is 8,000 before a 5% tax and 8,400 after it. The figure here is the 8,000, because
        // whether that tax is recoverable depends on the company's registration and a purchase
        // order line does not say. The outflow is understated by the tax, which is reported.
        $data = $this->statement();

        self::assertSame('8000.000', $data['buckets'][1]['outflow']['value']);
        self::assertNotNull($this->warning($data, 'purchase_tax_not_included'));
    }

    #[Test]
    public function a_draft_purchase_order_is_not_a_commitment(): void
    {
        DB::table('purchase_orders')->where('odoo_id', 9001)->update(['state' => 'draft']);

        self::assertSame('600.000', $this->statement()['inputs']['commitments']['in_window']['value']);
    }

    #[Test]
    public function another_companys_money_is_not_in_this_statement(): void
    {
        // The same shape of debt, in the company next door.
        $this->receivable(90, '2026-06-20', '2026-07-20', '50000', $this->otherCompanyId);

        $data = $this->statement();

        // 50,000 next door, and not one fils of it here.
        self::assertSame('16000.000', $data['buckets'][0]['inflow']['value']);
        self::assertSame('19000.000', $data['inputs']['receivables']['in_window']['value']);
    }

    #[Test]
    public function a_part_paid_invoice_is_in_the_forecast_for_what_is_still_owed(): void
    {
        // 10,000 due on 28 July with 4,000 of it already received. Three answers are possible and
        // two of them are wrong: the 10,000 on the invoice counts the part already banked twice,
        // and nothing at all forgets the 6,000 the customer still owes.
        $this->receivable(6, '2026-06-28', '2026-07-28', '10000');

        $this->entry(6008, '2026-07-05', [
            [1, 'asset_cash', 'bank', '4000', '0', null],
            [2, 'asset_receivable', 'bank', '0', '4000', '2026-07-05'],
        ]);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8002,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => 700601,
            'credit_move_line_odoo_id' => 600802,
            'amount' => '4000',
            'currency_code' => 'KWD',
            'max_date' => '2026-07-05',
        ]);

        $data = $this->statement();

        // 16,000 as before, plus the 6,000 still outstanding.
        self::assertSame('22000.000', $data['buckets'][0]['inflow']['value']);
        // And the 4,000 that did arrive is in the cash, exactly once.
        self::assertSame('29000.000', $data['opening_cash']['value']);
    }

    #[Test]
    public function money_due_on_the_very_last_day_of_the_window_is_inside_it(): void
    {
        // 13 August is the thirtieth day of a thirty-day statement that starts on 15 July.
        $this->receivable(7, '2026-07-10', '2026-08-13', '1500');

        $data = $this->statement();

        self::assertSame('4500.000', $data['buckets'][1]['inflow']['value']);
        self::assertSame('20500.000', $data['inputs']['receivables']['in_window']['value']);
        self::assertSame('4000.000', $data['inputs']['receivables']['due_beyond_horizon']['value']);
    }

    #[Test]
    public function money_due_on_the_as_of_date_itself_is_expected_not_overdue(): void
    {
        // Due today. It is in the first bucket because today is in the window, and it is not
        // overdue, because nobody is late on the day the money is due.
        $this->receivable(8, '2026-06-20', '2026-07-15', '2500');

        $data = $this->statement();

        self::assertSame('18500.000', $data['buckets'][0]['inflow']['value']);
        self::assertSame('10000.000', $data['inputs']['receivables']['already_overdue']['value']);
    }

    #[Test]
    public function a_line_with_no_maturity_is_due_on_its_own_date(): void
    {
        // Odoo leaves `date_maturity` empty when an invoice has no payment term, which means due
        // on receipt. Reading the field alone would drop the line out of the schedule entirely,
        // and money with no due date is not money nobody is owed.
        $this->entry(7200, '2026-07-10', [
            [1, 'asset_receivable', 'sale', '900', '0', null],
            [2, 'income', 'sale', '0', '900', null],
        ]);

        $data = $this->statement();

        self::assertSame('16900.000', $data['buckets'][0]['inflow']['value']);
        // Dated 10 July and due on receipt, so it is five days late as at 15 July.
        self::assertSame('10900.000', $data['inputs']['receivables']['already_overdue']['value']);
    }

    #[Test]
    public function an_unposted_entry_is_not_in_the_statement(): void
    {
        $this->entry(7300, '2026-07-02', [
            [1, 'asset_receivable', 'sale', '80000', '0', '2026-07-20'],
            [2, 'income', 'sale', '0', '80000', null],
        ], null, null, 'draft');

        self::assertSame('16000.000', $this->statement()['buckets'][0]['inflow']['value']);
    }

    #[Test]
    public function a_document_dated_after_the_as_of_date_is_not_in_this_statement(): void
    {
        // An invoice Odoo carries with next month's date is not money the business is owed today,
        // and the opening cash is read on the same rule, so the two halves agree about when "now" is.
        $this->receivable(9, '2026-08-01', '2026-08-10', '30000');
        $this->purchaseOrder(9004, '2026-08-01', '2026-08-05', '40000', '10', '0');

        $data = $this->statement();

        self::assertSame('19000.000', $data['inputs']['receivables']['in_window']['value']);
        self::assertSame('8600.000', $data['inputs']['commitments']['in_window']['value']);
    }

    #[Test]
    public function another_companys_purchase_commitments_are_not_in_this_statement(): void
    {
        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9500,
            'company_id' => $this->otherCompanyId, 'name' => 'PO/9500',
            'date_order' => '2026-07-01 10:00:00', 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '70000', 'amount_tax' => '0', 'amount_total' => '70000',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 95000,
            'purchase_order_id' => $orderId, 'order_odoo_id' => 9500,
            'company_id' => $this->otherCompanyId, 'name' => 'Line',
            'product_qty' => '10', 'qty_received' => '0', 'qty_invoiced' => '0',
            'price_unit' => '7000', 'discount' => '0', 'price_subtotal' => '70000',
            'price_total' => '70000', 'price_tax' => '0', 'currency_code' => 'KWD',
            'date_planned' => '2026-07-20 10:00:00', 'order_date' => '2026-07-01 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame('8600.000', $this->statement()['inputs']['commitments']['in_window']['value']);
    }

    // ── The two bases and the three scenarios ─────────────────────────────────────────────────

    #[Test]
    public function the_confirmed_basis_puts_every_amount_on_the_date_its_record_gives(): void
    {
        $this->settlementHistory();

        $data = $this->statement(['basis' => Stratum::CONFIRMED]);

        // Unmoved: R-1 and R-3 in July, R-2 in August, exactly as the due dates say.
        self::assertSame('16000.000', $data['buckets'][0]['inflow']['value']);
        self::assertSame('3000.000', $data['buckets'][1]['inflow']['value']);
        self::assertSame(Stratum::CONFIRMED, $data['stratum']);
        self::assertSame([], $data['inputs']['collection_delay']['applied']);
    }

    #[Test]
    public function the_expected_basis_moves_receivables_by_the_measured_collection_delay(): void
    {
        // Five settled invoices, 10 to 40 days late. The median is 20 days.
        $this->settlementHistory();

        $data = $this->statement(['basis' => Stratum::EXPECTED, 'scenario' => Scenario::BASE]);

        self::assertSame(20, $data['inputs']['collection_delay']['applied'][$this->companyId]);

        // R-1, due 20 July, is now expected on 9 August; R-2, due 5 August, on 25 August, which is
        // past the 13 August end of the window and therefore out of the statement entirely.
        // R-3 was overdue and stays in the first bucket.
        self::assertSame('10000.000', $data['buckets'][0]['inflow']['value']);
        self::assertSame('6000.000', $data['buckets'][1]['inflow']['value']);

        // The amounts did not change; only the dates did. The weakest claim is now an estimate.
        self::assertSame(Stratum::EXPECTED, $data['stratum']);
    }

    #[Test]
    public function the_three_scenarios_are_the_measured_quartiles_and_differ_from_one_another(): void
    {
        $this->settlementHistory();

        $company = $this->companyId;
        $applied = static fn (array $data): int => $data['inputs']['collection_delay']['applied'][$company];

        $optimistic = $this->statement(['basis' => Stratum::EXPECTED, 'scenario' => Scenario::OPTIMISTIC]);
        $base = $this->statement(['basis' => Stratum::EXPECTED, 'scenario' => Scenario::BASE]);
        $conservative = $this->statement(['basis' => Stratum::EXPECTED, 'scenario' => Scenario::CONSERVATIVE]);

        // The quartiles of 10, 15, 20, 30 and 40 days late.
        self::assertSame(15, $applied($optimistic));
        self::assertSame(20, $applied($base));
        self::assertSame(30, $applied($conservative));

        // A later expectation can only move money out of the window, never into it.
        self::assertLessThanOrEqual(
            (float) $optimistic['closing_cash']['value'],
            (float) $conservative['closing_cash']['value'],
        );
    }

    #[Test]
    public function a_company_with_too_little_history_is_not_shifted_by_somebody_elses_habit(): void
    {
        // Two settled invoices, one short of the minimum.
        $this->settled(1, '2026-03-01', '2026-03-11');
        $this->settled(2, '2026-03-02', '2026-03-12');

        $data = $this->statement(['basis' => Stratum::EXPECTED]);

        self::assertSame([], $data['inputs']['collection_delay']['applied']);
        self::assertSame('16000.000', $data['buckets'][0]['inflow']['value']);

        $warning = $this->warning($data, 'collection_delay_not_measured');
        self::assertNotNull($warning);
        self::assertSame([$this->companyId], $warning['companies']);
    }

    #[Test]
    public function identical_quartiles_are_reported_as_coinciding_rather_than_as_three_cases(): void
    {
        // Four invoices, every one of them exactly ten days late.
        foreach ([1, 2, 3, 4] as $n) {
            $this->settled($n, '2026-03-0'.$n, '2026-03-1'.$n);
        }

        $data = $this->statement(['basis' => Stratum::EXPECTED]);

        self::assertSame(10, $data['inputs']['collection_delay']['applied'][$this->companyId]);
        self::assertNotNull($this->warning($data, 'scenarios_coincide'));
    }

    #[Test]
    public function an_invoice_closed_by_a_credit_note_is_not_evidence_of_how_fast_anyone_pays(): void
    {
        // Four settlements, three of them by credit note rather than by cash. Only one real
        // payment is left, which is below the minimum, so nothing is shifted.
        $this->settled(1, '2026-03-01', '2026-03-11');
        $this->settled(2, '2026-03-02', '2026-04-12', 'sale');
        $this->settled(3, '2026-03-03', '2026-04-13', 'sale');
        $this->settled(4, '2026-03-04', '2026-04-14', 'sale');

        $data = $this->statement(['basis' => Stratum::EXPECTED]);

        self::assertSame([], $data['inputs']['collection_delay']['applied']);
    }

    #[Test]
    public function a_measured_company_is_shifted_and_the_one_beside_it_is_not(): void
    {
        // Two companies in one statement. The first has five settled invoices behind it, the second
        // has none, and the second's receivables therefore sit on their own due dates while the
        // first's move. Shifting the second by the first's habit would put somebody else's
        // customers' behaviour into its forecast under the word "measured".
        $this->settlementHistory();
        $this->receivable(20, '2026-06-20', '2026-07-20', '1200', $this->otherCompanyId);

        $this->actingAs($this->userWithEverything([$this->companyId, $this->otherCompanyId]));

        $data = $this->statement([
            'basis' => Stratum::EXPECTED,
            'companies' => [$this->companyId, $this->otherCompanyId],
        ]);

        self::assertSame([$this->companyId => 20], $data['inputs']['collection_delay']['applied']);

        // The second company's 1,200, unmoved, is in the July bucket with the first company's
        // overdue 10,000. Moved by anything at all it would be in August or outside the window.
        self::assertSame('11200.000', $data['buckets'][0]['inflow']['value']);

        $warning = $this->warning($data, 'collection_delay_not_measured');
        self::assertNotNull($warning);
        self::assertSame([$this->otherCompanyId], $warning['companies']);
    }

    // ── Permissions ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_route_is_closed_without_finance_view(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
        ], [$this->companyId]));

        $this->getJson(self::URL)->assertForbidden();
    }

    #[Test]
    public function without_the_bank_balance_permission_the_opening_figure_is_refused_by_name(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]));

        $data = $this->fetch()->json('data');

        self::assertSame(Unavailable::NOT_PERMITTED, $data['opening_cash']['reason']);

        // The flows this reader IS entitled to are still there.
        self::assertSame('16000.000', $data['buckets'][0]['inflow']['value']);
        self::assertSame('2600.000', $data['buckets'][0]['outflow']['value']);

        // But no balance is published, because a balance without its opening is not a smaller
        // number — it is a different one.
        self::assertNull($data['buckets'][0]['closing']['value'] ?? null);
        self::assertNull($data['closing_cash']['value'] ?? null);
    }

    #[Test]
    public function without_the_receivables_permission_the_inflows_are_refused_and_the_chain_stops(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]));

        $data = $this->fetch()->json('data');

        // The opening balance is a fact this reader may see, and it is published.
        self::assertSame('25000.000', $data['opening_cash']['value']);
        self::assertSame('25000.000', $data['buckets'][0]['opening']['value']);

        self::assertSame(Unavailable::NOT_PERMITTED, $data['buckets'][0]['inflow']['reason']);
        self::assertNull($data['buckets'][0]['closing']['value'] ?? null);
        self::assertNull($data['closing_cash']['value'] ?? null);
    }

    #[Test]
    public function without_the_purchases_permission_the_outflow_is_refused_rather_than_understated(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->companyId]));

        $data = $this->fetch()->json('data');

        // The bills are visible and the purchase orders are not. Publishing the bills alone as
        // "outflow" would be an understated outflow, which is the direction that invents cash.
        self::assertSame(Unavailable::NOT_PERMITTED, $data['buckets'][0]['outflow']['reason']);
        self::assertSame('2000.000', $data['inputs']['payables']['in_window']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $data['inputs']['commitments']['in_window']['reason']);
    }

    #[Test]
    public function the_payload_says_which_of_the_four_grants_the_reader_holds(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
        ], [$this->companyId]));

        $meta = $this->fetch()->json('meta');

        self::assertFalse($meta['permissions'][Permissions::FINANCE_VIEW_BANK_BALANCES]);
        self::assertTrue($meta['permissions'][Permissions::FINANCE_VIEW_RECEIVABLES]);
        self::assertFalse($meta['permissions'][Permissions::FINANCE_VIEW_PAYABLES]);
        self::assertFalse($meta['permissions'][Permissions::PURCHASES_VIEW]);
    }

    // ── Shortfalls ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_bucket_that_closes_below_nothing_is_named_as_a_shortfall(): void
    {
        // One large bill, due inside the horizon, larger than the cash and the collections together.
        $this->payable(80, '2026-07-02', '2026-07-19', '60000');

        $data = $this->statement();

        // July: 25,000 opening + 16,000 in − 62,600 out.
        self::assertSame('2026-07-01', $data['first_shortfall']);
        self::assertSame('-21600.000', $data['shortfalls'][0]['closing']);
        self::assertSame('KWD', $data['shortfalls'][0]['currency']);
        // August goes further under, and the minimum is the lowest point, not the first one.
        self::assertSame('-26600.000', $data['shortfalls'][1]['closing']);
        self::assertSame('-26600.000', $data['minimum_cash']['value']);
        self::assertSame('2026-08-01', $data['minimum_on']);
    }

    #[Test]
    public function a_bucket_that_closes_on_exactly_nothing_is_not_a_shortfall(): void
    {
        // 38,400 out in July leaves exactly nought at the end of it. A business with nothing left
        // has not run short; it has run level, and a statement that called that a shortfall would
        // cry wolf on the one figure an owner most needs to be able to trust.
        $this->payable(81, '2026-07-02', '2026-07-19', '38400');

        $data = $this->statement();

        self::assertSame('0.000', $data['buckets'][0]['closing']['value']);
        // August is the first bucket that actually goes under.
        self::assertSame('2026-08-01', $data['first_shortfall']);
        self::assertCount(1, $data['shortfalls']);
    }

    // ── What the statement says about itself ──────────────────────────────────────────────────

    #[Test]
    public function every_statement_says_that_no_sale_is_forecast_in_it(): void
    {
        $codes = array_column($this->statement()['warnings'], 'code');

        self::assertContains('no_sales_are_forecast', $codes);
        self::assertContains('opening_cash_is_a_ledger_balance', $codes);
        self::assertContains('bills_are_dated_when_due', $codes);
        self::assertContains('purchase_tax_not_included', $codes);
    }

    #[Test]
    public function every_warning_is_written_in_both_languages(): void
    {
        foreach ($this->statement()['warnings'] as $warning) {
            self::assertArrayHasKey('en', $warning, $warning['code']);
            self::assertArrayHasKey('ar', $warning, $warning['code']);
            self::assertNotSame('', trim((string) $warning['ar']), $warning['code']);
        }
    }

    #[Test]
    public function every_input_section_35_names_has_a_place_in_the_payload(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->fetch();

        // §35's input list, each in `inputs` whether or not this particular ledger has any of it.
        // A component that published nothing at all would leave a reader unable to tell an empty
        // schedule from a missing one.
        self::assertSame([
            'opening_cash',
            'receivables',
            'payables',
            'commitments',
            // What falls due on a filed return, and what only the rules work out to.
            'taxes',
            // What the business expects to spend on the law.
            'legal_costs',
            // What payers, carriers and banks tell of beside the books, where they are connected.
            'told_money',
            'restricted_money',
            'collection_delay',
            'recurring_costs',
            'planning_assumptions',
            // A scenario laid beside them, null until a reader asks for one.
            'legal_scenario',
        ], array_keys($response->json('data.inputs')));

        // Nobody is connected here: nothing of theirs is counted, and that no money is held back at a bank is not claimed.
        self::assertSame([0, []], [$response->json('data.inputs.told_money.count'), $response->json('data.inputs.told_money.items')]);
        self::assertSame([null, []], [$response->json('data.inputs.restricted_money.at_the_banks'), $response->json('data.inputs.restricted_money.items')]);

        $meta = $response->json('meta');

        // Nothing in §35 is left unbuilt now, so the payload no longer carries a list of omissions.
        self::assertArrayNotHasKey('not_built', $meta);

        // It still says where the assumed figures end up, which is beside the closing balance
        // rather than inside it.
        self::assertStringContainsString('never into it', $meta['assumptions_are_a_separate_chain']);
    }

    #[Test]
    public function the_opening_balance_carries_the_ledger_caveat_with_it(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->fetch();

        self::assertStringContainsString('not a bank balance', $response->json('meta.not_actual_cash'));
        self::assertStringContainsString(
            'balance recorded in Odoo',
            $this->warning($response->json('data'), 'opening_cash_is_a_ledger_balance')['en'],
        );
        self::assertSame(
            Stratum::ACTUAL,
            $response->json('data.inputs.opening_cash.stratum'),
        );
    }

    // ── The request ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_grain_that_would_produce_an_unreadable_number_of_columns_is_refused_with_a_suggestion(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->getJson(self::URL.'?horizon=365&grain=day')
            ->assertStatus(422)
            ->assertJsonPath('errors.grain.0', fn (string $message): bool => str_contains($message, 'month'));
    }

    #[Test]
    public function an_unknown_basis_or_scenario_is_refused(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        $this->getJson(self::URL.'?basis=actual')->assertStatus(422);
        $this->getJson(self::URL.'?scenario=hopeful')->assertStatus(422);
        $this->getJson(self::URL.'?grain=hour')->assertStatus(422);
        $this->getJson(self::URL.'?horizon=400')->assertStatus(422);
        $this->getJson(self::URL.'?horizon=0')->assertStatus(422);
    }

    #[Test]
    public function the_grain_defaults_to_what_a_statement_of_that_length_is_read_in(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]));

        self::assertSame('day', $this->getJson(self::URL.'?horizon=30')->json('data.horizon.grain'));
        self::assertSame('week', $this->getJson(self::URL.'?horizon=90')->json('data.horizon.grain'));
        self::assertSame('month', $this->getJson(self::URL.'?horizon=365')->json('data.horizon.grain'));
    }

    #[Test]
    public function a_reader_with_no_company_in_scope_gets_a_named_refusal_not_a_zero(): void
    {
        $this->actingAs($this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], []));

        $data = $this->fetch()->json('data');

        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $data['opening_cash']['reason']);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $data['closing_cash']['reason']);

        // And the flows too. An empty scope published as `0.000` would be §58's "treat missing
        // data as zero" in the one place a reader is least able to tell the difference.
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $data['buckets'][0]['inflow']['reason']);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $data['buckets'][0]['outflow']['reason']);
    }

    // ── Fixture ───────────────────────────────────────────────────────────────────────────────

    /**
     * The statement the class docblock describes: thirty days by month, on the dates the records
     * give. Every test that is not about the request itself asks for exactly this, so a figure in
     * an assertion can be checked against the narrative above rather than recomputed.
     *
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
    #[Test]
    public function a_weekly_statement_puts_each_document_in_its_own_week(): void
    {
        /*
         * The regression this file exists to prevent a second time. `date_trunc('week', ...)`
         * floors to Monday and the business week starts on Saturday, so the SQL that bucketed a
         * row and the axis the statement was built on disagreed by two days. Nothing matched, so
         * every bucket past the first read as nothing due - and the first read correctly, because
         * everything already overdue is clamped into it, which is what made the statement look
         * plausible. The totals beside it were right throughout.
         *
         * `suggestGrain` asks for weeks at 60 and 90 days, both of them §35's own presets, so the
         * broken grain was the one two of the three presets used.
         */
        $data = $this->statement(['horizon' => 90, 'grain' => 'week']);

        self::assertSame('week', $data['horizon']['grain']);

        $byBucket = [];

        foreach ($data['buckets'] as $bucket) {
            $byBucket[$bucket['bucket']] = [
                'in' => $bucket['inflow']['value'] ?? null,
                'out' => $bucket['outflow']['value'] ?? null,
            ];
        }

        // Weeks start on Saturday, so 2026-07-15 sits in the week of the 11th. Everything already
        // overdue on the as-of date lands there; nothing is due out that week.
        self::assertSame(['in' => '10000.000', 'out' => '0.000'], $byBucket['2026-07-11']);

        // R-1 due the 20th and P-1 due the 18th, both in the week of the 18th, with PO-2's
        // unbilled 600 planned for the 20th beside it.
        self::assertSame(['in' => '6000.000', 'out' => '2600.000'], $byBucket['2026-07-18']);

        // R-2 due 2026-08-05, PO-1's 8,000 planned for the 10th, P-2 due 2026-09-01, and R-4 due
        // 2026-10-01 - each in the week that holds its own date and in no other.
        self::assertSame(['in' => '3000.000', 'out' => '0.000'], $byBucket['2026-08-01']);
        self::assertSame(['in' => '0.000', 'out' => '8000.000'], $byBucket['2026-08-08']);
        self::assertSame(['in' => '0.000', 'out' => '1000.000'], $byBucket['2026-08-29']);
        self::assertSame(['in' => '4000.000', 'out' => '0.000'], $byBucket['2026-09-26']);

        // And the walk ends where the documents say it should: 25,000 + 23,000 - 11,600.
        self::assertSame('36400.000', $data['closing_cash']['value']);
    }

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

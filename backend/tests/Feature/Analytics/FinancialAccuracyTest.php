<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\Money;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * The figures must be arithmetically right, and must refuse rather than approximate.
 *
 * Every amount below is in KWD, the company's own currency, so no conversion is involved and
 * any discrepancy is the engine's own. The ledger is small enough to add up by hand:
 *
 *   Revenue            12,000.000   (credit to an income account)
 *   Cost of sales       4,500.000   (debit to expense_direct_cost)
 *   Gross profit        7,500.000
 *   Operating expenses  1,200.000   (debit to an expense account that is NOT direct cost)
 *   Net profit          6,300.000
 *
 * Separately there is a 3,000.000 sales order and a 2,750.000 invoice raised against it. Those
 * are the same money at two stages, and the test that matters most here is that nothing adds
 * them together.
 */
final class FinancialAccuracyTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private FinanceMetrics $finance;

    private SalesMetrics $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->buildLedger();

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $this->finance = app(FinanceMetrics::class);
        $this->sales = app(SalesMetrics::class);
    }

    #[Test]
    public function revenue_is_credits_less_debits_on_income_accounts(): void
    {
        $revenue = $this->finance->ledgerRevenue($this->context);

        self::assertTrue($revenue->isAvailable());
        self::assertSame('12000.000', $revenue->money()->toResponseString());
    }

    #[Test]
    public function cost_of_sales_is_read_from_the_ledger_not_estimated(): void
    {
        $cost = $this->finance->costOfSales($this->context);

        self::assertTrue($cost->isAvailable());
        self::assertSame('ok', $cost->state);
        self::assertSame('4500.000', $cost->money()->toResponseString());
    }

    #[Test]
    public function gross_profit_is_revenue_less_cost_of_sales(): void
    {
        $gross = $this->finance->grossProfit($this->context);

        self::assertSame('7500.000', $gross->money()->toResponseString());
    }

    #[Test]
    public function operating_expenses_exclude_cost_of_sales_so_nothing_is_subtracted_twice(): void
    {
        // Both sit in internal_group 'expense'. If cost of revenue were not excluded here, it
        // would be deducted once in gross profit and again in net profit, and net profit would
        // come out 4,500 too low — a mistake that looks plausible and reconciles to nothing.
        $expenses = $this->finance->operatingExpenses($this->context);

        self::assertSame('1200.000', $expenses->money()->toResponseString());
    }

    #[Test]
    public function net_profit_chains_cleanly_from_revenue_through_cost_to_expenses(): void
    {
        $net = $this->finance->netProfit($this->context);

        self::assertSame('6300.000', $net->money()->toResponseString());
    }

    #[Test]
    public function the_profit_chain_adds_up(): void
    {
        $revenue = $this->finance->ledgerRevenue($this->context)->money();
        $cost = $this->finance->costOfSales($this->context)->money();
        $expenses = $this->finance->operatingExpenses($this->context)->money();
        $net = $this->finance->netProfit($this->context)->money();

        self::assertSame(
            $revenue->minus($cost)->minus($expenses)->toResponseString(),
            $net->toResponseString(),
            'Net profit must equal revenue less cost of sales less operating expenses.',
        );
    }

    #[Test]
    public function gross_margin_is_the_profit_as_a_share_of_revenue(): void
    {
        // 7,500 / 12,000 = 62.5%
        $margin = $this->finance->grossMarginPercent($this->context);

        self::assertSame('62.50', (string) $margin->jsonSerialize()['value']);
    }

    #[Test]
    public function orders_and_invoices_are_reported_separately_and_never_summed(): void
    {
        $orders = $this->sales->confirmedOrderValue($this->context);
        $invoiced = $this->finance->netInvoicedSales($this->context);

        // Both are real figures about the same transaction at different stages. Each must be
        // its own amount; their sum, 5,750, is a number that describes nothing.
        self::assertSame('3000.000', $orders->money()->toResponseString());
        self::assertSame('2750.000', $invoiced->money()->toResponseString());

        // Neither figure is the sum, and neither has absorbed the other.
        self::assertNotSame('5750.000', $orders->money()->toResponseString());
        self::assertNotSame('5750.000', $invoiced->money()->toResponseString());
    }

    #[Test]
    public function a_credit_note_reduces_invoiced_sales_rather_than_adding_to_it(): void
    {
        $before = $this->finance->netInvoicedSales($this->context)->money();

        $this->invoice('out_refund', '-500', CarbonImmutable::parse('2026-06-20'));

        $after = app(FinanceMetrics::class)->netInvoicedSales(
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->context->user, [$this->companyId]),
                $this->context->range,
                'KWD',
            ),
        )->money();

        self::assertSame('2750.000', $before->toResponseString());
        self::assertSame('2250.000', $after->toResponseString());
    }

    #[Test]
    public function the_whole_ledger_balances_to_zero(): void
    {
        // Double entry's own invariant. If this ever fails, the mirror has lost or duplicated
        // a line and every figure built on it is suspect, whatever the other tests say.
        $balance = AccountingEntryLine::withoutGlobalScopes()
            ->selectRaw('SUM(debit) - SUM(credit) as delta')
            ->value('delta');

        self::assertSame('0.000000', (string) $balance);
    }

    #[Test]
    public function no_line_carries_both_a_debit_and_a_credit(): void
    {
        $both = AccountingEntryLine::withoutGlobalScopes()
            ->where('debit', '>', 0)
            ->where('credit', '>', 0)
            ->count();

        self::assertSame(0, $both);
    }

    #[Test]
    public function cost_of_sales_is_unavailable_rather_than_zero_when_nothing_is_posted(): void
    {
        AccountingEntryLine::withoutGlobalScopes()
            ->whereIn('account_type', AccountingEntryLine::COGS_TYPES)
            ->delete();

        $cost = $this->finance->costOfSales($this->context);
        $gross = $this->finance->grossProfit($this->context);

        self::assertFalse($cost->isAvailable());
        self::assertSame('no_cost_basis', $cost->reason);

        // And profit withholds itself rather than reporting 12,000 — a 100% margin.
        self::assertFalse($gross->isAvailable());
        self::assertNull($gross->jsonSerialize()['value']);
    }

    #[Test]
    public function moving_our_own_money_between_our_own_accounts_is_not_a_collection(): void
    {
        $date = CarbonImmutable::parse('2026-06-20');

        // A customer receipt: cash in, against the receivable it settles.
        $this->entryWithLines('posted', $date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['asset', 'asset_receivable', '0', '1000', 'bank'],
        ]);

        // A bank-to-cash transfer: both sides liquidity, no counterparty, nothing earned.
        // Summing every liquidity debit counted this as 5,000 collected — and would count it
        // again on the way back. The demo generator calls it "the classic double-count trap"
        // in a comment right above where it writes one.
        $this->entryWithLines('posted', $date, [
            ['cash', 'asset_cash', '5000', '0', 'cash'],
            ['bank', 'asset_cash', '0', '5000', 'bank'],
        ]);

        $collections = $this->finance->collections($this->context);

        self::assertSame('ok', $collections->state);
        self::assertSame('1000.000', $collections->money()->toResponseString());
    }

    #[Test]
    public function a_two_move_transfer_settled_against_a_payable_is_not_a_collection(): void
    {
        $date = CarbonImmutable::parse('2026-06-20');
        $second = Company::query()->where('odoo_id', 2)->firstOrFail();

        // The owner moves 1,000 from one of their own companies to another, as Odoo books it:
        // two moves, one per company, through an intercompany control account. The paying
        // company credits its bank against a receivable from the sister company; the receiving
        // company debits its bank against what it owed.
        $this->entryWithLines('posted', $date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', 'asset_receivable', '1000', '0'],
        ]);

        $this->entryWithLines('posted', $date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ic', 'liability_payable', '0', '1000'],
        ], $second->id);

        // `fromOutside()` passed this: each leg has a counterpart that is not liquidity, so the
        // test that existed to exclude a transfer saw an ordinary receipt. `fromCustomer()` asks
        // for the receivable directly, and the receiving leg settles a PAYABLE, so neither leg
        // is counted — in the combined reading or in either company's own.
        self::assertSame('0.000', $this->finance->collections($this->combined($second))->money()->toResponseString());
        self::assertSame('0.000', $this->finance->collections($this->onlyFor($second))->money()->toResponseString());
    }

    #[Test]
    public function a_two_move_transfer_the_receiver_books_as_a_receivable_leaves_the_combined_reading_only(): void
    {
        $date = CarbonImmutable::parse('2026-06-20');
        $second = Company::query()->where('odoo_id', 2)->firstOrFail();

        $this->entryWithLines('posted', $date, [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['ic', 'asset_receivable', '1000', '0'],
        ]);

        // The same transfer, with the receiving company's intercompany current account typed as
        // a receivable too — the sister company is a debtor on its books. Its bank leg now does
        // settle a receivable, so `fromCustomer()` counts it.
        $this->entryWithLines('posted', $date, [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['ic', 'asset_receivable', '0', '1000'],
        ], $second->id);

        /*
         * THE FIGURE MOVED BECAUSE A DECISION WAS TAKEN, NOT BECAUSE A BUG WAS FIXED.
         *
         * Until 2026-12-19 both of these read 1,000.000, and this case was called "…is still
         * counted": it pinned a disclosed limit rather than a figure anybody wanted. Whether to
         * eliminate it was the owner's to take, because it is a statement about what a combined
         * reading IS — management aggregation, which counts both companies' books as they
         * stand, or something closer to a consolidation. The owner took it, on the board's
         * recommendation, and chose scope-aware elimination.
         *
         * So the combined expectation is now 0.000: no outside money arrived, and the figure
         * says so. The single-company expectation stays 1,000.000, and it matters as much as
         * the first — read on its own books the receiving company really did receive 1,000
         * against a balance somebody owed it. A blanket suppression that emptied that reading
         * too would be a worse answer, not a better one, which is the whole reason the
         * elimination is defined over the companies in scope: one company's reading cannot
         * contain the far leg, so nothing matches and nothing is taken out.
         *
         * `IntercompanyTransfers` holds the rule and the matching window.
         */
        self::assertSame('0.000', $this->finance->collections($this->combined($second))->money()->toResponseString());
        self::assertSame('1000.000', $this->finance->collections($this->onlyFor($second))->money()->toResponseString());
    }

    #[Test]
    public function a_transfer_does_not_change_the_cash_position_either(): void
    {
        $date = CarbonImmutable::parse('2026-06-20');

        $before = $this->finance->cashPosition($this->context)->money()->toResponseString();

        $this->entryWithLines('posted', $date, [
            ['cash', 'asset_cash', '5000', '0', 'cash'],
            ['bank', 'asset_cash', '0', '5000', 'bank'],
        ]);

        // The counterpart of the collections fix: cash position nets both sides, so it must
        // keep counting the transfer's two lines rather than filtering one of them out.
        self::assertSame($before, $this->finance->cashPosition($this->context)->money()->toResponseString());
    }

    #[Test]
    public function an_opening_balance_entered_in_a_general_journal_is_money_in_the_account(): void
    {
        $before = $this->finance->cashPosition($this->context)->money();
        $collected = $this->finance->collections($this->context)->money()->toResponseString();

        $this->entryWithLines('posted', CarbonImmutable::parse('2026-06-01'), [
            ['bank', 'asset_cash', '7000', '0', 'general'],
            ['capital', 'equity', '0', '7000', 'general'],
        ]);

        self::assertSame(
            $before->plus(Money::of('7000', 'KWD'))->toResponseString(),
            $this->finance->cashPosition($this->context)->money()->toResponseString(),
        );
        // It is a balance taken over, and nobody paid it to us.
        self::assertSame($collected, $this->finance->collections($this->context)->money()->toResponseString());
    }

    #[Test]
    public function unposted_entries_are_not_counted(): void
    {
        // A draft journal entry is a proposal. Counting it as revenue would let anyone inflate
        // the dashboard by starting an entry in Odoo and never posting it.
        $this->entryWithLines('draft', CarbonImmutable::parse('2026-06-10'), [
            ['income', 'income_other', '0', '99999'],
            ['asset', 'asset_receivable', '99999', '0'],
        ]);

        self::assertSame(
            '12000.000',
            $this->finance->ledgerRevenue($this->context)->money()->toResponseString(),
        );
    }

    #[Test]
    public function figures_outside_the_period_are_not_counted(): void
    {
        $this->entryWithLines('posted', CarbonImmutable::parse('2026-07-05'), [
            ['income', 'income_other', '0', '5000'],
            ['asset', 'asset_receivable', '5000', '0'],
        ]);

        self::assertSame(
            '12000.000',
            $this->finance->ledgerRevenue($this->context)->money()->toResponseString(),
        );
    }

    #[Test]
    public function receivables_are_the_account_balance_so_payments_reduce_them(): void
    {
        // Receivables come from the LEDGER, not from the invoice table. This ledger debits the
        // receivable account 12,000; receiving 1,000 credits it back, leaving 11,000. That it
        // is a balance and not "invoices minus payment records" is the point: a receipt posted
        // straight to a bank journal, with no payment record at all, still reduces it.
        $this->entryWithLines('posted', CarbonImmutable::parse('2026-06-25'), [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['asset', 'asset_receivable', '0', '1000'],
        ]);

        $receivables = $this->finance->receivablesAsOf($this->context);

        self::assertSame('11000.000', $receivables->money()->toResponseString());
    }

    /**
     * Revenue 12,000 / COGS 4,500 / opex 1,200, each balanced by a contra line, plus one
     * order and the invoice raised against it.
     */
    #[Test]
    public function a_margin_is_withheld_when_revenue_is_negative(): void
    {
        // July, so the June ledger built in setUp is not in the way. A month dominated by
        // reversals debits the income accounts, which is how net revenue goes negative in a real
        // book: credit notes against an earlier month's invoices.
        $date = CarbonImmutable::parse('2026-07-15');

        $this->entryWithLines('posted', $date, [
            ['income', 'income', '2100', '0'],
            ['asset', 'asset_receivable', '0', '2100'],
        ]);
        $this->entryWithLines('posted', $date, [
            ['cogs', 'expense_direct_cost', '800', '0'],
            ['asset', 'asset_current', '0', '800'],
        ]);

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $july = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-07-01', '2026-07-31'),
            'KWD',
        );

        self::assertSame('-2100.000', $this->finance->ledgerRevenue($july)->money()?->toResponseString());
        self::assertSame('-2900.000', $this->finance->grossProfit($july)->money()?->toResponseString());

        $margin = $this->finance->grossMarginPercent($july);

        self::assertSame('unavailable', $margin->jsonSerialize()['state']);
        self::assertStringContainsString('negative', (string) $margin->detail);

        // Named explicitly, so that a later "fix" that clamps to zero or takes the absolute value
        // cannot pass this test. 138.10 is what the unguarded division returned: two negatives
        // cancelling into a healthy-looking margin, published with state ok.
        self::assertNotSame('138.10', $margin->decimal());
        self::assertNull($margin->money());
    }

    private function buildLedger(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $this->entryWithLines('posted', $date, [
            ['income', 'income', '0', '12000'],
            ['asset', 'asset_receivable', '12000', '0'],
        ]);

        $this->entryWithLines('posted', $date, [
            ['cogs', 'expense_direct_cost', '4500', '0'],
            ['asset', 'asset_current', '0', '4500'],
        ]);

        $this->entryWithLines('posted', $date, [
            ['opex', 'expense', '1200', '0'],
            ['bank', 'asset_cash', '0', '1200', 'bank'],
        ]);

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9001,
            'company_id' => $this->companyId,
            'name' => 'S-TEST-1',
            'partner_name' => 'A Customer',
            'date_order' => $date,
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '3000',
            'amount_tax' => '0',
            'amount_total' => '3000',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => '3000',
            'amount_total_company' => '3000',
        ]);

        $this->invoice('out_invoice', '2750', $date);
    }

    private function invoice(string $moveType, string $untaxedSigned, CarbonImmutable $date): void
    {
        static $sequence = 9100;
        $sequence++;

        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'name' => 'INV-'.$sequence,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_name' => 'A Customer',
            'invoice_date' => $date->toDateString(),
            'date' => $date->toDateString(),
            'invoice_date_due' => $date->addDays(30)->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => ltrim($untaxedSigned, '-'),
            'amount_tax' => '0',
            'amount_total' => ltrim($untaxedSigned, '-'),
            'amount_residual' => ltrim($untaxedSigned, '-'),
            'amount_untaxed_signed' => $untaxedSigned,
            'amount_total_signed' => $untaxedSigned,
            'amount_residual_signed' => $untaxedSigned,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
        ]);
    }

    /**
     * The reading for a scope of several companies at once — what `?companies=all` answers for
     * a reader who holds `reports.view_combined`.
     */
    private function combined(Company $second): MetricContext
    {
        $user = $this->userWithEverything([$this->companyId, $second->id]);
        $this->actingAs($user);

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId, $second->id]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    /** One company's own books, which is what a request naming no company answers. */
    private function onlyFor(Company $company): MetricContext
    {
        $user = $this->userWithEverything([$company->id]);
        $this->actingAs($user);

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$company->id]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    /**
     * `$companyId` defaults to the company the rest of this fixture is posted in; a case about
     * money moving BETWEEN the owner's companies has to be able to post the far leg.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $lines
     */
    private function entryWithLines(string $state, CarbonImmutable $date, array $lines, ?int $companyId = null): void
    {
        static $sequence = 8000;
        $sequence++;
        $companyId ??= $this->companyId;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $companyId,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => $state,
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            $journalType = $lines[$index][4] ?? 'general';

            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $sequence * 100 + $index,
                'company_id' => $companyId,
                'move_odoo_id' => $sequence,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => $state,
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => $this->groupFor($accountType),
                'journal_type' => $journalType,
                'date' => $date->toDateString(),
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }

    private function groupFor(string $accountType): string
    {
        return match (true) {
            str_starts_with($accountType, 'income') => 'income',
            str_starts_with($accountType, 'expense') => 'expense',
            str_starts_with($accountType, 'asset') => 'asset',
            str_starts_with($accountType, 'liability') => 'liability',
            default => 'equity',
        };
    }
}

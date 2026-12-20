<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The ledger the cash flow tests read, small enough to add up by hand.
 *
 * Shared by every test of V3 §35 so that the arithmetic in one file's assertions can be checked
 * against the narrative in another's. The figures are documented in
 * `CashFlowStatementTest`'s own docblock, which is the contract this builds.
 */
trait BuildsACashLedger
{
    protected int $connectionId;

    protected int $companyId;

    protected int $otherCompanyId;

    /**
     * The as-of date every cash flow test asks its question on, the companies, and the ledger.
     *
     * One method rather than a `setUp` in each test class, so that two files cannot drift into
     * asking the same question on different days and both be right about different figures.
     */
    protected function seedCashLedger(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->buildLedger();
        $this->buildCommitments();
    }

    private function buildLedger(): void
    {
        // Opening cash, and the receipt that settled INV-5.
        $this->entry(6001, '2026-01-02', [
            [1, 'asset_cash', 'bank', '20000', '0', null],
            [2, 'equity', 'bank', '0', '20000', null],
        ]);

        $this->receivable(1, '2026-06-20', '2026-07-20', '6000');
        $this->receivable(2, '2026-06-25', '2026-08-05', '3000');
        $this->receivable(3, '2026-05-01', '2026-06-10', '10000');
        $this->receivable(4, '2026-07-01', '2026-10-01', '4000');
        $this->receivable(5, '2026-06-01', '2026-07-25', '5000');

        $this->entry(6007, '2026-07-01', [
            [1, 'asset_cash', 'bank', '5000', '0', null],
            [2, 'asset_receivable', 'bank', '0', '5000', '2026-07-01'],
        ]);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8001,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => 700501,   // R-5's receivable debit
            'credit_move_line_odoo_id' => 600702,  // the receipt's receivable credit
            'amount' => '5000',
            'currency_code' => 'KWD',
            'max_date' => '2026-07-01',
        ]);

        $this->payable(1, '2026-06-15', '2026-07-18', '2000');
        $this->payable(2, '2026-06-15', '2026-09-01', '1000');
    }

    private function buildCommitments(): void
    {
        $this->purchaseOrder(9001, '2026-07-01', '2026-08-10', '8000', '100', '0');
        $this->purchaseOrder(9002, '2026-07-05', '2026-07-20', '1000', '10', '4');
        $this->purchaseOrder(9003, '2026-07-05', null, '7000', '50', '0');
    }

    private function purchaseOrder(
        int $odooId,
        string $orderedOn,
        ?string $plannedOn,
        string $subtotal,
        string $qty,
        string $invoiced,
    ): void {
        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'PO/'.$odooId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'date_planned' => null,
            'state' => 'purchase', 'invoice_status' => 'to invoice',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $subtotal, 'amount_tax' => $this->taxOn($subtotal),
            'amount_total' => $this->withTax($subtotal),
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $this->companyId, 'product_odoo_id' => 600 + $odooId,
            'name' => 'Line', 'product_qty' => $qty, 'qty_received' => '0',
            'qty_invoiced' => $invoiced, 'price_unit' => '1', 'discount' => '0',
            'price_subtotal' => $subtotal, 'price_total' => $this->withTax($subtotal),
            'price_tax' => $this->taxOn($subtotal),
            'currency_code' => 'KWD',
            'date_planned' => $plannedOn === null ? null : $plannedOn.' 10:00:00',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Five per cent, so a figure read off `price_total` is visibly a different figure. */
    private function taxOn(string $subtotal): string
    {
        return (string) BigDecimal::of($subtotal)->multipliedBy('0.05');
    }

    private function withTax(string $subtotal): string
    {
        return (string) BigDecimal::of($subtotal)->multipliedBy('1.05');
    }

    /**
     * One occurrence of a cost, paid on the day it was incurred.
     *
     * Expense debit against a cash credit, with no payable in between, so the same fixture cannot
     * appear in the record-based outflows as well: a recurring cost that is also an open bill would
     * make every assertion below ambiguous about which schedule it had been counted on.
     */
    protected function cost(
        int $n,
        string $date,
        string $amount,
        int $account = 5100,
        ?int $partner = 800,
        ?int $companyId = null,
    ): void {
        $this->entry(740000 + $n, $date, [
            [1, 'expense', 'purchase', $amount, '0', null, $account, $partner],
            [2, 'asset_cash', 'bank', '0', $amount, null],
        ], $companyId);
    }

    /**
     * A cost on the same day of each month, for as many months as asked.
     *
     * @param  list<string>  $dates
     */
    protected function monthlySeries(
        int $from,
        array $dates,
        string $amount,
        int $account = 5100,
        ?int $partner = 800,
        ?int $companyId = null,
    ): void {
        foreach ($dates as $i => $date) {
            $this->cost($from + $i, $date, $amount, $account, $partner, $companyId);
        }
    }

    /** An account in the chart, so a series can report what it is rather than only a number. */
    protected function expenseAccount(int $odooId, string $code, string $name): void
    {
        DB::table('accounting_accounts')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'code' => $code, 'name' => $name,
            'account_type' => 'expense', 'internal_group' => 'expense',
            'reconcile' => false, 'deprecated' => false,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function receivable(int $n, string $issued, string $due, string $amount, ?int $companyId = null): void
    {
        $this->entry(7000 + $n, $issued, [
            [1, 'asset_receivable', 'sale', $amount, '0', $due, 1200, 400],
            [2, 'income', 'sale', '0', $amount, null, 4000, 400],
        ], $companyId);
    }

    private function payable(int $n, string $issued, string $due, string $amount): void
    {
        $this->entry(7100 + $n, $issued, [
            [1, 'liability_payable', 'purchase', '0', $amount, $due, 2100, 700],
            [2, 'expense', 'purchase', $amount, '0', null, 6900, 700],
        ]);
    }

    /**
     * Five settled invoices, 10 to 40 days late: quartiles 15, 20 and 30 days.
     */
    private function settlementHistory(): void
    {
        $this->settled(1, '2026-03-01', '2026-03-11');  // 10 days
        $this->settled(2, '2026-03-01', '2026-03-16');  // 15
        $this->settled(3, '2026-03-01', '2026-03-21');  // 20
        $this->settled(4, '2026-03-01', '2026-03-31');  // 30
        $this->settled(5, '2026-03-01', '2026-04-10');  // 40
    }

    private function settled(int $n, string $due, string $settledOn, string $journal = 'bank'): void
    {
        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5000 + $n,
            'company_id' => $this->companyId,
            'name' => 'INV-H'.$n,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'paid',
            'partner_odoo_id' => 400,
            'commercial_partner_odoo_id' => 400,
            'invoice_date' => '2026-02-01',
            'date' => '2026-02-01',
            'invoice_date_due' => $due,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000', 'amount_tax' => '0', 'amount_total' => '1000',
            'amount_residual' => '0',
            'amount_untaxed_signed' => '1000', 'amount_total_signed' => '1000',
            'amount_residual_signed' => '0',
        ]);

        $this->entry(400000 + $n, '2026-02-01', [
            [1, 'asset_receivable', 'sale', '1000', '0', $due],
        ], null, $invoice->id);

        $this->entry(410000 + $n, $settledOn, [
            [1, 'asset_receivable', $journal, '0', '1000', null],
        ]);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => (400000 + $n) * 100 + 1,
            'credit_move_line_odoo_id' => (410000 + $n) * 100 + 1,
            'amount' => '1000',
            'currency_code' => 'KWD',
            'max_date' => $settledOn,
        ]);
    }

    /**
     * Each line is index, account type, journal, debit, credit, maturity, and optionally the
     * account and partner Odoo ids that a recurring series is keyed on.
     *
     * @param  list<array{0:int, 1:string, 2:string, 3:string, 4:string, 5:?string, 6?:?int, 7?:?int}>  $lines
     */
    private function entry(
        int $moveOdooId,
        string $date,
        array $lines,
        ?int $companyId = null,
        ?int $invoiceId = null,
        string $state = 'posted',
    ): void {
        $companyId ??= $this->companyId;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $moveOdooId,
            'company_id' => $companyId,
            'name' => 'JE-'.$moveOdooId,
            'date' => $date,
            'state' => $state,
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $line) {
            [$index, $accountType, $journal, $debit, $credit, $maturity] = $line;

            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $moveOdooId * 100 + $index,
                'company_id' => $companyId,
                'account_odoo_id' => $line[6] ?? null,
                'partner_odoo_id' => $line[7] ?? null,
                'move_odoo_id' => $moveOdooId,
                'accounting_entry_id' => $entry->id,
                'invoice_id' => $invoiceId,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => $state,
                'account_type' => $accountType,
                'internal_group' => match (true) {
                    str_starts_with($accountType, 'asset') => 'asset',
                    str_starts_with($accountType, 'liability') => 'liability',
                    str_starts_with($accountType, 'income') => 'income',
                    str_starts_with($accountType, 'expense') => 'expense',
                    default => 'equity',
                },
                'journal_type' => $journal,
                'date' => $date,
                'date_maturity' => $maturity,
                'name' => $accountType,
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
}

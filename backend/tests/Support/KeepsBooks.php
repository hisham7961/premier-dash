<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Analytics\KpiCacheVersion;
use App\Models\AccountingAccount;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTax;
use App\Models\Journal;
use App\Models\SyncCheckpoint;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * A company's books, posted one balanced entry at a time.
 *
 * Every row carries what the mirror's mappers would have written: the account's own classification
 * on each line, the accounting date, the company's currency and the connection it came from. A
 * document posts its ledger entry with it, because a closing check reads both and a fixture that
 * wrote one of the two would pass for the wrong reason.
 */
trait KeepsBooks
{
    /** The chart every fixture company keeps: code => [name, Odoo's account type, its group]. */
    private const CHART = [
        '1010' => ['Bank', 'asset_cash', 'asset'],
        '1020' => ['Cash box', 'asset_cash', 'asset'],
        '1100' => ['Trade receivables', 'asset_receivable', 'asset'],
        '1200' => ['Stock', 'asset_current', 'asset'],
        '1500' => ['Equipment', 'asset_fixed', 'asset'],
        '1700' => ['Input tax', 'asset_current', 'asset'],
        '2100' => ['Trade payables', 'liability_payable', 'liability'],
        '2200' => ['Output tax', 'liability_current', 'liability'],
        '2500' => ['Bank loan', 'liability_non_current', 'liability'],
        '3000' => ['Share capital', 'equity', 'equity'],
        '4000' => ['Sales', 'income', 'income'],
        '4900' => ['Other income', 'income_other', 'income'],
        '5000' => ['Cost of goods sold', 'expense_direct_cost', 'expense'],
        '6000' => ['Rent', 'expense', 'expense'],
        '6900' => ['Depreciation', 'expense_depreciation', 'expense'],
    ];

    private int $bookOdooId = 40_000;

    private function openBook(Company $company): void
    {
        // These books carry tax, and their owner has said that the business is registered for it.
        CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id],
            ['registration_state' => CompanyTaxSetting::REGISTERED],
        );

        foreach (self::CHART as $code => [$name, $type, $group]) {
            AccountingAccount::query()->create([
                'odoo_connection_id' => $company->odoo_connection_id,
                'odoo_id' => $this->accountOdooId($company, (string) $code),
                'company_id' => $company->id,
                'code' => (string) $code,
                'name' => $name,
                'account_type' => $type,
                'internal_group' => $group,
                'reconcile' => str_ends_with($type, 'able'),
                'deprecated' => false,
                'synced_at' => now(),
            ]);
        }

        foreach (['BNK1' => ['Main bank', 'bank', '1010'], 'CSH1' => ['Cash box', 'cash', '1020']] as $code => [$name, $type, $account]) {
            Journal::query()->create([
                'odoo_connection_id' => $company->odoo_connection_id,
                'odoo_id' => $this->journalOdooId($company, $type),
                'company_id' => $company->id,
                'name' => $name,
                'code' => $code,
                'type' => $type,
                'default_account_odoo_id' => $this->accountOdooId($company, $account),
                'active' => true,
                'synced_at' => now(),
            ]);
        }
    }

    /**
     * Post one entry.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $lines  account code, debit, credit
     * @return int the move's Odoo id
     */
    private function journalEntry(
        Company $company,
        string $date,
        array $lines,
        string $journal = 'general',
        string $name = '',
        string $state = 'posted',
        string $type = 'entry',
        ?int $invoiceId = null,
        ?int $moveOdooId = null,
    ): int {
        $move = $moveOdooId ?? ++$this->bookOdooId;
        $name = $name === '' ? 'MISC/'.$move : $name;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => $move,
            'company_id' => $company->id,
            'name' => $name,
            'date' => $date,
            'state' => $state,
            'move_type' => $type,
            'amount_total_signed' => '0',
            'currency_code' => $company->currency_code,
            'synced_at' => now(),
        ]);

        foreach ($lines as [$code, $debit, $credit]) {
            [, $accountType, $group] = self::CHART[$code];

            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $company->odoo_connection_id,
                'odoo_id' => ++$this->bookOdooId,
                'company_id' => $company->id,
                'move_odoo_id' => $move,
                'accounting_entry_id' => $entry->id,
                'invoice_id' => $invoiceId,
                'move_name' => $name,
                'move_type' => $type,
                'move_state' => $state,
                'accounting_account_id' => AccountingAccount::query()->withoutGlobalScopes()
                    ->where('odoo_connection_id', $company->odoo_connection_id)
                    ->where('odoo_id', $this->accountOdooId($company, $code))
                    ->value('id'),
                'account_odoo_id' => $this->accountOdooId($company, $code),
                'account_code' => $code,
                'account_type' => $accountType,
                'internal_group' => $group,
                'journal_odoo_id' => in_array($journal, ['bank', 'cash'], true) ? $this->journalOdooId($company, $journal) : null,
                'journal_type' => $journal,
                'date' => $date,
                'name' => $name,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => (string) BigDecimal::of($debit)->minus($credit),
                'currency_code' => $company->currency_code,
                'company_currency_code' => $company->currency_code,
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }

        // As the reading that brings an entry does: what was kept about the account is out of reach.
        KpiCacheVersion::raise((int) $company->odoo_connection_id);

        return $move;
    }

    /**
     * Post a customer invoice or a supplier bill with its tax line and its ledger entry.
     *
     * Domestic and in the company's own currency, which is what most of a close is made of.
     */
    private function document(
        Company $company,
        string $date,
        string $untaxed,
        string $tax = '0.000',
        string $type = 'out_invoice',
        string $state = 'posted',
        string $name = '',
        int $taxOdooId = 900,
    ): Invoice {
        $move = ++$this->bookOdooId;
        $name = $name === '' ? strtoupper(substr($type, 0, 3)).'/'.$move : $name;
        $total = (string) BigDecimal::of($untaxed)->plus($tax);
        $sale = str_starts_with($type, 'out_');
        $refund = str_ends_with($type, '_refund');
        $sign = $refund ? -1 : 1;
        $signed = static fn (string $amount): string => (string) BigDecimal::of($amount)->multipliedBy($sign);

        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => $move,
            'company_id' => $company->id,
            'name' => $name,
            'move_type' => $type,
            'state' => $state,
            'payment_state' => 'not_paid',
            'invoice_date' => $date,
            'date' => $date,
            'currency_code' => $company->currency_code,
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => $total,
            'amount_residual' => $total,
            'amount_untaxed_signed' => $signed($untaxed),
            'amount_total_signed' => $signed($total),
            'amount_residual_signed' => $signed($total),
            'company_currency_code' => $company->currency_code,
            'synced_at' => now(),
        ]);

        // What the document owes against what it earned or cost, with the tax on its own account.
        $lines = [
            [$sale ? '1100' : '2100', $total],
            [$sale ? '4000' : '6000', $untaxed],
            [$sale ? '2200' : '1700', $tax],
        ];
        // The first line is debited on a sale and credited on a purchase; a refund turns both over.
        $first = $sale !== $refund;

        $posted = [];

        foreach ($lines as $index => [$code, $amount]) {
            if (BigDecimal::of($amount)->isZero()) {
                continue;
            }

            $debit = $index === 0 ? $first : ! $first;
            $posted[] = [$code, $debit ? $amount : '0', $debit ? '0' : $amount];
        }

        $this->journalEntry($company, $date, $posted, $sale ? 'sale' : 'purchase', $name, $state, $type, (int) $invoice->id, $move);

        // What was sold or bought. A rate is decided on the line, not on the document's total.
        InvoiceItem::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => ++$this->bookOdooId,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $move,
            'company_id' => $company->id,
            'name' => 'Fixture line',
            'quantity' => '1',
            'price_unit' => $untaxed,
            'discount' => '0',
            'price_subtotal' => $untaxed,
            'price_total' => $total,
            'currency_code' => $company->currency_code,
            'move_type' => $type,
            'move_state' => $state,
            'invoice_date' => $date,
            'sign' => $sign,
            'display_type' => 'product',
            // Odoo answers this for every line, and a line without the answer makes a quantity an estimate.
            'is_downpayment' => false,
            'synced_at' => now(),
        ]);

        if (! BigDecimal::of($tax)->isZero()) {
            InvoiceTax::query()->create([
                'odoo_connection_id' => $company->odoo_connection_id,
                // The mirror reads the tax line twice, once as a tax and once as a ledger line, so
                // both rows carry the one Odoo id. It is how a tax finds the account it is posted to.
                'odoo_id' => AccountingEntryLine::query()->withoutGlobalScopes()
                    ->where('odoo_connection_id', $company->odoo_connection_id)
                    ->where('move_odoo_id', $move)
                    ->where('account_code', $sale ? '2200' : '1700')
                    ->value('odoo_id'),
                'invoice_id' => $invoice->id,
                'move_odoo_id' => $move,
                'company_id' => $company->id,
                'tax_odoo_id' => $taxOdooId,
                'name' => 'Fixture tax',
                'base_amount_company' => $untaxed,
                'tax_amount_company' => $tax,
                'tax_amount' => $tax,
                'currency_code' => $company->currency_code,
                'company_currency_code' => $company->currency_code,
                'move_type' => $type,
                'move_state' => $state,
                'invoice_date' => $date,
                'sign' => $sign,
                'synced_at' => now(),
            ]);
        }

        return $invoice;
    }

    /** The mirror read these books, all of them or back to a date, at an instant. */
    private function booksRead(Company $company, CarbonImmutable|string $at, ?string $heldFrom = null): void
    {
        foreach (['ledger_lines', 'invoices', 'invoice_items', 'invoice_taxes', 'taxes', 'reconciliations'] as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                ['odoo_connection_id' => $company->odoo_connection_id, 'company_id' => null, 'step_key' => $step],
                [
                    'model' => $step,
                    'last_success_at' => CarbonImmutable::parse($at)->utc(),
                    'backfill_complete' => $heldFrom === null,
                    'backfill_oldest_date' => $heldFrom,
                ],
            );
        }
    }

    private function accountOdooId(Company $company, string $code): int
    {
        return (int) $company->odoo_id * 100_000 + (int) $code;
    }

    private function journalOdooId(Company $company, string $type): int
    {
        return (int) $company->odoo_id * 1_000 + ($type === 'bank' ? 1 : 2);
    }
}

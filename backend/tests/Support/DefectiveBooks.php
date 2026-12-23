<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Business\AccountRoles;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Models\AccountingAccount;
use App\Models\CompanyTaxSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Something wrong for each check on the books to find. Every name and figure is invented.
 */
final class DefectiveBooks
{
    /** The product of the one check that asks what is on file for it, as every account here numbers it. */
    public const PRODUCT_ON_FILE = 7700;

    /**
     * One way to be wrong for each check, in the company the books belong to.
     *
     * @return array<string, Closure(MirroredBooks): mixed>
     */
    public static function defects(): array
    {
        $bank = static fn (MirroredBooks $books): object => $books->account('asset_cash', 'Fixture bank');
        $accrual = static fn (MirroredBooks $books): object => $books->account('liability_current', 'Fixture accrual');
        $named = static function (MirroredBooks $books, object $account, string $role): object {
            AccountRoles::assign($books->company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $role);

            return $account;
        };

        return [
            'entries_balance' => static fn (MirroredBooks $books) => $books->entry('OFF/1', '2026-03-10', [[$bank($books), '10.000', '0'], [$accrual($books), '0', '9.000']]),
            'reconciliation_consistency' => static fn (MirroredBooks $books) => $books->entry('REC/1', '2026-03-10', [
                [$books->account('asset_receivable', 'Fixture customers'), '10.000', '0', ['reconciled' => true, 'amount_residual' => '4.000']], [$accrual($books), '0', '10.000'],
            ]),
            'invoice_tax_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000', 'amount_tax' => '9.000']),
            'tax_settings_agreement' => static function (MirroredBooks $books): void {
                $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000']);
                CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(['company_id' => $books->company->id], ['registration_state' => CompanyTaxSetting::NOT_REGISTERED]);
            },
            'exchange_rates_present' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['currency_code' => 'EUR', 'rate' => '0.3']),
            'posting_dates' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-07-30'),
            'unposted_documents' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['state' => 'draft']),
            'document_totals_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['amount_total' => '170.000']),
            'payment_status_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']),
            'credit_note_origins' => static fn (MirroredBooks $books) => $books->creditNote('RINV/1', '2026-03-10'),
            'document_references' => static fn (MirroredBooks $books) => $books->bill('BILL/1', '2026-03-10', ['ref' => null]),
            'document_numbering' => static function (MirroredBooks $books): void {
                foreach (['00001', '00002', '00005'] as $number) {
                    $books->invoice('INV/2026/'.$number, '2026-03-10');
                }
            },
            'possible_duplicates' => static function (MirroredBooks $books): void {
                $supplier = $books->partner('Fixture Supplier');
                $books->bill('BILL/1', '2026-03-10', ['partner' => $supplier, 'ref' => 'S-1']);
                $books->bill('BILL/2', '2026-03-11', ['partner' => $supplier, 'ref' => 'S-1']);
            },
            'unmatched_payments' => static fn (MirroredBooks $books) => $books->payment('PAY/1', '2026-03-10', '10.000'),
            'unreconciled_items' => static function (MirroredBooks $books) use ($bank): void {
                $clearing = $books->account('asset_current', 'Fixture outstanding receipts');
                DB::table('accounting_accounts')->where('id', $clearing->id)->update(['reconcile' => true]);
                $books->entry('BNK/1', '2026-03-10', [[$clearing, '10.000', '0', ['amount_residual' => '10.000']], [$bank($books), '0', '10.000']], ['journal' => 'bank']);
            },
            'invoiced_beyond_ordered' => static fn (MirroredBooks $books) => $books->order('SO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]),
            'delivered_not_invoiced' => static fn (MirroredBooks $books) => $books->order('SO/1', '2026-03-10', [['ordered' => '2', 'moved' => '2']], ['invoice_status' => 'to invoice', 'delivery_status' => 'full']),
            'invoiced_not_delivered' => static function (MirroredBooks $books): void {
                $goods = $books->product('Fixture goods');
                $books->order('SO/1', '2026-03-10', [['ordered' => '2', 'invoiced' => '2', 'product' => $goods]]);
                $books->order('SO/2', '2026-03-10', [['ordered' => '2', 'moved' => '2', 'invoiced' => '2', 'product' => $goods]]);
            },
            'purchase_agreement' => static fn (MirroredBooks $books) => $books->purchase('PO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]),
            'received_not_billed' => static fn (MirroredBooks $books) => $books->purchase('PO/1', '2026-03-10', [['ordered' => '2', 'moved' => '2']], ['invoice_status' => 'to invoice', 'receipt_status' => 'full']),
            'unclassified_expenses' => static fn (MirroredBooks $books) => $books->bill('BILL/1', '2026-03-10'),
            'expenses_without_a_kind' => static function (MirroredBooks $books): void {
                $books->bill('BILL/1', '2026-03-10', ['account' => $services = $books->account('expense', 'Fixture services')]);
                DB::table('accounting_accounts')->where('id', $services->id)->update(['account_type' => null]);
                DB::table('accounting_entry_lines')->where('accounting_account_id', $services->id)->update(['account_type' => null]);
            },
            'ledger_revenue_agreement' => static function (MirroredBooks $books) use ($bank): void {
                $books->invoice('INV/1', '2026-03-10');
                $books->entry('MISC/1', '2026-03-10', [[$bank($books), '70.000', '0'], [$books->account('income', 'Fixture sales'), '0', '70.000']]);
            },
            'period_cutoff' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-31', ['date' => '2026-04-01']),
            'unusual_entries' => static fn (MirroredBooks $books) => $books->entry('SAL/1', '2026-03-10', [[$bank($books), '70.000', '0'], [$books->account('income', 'Fixture sales'), '0', '70.000']], ['journal' => 'sale']),
            'unusual_account_totals' => static function (MirroredBooks $books) use ($bank): void {
                foreach (range(1, 13) as $back) {
                    $amount = $back === 3 ? '900.000' : (string) (100 + $back % 3);
                    $books->entry('T/'.$back, CarbonImmutable::parse('2026-07-10')->subMonthsNoOverflow($back)->toDateString(), [
                        [$books->account('expense', 'Fixture travel'), $amount, '0'], [$bank($books), '0', $amount],
                    ]);
                }
            },
            'owner_movements' => static fn (MirroredBooks $books) => $books->entry('CAP/1', '2026-03-10', [
                [$bank($books), '1000.000', '0'], [$named($books, $books->account('equity', 'Fixture capital'), AccountRoles::OWNER_CAPITAL), '0', '1000.000'],
            ]),
            'loans_and_distributions' => static fn (MirroredBooks $books) => $books->entry('LOAN/1', '2026-03-10', [
                [$bank($books), '1000.000', '0'], [$named($books, $books->account('liability_non_current', 'Fixture loan'), AccountRoles::LOAN_RECEIVED), '0', '1000.000'],
            ]),
            'deferred_revenue' => static fn (MirroredBooks $books) => $books->entry('DEF/1', '2026-01-10', [
                [$bank($books), '900.000', '0'], [$named($books, $books->account('liability_current', 'Fixture deferred'), AccountRoles::DEFERRED_REVENUE), '0', '900.000'],
            ]),
            'fixed_assets' => static fn (MirroredBooks $books) => $books->entry('AST/1', '2026-03-10', [[$books->account('asset_fixed', 'Fixture machines'), '800.000', '0'], [$bank($books), '0', '800.000']]),
            'stock_against_books' => static function (MirroredBooks $books) use ($named, $accrual): void {
                $books->stock('10', '400.000');
                $books->entry('STK/1', '2026-03-10', [[$named($books, $books->account('asset_current', 'Fixture stock'), AccountRoles::STOCK_VALUATION), '500.000', '0'], [$accrual($books), '0', '500.000']]);
            },
            'tax_collected_and_paid' => static function (MirroredBooks $books): void {
                $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000']);
                $books->bill('BILL/1', '2026-03-10', ['account' => $books->account('liability_current', 'Fixture tax account')]);
            },
            'deduction_candidates' => static function (MirroredBooks $books): void {
                $rent = $books->account('expense', 'Fixture rent');
                ExpenseClassification::assign($books->company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($rent->id), ExpenseCategory::RENT);
                $books->bill('BILL/1', '2026-03-10', ['account' => $rent]);
            },
            'cross_border_treatment' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', [
                'partner' => $books->partner('Fixture Omani', ['country_code' => 'OM']), 'tax' => '5.000',
                'tax_odoo_id' => $books->tax('Fixture home 5', (string) $books->company->country_code),
            ]),
            'foreign_exchange' => static function (MirroredBooks $books): void {
                $books->rate('USD', '2026-03-01', '4.00');
                $books->invoice('INV/1', '2026-03-10', ['currency_code' => 'USD', 'rate' => '0.35']);
            },
            'related_party_transactions' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['partner' => $books->partner('Fixture Holding', ['odoo_id' => 4444 + ($books->company->sequence === 1 ? 0 : 1)])]),
            'subscription_revenue' => static fn (MirroredBooks $books) => $books->subscription('SUB/1', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000']]),
            'bank_statement_agreement' => static fn (MirroredBooks $books) => $books->read('bank_statements', 'bank_statement_lines')
                ->statement($books->bankJournal('BNK1'), '0', [['2026-03-10', '10.000', ['is_reconciled' => false, 'amount_residual' => '-10.000']]]),
            'evidence_coverage' => static function (MirroredBooks $books): void {
                $books->bill('BILL/1', '2026-03-10');
                $books->readPapers();
            },
            // The register the test hands this check keeps a file of it for the company's own country alone.
            'sold_without_a_product_file' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', [
                'partner' => $books->partner('Fixture customer abroad', ['country_code' => 'AE']),
                'product' => $books->product('Fixture serum', odooId: self::PRODUCT_ON_FILE),
            ]),
        ];
    }
}

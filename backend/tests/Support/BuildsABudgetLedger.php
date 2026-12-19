<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\RevenueCategory;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\ExpenseAccountCategory;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\RevenueAccountCategory;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Nine months of a small company's spending and invoicing, for the V3 §37 budget tests.
 *
 * The clock is frozen at **17 September 2026**, which is what makes this fixture worth having: it
 * puts one period still running, eight finished, and 260 of the year's 365 days behind it, so the
 * in-flight arithmetic — run-rate expectation, consumption against a part-elapsed month, the
 * year-end projection — is exercised by ordinary tests rather than by contrived dates.
 *
 * First Company, every figure in dinars so nothing is converted:
 *
 * ```
 *                        Jan–Aug (each)   September   nine months
 *   6100 Rent                1,000.000     1,000.000     9,000.000   rent
 *   6300 Salaries            3,000.000     3,000.000    27,000.000   payroll
 *   6400 Marketing             500.000       900.000     4,900.000   selling_and_marketing
 *                        ─────────────  ────────────  ────────────
 *   Operating expenses       4,500.000     4,900.000    40,900.000
 *
 *   Invoiced (customers)    20,000.000    11,000.000   171,000.000
 *   4000 Product sales      20,000.000    11,000.000   171,000.000   posted to the ledger
 * ```
 *
 * The income account carries the same figures as the invoicing, because that is what a customer
 * invoice does to a ledger. It is left UNCLASSIFIED by this fixture, so a test of a revenue-category
 * budget has to classify it first and a test of the unclassified default does not have to undo
 * anything. Nine months of ledger revenue is 171,000 and September's is 11,000, the same two numbers
 * the invoiced figures use, which keeps the arithmetic in these tests checkable by hand.
 *
 * September's marketing is deliberately 900 rather than 500: a 1,000-a-month marketing budget is
 * then 90% consumed with 17 of 30 days gone, which is both over an even run-rate and under its own
 * limit — the one state an "overspending alert" exists to catch, and the state a test of a finished
 * month cannot reach.
 *
 * September's invoicing is deliberately 11,000 rather than 20,000, so a 20,000-a-month revenue
 * budget is 55% achieved with 57% of the month gone: behind, but not by the ten points that make it
 * "at risk". A test wanting the at-risk state reduces the figure itself and says so.
 *
 * Second Company has one posting of its own, which no test about First Company may ever see.
 */
trait BuildsABudgetLedger
{
    protected int $connectionId;

    protected int $companyId;

    protected int $secondCompanyId;

    protected AccountingAccount $rentAccount;

    protected AccountingAccount $salariesAccount;

    protected AccountingAccount $marketingAccount;

    /** 4000 Product sales. Deliberately left unclassified: see the note above. */
    protected AccountingAccount $salesAccount;

    /** 17 September 2026, Kuwait: 17 of September's 30 days, 260 of the year's 365. */
    protected function seedBudgetLedger(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-17 09:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();

        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;

        $this->rentAccount = $this->budgetAccount(7100, '6100', 'Rent', 'expense');
        $this->salariesAccount = $this->budgetAccount(7300, '6300', 'Salaries', 'expense');
        $this->marketingAccount = $this->budgetAccount(7400, '6400', 'Marketing', 'expense');
        $this->salesAccount = $this->budgetAccount(6000, '4000', 'Product sales', 'income');

        $this->classify($this->rentAccount, ExpenseCategory::RENT);
        $this->classify($this->salariesAccount, ExpenseCategory::PAYROLL);
        $this->classify($this->marketingAccount, ExpenseCategory::SELLING_AND_MARKETING);

        $odooId = 90000;

        foreach (range(1, 9) as $month) {
            $date = sprintf('2026-%02d-10', $month);

            $this->expense($odooId++, $date, $this->rentAccount, '1000.000');
            $this->expense($odooId++, $date, $this->salariesAccount, '3000.000');
            $this->expense($odooId++, $date, $this->marketingAccount, $month === 9 ? '900.000' : '500.000');

            $this->customerInvoice($odooId++, $date, $month === 9 ? '11000.000' : '20000.000');
            $this->revenue($odooId++, $date, $this->salesAccount, $month === 9 ? '11000.000' : '20000.000');
        }

        // Second Company's own spending. Present so that every isolation assertion in the suite is
        // asserting the absence of something that exists.
        $otherRent = $this->budgetAccount(7101, '6100', 'Rent', 'expense', $this->secondCompanyId);
        $this->expense(95001, '2026-09-10', $otherRent, '8000.000', $this->secondCompanyId);
        $this->customerInvoice(95002, '2026-09-10', '50000.000', $this->secondCompanyId);

        $otherSales = $this->budgetAccount(6001, '4000', 'Product sales', 'income', $this->secondCompanyId);
        $this->revenue(95003, '2026-09-10', $otherSales, '50000.000', $this->secondCompanyId);
    }

    protected function budgetAccount(
        int $odooId,
        string $code,
        string $name,
        string $type,
        ?int $companyId = null,
    ): AccountingAccount {
        return AccountingAccount::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'internal_group' => str_starts_with($type, 'income') ? 'income' : 'expense',
            'reconcile' => false,
            'deprecated' => false,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }

    /** Premier's own classification of one of the owner's accounts. Never sent to Odoo. */
    protected function classify(AccountingAccount $account, string $category): void
    {
        ExpenseAccountCategory::query()->create([
            'company_id' => $account->company_id,
            'accounting_account_id' => $account->id,
            'category' => $category,
            'source' => 'manual',
        ]);
    }

    /** The same, on the income side. `$category` is a {@see RevenueCategory} key. */
    protected function classifyRevenue(AccountingAccount $account, string $category): void
    {
        RevenueAccountCategory::query()->create([
            'company_id' => $account->company_id,
            'accounting_account_id' => $account->id,
            'category' => $category,
            'source' => 'manual',
        ]);
    }

    protected function expense(
        int $odooId,
        string $date,
        AccountingAccount $account,
        string $debit,
        ?int $companyId = null,
    ): void {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'move_odoo_id' => $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => $account->internal_group,
            'journal_type' => 'general',
            'date' => $date,
            'name' => $account->name,
            'debit' => $debit,
            'credit' => '0',
            'balance' => (string) BigDecimal::of($debit)->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }

    /**
     * Revenue as the ledger records it: a credit on an income account.
     *
     * `credit - debit` is what `FinanceMetrics::ledgerRevenue()` and `FactSource::INCOME_LINES` both
     * read, so a credit of 20,000 is 20,000 of revenue and the sign never has to be remembered
     * anywhere else.
     */
    protected function revenue(
        int $odooId,
        string $date,
        AccountingAccount $account,
        string $credit,
        ?int $companyId = null,
    ): void {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'move_odoo_id' => $odooId,
            'move_name' => 'INV/'.$odooId,
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => $account->internal_group,
            'journal_type' => 'sale',
            'date' => $date,
            'name' => $account->name,
            'debit' => '0',
            'credit' => $credit,
            'balance' => (string) BigDecimal::of($credit)->negated()->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }

    protected function customerInvoice(int $odooId, string $date, string $net, ?int $companyId = null): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'name' => 'INV/'.$odooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => $date,
            'date' => $date,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'amount_residual' => $net,
            'amount_untaxed_signed' => $net,
            'amount_total_signed' => $net,
            'amount_residual_signed' => $net,
            'synced_at' => now(),
        ]);
    }

    /**
     * One confirmed order line for a product in the given Odoo product category.
     *
     * For the budget scopes that are measured through the BI engine rather than the ledger: the
     * engine reaches the category through `products.category_odoo_id`, so the line needs a real
     * product row behind it.
     */
    protected function sellInCategory(int $categoryOdooId, string $net, string $date = '2026-09-15'): void
    {
        static $sequence = 7700;
        $sequence++;

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'name' => 'Product '.$sequence,
            'default_code' => 'SKU-'.$sequence,
            'category_odoo_id' => $categoryOdooId,
            'product_type' => 'consu',
            'active' => true,
            'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'name' => 'SO/'.$sequence,
            'partner_odoo_id' => 500,
            'commercial_partner_odoo_id' => 500,
            'partner_name' => 'A Customer',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => $net,
            'amount_total_company' => $net,
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $sequence,
            'name' => 'A line',
            'product_uom_qty' => '1',
            'price_unit' => $net,
            'price_subtotal' => $net,
            'price_total' => $net,
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'order_date' => $date.' 09:00:00',
        ]);
    }
}

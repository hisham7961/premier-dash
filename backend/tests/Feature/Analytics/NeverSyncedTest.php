<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\CustomerMetrics;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\ProductMetrics;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\SalesTarget;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * An absence is not a zero, and the two must never print the same.
 *
 * There are exactly two reasons a figure can come out empty, and the owner has to be
 * able to tell them apart from the screen alone:
 *
 *   - Nothing was posted in the period. That is a measurement. A business that invoiced
 *     nothing in a week invoiced nothing, and 0.000 KWD is the truthful answer.
 *   - The mirror has never been read from Odoo. That is not a measurement at all, and 0.000
 *     next to a currency code is an invented claim: no cash, nothing owed, nothing owing.
 *
 * The synchronisation checkpoint is the only thing that separates them, which is why it, and
 * not the row count alone, decides.
 */
final class NeverSyncedTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private FinanceMetrics $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $this->finance = app(FinanceMetrics::class);
    }

    // ─── An empty mirror with no checkpoint ───────────────────────────────────────────────

    #[Test]
    public function every_ledger_figure_says_never_synced_rather_than_zero(): void
    {
        self::assertSame(0, AccountingEntryLine::withoutGlobalScopes()->count());
        self::assertSame(0, SyncCheckpoint::query()->count());

        foreach ([
            'ledger_revenue' => $this->finance->ledgerRevenue($this->context),
            'cost_of_sales' => $this->finance->costOfSales($this->context),
            'operating_expenses' => $this->finance->operatingExpenses($this->context),
            'collections' => $this->finance->collections($this->context),
            'receivables' => $this->finance->receivablesAsOf($this->context),
            'payables' => $this->finance->payablesAsOf($this->context),
            'cash_position' => $this->finance->cashPosition($this->context),
        ] as $name => $metric) {
            self::assertFalse($metric->isAvailable(), "{$name} reported a figure over an empty mirror");
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $name);
            self::assertNull($metric->jsonSerialize()['value'], $name);
        }
    }

    #[Test]
    public function the_reason_is_carried_in_both_languages(): void
    {
        $payload = $this->finance->cashPosition($this->context)->jsonSerialize();

        self::assertSame('never_synced', $payload['reason']);
        self::assertSame('This data has not been synchronised from Odoo yet.', $payload['detail']);
        self::assertSame('لم تتم مزامنة هذه البيانات من أودو بعد.', $payload['detail_ar']);
    }

    #[Test]
    public function the_invoice_figures_answer_for_their_own_mirror(): void
    {
        self::assertSame(0, Invoice::withoutGlobalScopes()->count());

        foreach ([
            'net_invoiced_sales' => $this->finance->netInvoicedSales($this->context),
            'credit_notes' => $this->finance->creditNotes($this->context),
        ] as $name => $metric) {
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $name);
        }
    }

    #[Test]
    public function no_ageing_bucket_and_no_total_is_drawn_as_a_zero(): void
    {
        $ageing = $this->finance->receivablesAgeing($this->context);

        self::assertSame(
            ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus', 'total'],
            array_keys($ageing),
        );

        foreach ($ageing as $key => $metric) {
            self::assertFalse($metric->isAvailable(), "the {$key} bucket reported a figure");
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $key);
        }
    }

    #[Test]
    public function profit_does_not_claim_a_cost_basis_it_never_looked_for(): void
    {
        // With nothing read at all, "no product cost is recorded" would be a statement about
        // the chart of accounts. Nobody has read the chart of accounts.
        $cost = $this->finance->costOfSales($this->context);

        self::assertSame(Unavailable::NEVER_SYNCED, $cost->reason);
        self::assertNotSame(Unavailable::NO_COST_BASIS, $cost->reason);

        // And the figures built on it inherit the honest reason rather than inventing one.
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->grossProfit($this->context)->reason);
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->netProfit($this->context)->reason);
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->grossMarginPercent($this->context)->reason);
    }

    #[Test]
    public function orders_customers_and_stock_say_never_synced_rather_than_zero(): void
    {
        self::assertSame(0, SyncCheckpoint::query()->count());

        foreach ($this->overOrdersAndStock($this->context) as $name => $metric) {
            self::assertFalse($metric->isAvailable(), "{$name} reported a figure over an empty mirror");
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $name);
        }

        self::assertSame([], app(SalesMetrics::class)->trend($this->context)['points'], 'a line of zeros is a statement too');
    }

    #[Test]
    public function orders_customers_and_stock_that_were_read_and_hold_nothing_are_a_real_zero(): void
    {
        foreach (['sales_orders' => 'sale.order', 'sales_order_lines' => 'sale.order.line', 'quants' => 'stock.quant'] as $step => $model) {
            $this->checkpoint($step, $model);
        }

        $figures = $this->overOrdersAndStock($this->context);
        // An average of no orders is no figure, and neither is the value of stock nobody valued.
        unset($figures['average_order_value'], $figures['stock_value'], $figures['estimated_stock_value']);

        foreach ($figures as $name => $metric) {
            self::assertSame('ok', $metric->state, "{$name} withheld a zero it had actually measured");
            self::assertStringStartsWith('0', (string) $metric->decimal(), $name);
        }
    }

    /** What comes with an Odoo app of its own is not missing from an account that has no such app. */
    #[Test]
    public function an_account_without_the_sales_app_has_no_orders_and_nothing_is_missing(): void
    {
        SyncJob::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'mode' => 'incremental',
            'status' => 'skipped',
            'batch_id' => (string) Str::uuid(),
        ]);

        self::assertSame('ok', app(SalesMetrics::class)->confirmedOrderValue($this->context)->state);
        // The books are no app somebody does without.
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->ledgerRevenue($this->context)->reason);
    }

    // ─── A real, verified zero ────────────────────────────────────────────────────────────

    #[Test]
    public function a_synchronised_ledger_with_nothing_posted_is_a_real_zero(): void
    {
        $this->checkpoint('ledger_lines', 'account.move.line');
        $this->checkpoint('invoices', 'account.move');

        self::assertSame(0, AccountingEntryLine::withoutGlobalScopes()->count());

        $cash = $this->finance->cashPosition($this->context);
        $receivables = $this->finance->receivablesAsOf($this->context);
        $revenue = $this->finance->ledgerRevenue($this->context);
        $invoiced = $this->finance->netInvoicedSales($this->context);

        foreach (['cash' => $cash, 'receivables' => $receivables, 'revenue' => $revenue, 'invoiced' => $invoiced] as $name => $metric) {
            self::assertSame('ok', $metric->state, "{$name} withheld a zero it had actually measured");
            self::assertSame('0.000', $metric->money()?->toResponseString(), $name);
        }

        // The ageing table is a measured zero too, not six absences.
        $ageing = $this->finance->receivablesAgeing($this->context);

        self::assertSame('ok', $ageing['total']->state);
        self::assertSame('0.000', $ageing['total']->money()?->toResponseString());
    }

    #[Test]
    public function rows_in_the_mirror_are_proof_enough_without_a_checkpoint(): void
    {
        // A checkpoint can be pruned, or a mirror restored from a dump. Rows that are plainly
        // there did not arrive by themselves, so the figure over them is real.
        $this->ledgerLine('asset_receivable', '400', '0');

        $receivables = $this->finance->receivablesAsOf($this->context);

        self::assertSame('ok', $receivables->state);
        self::assertSame('400.000', $receivables->money()?->toResponseString());
    }

    #[Test]
    public function a_checkpoint_that_has_never_succeeded_is_not_a_synchronisation(): void
    {
        // The row exists because the step has been attempted. It has never finished, so there
        // is still nothing behind the figure.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'last_success_at' => null,
            'last_attempt_at' => CarbonImmutable::now(),
            'consecutive_failures' => 1,
        ]);

        self::assertSame(
            Unavailable::NEVER_SYNCED,
            $this->finance->cashPosition($this->context)->reason,
        );
    }

    #[Test]
    public function a_company_out_of_scope_does_not_vouch_for_this_one(): void
    {
        // Checkpoints that carry a company answer only for that company. One that carries
        // none is connection-wide and answers for all of them, which is how the sync writes
        // nearly every step.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'company_id' => $this->otherCompanyId(),
            'last_success_at' => CarbonImmutable::now()->subMinutes(5),
        ]);

        self::assertSame(
            Unavailable::NEVER_SYNCED,
            $this->finance->cashPosition($this->context)->reason,
        );

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move',
            'step_key' => 'ledger_lines',
            'company_id' => $this->companyId,
            'last_success_at' => CarbonImmutable::now()->subMinutes(5),
        ]);

        self::assertSame('ok', app(FinanceMetrics::class)->cashPosition($this->context)->state);
    }

    // ─── Two Odoo accounts, one of them never read ────────────────────────────────────────

    /** The rows of a first reading arrive over an hour or more, and until it ends a sum over them is too small. */
    #[Test]
    public function a_first_reading_that_has_not_ended_makes_an_estimate_of_what_has_arrived(): void
    {
        $this->ledgerLine('asset_receivable', '400', '0');
        $this->checkpoint('ledger_lines', 'account.move.line');
        SyncCheckpoint::query()->update(['last_success_at' => null]);

        $figure = app(FinanceMetrics::class)->receivablesAsOf($this->context);
        self::assertTrue($figure->isEstimated());
        self::assertSame('400.000', $figure->money()?->toResponseString());
        self::assertStringContainsString('only what has arrived so far is counted', (string) $figure->basisIn('en'));
        self::assertStringContainsString('لا يُحتسب إلا ما وصل منها حتى الآن', (string) $figure->basisIn('ar'));

        SyncCheckpoint::query()->update(['last_success_at' => CarbonImmutable::now()]);
        self::assertSame('ok', app(FinanceMetrics::class)->receivablesAsOf($this->context)->state);
    }

    #[Test]
    public function over_two_accounts_a_figure_says_that_the_books_of_one_are_missing(): void
    {
        $both = $this->besideASecondAccount();
        $this->checkpoint('ledger_lines', 'account.move.line');
        $this->checkpoint('invoices', 'account.move');
        $this->ledgerLine('asset_receivable', '400', '0');

        $figures = [
            'net_invoiced_sales' => $this->finance->netInvoicedSales($both),
            'credit_notes' => $this->finance->creditNotes($both),
            'ledger_revenue' => $this->finance->ledgerRevenue($both),
            'operating_expenses' => $this->finance->operatingExpenses($both),
            'collections' => $this->finance->collections($both),
            'receivables' => $this->finance->receivablesAsOf($both),
            'payables' => $this->finance->payablesAsOf($both),
            'cash_position' => $this->finance->cashPosition($both),
            ...$this->finance->receivablesAgeing($both),
        ];

        foreach (['sales_orders' => 'sale.order', 'sales_order_lines' => 'sale.order.line', 'quants' => 'stock.quant'] as $step => $model) {
            $this->checkpoint($step, $model);
        }

        $others = $this->overOrdersAndStock($both);
        unset($others['average_order_value'], $others['stock_value'], $others['estimated_stock_value']);

        foreach ([...$figures, ...$others] as $name => $metric) {
            self::assertTrue($metric->isEstimated(), "{$name} counts as measured although one account was never read");
            self::assertStringContainsString('never been read', (string) $metric->basisIn('en'), $name);
            self::assertStringContainsString('لم تُقرأ منه قط', (string) $metric->basisIn('ar'), $name);
        }

        // What the other account holds is still said.
        self::assertSame('400.000', $figures['receivables']->money()?->toResponseString());

        // The company whose books were read has nothing missing.
        self::assertSame('ok', $this->finance->receivablesAsOf($this->context)->state);
    }

    #[Test]
    public function what_is_worked_out_from_such_a_figure_says_it_too(): void
    {
        $both = $this->besideASecondAccount();
        $this->checkpoint('ledger_lines', 'account.move.line');
        $this->checkpoint('invoices', 'account.move');
        $this->ledgerLine('income', '0', '1000');
        $this->ledgerLine('expense_direct_cost', '600', '0', 7002);
        // Both have a target, so what either sold counts towards it.
        foreach ($both->companyIds as $companyId) {
            SalesTarget::query()->create([
                'company_id' => $companyId,
                'period_type' => 'month',
                'period_start' => '2026-06-01',
                'period_end' => '2026-06-30',
                'metric' => 'net_invoiced_sales',
                'target_amount' => '5000.000',
                'currency_code' => 'KWD',
            ]);
        }

        // Towards their targets nothing is said of both together, because amounts of two accounts are not
        // added, and of the one that was never read nothing is said either.
        self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, app(TargetMetrics::class)->progress($both)['achieved']->reason);
        $unread = array_values(array_diff($both->companyIds, [$this->companyId]));
        $towards = app(TargetMetrics::class)->progress(MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything($unread), $unread), $this->context->range, 'KWD',
        ));
        foreach (['achieved', 'remaining', 'percent', 'pace'] as $name) {
            self::assertSame(Unavailable::NEVER_SYNCED, $towards[$name]->reason, $name);
        }

        foreach ([
            'gross_profit' => $this->finance->grossProfit($both),
            'gross_margin_percent' => $this->finance->grossMarginPercent($both),
            'net_profit' => $this->finance->netProfit($both),
        ] as $name => $metric) {
            self::assertTrue($metric->isEstimated(), "{$name} is surer than what it was worked out from");
            self::assertStringContainsString('never been read', (string) $metric->basisIn('en'), $name);
        }

        self::assertSame('400.000', $this->finance->grossProfit($both)->money()?->toResponseString());
        self::assertSame('ok', $towards['target']->state, 'the target is a record of this platform');
    }

    #[Test]
    public function two_accounts_are_absent_where_neither_was_read_and_measured_where_both_were(): void
    {
        $both = $this->besideASecondAccount();

        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->receivablesAsOf($both)->reason);

        foreach (OdooConnection::query()->pluck('id') as $account) {
            $this->checkpoint('ledger_lines', 'account.move.line', (int) $account);
        }

        self::assertSame('ok', app(FinanceMetrics::class)->receivablesAsOf($both)->state);
    }

    // ─── The envelope one layer up ────────────────────────────────────────────────────────

    #[Test]
    public function a_step_with_no_checkpoint_row_is_not_reported_as_fresh(): void
    {
        // One dataset is current. Every other step the platform syncs has never run, and the
        // old code asked the question only of the row that existed, so the whole response
        // called itself fresh.
        $this->checkpoint('ledger_lines', 'account.move.line');

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::NEVER_SYNCED, $freshness->state);
        self::assertContains('invoices', $freshness->neverSyncedModels);
        self::assertNotContains('ledger_lines', $freshness->neverSyncedModels);
        self::assertSame([], $freshness->staleModels);
        self::assertContains('invoices', $freshness->jsonSerialize()['never_synced_models']);
    }

    #[Test]
    public function a_step_whose_odoo_model_is_absent_is_not_counted_against_freshness(): void
    {
        // An uninstalled module is a feature that is off, not a figure that is missing. The
        // runner records a skipped job for it and writes no checkpoint.
        foreach (['invoices', 'ledger_lines'] as $key) {
            $this->checkpoint($key, 'account.move');
        }

        $outstanding = Freshness::overall($this->connection(), app(OdooProvider::class))->neverSyncedModels;

        self::assertContains('lots', $outstanding);

        foreach ($outstanding as $key) {
            SyncJob::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'model' => 'stock.lot',
                'step_key' => $key,
                'mode' => 'incremental',
                'status' => 'skipped',
                'batch_id' => (string) Str::uuid(),
            ]);
        }

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame([], $freshness->neverSyncedModels);
        self::assertSame(Freshness::FRESH, $freshness->state);
    }

    #[Test]
    public function nothing_at_all_reads_as_never_synced_not_as_an_empty_list(): void
    {
        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::NEVER_SYNCED, $freshness->state);
        self::assertContains('ledger_lines', $freshness->neverSyncedModels);
        self::assertNull($freshness->dataAsOf);
    }

    #[Test]
    public function has_ever_synced_answers_for_the_step_it_is_asked_about(): void
    {
        $this->checkpoint('invoices', 'account.move');

        self::assertTrue(Freshness::hasEverSynced(['invoices'], [$this->companyId]));
        self::assertFalse(Freshness::hasEverSynced(['ledger_lines'], [$this->companyId]));
        self::assertFalse(Freshness::hasEverSynced([], [$this->companyId]));
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    /** @return array<string, Metric> what the pages about sales, customers and stock begin with */
    private function overOrdersAndStock(MetricContext $context): array
    {
        $sales = app(SalesMetrics::class);
        $stock = app(InventoryMetrics::class);
        $customers = app(CustomerMetrics::class);

        return [
            'confirmed_orders' => $sales->confirmedOrderValue($context),
            ...$sales->confirmedOrderValueBoth($context),
            'order_count' => $sales->confirmedOrderCount($context),
            'average_order_value' => $sales->averageOrderValue($context),
            'open_quotations' => $sales->openQuotationValue($context),
            'trend' => $sales->trend($context)['total'],
            'active_customers' => $customers->activeCustomerCount($context),
            ...$customers->newVersusReturning($context),
            'units_sold' => app(ProductMetrics::class)->unitsSold($context),
            'quantity_on_hand' => $stock->quantityOnHand($context),
            'stock_value' => $stock->stockValue($context),
            'estimated_stock_value' => $stock->estimatedStockValue($context),
            'products_in_stock' => $stock->productsInStock($context),
        ];
    }

    private function connection(): OdooConnection
    {
        return OdooConnection::query()->findOrFail($this->connectionId);
    }

    private function otherCompanyId(): int
    {
        return (int) Company::query()
            ->where('id', '!=', $this->companyId)
            ->firstOrFail()->id;
    }

    /** The company of these tests together with one of a second Odoo account, which nobody has read. */
    private function besideASecondAccount(): MetricContext
    {
        $account = OdooConnection::query()->create([
            ...$this->connection()->only(['provider', 'is_active', 'timeout_seconds', 'max_concurrency', 'max_retries', 'page_size']),
            'name' => 'Second account',
            'base_url' => 'https://second-account.odoo.com',
        ]);

        $company = Company::query()->create([
            'odoo_connection_id' => $account->id,
            'odoo_id' => 1,
            'name' => 'Beta First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
        ]);

        $companies = [$this->companyId, $company->id];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything($companies), $companies),
            $this->context->range,
            'KWD',
        );
    }

    private function checkpoint(string $stepKey, string $model, ?int $account = null): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $account ?? $this->connectionId,
            'model' => $model,
            'step_key' => $stepKey,
            'last_success_at' => CarbonImmutable::now()->subMinutes(2),
            'last_attempt_at' => CarbonImmutable::now()->subMinutes(2),
            'consecutive_failures' => 0,
        ]);
    }

    private function ledgerLine(string $accountType, string $debit, string $credit, int $number = 7001): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $number,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$number,
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $number * 100 + 1,
            'company_id' => $this->companyId,
            'move_odoo_id' => $number,
            'accounting_entry_id' => $entry->id,
            'move_name' => $entry->name,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_code' => 'AR',
            'account_type' => $accountType,
            'internal_group' => ['inc' => 'income', 'exp' => 'expense'][substr($accountType, 0, 3)] ?? 'asset',
            'journal_type' => 'general',
            'date' => $date->toDateString(),
            'name' => 'a receivable',
            'debit' => $debit,
            'credit' => $credit,
            'balance' => Ledger::balance($debit, $credit),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => $debit,
            'reconciled' => false,
        ]);
    }
}

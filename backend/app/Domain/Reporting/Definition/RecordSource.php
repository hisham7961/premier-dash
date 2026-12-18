<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Tax\TaxConsistency;
use App\Domain\Tax\TaxRate;
use App\Models\AccountingEntryLine;
use App\Models\AiBenchmarkCase;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTax;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReconciliationCheck;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\SyncCompletenessCheck;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * The rows behind a record report, as a query rather than as a list.
 *
 * Both readers of a record report want the same rows in the same order: the screen, which
 * shows twenty-five of them and lets you sort the whole set; and the export, which walks
 * every one of them without holding them in memory. Returning a *builder* is what lets both
 * have it. Returning rows would have meant one path for the screen and another for the file,
 * and the brief is explicit that the file must correspond exactly to the view it was asked
 * for.
 *
 * Sorting is declared per report and applied to the query, never to the page. Sorting the
 * twenty-five rows already fetched is the defect that makes a "top customers by balance"
 * table show the top of page one.
 */
final class RecordSource
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly KpiService $kpis,
        private readonly EngineRows $engines,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     query: ?Builder,
     *     map: Closure,
     *     rows: ?Closure,
     *     sorts: array<string, string|Expression>,
     *     default_sort: ?string,
     *     default_direction: string,
     *     key: string
     * }
     */
    public function for(ReportDefinition $report, array $filters, User $user): array
    {
        return match ($report->id) {
            'sales_orders' => $this->salesOrders($filters),
            'invoices' => $this->invoices($filters),
            'receivables_ageing' => $this->receivablesAgeing($filters),
            'inventory_balances' => $this->inventoryBalances($filters),
            'products' => $this->products($filters),
            'payments' => $this->payments($filters),
            'purchase_orders' => $this->purchaseOrders($filters),
            'deliveries' => $this->deliveries($filters),
            'expiring_lots' => $this->expiringLots($filters),
            'financial_summary' => $this->financialSummary($filters),
            'untaxed_sales' => $this->untaxedSales($filters),
            'tax_documents' => $this->taxDocuments($filters),
            'tax_reconciliation' => $this->taxReconciliation($filters),
            'tax_settings_review' => $this->taxSettingsReview($filters),

            /*
             * §47's families whose figures are not rows of the mirror: an engine's answer, or
             * this platform's own record of a pass it ran. `EngineRows` holds them, so that the
             * mirror queries above stay queries and nothing here grows a second way to compute
             * a figure.
             */
            'subscription_renewals' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->subscriptionRenewals($filters),
            ),
            'subscription_movement' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->subscriptionMovement($filters),
            ),
            'subscription_retention' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->subscriptionRetention(),
            ),
            'budget_variance' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->budgetVariance($filters, $user),
            ),
            'data_quality' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->dataQuality($user),
            ),
            'abc_analysis' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->abcAnalysis($filters, $user),
            ),
            'smart_reorder' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->smartReorder($filters),
            ),
            'demand_forecast' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->demandForecast($filters, $user),
            ),
            'cash_flow_forecast' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->cashFlowForecast($filters),
            ),
            'scenario_comparison' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->engines->scenarioComparison($filters, $user),
            ),

            'sync_completeness' => $this->shape(
                $this->engines->syncCompleteness(),
                static fn (SyncCompletenessCheck $c): array => [
                    'id' => $c->id,
                    'checked_at' => $c->checked_at?->toDateString(),
                    'company' => $c->company_name,
                    'model' => $c->model,
                    'status' => $c->status,
                    'source_count' => $c->source_count,
                    'local_count' => $c->local_count,
                    'missing_count' => $c->missing_count,
                    'unexpected_count' => $c->unexpected_count,
                    'note' => $c->note,
                ],
                [
                    'checked_at' => 'sync_completeness_checks.checked_at',
                    'model' => 'sync_completeness_checks.model',
                    'source_count' => 'sync_completeness_checks.source_count',
                    'local_count' => 'sync_completeness_checks.local_count',
                    'missing_count' => 'sync_completeness_checks.missing_count',
                    'unexpected_count' => 'sync_completeness_checks.unexpected_count',
                ],
                'checked_at',
                'desc',
                'sync_completeness_checks.id',
            ),
            'odoo_reconciliation' => $this->shape(
                $this->engines->reconciliation(),
                static fn (ReconciliationCheck $c): array => [
                    'id' => $c->id,
                    'checked_at' => $c->checked_at?->toDateString(),
                    'company' => $c->company_name,
                    'measure' => $c->measure,
                    'period' => trim(((string) $c->period_start).' – '.((string) $c->period_end), ' –'),
                    'status' => $c->status,
                    'source_value' => $c->source_value === null ? null : (string) $c->source_value,
                    'local_value' => $c->local_value === null ? null : (string) $c->local_value,
                    'difference' => $c->difference === null ? null : (string) $c->difference,
                    'currency' => $c->currency_code,
                    'source_records' => $c->source_records,
                    'local_records' => $c->local_records,
                    'note' => $c->note,
                ],
                [
                    'checked_at' => 'reconciliation_checks.checked_at',
                    'measure' => 'reconciliation_checks.measure',
                    'difference' => 'reconciliation_checks.difference',
                ],
                'checked_at',
                'desc',
                'reconciliation_checks.id',
            ),
            'ai_benchmark' => $this->shape(
                $this->engines->benchmarkCases(),
                static fn (AiBenchmarkCase $case): array => [
                    'id' => $case->id,
                    'ran_at' => $case->ran_at?->toDateString(),
                    'model' => $case->run?->model_identifier,
                    'category' => $case->category,
                    'case_id' => $case->case_id,
                    'state' => $case->state,
                    'expected_tool' => $case->expected_tool,
                    'chosen_tool' => $case->chosen_tool,
                    'figures_stated' => $case->figures_stated,
                    'figures_grounded' => $case->figures_grounded,
                    'latency_ms' => $case->latency_ms,
                    // Stored in millionths so a fraction of a fils is not rounded away on the
                    // way in; printed as the amount it is.
                    'cost' => $case->cost_micros === null
                        ? null
                        : (string) BigDecimal::of((string) $case->cost_micros)->dividedBy('1000000', 6),
                    'cost_currency' => $case->run?->currency,
                ],
                [
                    'ran_at' => 'ai_benchmark_cases.ran_at',
                    'category' => 'ai_benchmark_cases.category',
                    'latency_ms' => 'ai_benchmark_cases.latency_ms',
                ],
                'ran_at',
                'desc',
                'ai_benchmark_cases.id',
            ),

            default => throw new \InvalidArgumentException("Report '{$report->id}' is not a record report."),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{query: ?Builder, map: Closure, rows: ?Closure, sorts: array<string, string|Expression>, default_sort: ?string, default_direction: string, key: string}
     */
    private function shape(
        ?Builder $query,
        Closure $map,
        array $sorts,
        ?string $defaultSort,
        string $direction = 'desc',
        string $key = 'id',
        ?Closure $rows = null,
    ): array {
        return [
            'query' => $query,
            'map' => $map,
            'rows' => $rows,
            'sorts' => $sorts,
            'default_sort' => $defaultSort,
            'default_direction' => $direction,
            'key' => $key,
        ];
    }

    private function salesOrders(array $filters): array
    {
        $query = SalesOrder::query()
            ->whereIn('state', ['sale', 'done'])
            // date_order is a timestamp, so a bare 'to' date means midnight that morning and
            // the report silently loses the whole last day of the range it is named after.
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('date_order', '>=', BusinessTime::dayStart($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('date_order', '<', BusinessTime::dayStart($to)->addDay()));

        return $this->shape(
            $query,
            static fn (SalesOrder $o): array => [
                'number' => $o->name,
                'date' => $o->date_order?->toDateString(),
                'customer' => $o->partner_name,
                'state' => $o->state,
                'invoice_status' => $o->invoice_status,
                'currency' => $o->currency_code,
                'untaxed' => (string) $o->amount_untaxed,
                'tax' => (string) $o->amount_tax,
                'total' => (string) $o->amount_total,
                'salesperson' => $o->salesperson_name,
            ],
            [
                'date' => 'date_order',
                'number' => 'name',
                'customer' => 'partner_name',
                'total' => 'amount_total',
            ],
            'date',
        );
    }

    private function invoices(array $filters): array
    {
        $query = Invoice::query()
            ->whereIn('move_type', ['out_invoice', 'out_refund'])
            ->where('state', 'posted')
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_date', '<=', $to));

        return $this->shape(
            $query,
            // Two currencies in one file, so each amount column says which it is in.
            // `amount_total` is the document's own currency; `amount_total_signed` is Odoo's
            // company-currency figure, which for a 4,748 OMR invoice reads 45,310 AED. One
            // "Currency" column beside both would have anyone summing the wrong one.
            static fn (Invoice $i): array => [
                'number' => $i->name,
                'date' => $i->invoice_date?->toDateString(),
                'due_date' => $i->invoice_date_due?->toDateString(),
                'customer' => $i->partner_name,
                'type' => $i->move_type === 'out_refund' ? 'credit_note' : 'invoice',
                'payment_state' => $i->payment_state,
                'currency' => $i->currency_code,
                'total' => (string) $i->amount_total,
                'outstanding' => (string) $i->amount_residual,
                'company_currency' => $i->company_currency_code,
                'signed_total_company' => (string) $i->amount_total_signed,
            ],
            [
                'date' => 'invoice_date',
                'due_date' => 'invoice_date_due',
                'number' => 'name',
                'customer' => 'partner_name',
                'total' => 'amount_total',
                'outstanding' => 'amount_residual',
            ],
            'date',
        );
    }

    /**
     * Invoice lines Odoo charged no tax on, and lines whose taxes were never read.
     *
     * The two are different and the column says which. `tax_odoo_ids` holds `[]` for a line
     * Odoo posted with no tax — a real, recorded decision — and null for a line synchronised
     * before this mirror began reading tax references at all, where the honest answer is that
     * nobody knows. Folding null into "no tax" would turn a gap in our own history into a
     * statement about the owner's business.
     *
     * Neither is a zero-rated supply: a zero-rated supply carries a tax recorded at zero and
     * is in its own report.
     */
    private function untaxedSales(array $filters): array
    {
        $query = InvoiceItem::query()
            ->whereIn('invoice_items.move_type', ['out_invoice', 'out_refund'])
            ->where('invoice_items.move_state', 'posted')
            ->where(fn (Builder $q) => $q
                ->whereNull('invoice_items.tax_odoo_ids')
                ->orWhereRaw("invoice_items.tax_odoo_ids::text = '[]'"))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_items.invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_items.invoice_date', '<=', $to))
            ->leftJoin('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->select([
                'invoice_items.*',
                'invoices.name as document_name',
                'invoices.partner_name as counterparty_name',
            ]);

        return $this->shape(
            $query,
            static fn (InvoiceItem $line): array => [
                'document' => $line->document_name,
                'date' => $line->invoice_date?->toDateString(),
                'customer' => $line->counterparty_name,
                'type' => $line->move_type === 'out_refund' ? 'credit_note' : 'invoice',
                'product' => $line->name,
                'currency' => $line->currency_code,
                'net' => (string) $line->price_subtotal,
                'tax_state' => $line->getRawOriginal('tax_odoo_ids') === null ? 'unread' : 'none',
            ],
            [
                'date' => 'invoice_items.invoice_date',
                'document' => 'invoices.name',
                'customer' => 'invoices.partner_name',
                'net' => 'invoice_items.price_subtotal',
            ],
            'date',
            'desc',
            'invoice_items.id',
        );
    }

    /**
     * The posted tax lines themselves — the accounting record, not a reconstruction of it.
     *
     * Both amounts are signed by `sign`, so a credit note subtracts here and the column adds
     * up to the period's tax rather than to the gross of charges and reversals. They are in
     * the company's own currency because that is the only currency Odoo records a taxable
     * base in.
     *
     * The rate comes from the joined `account.tax` record and from nowhere else. Dividing the
     * posted tax by the posted base would look like a rate and would not be one — Odoo rounds
     * per line, one base can carry several taxes, and a tax can be computed on a base that
     * already includes another — so a line whose tax record carries no percentage reports
     * which kind of absence it is rather than a figure. See `TaxRate`.
     */
    private function taxDocuments(array $filters): array
    {
        $query = InvoiceTax::query()
            ->where('invoice_taxes.move_state', 'posted')
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_taxes.invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_taxes.invoice_date', '<=', $to))
            ->leftJoin('invoices', 'invoices.id', '=', 'invoice_taxes.invoice_id')
            ->leftJoin('taxes', 'taxes.id', '=', 'invoice_taxes.tax_id')
            ->leftJoin('tax_groups', 'tax_groups.id', '=', 'invoice_taxes.tax_group_id')
            ->select([
                'invoice_taxes.*',
                'invoices.name as document_name',
                'invoices.partner_name as counterparty_name',
                'taxes.name as tax_name',
                'taxes.classification as tax_classification',
                'taxes.amount_type as tax_amount_type',
                'taxes.amount as tax_rate_amount',
                'tax_groups.name as tax_group_name',
            ]);

        return $this->shape(
            $query,
            static fn (InvoiceTax $line): array => [
                'document' => $line->document_name,
                'date' => $line->invoice_date?->toDateString(),
                'counterparty' => $line->counterparty_name,
                'direction' => in_array($line->move_type, ['out_invoice', 'out_refund', 'out_receipt'], true) ? 'collected' : 'paid',
                'tax' => $line->tax_name ?? $line->name,
                'rate' => TaxRate::label($line->tax_amount_type, $line->tax_rate_amount),
                'tax_group' => $line->tax_group_name,
                'classification' => $line->tax_classification ?? 'unknown',
                'company_currency' => $line->company_currency_code,
                'base' => (string) BigDecimal::of((string) $line->base_amount_company)->multipliedBy((int) $line->sign),
                'tax_amount' => (string) BigDecimal::of((string) $line->tax_amount_company)->multipliedBy((int) $line->sign),
            ],
            [
                'date' => 'invoice_taxes.invoice_date',
                'document' => 'invoices.name',
                'counterparty' => 'invoices.partner_name',
                'tax' => 'taxes.name',
                /*
                 * By the recorded percentage, and by nothing else.
                 *
                 * `taxes.amount` on its own is the number a rate is read from, not the rate: a
                 * group tax carries 0.0000 there and sorted among the zero-rated supplies,
                 * while a fixed charge of 2.5000 per unit sorted between 0% and 5% as though
                 * two and a half were a percentage. Ascending gave 0%, group, fixed, 5%.
                 *
                 * Only `percent` and `division` carry a percentage — `TaxClassification` and
                 * `TaxRate` both read them as the two that do — and the amount is nullable
                 * since a rate the instance never served is stored as an absence rather than a
                 * zero. So exactly the rows that display a percentage are ordered on one, and
                 * the three named absences fall to null together: last on an ascending list
                 * and first on a descending one, which is Postgres's own placement, with
                 * `invoice_taxes.id` below ordering them among themselves.
                 */
                'rate' => DB::raw(
                    "case when taxes.amount_type in ('percent', 'division') and taxes.amount is not null"
                    .' then taxes.amount end'
                ),
                'base' => 'invoice_taxes.base_amount_company',
                'tax_amount' => 'invoice_taxes.tax_amount_company',
            ],
            'date',
            'desc',
            'invoice_taxes.id',
        );
    }

    /**
     * Each document's own tax total against the tax lines posted under it.
     *
     * Both sides are in the document's currency: `amount_tax` as Odoo wrote it on the header,
     * and the sum of `tax_amount` on the lines. They are expected to be equal, and where they
     * are not the difference is shown rather than explained away — it is either a document
     * this mirror has not fully synchronised or one Odoo itself holds inconsistently, and
     * both are worth knowing before a return is prepared from these figures.
     *
     * The subquery sums unsigned amounts on purpose. `amount_tax` is Odoo's own unsigned
     * header figure, so comparing it with a signed sum would report every credit note in the
     * period as a discrepancy of twice its tax.
     */
    private function taxReconciliation(array $filters): array
    {
        $lines = DB::table('invoice_taxes')
            ->selectRaw('invoice_id, sum(tax_amount) as posted_tax')
            ->whereNull('removed_at')
            ->where('move_state', 'posted')
            ->groupBy('invoice_id');

        $query = Invoice::query()
            ->where('invoices.state', 'posted')
            ->whereIn('invoices.move_type', ['out_invoice', 'out_refund', 'in_invoice', 'in_refund'])
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoices.invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoices.invoice_date', '<=', $to))
            ->leftJoinSub($lines, 'posted', 'posted.invoice_id', '=', 'invoices.id')
            ->select([
                'invoices.*',
                DB::raw('coalesce(posted.posted_tax, 0) as posted_tax'),
                DB::raw('abs(invoices.amount_tax - coalesce(posted.posted_tax, 0)) as tax_difference'),
            ]);

        return $this->shape(
            $query,
            static fn (Invoice $invoice): array => [
                'document' => $invoice->name,
                'date' => $invoice->invoice_date?->toDateString(),
                'counterparty' => $invoice->partner_name,
                'type' => in_array($invoice->move_type, ['out_refund', 'in_refund'], true) ? 'credit_note' : 'invoice',
                'currency' => $invoice->currency_code,
                'header_tax' => (string) $invoice->amount_tax,
                'line_tax' => (string) $invoice->posted_tax,
                'difference' => (string) BigDecimal::of((string) $invoice->amount_tax)
                    ->minus(BigDecimal::of((string) $invoice->posted_tax)),
            ],
            [
                'date' => 'invoices.invoice_date',
                'document' => 'invoices.name',
                'counterparty' => 'invoices.partner_name',
                'header_tax' => 'invoices.amount_tax',
                'line_tax' => 'posted.posted_tax',
                'difference' => 'tax_difference',
            ],
            'difference',
            'desc',
            'invoices.id',
        );
    }

    /**
     * Where the owner's declared tax settings and Odoo's posted tax disagree.
     *
     * The findings come from the same engine the Tax settings screen reads, so the report and
     * the screen cannot tell different stories. An empty list is a real answer here — the two
     * agree over this period — and the report says so rather than looking broken.
     */
    private function taxSettingsReview(array $filters): array
    {
        return $this->shape(
            null,
            static fn (array $row): array => $row,
            [],
            null,
            'asc',
            'id',
            function () use ($filters): array {
                $range = DateRange::of($filters['from'] ?? now()->startOfYear(), $filters['to'] ?? now());
                $rank = ['high' => 0, 'medium' => 1, 'low' => 2];

                $findings = app(TaxConsistency::class)->findings($range);

                usort(
                    $findings,
                    static fn (array $a, array $b): int => ($rank[$a['severity']] ?? 3) <=> ($rank[$b['severity']] ?? 3),
                );

                return array_map(static fn (array $finding): array => [
                    'severity' => $finding['severity'],
                    'company' => $finding['company'],
                    'finding' => $finding['title'],
                    'detail' => $finding['detail'],
                ], $findings);
            },
        );
    }

    /**
     * One row per still-open receivable line, as at the report's own as-of date.
     *
     * Three things here have to agree with `FinanceMetrics::receivablesAgeing()`. The amount
     * is the line's residual as at the as-of date, not `debit - credit`, so an invoice
     * settled before that date is absent rather than listed at its full value beside its own
     * payment. Days overdue count from the as-of date, not from `now()`, so a report about
     * March does not describe March's debts as being however overdue they are today. And the
     * customer column carries a name, not a local row id.
     */
    private function receivablesAgeing(array $filters): array
    {
        $asOf = CarbonImmutable::parse($filters['to'] ?? CarbonImmutable::now()->toDateString())->startOfDay();
        $asOfLiteral = "'".$asOf->toDateString()."'::date";
        $residual = AccountingEntryLine::residualAsOfSql($asOfLiteral, AccountingEntryLine::RECONCILED_ALIAS);

        $query = AccountingEntryLine::query()
            ->posted()
            ->receivable()
            ->where('accounting_entry_lines.date', '<=', $asOf->toDateString());

        // The reconciled-to-date total, pre-aggregated and joined once, rather than recomputed per
        // row by the filter and again by the select. A paginated ageing report reads the ledger
        // twice — once to count and once for the page — so the correlated form cost two passes
        // over every posted receivable line in the database.
        AccountingEntryLine::joinReconciledUpTo($query, $asOfLiteral);

        $query
            ->whereRaw("{$residual} <> 0")
            ->leftJoin('partners', 'partners.id', '=', 'accounting_entry_lines.partner_id')
            ->select([
                'accounting_entry_lines.*',
                'partners.name as customer_name',
                DB::raw("{$residual} as residual_as_of"),
            ]);

        return $this->shape(
            $query,
            static function ($line) use ($asOf): array {
                $due = $line->date_maturity ?? $line->date;

                return [
                    'document' => $line->move_name,
                    'customer' => $line->customer_name,
                    'date' => $line->date?->toDateString(),
                    'due_date' => $due?->toDateString(),
                    'days_overdue' => $due !== null && $due->lessThan($asOf) ? (int) $due->diffInDays($asOf) : 0,
                    'currency' => $line->company_currency_code,
                    'balance' => (string) BigDecimal::of((string) $line->residual_as_of),
                ];
            },
            [
                'due_date' => 'accounting_entry_lines.date_maturity',
                'date' => 'accounting_entry_lines.date',
                'customer' => 'partners.name',
                'balance' => 'residual_as_of',
            ],
            'due_date',
            'asc',
            'accounting_entry_lines.id',
        );
    }

    private function inventoryBalances(array $filters): array
    {
        $query = InventoryBalance::query()
            ->physical()
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->leftJoin('inventory_lots', 'inventory_lots.id', '=', 'inventory_balances.inventory_lot_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'inventory_balances.warehouse_id')
            ->where('inventory_balances.quantity', '>', 0)
            ->when(
                $filters['warehouse_id'] ?? null,
                fn ($q, $id) => $q->where('inventory_balances.warehouse_id', (int) $id),
            )
            ->select([
                'inventory_balances.*',
                'products.name as product_name',
                'products.default_code as product_sku',
                'inventory_lots.name as lot_name',
                'inventory_lots.expiration_date as lot_expiry',
                'warehouses.name as warehouse_name',
            ]);

        return $this->shape(
            $query,
            static fn (InventoryBalance $row): array => [
                'sku' => $row->product_sku,
                'product' => $row->product_name,
                'warehouse' => $row->warehouse_name,
                'lot' => $row->lot_name,
                'expiry' => $row->lot_expiry instanceof CarbonImmutable
                    ? $row->lot_expiry->toDateString()
                    : ($row->lot_expiry === null ? null : (string) $row->lot_expiry),
                'quantity' => (string) $row->quantity,
                'reserved' => (string) $row->reserved_quantity,
                'available' => (string) $row->available_quantity,
                // Null is "you may not see this", not zero. The column is dropped for a
                // reader without valuation permission, so a null that survives here means
                // the mirror holds no value for that position.
                'value' => $row->value === null ? null : (string) $row->value,
                'value_currency' => $row->currency_code,
            ],
            [
                'product' => 'products.name',
                'sku' => 'products.default_code',
                'quantity' => 'inventory_balances.quantity',
                'value' => 'inventory_balances.value',
            ],
            'quantity',
            'desc',
            'inventory_balances.id',
        );
    }

    private function products(array $filters): array
    {
        $query = Product::query()->with('brand:id,name')->where('active', true);

        return $this->shape(
            $query,
            static fn (Product $p): array => [
                'sku' => $p->default_code,
                'name' => $p->name,
                'brand' => $p->brand?->name,
                'type' => $p->product_type,
                'unit' => $p->uom_name,
                'list_price' => (string) $p->list_price,
                'currency' => $p->currency_code,
                'cost' => $p->standard_price === null ? null : (string) $p->standard_price,
            ],
            ['name' => 'name', 'sku' => 'default_code', 'list_price' => 'list_price'],
            'name',
            'asc',
        );
    }

    private function payments(array $filters): array
    {
        $query = Payment::query()
            ->whereIn('state', Payment::SETTLED_STATES)
            // The business moving its own money between its own accounts is not a receipt
            // from anyone. Counted here, a cash sweep would read as revenue collected.
            ->where('is_internal_transfer', false)
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('date', '<=', $to));

        return $this->shape(
            $query,
            static fn (Payment $p): array => [
                'number' => $p->name,
                'date' => $p->date?->toDateString(),
                'partner' => $p->partner_name,
                'direction' => $p->payment_type,
                'state' => $p->state,
                'journal' => $p->journal_type,
                'currency' => $p->currency_code,
                'amount' => (string) $p->amount,
                'reconciled' => $p->is_reconciled ? 'yes' : 'no',
            ],
            ['date' => 'date', 'number' => 'name', 'partner' => 'partner_name', 'amount' => 'amount'],
            'date',
        );
    }

    private function purchaseOrders(array $filters): array
    {
        $query = PurchaseOrder::query()
            ->whereIn('state', ['purchase', 'done'])
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('date_order', '>=', BusinessTime::dayStart($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('date_order', '<', BusinessTime::dayStart($to)->addDay()));

        return $this->shape(
            $query,
            static fn (PurchaseOrder $o): array => [
                'number' => $o->name,
                'date' => $o->date_order?->toDateString(),
                'supplier' => $o->partner_name,
                'state' => $o->state,
                'receipt_status' => $o->receipt_status,
                'invoice_status' => $o->invoice_status,
                'currency' => $o->currency_code,
                'untaxed' => (string) $o->amount_untaxed,
                'tax' => (string) $o->amount_tax,
                'total' => (string) $o->amount_total,
            ],
            ['date' => 'date_order', 'number' => 'name', 'supplier' => 'partner_name', 'total' => 'amount_total'],
            'date',
        );
    }

    /**
     * Deliveries and receipts, judged against the date they were scheduled for.
     *
     * Lateness is a comparison between calendar days in the business timezone, not between
     * instants: a movement scheduled for 23:00 last night is one day late this morning, not
     * nine hours late. A finished or cancelled movement is never late — there is nothing
     * left to be late for.
     */
    private function deliveries(array $filters): array
    {
        $query = Shipment::query()
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('scheduled_date', '>=', BusinessTime::dayStart($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('scheduled_date', '<', BusinessTime::dayStart($to)->addDay()))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('picking_type_code', $kind));

        $today = BusinessTime::dayStart(BusinessTime::today());

        return $this->shape(
            $query,
            static function (Shipment $s) use ($today): array {
                $open = ! in_array($s->state, ['done', 'cancel'], true);
                $dueOn = $s->scheduled_date === null
                    ? null
                    : BusinessTime::dayStart($s->scheduled_date->setTimezone(BusinessTime::zone()));
                $late = $open && $dueOn !== null && $dueOn->isBefore($today);

                return [
                    'number' => $s->name,
                    'kind' => $s->picking_type_code,
                    'partner' => $s->partner_name,
                    'state' => $s->state,
                    'scheduled' => $s->scheduled_date?->toDateString(),
                    'completed' => $s->date_done?->toDateString(),
                    // Null, not 0, and for the reason `DeliveryController` already writes down:
                    // a completed picking, or one with no scheduled date, has no lateness to
                    // report, and a 0 in a "days late" column reads as "delivered on time"
                    // rather than "the question does not apply". The row's own `completed`
                    // cell is null in exactly the same circumstances.
                    'days_late' => $late ? (int) $dueOn->diffInDays($today) : null,
                    'source_document' => $s->origin,
                ];
            },
            ['scheduled' => 'scheduled_date', 'completed' => 'date_done', 'number' => 'name', 'partner' => 'partner_name'],
            'scheduled',
        );
    }

    /**
     * Batches with an expiry date, soonest first.
     *
     * Only batches that still hold stock: an expired batch with nothing left in it is a
     * historical fact, not something to act on, and a hundred of them at the top of the page
     * would bury the one that matters.
     */
    private function expiringLots(array $filters): array
    {
        $query = InventoryLot::query()
            ->whereNotNull('expiration_date')
            ->where('product_qty', '>', 0)
            ->join('products', 'products.id', '=', 'inventory_lots.product_id')
            ->when(
                $filters['to'] ?? null,
                fn ($q, $to) => $q->where('inventory_lots.expiration_date', '<=', $to),
            )
            ->select([
                'inventory_lots.*',
                'products.name as product_name',
                'products.default_code as product_sku',
            ]);

        // Days-to-expiry is counted from today in business time, not from the server's UTC
        // clock: at 02:00 in Kuwait, UTC is still the previous day and every batch would be
        // reported with one day more of life than it has.
        $today = BusinessTime::today();

        return $this->shape(
            $query,
            static function (InventoryLot $lot) use ($today): array {
                $expiry = $lot->expiration_date;

                return [
                    'lot' => $lot->name,
                    'sku' => $lot->product_sku,
                    'product' => $lot->product_name,
                    'quantity' => (string) $lot->product_qty,
                    'expiry' => $expiry?->toDateString(),
                    // Negative days are an expiry already passed, which is the case this
                    // report exists for. Clamping it to zero would hide it among today's.
                    'days_remaining' => $expiry === null ? null : (int) $today->diffInDays($expiry, false),
                ];
            },
            ['expiry' => 'inventory_lots.expiration_date', 'product' => 'products.name', 'quantity' => 'inventory_lots.product_qty'],
            'expiry',
            'asc',
            'inventory_lots.id',
        );
    }

    /**
     * The dashboard's own finance figures, flattened — including the ones that came back
     * unavailable, each with its reason. A report that silently dropped them would read as a
     * complete financial picture when it is not.
     *
     * This one has no query: it is a handful of rows computed by the KPI service, so it is
     * produced as a list and the executor pages it in memory.
     */
    private function financialSummary(array $filters): array
    {
        return $this->shape(
            null,
            static fn (array $row): array => $row,
            [],
            null,
            'asc',
            'id',
            function () use ($filters): array {
                $range = DateRange::of($filters['from'] ?? now()->startOfMonth(), $filters['to'] ?? now());
                $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);
                $payload = $this->kpis->finance($context);
                $rows = [];

                foreach (self::flatten($payload['data'] ?? $payload) as $label => $metric) {
                    $rows[] = [
                        'figure' => $label,
                        'state' => $metric['state'],
                        'value' => $metric['value'] === null ? null : (string) $metric['value'],
                        'currency' => $metric['currency'] ?? null,
                        'reason' => $metric['detail'] ?? null,
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<string, mixed>>
     */
    private static function flatten(array $payload, string $prefix = ''): array
    {
        $flat = [];

        foreach ($payload as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            // The freshness block lives under `meta` and carries a `state` of its own from a
            // different vocabulary: 'stale' is not one of a metric's states. Without this it
            // was flattened like a figure and exported as a row named "meta / freshness"
            // with state "stale" and no value, which reads as a fourth metric state.
            if ($prefix === '' && $key === 'meta') {
                continue;
            }

            $label = $prefix === '' ? (string) $key : $prefix.' / '.$key;

            if (self::isMetric($value)) {
                $flat[$label] = $value;

                continue;
            }

            $flat = [...$flat, ...self::flatten($value, $label)];
        }

        return $flat;
    }

    /** A metric envelope, as Metric::jsonSerialize writes one. A `state` alone is not enough. */
    private static function isMetric(mixed $value): bool
    {
        return is_array($value)
            && array_key_exists('state', $value)
            && array_key_exists('value', $value);
    }
}

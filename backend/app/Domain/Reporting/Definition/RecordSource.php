<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Reconciliation\ComparisonNote;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Domain\Reporting\Statements\StatementLine;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Domain\Tax\TaxConsistency;
use App\Domain\Tax\TaxRate;
use App\Models\AccountingEntryLine;
use App\Models\AiBenchmarkCase;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTax;
use App\Models\Journal;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReconciliationCheck;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\SyncCompletenessCheck;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
        private readonly EngineRows $engines,
        private readonly FinancialStatements $statements,
        private readonly TaxWorkingPaper $workingPaper,
        private readonly CurrencyConverter $converter,
        private readonly LegalReports $legal,
    ) {}

    /**
     * Odoo's six move types as the three kinds a reader is shown.
     *
     * One mapping rather than a ternary per report: the ternaries it replaces each tested for
     * one refund type and labelled everything else an invoice, so a receipt — mirrored, posted,
     * and present in every tax figure — was printed in the Type column as "Invoice".
     */
    private static function documentType(string $moveType): string
    {
        return match ($moveType) {
            'out_refund', 'in_refund' => 'credit_note',
            'out_receipt', 'in_receipt' => 'receipt',
            default => 'invoice',
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     query: ?Builder,
     *     map: Closure,
     *     rows: ?Closure,
     *     closing: ?Closure,
     *     remarks: (Closure(): list<array{en: string, ar: string}>)|null,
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
            'tax_working_paper' => $this->taxWorkingPaper($filters),
            'tax_settings_review' => $this->taxSettingsReview($filters),
            RuleReports::VAT_RETURN, RuleReports::SALES_TAX, RuleReports::CORPORATE_TAX, RuleReports::WITHHOLDING_TAX,
            LegalReports::RELATED_PARTY, LegalReports::TRANSFER_PRICING, LegalReports::DUTIES, LegalReports::LICENCES,
            LegalReports::FILINGS, LegalReports::CASES, LegalReports::RULES => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->legal->rows($report->id, (string) ($filters['from'] ?? ''), (string) ($filters['to'] ?? '')),
            ),
            'general_ledger' => $this->generalLedger($filters),
            'trial_balance', 'balance_sheet', 'profit_and_loss', 'cash_flow_statement' => $this->shape(
                null,
                static fn (array $row): array => $row,
                [],
                null,
                'asc',
                'id',
                fn (): array => $this->statements->rows($report->id, (string) $filters['from'], (string) $filters['to'], $user),
            ),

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
            'odoo_reconciliation' => $this->comparedWithOdoo($user),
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
     * @return array{query: ?Builder, map: Closure, rows: ?Closure, closing: ?Closure, remarks: ?Closure, sorts: array<string, string|Expression>, default_sort: ?string, default_direction: string, key: string}
     */
    private function shape(
        ?Builder $query,
        Closure $map,
        array $sorts,
        ?string $defaultSort,
        string $direction = 'desc',
        string $key = 'id',
        ?Closure $rows = null,
        ?Closure $closing = null,
        ?Closure $remarks = null,
    ): array {
        return [
            'query' => $query,
            'map' => $map,
            'rows' => $rows,
            // Rows that stand after the last record: a register's totals.
            'closing' => $closing,
            // What is not known about the rows of this period, as a sentence in each language.
            'remarks' => $remarks,
            'sorts' => $sorts,
            'default_sort' => $defaultSort,
            'default_direction' => $direction,
            'key' => $key,
        ];
    }

    /**
     * The comparison with Odoo, with the amounts of each figure for whoever may see that figure in that
     * company, and the reason in their place for everybody else.
     *
     * @return array<string, mixed>
     */
    private function comparedWithOdoo(User $user): array
    {
        $lacks = FinancialMeasure::lacks($user, app(AuthorityInView::class)->isForAFile());
        // The order of the differences would tell which is the larger, so it is asked for where all are open.
        $everyAmount = true;

        foreach ($this->companies->ids() as $company) {
            foreach (FinancialMeasure::ALL as $measure) {
                $everyAmount = $everyAmount && $lacks($measure, $company) === null;
            }
        }

        return $this->shape(
            $this->engines->reconciliation(),
            static function (ReconciliationCheck $c) use ($lacks, $user): array {
                $needs = MissingPermission::field($lacks((string) $c->measure, (int) $c->company_id), $user);
                $amount = static fn (mixed $value): ?string => $value === null || $needs !== null ? null : (string) $value;
                $said = ComparisonNote::said((array) ($c->note_keys ?? [])) ?? ['en' => $c->note, 'ar' => $c->note];

                return [
                    'id' => $c->id,
                    'checked_at' => $c->checked_at?->toDateString(),
                    'company' => $c->company_name,
                    'measure' => $c->measure,
                    'period' => trim(((string) $c->period_start).' – '.((string) $c->period_end), ' –'),
                    'status' => $c->status,
                    'source_value' => $amount($c->source_value),
                    'local_value' => $amount($c->local_value),
                    'difference' => $amount($c->difference),
                    'currency' => $c->currency_code,
                    'source_records' => $c->source_records,
                    'local_records' => $c->local_records,
                    'note' => trim($said['en'].' '.($needs['en'] ?? '')) ?: null,
                    'note_ar' => trim($said['ar'].' '.($needs['ar'] ?? '')) ?: null,
                ];
            },
            [
                'checked_at' => 'reconciliation_checks.checked_at',
                'measure' => 'reconciliation_checks.measure',
                ...($everyAmount ? ['difference' => 'reconciliation_checks.difference'] : []),
            ],
            'checked_at',
            'desc',
            'reconciliation_checks.id',
        );
    }

    /**
     * Every posted line, account by account in date order, with what the account stood at after it.
     *
     * The balance is worked out by the database over the whole account and not over the page, so the
     * tenth page carries on from the ninth, and it starts from what the account carried into the
     * period. Books that do not reach back to their beginning have no such figure, so for those the
     * running balance is left empty and the row says what the account moved by.
     *
     * @param  array<string, mixed>  $filters
     */
    private function generalLedger(array $filters): array
    {
        $from = (string) ($filters['from'] ?? '');
        $to = (string) ($filters['to'] ?? '');
        $whole = [];

        foreach ($this->companies->companies() as $company) {
            if (StatementBooks::of($company, $from, $to, balances: true)->problem === null) {
                $whole[] = (int) $company->id;
            }
        }

        $opening = DB::table('accounting_entry_lines as before')
            ->select('before.company_id', 'before.account_odoo_id')
            ->selectRaw('sum(before.debit - before.credit) as carried_in')
            ->whereIn('before.company_id', $whole)
            ->where('before.move_state', 'posted')
            ->whereNull('before.removed_at')
            ->where('before.date', '<', $from)
            ->groupBy('before.company_id', 'before.account_odoo_id');

        $query = AccountingEntryLine::query()
            ->with(['partner:id,name', 'account:id,name', 'company:id,name,display_name_override'])
            ->leftJoinSub($opening, 'opening', static fn ($join) => $join
                ->on('opening.company_id', '=', 'accounting_entry_lines.company_id')
                ->on('opening.account_odoo_id', '=', 'accounting_entry_lines.account_odoo_id'))
            ->where('accounting_entry_lines.move_state', 'posted')
            ->whereBetween('accounting_entry_lines.date', [$from, $to])
            ->when($filters['account'] ?? null, static fn ($q, $code) => $q->where('accounting_entry_lines.account_code', (string) $code))
            ->select('accounting_entry_lines.*')
            ->selectRaw(
                'case when accounting_entry_lines.company_id = any(?::bigint[]) then coalesce(opening.carried_in, 0) '
                .'+ sum(accounting_entry_lines.debit - accounting_entry_lines.credit) over ('
                .'partition by accounting_entry_lines.company_id, accounting_entry_lines.account_odoo_id '
                .'order by accounting_entry_lines.date, accounting_entry_lines.move_name, accounting_entry_lines.id) end as running_balance',
                ['{'.implode(',', $whole).'}'],
            );

        // One journal, narrowed after the balance is worked out: an account's balance does not
        // depend on which of its journals is being looked at.
        if (($filters['journal'] ?? null) !== null) {
            $query = AccountingEntryLine::query()
                ->with(['partner:id,name', 'account:id,name', 'company:id,name,display_name_override'])
                ->fromSub($query->toBase(), 'accounting_entry_lines')
                ->where('accounting_entry_lines.journal_type', (string) $filters['journal']);
        }

        return $this->shape(
            $query,
            static fn (AccountingEntryLine $line): array => [
                'id' => $line->id,
                'company' => $line->company?->displayName(),
                'account' => $line->account_code,
                'account_name' => $line->account?->name,
                'date' => $line->date?->toDateString(),
                'entry' => $line->move_name,
                'description' => $line->name,
                'counterparty' => $line->partner?->name,
                'journal' => Journal::describeType($line->journal_type)['en'],
                'journal_ar' => Journal::describeType($line->journal_type)['ar'],
                'debit' => (string) $line->debit,
                'credit' => (string) $line->credit,
                'balance' => $line->getAttribute('running_balance') === null ? null : (string) $line->getAttribute('running_balance'),
                'currency' => $line->company_currency_code,
                'source' => $line->invoice_id === null ? null : ['type' => 'invoice', 'id' => $line->invoice_id],
            ],
            [
                // The order the balance was worked out in. Any other order would print balances
                // that jump about, so it is the only one there is.
                'account' => DB::raw(
                    '(accounting_entry_lines.company_id, coalesce(accounting_entry_lines.account_code, \'\'), '
                    .'coalesce(accounting_entry_lines.account_odoo_id, 0), accounting_entry_lines.date, '
                    .'accounting_entry_lines.move_name, accounting_entry_lines.id)',
                ),
            ],
            'account',
            'asc',
            'accounting_entry_lines.id',
        );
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
     *
     * A line whose kind nobody knows here comes before both. It may be the cost of a sale, which
     * carries no tax, and then it is no sale that went untaxed. It is listed as that, and the
     * report says how many of them there are.
     *
     * Customer-side only, and all three of Odoo's customer document types: invoices, credit
     * notes and sales receipts. A business that sells over a counter raises `out_receipt`
     * rather than `out_invoice`, and reading a short list as evidence that its untaxed supplies
     * are accounted for while its whole counter trade was never examined is the one way this
     * report can mislead. Supplier documents have their own side of the ledger.
     */
    private function untaxedSales(array $filters): array
    {
        $query = InvoiceItem::query()
            // "Sales with no tax recorded" must list sales. A cost posting carries no `tax_ids`
            // by construction, so without this every one of them qualified for a report whose
            // whole purpose is to separate a tax decision Odoo recorded from the absence of one.
            ->commercialLines()
            ->whereIn('invoice_items.move_type', Invoice::CUSTOMER_TYPES)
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
                'type' => self::documentType((string) $line->move_type),
                'product' => $line->name,
                'currency' => $line->currency_code,
                'net' => (string) $line->price_subtotal,
                'tax_state' => match (true) {
                    $line->display_type === null => 'kind_unknown',
                    $line->getRawOriginal('tax_odoo_ids') === null => 'unread',
                    default => 'none',
                },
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
            remarks: static function () use ($query): array {
                $listed = (clone $query)->toBase()->reorder()->select([])
                    ->selectRaw('count(*) as lines, count(*) filter (where invoice_items.display_type is null) as unclassified')->first();

                return CommercialBasis::remarks((int) $listed->lines, (int) $listed->unclassified);
            },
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
     * Every posted tax line with what a reviewer needs to check it: the entry it is, the rate recorded
     * on the tax, the currency the document was in and the exchange rate held for its day.
     *
     * The rate comes from the converter every other figure uses, so the paper cannot state one the
     * platform would not have applied. Beside it stands the rate the entry itself works out to.
     *
     * @param  array<string, mixed>  $filters
     */
    private function taxWorkingPaper(array $filters): array
    {
        $register = $this->taxDocuments($filters);
        $from = (string) $filters['from'];
        $to = (string) $filters['to'];

        return $this->shape(
            $register['query']->with('company:id,name,display_name_override'),
            function (InvoiceTax $line): array {
                $books = strtoupper((string) ($line->company_currency_code ?? $line->currency_code));
                $document = strtoupper((string) $line->currency_code);
                $sign = (int) $line->sign;
                $tax = BigDecimal::of((string) $line->tax_amount_company)->multipliedBy($sign);
                $inDocument = BigDecimal::of((string) $line->tax_amount)->multipliedBy($sign);
                $foreign = $document !== $books;
                $rate = $foreign && $line->invoice_date !== null
                    ? $this->converter->rateOn($document, $books, $line->invoice_date, (int) $line->company_id, (int) $line->odoo_connection_id)
                    : null;

                return [
                    'company' => $line->company?->displayName(),
                    'document' => $line->document_name,
                    'date' => $line->invoice_date?->toDateString(),
                    'direction' => in_array($line->move_type, Invoice::CUSTOMER_TYPES, true) ? 'collected' : 'paid',
                    'tax' => $line->tax_name ?? $line->name,
                    'rate' => TaxRate::label($line->tax_amount_type, $line->tax_rate_amount),
                    'base' => (string) BigDecimal::of((string) $line->base_amount_company)->multipliedBy($sign),
                    'tax_amount' => (string) $tax,
                    'books_currency' => $books,
                    'document_currency' => $document,
                    'tax_in_document_currency' => (string) $inDocument,
                    'exchange_rate' => $rate === null ? null : (string) $rate->strippedOfTrailingZeros(),
                    'rate_in_the_entry' => $foreign && ! $inDocument->isZero()
                        ? (string) $tax->dividedBy($inDocument, 6, RoundingMode::HalfUp)
                        : null,
                    'entry_id' => (string) $line->move_odoo_id,
                    'line_id' => (string) $line->odoo_id,
                    'source' => $line->invoice_id === null ? null : ['type' => 'invoice', 'id' => $line->invoice_id],
                ];
            },
            array_intersect_key($register['sorts'], array_flip(['date', 'document', 'tax'])),
            'date',
            'asc',
            $register['key'],
            closing: fn (): array => $this->taxTotals($from, $to),
        );
    }

    /**
     * What the paper comes to, one company at a time, in that company's own currency.
     *
     * @return list<array<string, mixed>>
     */
    private function taxTotals(string $from, string $to): array
    {
        $rows = [];

        foreach ($this->companies->companies() as $company) {
            $books = StatementBooks::of($company, $from, $to, balances: false);

            if ($books->problem !== null) {
                $rows[] = [
                    'company' => $company->displayName(),
                    'tax' => $books->problem['en'],
                    'tax_ar' => $books->problem['ar'],
                    'level' => StatementLine::TOTAL,
                ];

                continue;
            }

            $totals = $this->workingPaper->totals($company, $from, $to, (string) $books->currency);

            foreach ([
                ['Total on sales', 'الإجمالي على المبيعات', 'collected', 'taxable_base_collected', 'tax_collected'],
                ['Total on purchases', 'الإجمالي على المشتريات', 'paid', 'taxable_base_paid', 'tax_paid'],
                ['Sales less purchases', 'المبيعات ناقص المشتريات', null, null, 'tax_net'],
            ] as [$label, $labelAr, $direction, $base, $tax]) {
                $rows[] = [
                    'company' => $company->displayName(),
                    'direction' => $direction,
                    'tax' => $label,
                    'tax_ar' => $labelAr,
                    'base' => $base === null ? null : $totals[$base]->decimal(),
                    'tax_amount' => $totals[$tax]->decimal(),
                    'books_currency' => $books->currency,
                    'level' => StatementLine::TOTAL,
                ];
            }
        }

        return $rows;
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
     *
     * Every mirrored document type, both sides: invoices, credit notes and receipts, customer
     * and supplier. The sync, the tax mappers and every tax metric cover all six, so a report
     * whose whole purpose is to say that headers and lines agree cannot cover four of them and
     * leave an owner reading an empty list as "they agree everywhere".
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
            ->whereIn('invoices.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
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
                'type' => self::documentType((string) $invoice->move_type),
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
                // Ordered by the expression the Due column prints, not by the bare maturity
                // date. A line posted to a receivable account without one — a manual journal
                // entry, or a document with no payment term — is displayed with its accounting
                // date and sorted on a NULL, which Postgres puts last in an ascending order. The
                // oldest unpaid item on the page therefore appeared at the bottom of a list
                // whose whole purpose is to be worked from the top.
                'due_date' => DB::raw('coalesce(accounting_entry_lines.date_maturity, accounting_entry_lines.date)'),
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

    /**
     * The product catalogue, with the cost of the companies in scope rather than of whichever
     * company the sync happened to read in.
     *
     * `standard_price` is `company_dependent=True` in Odoo, so one mirror row cannot hold two
     * costs: `products.standard_price` holds exactly one company's — the sync user's
     * `allowed_company_ids[0]` — and a shared product carries no company of its own to say
     * which. `product_company_costs` holds the per-company value where the company-dependent
     * pass has run, and it runs only for a connection with two or more active companies,
     * because with one company the bare column IS that company's cost.
     *
     * This row used to read the bare column and label it `cost`, while
     * `InventoryMetrics::estimatedStockValue()` resolved
     * `COALESCE(product_company_costs.standard_price, products.standard_price)` against the
     * company whose stock it was valuing and `ProductController` resolves it against the
     * request's scope. Two surfaces reporting a different cost for the same product, and this
     * was the wrong one: a reader granted only the second company was served the first
     * company's figure.
     *
     * Resolved the same way as `ProductController::costsFor()`, and deliberately with the same
     * three outcomes, so the report and the product screen cannot disagree again:
     *
     *  - one company in scope, or several that agree: the figure, with the company named in
     *    `cost_company`. Where several agree the company named is the first in scope, which is
     *    the one a reader with no selector is reading as.
     *  - several that disagree: no figure and no company. Serving one of them as "the cost" is
     *    the defect; an average of two companies' costs is not the cost of anything.
     *  - no company in scope at all: no figure. Reachable only with an empty grant, where every
     *    other figure is withheld too.
     *
     * In SQL rather than in PHP because both readers of a record report take a *builder* —
     * the screen pages it and the export streams every row of it without holding them — so a
     * per-product lookup after the fact is not available to either. Both subqueries are an
     * index seek on `(product_id, company_id)`, and the second is added only for a scope wider
     * than one company, where alone it can tell a reader anything.
     */
    private function products(array $filters): array
    {
        $companyIds = $this->companies->ids();

        $query = Product::query()->with('brand:id,name')->where('active', true);

        // Company ids come from CompanyContext, which resolved them against the reader's own
        // grants; cast anyway, because these are interpolated rather than bound — a `values`
        // list of placeholders leaves Postgres with no type to infer for the join below.
        $ids = array_map(intval(...), $companyIds);

        if ($ids === []) {
            // No scope, no cost. `products.*` is named explicitly because the two selects
            // below replace Eloquent's implicit `select *`.
            $query->select('products.*')->selectRaw('null::numeric as scoped_cost, 1 as cost_variants');
        } else {
            $first = $ids[0];

            $query->select('products.*')
                ->selectRaw(
                    'COALESCE((select pcc.standard_price from product_company_costs pcc '
                    ."where pcc.product_id = products.id and pcc.company_id = {$first} limit 1), "
                    .'products.standard_price) as scoped_cost',
                );

            if (count($ids) === 1) {
                $query->selectRaw('1 as cost_variants');
            } else {
                // How many distinct costs the scope actually contains, resolved per company
                // exactly as the loop in ProductController does: the per-company row where
                // there is one, the bare column where there is not. Cast to text and
                // coalesced so that "no cost at all" counts as its own value rather than
                // disappearing — a product costed in one company and not in another does not
                // have one cost.
                $values = implode(',', array_map(static fn (int $id): string => '('.$id.')', $ids));

                $query->selectRaw(
                    "(select count(distinct coalesce(cast(coalesce(pcc.standard_price, products.standard_price) as text), '')) "
                    ."from (values {$values}) as s(company_id) "
                    .'left join product_company_costs pcc '
                    .'on pcc.product_id = products.id and pcc.company_id = s.company_id) as cost_variants',
                );
            }
        }

        $costCompany = $ids === [] ? null : ($this->companies->companies()
            ->firstWhere('id', $ids[0])?->name ?? (string) $ids[0]);

        return $this->shape(
            $query,
            fn (Product $p): array => [
                'sku' => $p->default_code,
                'name' => $p->name,
                'brand' => $p->brand?->name,
                'type' => $p->product_type,
                'unit' => $p->uom_name,
                'list_price' => (string) $p->list_price,
                'currency' => $p->currency_code,
                // Null is "there is no one cost here", never zero: Odoo has no empty cost, so
                // a 0.00 would read as a product that is genuinely free.
                'cost' => $this->agreedCost($p) === null ? null : (string) $this->agreedCost($p),
                'cost_company' => $this->agreedCost($p) === null ? null : $costCompany,
            ],
            ['name' => 'name', 'sku' => 'default_code', 'list_price' => 'list_price'],
            'name',
            'asc',
        );
    }

    /**
     * The one cost this row has, or null when the scope does not have one.
     *
     * `cost_variants` is what the query counted: more than one means the companies in scope
     * pay different amounts for this product and no single figure is true of the scope.
     */
    private function agreedCost(Product $product): ?string
    {
        /** @var int|string|null $variants */
        $variants = $product->getAttribute('cost_variants');

        if ((int) $variants > 1) {
            return null;
        }

        /** @var int|float|string|null $cost */
        $cost = $product->getAttribute('scoped_cost');

        return $cost === null ? null : (string) $cost;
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
                    /*
                     * Negative days are an expiry already passed, which is the case this report
                     * exists for. Clamping it to zero would hide it among today's — and so did
                     * the arithmetic that used to be here: a business-timezone midnight minus a
                     * UTC-midnight date cast is three hours short of a whole day, and an int cast
                     * truncates toward zero, so a batch a day past its date reported 0. Both sides
                     * go through `dayStart()`, and `floor` keeps a partial day on the negative
                     * side from rounding back towards nought. The same count, by the same
                     * expression, as the lot list on `InventoryController`.
                     */
                    'days_remaining' => $expiry === null
                        ? null
                        : (int) floor(BusinessTime::dayStart($today->toDateString())
                            ->diffInDays(BusinessTime::dayStart($expiry->toDateString()), false)),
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
                // Asked for here and not by the constructor: it needs an Odoo account to be connected,
                // and a register of the legal record does not.
                $payload = app(KpiService::class)->finance($context);
                $rows = [];

                foreach (self::flatten($payload['data'] ?? $payload) as $path => $metric) {
                    [$figure, $figureAr] = self::financialSummaryLabel($path);
                    [$basis, $basisAr] = self::financialSummaryBasis($path);

                    $rows[] = [
                        // The row's own name, in both languages. It used to be the payload's
                        // key path — `revenue / net_invoiced_sales` — which is English, is an
                        // internal name, and is the only thing in a report whose every column
                        // header is bilingual.
                        'figure' => $figure,
                        'figure_ar' => $figureAr,
                        'state' => $metric['state'],
                        'value' => $metric['value'] === null ? null : (string) $metric['value'],
                        'currency' => $metric['currency'] ?? null,
                        // What kind of figure this row holds, so a reader can tell an amount
                        // from a percentage from a subtotal of the rows above it. Without it
                        // the column added up to something that is not a figure.
                        'basis' => $basis,
                        'basis_ar' => $basisAr,
                        'reason' => $metric['detail'] ?? null,
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * The groups `KpiService::finance()` publishes, named for a reader.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const FINANCE_GROUPS = [
        'revenue' => ['Revenue', 'الإيرادات'],
        'profitability' => ['Profitability', 'الربحية'],
        'cash' => ['Cash', 'النقد'],
        'working_capital' => ['Working capital', 'رأس المال العامل'],
        'comparison' => ['Against the previous period', 'مقارنة بالفترة السابقة'],
    ];

    /**
     * The leaves that are not metrics of their own — ageing buckets and comparison legs.
     *
     * `KpiDefinitions` names every figure the finance screen computes; these are the parts a
     * figure is broken into, and they have no definition because they are not figures anybody
     * asks for on their own.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const FINANCE_LEAVES = [
        'overdue_1_30' => ['overdue 1–30 days', 'متأخر 1–30 يوماً'],
        'overdue_31_60' => ['overdue 31–60 days', 'متأخر 31–60 يوماً'],
        'overdue_61_90' => ['overdue 61–90 days', 'متأخر 61–90 يوماً'],
        'overdue_90_plus' => ['overdue more than 90 days', 'متأخر أكثر من 90 يوماً'],
        'total' => ['total', 'الإجمالي'],
        'previous' => ['previous period', 'الفترة السابقة'],
        'change' => ['change', 'التغيّر'],
        'percent' => ['change, per cent', 'التغيّر بالنسبة المئوية'],
        'points' => ['change, percentage points', 'التغيّر بالنقاط المئوية'],
    ];

    /**
     * What a row of `financial_summary` is called, in both languages.
     *
     * The report's columns are all bilingual and its rows were not: `ReportColumn::text`
     * defaults `localised: false`, and the producer poured the payload's own key path into it.
     * An Arabic-reading owner opening this one report of fifty-four got `revenue /
     * net_invoiced_sales` for every row of it.
     *
     * The name of a figure already exists in `KpiDefinitions`, in both languages, and is the
     * same name the dashboard card carries — so the report and the screen now say the same
     * thing about the same number. Where a leaf is part of a figure rather than a figure (an
     * ageing bucket, a comparison leg) the part is named here and the figure it belongs to is
     * named beside it.
     *
     * @return array{0: string, 1: string}
     */
    private static function financialSummaryLabel(string $path): array
    {
        $segments = explode(' / ', $path);
        $group = array_shift($segments) ?? '';
        [$groupEn, $groupAr] = self::FINANCE_GROUPS[$group] ?? [$group, $group];

        $definitions = KpiDefinitions::all();
        $parts = [];
        $partsAr = [];

        foreach ($segments as $segment) {
            // `current` means two different things in this payload and has to be read in
            // context: under the ageing buckets it is the receivable that is not yet due,
            // and under a comparison it is this period's own figure. One entry in the leaf
            // table would have been wrong half the time — and was, labelling
            // `comparison / net_profit / current` as "not yet due".
            if ($segment === 'current') {
                $parts[] = $group === 'comparison' ? 'this period' : 'not yet due';
                $partsAr[] = $group === 'comparison' ? 'الفترة الحالية' : 'غير مستحق بعد';

                continue;
            }

            if (isset($definitions[$segment])) {
                $parts[] = (string) $definitions[$segment]['name'];
                $partsAr[] = (string) $definitions[$segment]['name_ar'];

                continue;
            }

            [$en, $ar] = self::FINANCE_LEAVES[$segment] ?? [$segment, $segment];
            $parts[] = $en;
            $partsAr[] = $ar;
        }

        return [
            $groupEn.' — '.implode(', ', $parts),
            $groupAr.' — '.implode('، ', $partsAr),
        ];
    }

    /**
     * What kind of figure a row of `financial_summary` holds.
     *
     * Every figure in the payload — amounts, percentages, ageing buckets and their subtotal —
     * arrives in one money column. The separate `currency` column distinguishes a percentage
     * from an amount, and that is all it does: it says nothing about a row that repeats
     * another row, or a row that is the sum of the rows above it. Two consequences followed,
     * and both reach a reader who totals the column:
     *
     *  - `working_capital / receivables_ageing / total` is the sum of its five buckets, which
     *    are themselves rows. Adding the column double-counts the whole ageing.
     *  - `comparison / <figure> / current` is the same number as the figure's own row, from
     *    the same call with the same context. Adding the column counts it twice.
     *
     * Nothing is dropped: a row that is not additive says so, in both languages, rather than
     * disappearing from a report whose whole point is to list every figure including the ones
     * that are unavailable.
     *
     * @return array{0: string, 1: string}
     */
    private static function financialSummaryBasis(string $path): array
    {
        $segments = explode(' / ', $path);
        $leaf = (string) end($segments);

        return match (true) {
            // The same figure as its own row above, from the same call. Here so that the
            // comparison block is complete, not as a second reading of the period.
            $segments[0] === 'comparison' && $leaf === 'current' => [
                'Repeats the figure\'s own row above — not a second amount',
                'يكرر صف الرقم نفسه أعلاه — وليس مبلغاً ثانياً',
            ],
            $leaf === 'total' => [
                'Subtotal of the rows above it — do not add it to them',
                'مجموع فرعي للصفوف أعلاه — لا تجمعه معها',
            ],
            $leaf === 'percent' || str_ends_with($leaf, '_percent') => ['Percentage', 'نسبة مئوية'],
            $leaf === 'points' => ['Percentage points', 'نقاط مئوية'],
            $leaf === 'change' => ['Change in the amount', 'التغيّر في المبلغ'],
            $leaf === 'previous' => [
                'The previous period\'s amount, not this one\'s',
                'مبلغ الفترة السابقة، لا الحالية',
            ],
            default => ['Amount', 'مبلغ'],
        };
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

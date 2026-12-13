<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Models\AccountingEntryLine;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Turns a report key into rows.
 *
 * Rows are yielded, not collected: a 100,000-row stock export must not be assembled in memory
 * before a single byte is written. Columns are decided once, up front, from the caller's
 * permissions — so a column the caller may not see is absent from the header as well as the
 * data, rather than present and blank, which would still disclose that the figure exists.
 */
final class ReportData
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly KpiService $kpis,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, headers: list<string>, rows: Generator, title: string}
     */
    public function build(string $key, array $filters, array $permissions, bool $isOwner): array
    {
        $can = fn (string $permission): bool => $isOwner || in_array($permission, $permissions, true);

        return match ($key) {
            'sales_orders' => $this->salesOrders($filters),
            'invoices' => $this->invoices($filters),
            'receivables_ageing' => $this->receivablesAgeing($filters),
            'inventory_balances' => $this->inventoryBalances($filters, $can(Permissions::INVENTORY_VIEW_VALUATION)),
            'products' => $this->products($filters, $can(Permissions::PRODUCTS_VIEW_COST)),
            'financial_summary' => $this->financialSummary($filters),
            default => throw new \InvalidArgumentException("Unknown report '{$key}'."),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function salesOrders(array $filters): array
    {
        $query = SalesOrder::query()
            ->whereIn('state', ['sale', 'done'])
            // date_order is a timestamp, so a bare 'to' date means midnight that morning and the
            // export silently loses the whole last day of the range it is named after.
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('date_order', '>=', BusinessTime::dayStart($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('date_order', '<', BusinessTime::dayStart($to)->addDay()))
            ->orderBy('date_order');

        return [
            'title' => 'Sales orders',
            'columns' => ['number', 'date', 'customer', 'state', 'invoice_status', 'currency', 'untaxed', 'tax', 'total', 'salesperson'],
            'headers' => ['Order', 'Date', 'Customer', 'State', 'Invoicing', 'Currency', 'Untaxed', 'Tax', 'Total', 'Salesperson'],
            'rows' => (function () use ($query): Generator {
                foreach ($query->lazy(500) as $order) {
                    yield [
                        $order->name,
                        $order->date_order?->toDateString(),
                        $order->partner_name,
                        $order->state,
                        $order->invoice_status,
                        $order->currency_code,
                        (string) $order->amount_untaxed,
                        (string) $order->amount_tax,
                        (string) $order->amount_total,
                        $order->salesperson_name,
                    ];
                }
            })(),
        ];
    }

    private function invoices(array $filters): array
    {
        $query = Invoice::query()
            ->whereIn('move_type', ['out_invoice', 'out_refund'])
            ->where('state', 'posted')
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_date', '<=', $to))
            ->orderBy('invoice_date');

        return [
            'title' => 'Customer invoices',
            // Two currencies in one file, so each column says which it is in. `amount_total` is
            // the document's own currency; `amount_total_signed` is Odoo's company-currency
            // figure, which for a 4,748 OMR invoice reads 45,310 AED. A single "Currency"
            // column beside both would have anyone summing the wrong one.
            'columns' => [
                'number', 'date', 'due_date', 'customer', 'type', 'payment_state',
                'document_currency', 'total', 'outstanding',
                'company_currency', 'signed_total_company',
            ],
            'headers' => [
                'Invoice', 'Date', 'Due', 'Customer', 'Type', 'Payment',
                'Document currency', 'Total (document)', 'Outstanding (document)',
                'Company currency', 'Signed total (company currency)',
            ],
            'rows' => (function () use ($query): Generator {
                foreach ($query->lazy(500) as $invoice) {
                    yield [
                        $invoice->name,
                        $invoice->invoice_date?->toDateString(),
                        $invoice->invoice_date_due?->toDateString(),
                        $invoice->partner_name,
                        $invoice->move_type === 'out_refund' ? 'Credit note' : 'Invoice',
                        $invoice->payment_state,
                        $invoice->currency_code,
                        (string) $invoice->amount_total,
                        (string) $invoice->amount_residual,
                        $invoice->company_currency_code,
                        // The signed figure is what totals correctly — a credit note is negative
                        // — and it is already in company currency, hence its own column.
                        (string) $invoice->amount_total_signed,
                    ];
                }
            })(),
        ];
    }

    /**
     * One row per still-open receivable line, as at the report's own as-of date.
     *
     * Three things here have to agree with `FinanceMetrics::receivablesAgeing()`, and none of
     * them used to. The amount is the line's residual as at the as-of date, not `debit -
     * credit`, so an invoice settled before that date is absent rather than listed at its
     * full value beside its own payment. "Days overdue" is counted from the as-of date, not
     * from `now()`, so a report run about March does not describe March's debts as being
     * however overdue they are today. And the customer column carries the customer's name
     * rather than a local database row id, which is what it printed before.
     */
    private function receivablesAgeing(array $filters): array
    {
        $asOf = CarbonImmutable::parse($filters['to'] ?? CarbonImmutable::now()->toDateString())
            ->startOfDay();
        $residual = AccountingEntryLine::residualAsOfSql("'".$asOf->toDateString()."'::date");

        $query = AccountingEntryLine::query()
            ->posted()
            ->receivable()
            ->where('accounting_entry_lines.date', '<=', $asOf->toDateString())
            ->whereRaw("{$residual} <> 0")
            ->leftJoin('partners', 'partners.id', '=', 'accounting_entry_lines.partner_id')
            ->orderBy('accounting_entry_lines.date_maturity')
            ->select([
                'accounting_entry_lines.*',
                'partners.name as customer_name',
                DB::raw("{$residual} as residual_as_of"),
            ]);

        return [
            'title' => 'Receivables ageing',
            'columns' => ['document', 'customer', 'date', 'due_date', 'days_overdue', 'currency', 'balance'],
            'headers' => ['Document', 'Customer', 'Date', 'Due', 'Days overdue', 'Currency', 'Balance'],
            'rows' => (function () use ($query, $asOf): Generator {
                // lazyById, not lazy: lazy() pages with OFFSET, which both re-sorts the whole
                // table per page and shifts under a concurrent insert, so a row can be
                // emitted twice or skipped.
                foreach ($query->lazyById(500, 'accounting_entry_lines.id') as $line) {
                    $due = $line->date_maturity ?? $line->date;

                    yield [
                        $line->move_name,
                        $line->customer_name,
                        $line->date?->toDateString(),
                        $due?->toDateString(),
                        $due !== null && $due->lessThan($asOf) ? (int) $due->diffInDays($asOf) : 0,
                        $line->company_currency_code,
                        (string) BigDecimal::of((string) $line->residual_as_of),
                    ];
                }
            })(),
        ];
    }

    private function inventoryBalances(array $filters, bool $withValue): array
    {
        $query = InventoryBalance::query()
            ->physical()
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->leftJoin('inventory_lots', 'inventory_lots.id', '=', 'inventory_balances.inventory_lot_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'inventory_balances.warehouse_id')
            ->where('inventory_balances.quantity', '>', 0)
            ->orderBy('products.name')
            ->select([
                'inventory_balances.*',
                'products.name as product_name',
                'products.default_code as product_sku',
                'inventory_lots.name as lot_name',
                'inventory_lots.expiration_date as lot_expiry',
                'warehouses.name as warehouse_name',
            ]);

        $columns = ['sku', 'product', 'warehouse', 'lot', 'expiry', 'quantity', 'reserved', 'available'];
        $headers = ['SKU', 'Product', 'Warehouse', 'Lot', 'Expiry', 'Quantity', 'Reserved', 'Available'];

        if ($withValue) {
            $columns[] = 'value';
            $columns[] = 'value_currency';
            $headers[] = 'Value';
            $headers[] = 'Value currency';
        }

        return [
            'title' => 'Stock on hand',
            'columns' => $columns,
            'headers' => $headers,
            'rows' => (function () use ($query, $withValue): Generator {
                foreach ($query->lazy(500) as $row) {
                    $line = [
                        $row->product_sku,
                        $row->product_name,
                        $row->warehouse_name,
                        $row->lot_name,
                        $row->lot_expiry,
                        (string) $row->quantity,
                        (string) $row->reserved_quantity,
                        (string) $row->available_quantity,
                    ];

                    if ($withValue) {
                        $line[] = $row->value === null ? '' : (string) $row->value;
                        $line[] = $row->currency_code;
                    }

                    yield $line;
                }
            })(),
        ];
    }

    private function products(array $filters, bool $withCost): array
    {
        $query = Product::query()
            ->with('brand:id,name')
            ->where('active', true)
            ->orderBy('name');

        $columns = ['sku', 'name', 'brand', 'type', 'unit', 'list_price', 'currency'];
        $headers = ['SKU', 'Product', 'Brand', 'Type', 'Unit', 'Price', 'Currency'];

        if ($withCost) {
            $columns[] = 'cost';
            $headers[] = 'Cost';
        }

        return [
            'title' => 'Products',
            'columns' => $columns,
            'headers' => $headers,
            'rows' => (function () use ($query, $withCost): Generator {
                foreach ($query->lazy(500) as $product) {
                    $line = [
                        $product->default_code,
                        $product->name,
                        $product->brand?->name,
                        $product->product_type,
                        $product->uom_name,
                        (string) $product->list_price,
                        $product->currency_code,
                    ];

                    if ($withCost) {
                        $line[] = (string) $product->standard_price;
                    }

                    yield $line;
                }
            })(),
        ];
    }

    /**
     * The dashboard's own figures, flattened — including the ones that came back unavailable,
     * each with its reason. An export that silently dropped them would read as a complete
     * financial picture when it is not.
     */
    private function financialSummary(array $filters): array
    {
        $range = DateRange::of($filters['from'] ?? now()->startOfMonth(), $filters['to'] ?? now());
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $payload = $this->kpis->finance($context);

        return [
            'title' => 'Financial summary',
            'columns' => ['figure', 'state', 'value', 'currency', 'reason'],
            'headers' => ['Figure', 'State', 'Value', 'Currency', 'If unavailable, why'],
            'rows' => (function () use ($payload): Generator {
                foreach ($this->flatten($payload['data'] ?? $payload) as $label => $metric) {
                    if (! self::isMetric($metric)) {
                        continue;
                    }

                    yield [
                        $label,
                        $metric['state'],
                        $metric['value'] === null ? '' : (string) $metric['value'],
                        $metric['currency'] ?? '',
                        $metric['detail'] ?? '',
                    ];
                }
            })(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function flatten(array $payload, string $prefix = ''): array
    {
        $flat = [];

        foreach ($payload as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            // The freshness block lives under `meta` and carries a `state` of its own, from a
            // different vocabulary: 'stale' is not one of a metric's states. Without this it
            // was flattened like a figure and exported as a row named "meta / freshness" with
            // state "stale" and no value, which is not a financial figure and reads as though
            // the platform had invented a fourth metric state.
            if ($prefix === '' && $key === 'meta') {
                continue;
            }

            $label = $prefix === '' ? (string) $key : $prefix.' / '.$key;

            if (self::isMetric($value)) {
                $flat[$label] = $value;

                continue;
            }

            $flat = [...$flat, ...$this->flatten($value, $label)];
        }

        return $flat;
    }

    /**
     * A metric envelope, as Metric::jsonSerialize writes one: a state and a value, the value
     * being null when there is none. A `state` alone is not enough — other blocks have one.
     *
     * @param  mixed  $value
     */
    private static function isMetric($value): bool
    {
        return is_array($value)
            && array_key_exists('state', $value)
            && array_key_exists('value', $value);
    }
}

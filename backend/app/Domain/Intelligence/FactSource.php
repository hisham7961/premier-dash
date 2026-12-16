<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The record sets every metric is measured over.
 *
 * A metric names exactly one source. Two metrics from different sources are never added
 * together and are never computed in the same SQL statement — the engine runs one query per
 * source and merges the results on the dimension key. That is what stops confirmed order value
 * and invoiced revenue from being summed into a figure that double-counts the same trade at two
 * stages of its life.
 *
 * Every source filters on the resolved company scope from `MetricContext`, which `CompanyContext`
 * has already checked against the caller's access. The global `CompanyScope` is bypassed here
 * because these are joined aliases rather than plain model queries, so the scope is applied
 * explicitly and from the same authorised list — exactly as `SalesMetrics` does.
 */
final class FactSource
{
    public const SALES_LINES = 'sales_lines';

    public const SALES_ORDERS = 'sales_orders';

    public const INVOICE_LINES = 'invoice_lines';

    public const INVOICES = 'invoices';

    public const PAYMENTS = 'payments';

    /**
     * The tax lines Odoo posted, one per tax per document.
     *
     * Unlike every other source here, this one carries both sides of the trade: output tax on
     * customer documents and input tax on supplier ones. A tax return needs both, and keeping
     * them in separate sources would mean a figure could never be netted without summing
     * across two queries. The `tax_direction` dimension tells them apart, and each metric
     * says which side it counts.
     *
     * Its money is read in the company's own currency, not the document's. A return is filed
     * in the company's currency by definition, and Odoo records the taxable base in that
     * currency alone — deriving a document-currency base would mean recomputing an exchange
     * rate Odoo already applied.
     */
    public const TAX_LINES = 'tax_lines';

    /**
     * Stock as the last sync left it. This source deliberately ignores the date range: a balance
     * has no period, and filtering a snapshot by "last month" would silently answer a different
     * question from the one asked.
     */
    public const INVENTORY = 'inventory';

    /**
     * Lines of confirmed purchase orders — what the business agreed to buy, and at what cost.
     *
     * §16 asks for purchasing costs and supplier performance. Both were already in the mirror:
     * `purchase_orders` and `purchase_order_items` have synced since V2, and nothing in the
     * analytics engine could read them, so the figures existed as rows and not as answers.
     *
     * Kept apart from the sales sources for the reason this class exists: a purchase and a sale
     * are both trade and they are not the same trade. No metric spans the two, and no single
     * query mixes them.
     */
    public const PURCHASE_LINES = 'purchase_lines';

    /** Confirmed purchase orders themselves, for the figures that count documents and suppliers. */
    public const PURCHASE_ORDERS = 'purchase_orders';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::SALES_LINES, self::SALES_ORDERS, self::INVOICE_LINES, self::INVOICES,
            self::PAYMENTS, self::TAX_LINES, self::INVENTORY,
            self::PURCHASE_LINES, self::PURCHASE_ORDERS,
        ];
    }

    public static function valid(string $source): bool
    {
        return in_array($source, self::all(), true);
    }

    /**
     * The fact table's alias is always `f`; its header table, where one exists, is always `h`.
     * Dimension and metric expressions are written against those two aliases alone.
     */
    public static function factAlias(): string
    {
        return 'f';
    }

    /** The column carrying each row's own ISO currency code, or null for countable-only sources. */
    public static function currencyColumn(string $source): string
    {
        return match ($source) {
            self::SALES_LINES, self::SALES_ORDERS, self::INVOICE_LINES, self::PAYMENTS, self::INVENTORY,
            self::PURCHASE_LINES, self::PURCHASE_ORDERS => 'f.currency_code',
            /*
             * The company's currency, not the document's. Every money metric on the invoice
             * header reads an `amount_*_signed` column, and Odoo writes those in the company's
             * own currency — `InvoiceMapper` says so where it maps them. Reading them under
             * `f.currency_code` labels a figure that is already in dinars with the dirham the
             * document happened to be raised in, and then converts it again at that rate.
             */
            self::INVOICES => 'f.company_currency_code',
            // The company's currency, not the document's: see the constant's own note.
            self::TAX_LINES => 'f.company_currency_code',
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * SQL producing the business-local calendar date each row belongs to.
     *
     * Timestamp columns are read through the business timezone; date columns carry no time and
     * need no conversion. Getting this wrong moves an order placed at 01:00 in Kuwait into the
     * previous day, so the chart stops adding up to the headline.
     */
    public static function dateExpression(string $source): string
    {
        return match ($source) {
            self::SALES_LINES => BusinessTime::localDate('f.order_date'),
            self::SALES_ORDERS => BusinessTime::localDate('f.date_order'),
            self::INVOICE_LINES => 'f.invoice_date',
            self::INVOICES => 'f.invoice_date',
            self::PAYMENTS => 'f.date',
            self::TAX_LINES => 'f.invoice_date',
            self::INVENTORY => 'f.inventory_date',
            self::PURCHASE_LINES => BusinessTime::localDate('f.order_date'),
            self::PURCHASE_ORDERS => BusinessTime::localDate('f.date_order'),
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * SQL producing the row's instant in business-local wall-clock time, for the hourly grain.
     *
     * Sources whose date basis is a plain date cannot be grouped by hour; `supportsHour()` says so
     * and `AnalyticsQuery` refuses the combination rather than inventing midnight for every row.
     */
    public static function timestampExpression(string $source): string
    {
        return match ($source) {
            self::SALES_LINES => BusinessTime::local('f.order_date'),
            self::SALES_ORDERS => BusinessTime::local('f.date_order'),
            default => throw new \InvalidArgumentException("Fact source '{$source}' records no time of day."),
        };
    }

    /**
     * A snapshot source answers "as things stand", not "during a period". The query engine does not
     * apply the date range to one, and refuses a time grain over it.
     */
    public static function isSnapshot(string $source): bool
    {
        return $source === self::INVENTORY;
    }

    public static function supportsHour(string $source): bool
    {
        return in_array($source, [self::SALES_LINES, self::SALES_ORDERS], true);
    }

    /** Which date each source's figures are measured on, for display beside the figures. */
    public static function dateBasis(string $source): string
    {
        return match ($source) {
            self::SALES_LINES, self::SALES_ORDERS => 'order_date',
            self::INVOICE_LINES, self::INVOICES, self::TAX_LINES => 'invoice_date',
            self::PAYMENTS => 'payment_date',
            self::INVENTORY => 'as_of_last_sync',
            self::PURCHASE_LINES, self::PURCHASE_ORDERS => 'order_date',
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * The table expression each source reads from, with the fact aliased `f` and its header, where
     * there is one, aliased `h`.
     *
     * Returned as text so the dimension and metric joins can be appended to it. Every character of
     * it is written in this file and in the two registries; nothing here is ever assembled from
     * request input, which is why the engine can afford a raw FROM clause at all. Values — company
     * ids, dates, filter values — are bound as parameters in the WHERE clause below.
     */
    private static function fromExpression(string $source): string
    {
        return match ($source) {
            self::SALES_LINES => 'sales_order_items as f inner join sales_orders as h on h.id = f.sales_order_id',
            self::SALES_ORDERS => 'sales_orders as f',
            self::INVOICE_LINES => 'invoice_items as f inner join invoices as h on h.id = f.invoice_id',
            self::INVOICES => 'invoices as f',
            self::PAYMENTS => 'payments as f',
            self::TAX_LINES => 'invoice_taxes as f inner join invoices as h on h.id = f.invoice_id',
            self::INVENTORY => 'inventory_balances as f',
            self::PURCHASE_LINES => 'purchase_order_items as f inner join purchase_orders as h on h.id = f.purchase_order_id',
            self::PURCHASE_ORDERS => 'purchase_orders as f',
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * The filtered record set, as a query builder with the fact aliased `f`.
     *
     * The date range is applied in UTC for timestamp columns and as plain dates for date columns,
     * so the two kinds of source cover exactly the same business days. A snapshot source takes no
     * date filter at all.
     *
     * @param  list<array{alias: string, sql: string}>  $joins  Extra joins the dimensions and metrics
     *                                                          need, already deduplicated by alias by the caller.
     */
    public static function query(string $source, MetricContext $context, array $joins = []): Builder
    {
        $from = self::fromExpression($source);

        foreach ($joins as $join) {
            $from .= ' '.$join['sql'];
        }

        $query = DB::query()->fromRaw($from)->whereIn('f.company_id', $context->companyIds);

        $range = $context->range;

        return match ($source) {
            self::SALES_LINES => $query
                ->whereNull('f.removed_at')
                ->whereNull('h.removed_at')
                ->whereNull('f.display_type')
                ->whereIn('h.state', SalesOrder::ELIGIBLE_STATES)
                ->where('f.order_date', '>=', $range->utcStart())
                ->where('f.order_date', '<', $range->utcEndExclusive()),

            self::SALES_ORDERS => $query
                ->whereNull('f.removed_at')
                ->whereIn('f.state', SalesOrder::ELIGIBLE_STATES)
                ->where('f.date_order', '>=', $range->utcStart())
                ->where('f.date_order', '<', $range->utcEndExclusive()),

            self::INVOICE_LINES => $query
                ->whereNull('f.removed_at')
                ->whereNull('h.removed_at')
                ->where('h.state', 'posted')
                ->whereIn('h.move_type', Invoice::CUSTOMER_TYPES)
                ->whereNotNull('f.invoice_date')
                ->where('f.invoice_date', '>=', $range->startDate())
                ->where('f.invoice_date', '<=', $range->endDate()),

            self::INVOICES => $query
                ->whereNull('f.removed_at')
                ->where('f.state', 'posted')
                ->whereIn('f.move_type', Invoice::CUSTOMER_TYPES)
                ->whereNotNull('f.invoice_date')
                ->where('f.invoice_date', '>=', $range->startDate())
                ->where('f.invoice_date', '<=', $range->endDate()),

            /*
             * The same five conditions as `Payment::scopeCollections`, and for the same reasons.
             * Restating a definition is how two surfaces come to disagree, so if this list and
             * that scope ever diverge again, `CollectionsDefinitionTest` fails rather than the
             * owner reading two different figures under one word.
             *
             * Internal transfers move money between the owner's own accounts; counting them as
             * collections inflates the figure by the size of the business's own housekeeping.
             * `partner_type` is the condition the engine used to omit: an overpaid supplier
             * refunding the difference raises an inbound payment too, and that is a purchase
             * being partly unwound, not a customer paying. Odoo also leaves the column empty on a
             * payment raised outside either flow, and `= 'customer'` drops those with it — an
             * unclassified row is not evidence of a collection.
             */
            self::PAYMENTS => $query
                ->whereNull('f.removed_at')
                ->whereIn('f.state', Payment::SETTLED_STATES)
                ->where('f.is_internal_transfer', false)
                ->where('f.payment_type', 'inbound')
                ->where('f.partner_type', 'customer')
                ->whereNotNull('f.date')
                ->where('f.date', '>=', $range->startDate())
                ->where('f.date', '<=', $range->endDate()),

            // Both sides of the trade, and posted documents only: a draft bill has charged
            // nobody anything, and a return filed from drafts would be a forecast.
            self::TAX_LINES => $query
                ->whereNull('f.removed_at')
                ->whereNull('h.removed_at')
                ->where('f.move_state', 'posted')
                ->whereNotNull('f.invoice_date')
                ->where('f.invoice_date', '>=', $range->startDate())
                ->where('f.invoice_date', '<=', $range->endDate()),

            /*
             * The same condition as `InventoryBalance::scopePhysical`, which is the house rule and
             * explains it. Usage alone: a `view` location, the one that would double count its
             * children, is excluded by that word, and a quant resting at the top of a nested
             * warehouse is stock like any other. `StockOnHandDefinitionTest` fails if this arm and
             * that scope ever stop agreeing.
             */
            self::INVENTORY => $query
                ->whereNull('f.removed_at')
                ->where('f.location_usage', 'internal'),

            /*
             * Confirmed purchases only, which is the same bar the sales sources set: `purchase`
             * and `done` are what `PurchaseOrder::ELIGIBLE_STATES` names, and a request for
             * quotation commits the business to nothing. Counting one as a purchasing cost would
             * put money against a period in which nobody agreed to spend it.
             */
            self::PURCHASE_LINES => $query
                ->whereNull('f.removed_at')
                ->whereNull('h.removed_at')
                ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
                ->where('f.order_date', '>=', $range->utcStart())
                ->where('f.order_date', '<', $range->utcEndExclusive()),

            self::PURCHASE_ORDERS => $query
                ->whereNull('f.removed_at')
                ->whereIn('f.state', PurchaseOrder::ELIGIBLE_STATES)
                ->where('f.date_order', '>=', $range->utcStart())
                ->where('f.date_order', '<', $range->utcEndExclusive()),

            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * The synchronisation steps a source's rows are written by.
     *
     * Used to ask the mirror how far back it has actually been read for this source. A source
     * built over a join answers for both halves: an invoice line is only in the mirror if the
     * invoice step and the line step have each reached that period, so the narrower of the two
     * is what the figures can honestly claim.
     *
     * @return list<string>
     */
    public static function syncSteps(string $source): array
    {
        return match ($source) {
            self::SALES_LINES => ['sales_orders', 'sales_order_lines'],
            self::SALES_ORDERS => ['sales_orders'],
            self::INVOICE_LINES => ['invoices', 'invoice_items'],
            self::INVOICES => ['invoices'],
            self::PAYMENTS => ['payments'],
            self::TAX_LINES => ['invoices', 'invoice_taxes'],
            self::INVENTORY => ['quants'],
            self::PURCHASE_LINES => ['purchase_orders', 'purchase_order_lines'],
            self::PURCHASE_ORDERS => ['purchase_orders'],
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * A one-line description of what a source counts, shown on screen so the owner can see which
     * records a figure was drawn from without reading the code.
     *
     * @return array{en: string, ar: string}
     */
    public static function describe(string $source): array
    {
        return match ($source) {
            self::SALES_LINES => [
                'en' => 'Lines of confirmed sales orders (state Sale or Done), excluding section and note rows, measured on the order date.',
                'ar' => 'بنود طلبات البيع المؤكدة (حالة «مؤكد» أو «منتهٍ»)، باستثناء صفوف الأقسام والملاحظات، ومقاسة على تاريخ الطلب.',
            ],
            self::SALES_ORDERS => [
                'en' => 'Confirmed sales orders (state Sale or Done), measured on the order date.',
                'ar' => 'طلبات البيع المؤكدة (حالة «مؤكد» أو «منتهٍ»)، مقاسة على تاريخ الطلب.',
            ],
            self::TAX_LINES => [
                'en' => 'The tax lines Odoo posted on posted customer and supplier documents — one per tax per document, carrying the tax\'s own base and amount in the company\'s currency — measured on the document date.',
                'ar' => 'السطور الضريبية التي رحَّلها أودو على مستندات العملاء والموردين المرحَّلة — سطر لكل ضريبة في كل مستند، يحمل وعاء الضريبة ومبلغها بعملة الشركة — ومقاسة على تاريخ المستند.',
            ],
            self::INVOICE_LINES => [
                'en' => 'Lines of posted customer invoices and credit notes, measured on the invoice date.',
                'ar' => 'بنود فواتير العملاء وإشعارات الدائن المرحَّلة، مقاسة على تاريخ الفاتورة.',
            ],
            self::INVOICES => [
                'en' => 'Posted customer invoices and credit notes, measured on the invoice date.',
                'ar' => 'فواتير العملاء وإشعارات الدائن المرحَّلة، مقاسة على تاريخ الفاتورة.',
            ],
            self::PAYMENTS => [
                'en' => 'Settled inbound customer payments, excluding internal transfers, measured on the payment date.',
                'ar' => 'مدفوعات العملاء الواردة المسوّاة، باستثناء التحويلات الداخلية، مقاسة على تاريخ الدفع.',
            ],
            self::INVENTORY => [
                'en' => 'Stock held in internal locations, as the last synchronisation recorded it. Not filtered by the reporting period, because a balance has no period.',
                'ar' => 'المخزون الموجود في المواقع الداخلية كما سجَّلته آخر مزامنة. لا يُرشَّح بفترة التقرير، لأن الرصيد لا فترة له.',
            ],
            self::PURCHASE_LINES => [
                'en' => 'Lines of confirmed purchase orders (state Purchase or Done), measured on the order date.',
                'ar' => 'بنود أوامر الشراء المؤكدة (حالة «شراء» أو «منتهٍ»)، مقاسة على تاريخ الأمر.',
            ],
            self::PURCHASE_ORDERS => [
                'en' => 'Confirmed purchase orders (state Purchase or Done), measured on the order date.',
                'ar' => 'أوامر الشراء المؤكدة (حالة «شراء» أو «منتهٍ»)، مقاسة على تاريخ الأمر.',
            ],

            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }
}

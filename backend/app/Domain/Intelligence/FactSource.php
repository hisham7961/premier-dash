<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Business\RevenueCategory;
use App\Domain\Business\RevenueClassification;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\Heard;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\WhatALineBrought;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Support\LastCounted;
use App\Domain\Support\ReadOnce;
use App\Models\AccountingEntryLine;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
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
     * Subscriptions as they stand — V3 §17.
     *
     * Confirmed sales orders that say they are subscriptions. On the shape Odoo 17 and newer use
     * there is no subscription record to read: a subscription *is* one of these orders, so this
     * source is `sales_orders` narrowed to them rather than a table of its own.
     *
     * A snapshot, like `INVENTORY`, and for a stronger reason than inventory has. The mirror holds
     * the subscriptions' *current* state and no history of it: a contract that ended last month now
     * reads `6_churn`, and nothing records what it was worth before it did. So "what is the
     * recurring revenue now" is answerable and "what was it in March" is not — and a source that
     * accepted the date range would answer the second question with the first question's number.
     * §58 forbids fabricating a financial result; silently reinterpreting the period is how that
     * happens without anybody deciding to.
     *
     * `is_subscription IS TRUE` and never `<> false`. The column is nullable because a database
     * without Odoo's subscription module does not have the field at all, and null there means "not
     * read", which is not the same fact as "not a subscription".
     */
    public const SUBSCRIPTIONS = 'subscriptions';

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

    /**
     * Outgoing transfers — what was promised a customer, and when it actually left.
     *
     * §19 asks for delivery performance and §16 for supplier performance, and one pair of columns
     * answers both: `scheduled_date` is the day the transfer was committed for, `date_done` the day
     * it happened. Neither order table carries the second, which is why no sales or purchase source
     * could answer either question — a sales order records what was promised and never records what
     * arrived.
     *
     * Deliveries and receipts are two sources rather than one with a direction column, for two
     * reasons. A single on-time rate mixing customer deliveries with supplier receipts answers
     * neither question. And the two are read under different permissions: were they one source, a
     * user who may see sales could learn which suppliers the business buys from by grouping it by
     * counterparty, because the rows a group is built from are the source's, not the metric's.
     */
    public const DELIVERIES = 'deliveries';

    /** Incoming transfers — what a supplier committed to, and when it arrived. */
    public const RECEIPTS = 'receipts';

    /**
     * Goods that physically came back — customer returns, as stock moved, not as money refunded.
     *
     * §19 asks for returns, and the registry has answered that since V2 with `returned_qty`,
     * `returned_value` and `return_rate`, all three read off credit-note lines. Those are the right
     * answer to the money question and the wrong answer to the goods question, and
     * `StockMoveMapper`'s own docblock has said so the whole time: "a credit note may be a price
     * correction with no goods returned, and goods may come back without one." A retailer asking
     * how much came back is asking about the second, and nothing analytical could answer it:
     * `inventory_movements` has carried `is_return` since V2 and was read by exactly one line of
     * one controller.
     *
     * Hence a source of its own rather than a filter on a wider one. `inventory_movements` holds
     * every goods movement there is — internal transfers between a company's own shelves, scrap,
     * inventory adjustments, receipts from suppliers — and a group's rows come from the source, so
     * a source over all of them would let a sales reader read the warehouse's internal structure
     * out of a returns report by grouping it. What the permission names is returns; what the source
     * holds is returns.
     *
     * Three conditions. `is_return` is Odoo's own mark, set by `StockMoveMapper` from
     * `origin_returned_move_id` where the field is exposed and from the customer-to-internal
     * direction where it is not. `state = 'done'` is what separates goods that came back from goods
     * someone intends to send back: a return in any other state is a plan, and counting a plan as a
     * return would overstate the figure in the period a customer changed their mind in. And a
     * removed row is excluded, as everywhere else.
     *
     * It records no money, deliberately. The value of a return is the credit note's, and publishing
     * a second return figure in money — valued at what, cost or list? — beside the one the finance
     * screens already carry is how an owner comes to have two answers to one question. The
     * quantity is the goods; the money is `returned_value`; both say which they are.
     */
    public const RETURNED_GOODS = 'returned_goods';

    /**
     * Posted journal lines on expense accounts — the cost side of the general ledger.
     *
     * §18 asks for operating expenses, and the figure itself was never missing: the dashboard has
     * published `operating_expenses` from these same lines since V2. What was missing is the only
     * thing an owner actually asks next, which is what the money went on. The ledger engine groups
     * expenses by nothing, so the total stood alone, and the mirror had carried `account_odoo_id`
     * on every line and a whole `accounting_accounts` table beside it the entire time.
     *
     * Narrowed to `internal_group = 'expense'` in the source rather than in the metric, and that
     * is a disclosure boundary and not a convenience. A group's rows come from the source, so a
     * source over the whole ledger would let a holder of `finance.view_expenses` read the bank and
     * receivable accounts out of an expense report simply by grouping it by account. Expense lines
     * are what the permission names; expense lines are what the source holds.
     *
     * Cost of revenue is excluded here too, and the name says so rather than leaving it to be
     * discovered. Odoo files cost of goods sold under `expense_direct_cost`, which is an expense
     * account by its own classification, so `internal_group = 'expense'` picks it up; leaving it
     * in would subtract it twice, because net profit is revenue less cost of sales less operating
     * expenses and cost of sales has already been taken off by then. Excluding it in the source
     * rather than in each metric also keeps it out of the groups: an expense report cut by account
     * would otherwise carry a cost-of-goods row reading nought, which is true and useless.
     */
    public const OPERATING_EXPENSE_LINES = 'operating_expense_lines';

    /**
     * Posted journal lines on income accounts - the revenue side of the general ledger.
     *
     * The mirror image of the source above, and it exists for the same reason one milestone later.
     * `FinanceMetrics::ledgerRevenue()` has published this total since V2 - credits less debits on
     * income accounts, the figure that ties to the trial balance - and the ledger engine groups by
     * nothing, so an owner could see that 10,000 dinars came in and never see what it came in from.
     *
     * V3 §37 is what made that a gap rather than a shortcoming: it asks for budgets by revenue
     * category, and a budget needs a measured actual. With no source over income lines there was no
     * way to measure one, which is why §37's revenue-category scope shipped declared and refused.
     *
     * Narrowed to `internal_group = 'income'` in the source rather than in the metric, which is the
     * same disclosure boundary the expense source draws: a group's rows come from the source, so a
     * source over the whole ledger would let a reader group an income report by account and read
     * the bank and receivable accounts out of it.
     *
     * Other income is NOT excluded, and that is a deliberate difference from the expense source's
     * treatment of cost of revenue. The two exclusions would not be symmetric: cost of revenue is
     * taken off elsewhere in the dashboard's own profit arithmetic, so leaving it in the expense
     * figure would subtract it twice, whereas nothing subtracts other income anywhere. Excluding it
     * here would put this source a few dinars below the dashboard's own ledger-revenue figure for
     * no reason an owner could discover. `income_other` is a category instead - Odoo types those
     * accounts itself - so the distinction is available as a row rather than imposed as an absence.
     */
    public const INCOME_LINES = 'income_lines';

    /**
     * Posted journal lines on income and on expense accounts together, for what is left of the one
     * after the other.
     *
     * It is behind the permission for profit and holds the salaries of whoever may not see them, as
     * the profit on the dashboard does. So it is divided by company, by connection and by time, and by
     * nothing that would take one expense apart from another.
     */
    public const RESULT_LINES = 'result_lines';

    /** What the sources tell of an order, each by the key of its own order. */
    private const array OF_AN_ORDER = ['returns', 'charges', 'refunds', 'disputes', 'parcels'];

    /**
     * Everything a figure is counted over: the records of the mirror, and what the sources of a company tell
     * ({@see ToldSources}), which is kept apart from them by being asked for by company and not by book.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [...self::ofTheMirror(), ...array_keys(ToldSources::all())];
    }

    /** Whether it is told by the sources of a company, and not read out of Odoo. */
    public static function isTold(string $source): bool
    {
        return ToldSources::find($source) !== null;
    }

    /** @return list<string> */
    public static function ofTheMirror(): array
    {
        return [
            self::SALES_LINES, self::SALES_ORDERS, self::INVOICE_LINES, self::INVOICES,
            self::PAYMENTS, self::TAX_LINES, self::INVENTORY, self::SUBSCRIPTIONS,
            self::PURCHASE_LINES, self::PURCHASE_ORDERS,
            self::DELIVERIES, self::RECEIPTS, self::RETURNED_GOODS,
            self::OPERATING_EXPENSE_LINES, self::INCOME_LINES, self::RESULT_LINES,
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
        if (($told = ToldSources::find($source)) !== null) {
            return $told->currency ?? throw new \InvalidArgumentException("Fact source '{$source}' records no amounts, so it has no currency column.");
        }

        return match ($source) {
            self::SALES_LINES, self::SALES_ORDERS, self::INVOICE_LINES, self::PAYMENTS, self::INVENTORY,
            self::PURCHASE_LINES, self::PURCHASE_ORDERS, self::SUBSCRIPTIONS => 'f.currency_code',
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
            /*
             * Debit and credit are in the company's currency — Odoo's convention, and
             * `AccountingEntryLine`'s own docblock says so. `currency_code` on the line is the
             * foreign currency `amount_currency` is denominated in, and reading the figure under
             * that would label a dinar amount with the dirham the bill arrived in.
             */
            self::OPERATING_EXPENSE_LINES => 'f.company_currency_code',
            /*
             * The company's currency, for the same reason and from the same columns: `credit` and
             * `debit` are Odoo's company-currency figures, and `currency_code` on the line names
             * the foreign currency `amount_currency` is denominated in. An invoice raised in
             * dirhams is posted to a Kuwaiti company's books in dinars.
             */
            self::INCOME_LINES, self::RESULT_LINES => 'f.company_currency_code',
            /*
             * A transfer carries no money. `shipments` has no currency column because a picking
             * records goods moving and not an amount, and every figure drawn from these two
             * sources is a count, a share or a number of days. Named here rather than left to the
             * unknown-source arm so that putting a money metric on one of them fails saying what
             * is actually wrong: the amount would have to come from the order, not from here.
             */
            self::DELIVERIES, self::RECEIPTS => throw new \InvalidArgumentException(
                "Fact source '{$source}' records no amounts, so it has no currency column."
            ),
            /*
             * A goods movement carries a quantity and no value. `inventory_movements` has no money
             * column at all, and that is Odoo's shape rather than an omission of this mirror's:
             * what a returned item was worth depends on whether you mean its cost or its selling
             * price, and Odoo answers the second on the credit note and the first in valuation.
             * Named here so that putting a money metric on this source fails saying where the
             * amount actually lives instead of saying the source is unknown.
             */
            self::RETURNED_GOODS => throw new \InvalidArgumentException(
                "Fact source '{$source}' records quantities and not amounts; the value of a return is on its credit note."
            ),
            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * SQL: the book whose rates an amount is turned over at. What a source tells belongs to a company and not to a book,
     * so it takes the rates of the first of its books, and none of its own where it has none.
     */
    public static function companyColumn(string $source): string
    {
        return self::isTold($source) ? 'book.company_id' : 'f.company_id';
    }

    /** SQL: the Odoo account whose rates those are. Without a book it is the only one there is, or none. */
    public static function connectionColumn(string $source): string
    {
        return self::isTold($source) ? 'coalesce(book.connection_id, '.(CurrencyConverter::make()->soleAccount() ?? 'null::bigint').')' : 'f.odoo_connection_id';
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
        if (($told = ToldSources::find($source)) !== null) {
            return $told->day;
        }

        return match ($source) {
            self::SALES_LINES => BusinessTime::localDate('f.order_date'),
            self::SALES_ORDERS => BusinessTime::localDate('f.date_order'),
            self::INVOICE_LINES => 'f.invoice_date',
            self::INVOICES => 'f.invoice_date',
            self::PAYMENTS => 'f.date',
            self::TAX_LINES => 'f.invoice_date',
            self::INVENTORY => 'f.inventory_date',
            /*
             * The day a subscription is next due to bill, falling back to the day it was agreed.
             *
             * This source is a snapshot, so the expression never filters anything; what it decides
             * is the day each row's money is converted at. A subscription's monthly amount is money
             * not yet received, so the defensible day is the next one it bills on — and a date in
             * the future resolves to the latest rate the mirror holds, which is what a figure
             * about now should be converted at. The order's own date is the fallback, used only
             * where Odoo records no next invoice date; converting a running contract at a rate two
             * years old would misstate what it is worth today.
             */
            self::SUBSCRIPTIONS => 'coalesce(f.next_invoice_date, '.BusinessTime::localDate('f.date_order').')',
            self::PURCHASE_LINES => BusinessTime::localDate('f.order_date'),
            self::PURCHASE_ORDERS => BusinessTime::localDate('f.date_order'),
            // The day the transfer was promised for, not the day it happened. A delivery
            // promised in June and shipped in July belongs to June's promises, which is the
            // period whose performance it bears on.
            self::DELIVERIES, self::RECEIPTS => BusinessTime::localDate('f.scheduled_date'),
            // The day the goods moved. Unlike a transfer, a return has no promised date to be
            // measured against — it happened when it happened — so this is the movement's own
            // timestamp, read through the business timezone like every other timestamp here.
            self::RETURNED_GOODS => BusinessTime::localDate('f.date'),
            // A plain date, and the one the books are kept on. A journal line's accounting date is
            // chosen by the bookkeeper and is the date every ledger figure on the dashboard is
            // measured on; reading the expense breakdown on any other date would stop it adding
            // up to the total beside it.
            self::OPERATING_EXPENSE_LINES, self::INCOME_LINES, self::RESULT_LINES => 'f.date',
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
        return in_array($source, [self::INVENTORY, self::SUBSCRIPTIONS], true) || ToldSources::find($source)?->isStanding === true;
    }

    public static function supportsHour(string $source): bool
    {
        return in_array($source, [self::SALES_LINES, self::SALES_ORDERS], true);
    }

    /** Which date each source's figures are measured on, for display beside the figures. */
    public static function dateBasis(string $source): string
    {
        if (($told = ToldSources::find($source)) !== null) {
            return $told->dateBasis;
        }

        return match ($source) {
            self::SALES_LINES, self::SALES_ORDERS => 'order_date',
            self::INVOICE_LINES, self::INVOICES, self::TAX_LINES => 'invoice_date',
            self::PAYMENTS => 'payment_date',
            self::INVENTORY, self::SUBSCRIPTIONS => 'as_of_last_sync',
            self::PURCHASE_LINES, self::PURCHASE_ORDERS => 'order_date',
            self::DELIVERIES, self::RECEIPTS => 'scheduled_date',
            self::RETURNED_GOODS => 'movement_date',
            self::OPERATING_EXPENSE_LINES, self::INCOME_LINES, self::RESULT_LINES => 'accounting_date',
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
            self::SUBSCRIPTIONS => 'sales_orders as f',
            self::PURCHASE_LINES => 'purchase_order_items as f inner join purchase_orders as h on h.id = f.purchase_order_id',
            self::PURCHASE_ORDERS => 'purchase_orders as f',
            self::DELIVERIES, self::RECEIPTS => 'shipments as f',
            self::RETURNED_GOODS => 'inventory_movements as f',
            self::OPERATING_EXPENSE_LINES, self::INCOME_LINES, self::RESULT_LINES => 'accounting_entry_lines as f',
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
        if (($told = ToldSources::find($source)) !== null) {
            return self::told($told, $context, $joins);
        }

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

            self::INVOICE_LINES => InvoiceItem::commercialLineCondition($query, 'f.display_type')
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
             * Confirmed subscription orders, as they stand. No date filter: see the constant.
             *
             * `where('f.is_subscription', true)` compiles to `= true`, which in Postgres excludes
             * null as well as false — and that is the whole point. A database without Odoo's
             * subscription module has no such field, so the mirror wrote null, and null is "not
             * read" rather than "not a subscription". Writing this as `<> false` would pull in
             * every ordinary order on every database that never had the module, and report a
             * trading company's entire order book as its subscriptions.
             *
             * `ELIGIBLE_STATES` is the same bar every other sales source sets: a quotation commits
             * nobody to anything. The subscription's own lifecycle is a second, finer question —
             * `SubscriptionState` holds it, and the metrics apply it per figure, because a paused
             * contract is an honest yes to "how many subscriptions" and an honest no to "what do
             * they pay us each month".
             */
            self::SUBSCRIPTIONS => $query
                ->whereNull('f.removed_at')
                ->where('f.is_subscription', true)
                ->whereIn('f.state', SalesOrder::ELIGIBLE_STATES),

            /*
             * Confirmed purchases only, which is the same bar the sales sources set: `purchase`
             * and `done` are what `PurchaseOrder::ELIGIBLE_STATES` names, and a request for
             * quotation commits the business to nothing. Counting one as a purchasing cost would
             * put money against a period in which nobody agreed to spend it.
             */
            self::PURCHASE_LINES => $query
                ->whereNull('f.removed_at')
                ->whereNull('h.removed_at')
                ->whereRaw(PurchaseOrderItem::orderedPredicate('f'))
                ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
                ->where('f.order_date', '>=', $range->utcStart())
                ->where('f.order_date', '<', $range->utcEndExclusive()),

            self::PURCHASE_ORDERS => $query
                ->whereNull('f.removed_at')
                ->whereIn('f.state', PurchaseOrder::ELIGIBLE_STATES)
                ->where('f.date_order', '>=', $range->utcStart())
                ->where('f.date_order', '<', $range->utcEndExclusive()),

            /*
             * Three conditions, each one a decision about what counts as a promise.
             *
             * `picking_type_code` is nullable in the mirror, and `= 'outgoing'` drops the nulls
             * with it: a transfer whose type Odoo did not give us is neither a delivery nor a
             * receipt, and guessing which would be the invention §58 forbids. A cancelled
             * transfer is not a missed promise — it is a promise withdrawn, by agreement more
             * often than not — so it leaves the denominator rather than counting against it.
             * Everything else stays, drafts included: a transfer sitting in draft past the day it
             * was promised for is exactly the case these figures exist to surface, and excluding
             * it would flatter the rate by hiding the worst rows.
             *
             * A transfer with no scheduled date was never promised for a day, so there is
             * nothing for it to be early or late against.
             */
            self::DELIVERIES => $query
                ->whereNull('f.removed_at')
                ->where('f.picking_type_code', 'outgoing')
                ->where('f.state', '<>', 'cancel')
                ->whereNotNull('f.scheduled_date')
                ->where('f.scheduled_date', '>=', $range->utcStart())
                ->where('f.scheduled_date', '<', $range->utcEndExclusive()),

            self::RECEIPTS => $query
                ->whereNull('f.removed_at')
                ->where('f.picking_type_code', 'incoming')
                ->where('f.state', '<>', 'cancel')
                ->whereNotNull('f.scheduled_date')
                ->where('f.scheduled_date', '>=', $range->utcStart())
                ->where('f.scheduled_date', '<', $range->utcEndExclusive()),

            /*
             * Done returns only, and that is the one condition here worth arguing about.
             *
             * A return in any other state is an intention: a customer has said they will send
             * something back, or a warehouse has raised the paperwork for goods still sitting in
             * the customer's storeroom. Counting those as returns would put the figure in the
             * period the customer changed their mind in rather than the period the goods arrived
             * in, and would then take it out again if they never did. The transfer sources include
             * drafts for the opposite reason, and the reason is the same reason: there, a draft
             * past its promised day is exactly the row the figure exists to surface; here, a draft
             * is not a thing that happened.
             */
            self::RETURNED_GOODS => $query
                ->whereNull('f.removed_at')
                ->where('f.is_return', true)
                ->where('f.state', 'done')
                ->where('f.date', '>=', $range->utcStart())
                ->where('f.date', '<', $range->utcEndExclusive()),

            /*
             * Clause for clause the lines `FinanceMetrics::operatingExpenses()` and
             * `unclassifiedExpenses()` are read from: the same company scope, the same `posted`, the
             * same `expense()`, the same exclusion read from the same
             * `AccountingEntryLine::COGS_TYPES`, on the same date column. That is
             * deliberate and it is the whole requirement — a breakdown that does not add up to the
             * total beside it is worse than no breakdown. `ExpenseBreakdownQueryTest` asserts the
             * two engines agree on real lines, so a future edit to either one is caught here
             * rather than read as a discrepancy by an owner.
             *
             * An expense whose kind is not known is one of these lines. No metric of a known kind adds
             * it up: each says how much of it there is, and `unclassified_expenses` is what it comes
             * to. Left out of the source, an expense would be missing from the report and nothing
             * would say so. {@see ExpenseBasis}
             *
             * Only posted lines are real — `AccountingEntryLine::scopePosted` is the house rule
             * and a draft move has charged nobody anything. `internal_group` is Odoo's own
             * classification of the account, so the narrowing needs no list of types to maintain.
             */
            self::OPERATING_EXPENSE_LINES => self::withoutWithheldExpenses(
                AccountingEntryLine::whereKindIsNot($query, AccountingEntryLine::COGS_TYPES, 'f')
                    ->whereNull('f.removed_at')
                    ->where('f.move_state', 'posted')
                    ->where('f.internal_group', 'expense')
                    ->where('f.date', '>=', $range->startDate())
                    ->where('f.date', '<=', $range->endDate()),
                $context,
            ),

            /*
             * Clause for clause the query `FinanceMetrics::ledgerRevenue()` runs: the same company
             * scope, the same `posted`, the same `income()`, on the same date column. The reason is
             * the reason the expense arm above gives - a breakdown that does not add up to the
             * total beside it is worse than no breakdown - and
             * `LedgerRevenueBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`
             * asserts the two agree on real posted lines, which is the condition of this id sharing
             * a label with the dashboard's own.
             *
             * No account-type exclusion, unlike the expense arm: nothing subtracts other income
             * anywhere else, so taking it out here would put this source below the figure it is
             * meant to equal. `income_other` is a revenue category instead.
             *
             * Only posted lines are real - `AccountingEntryLine::scopePosted` is the house rule and
             * a draft move has earned nobody anything.
             */
            self::INCOME_LINES => self::withoutWithheldRevenue(
                $query
                    ->whereNull('f.removed_at')
                    ->where('f.move_state', 'posted')
                    ->where('f.internal_group', 'income')
                    ->where('f.date', '>=', $range->startDate())
                    ->where('f.date', '<=', $range->endDate()),
                $context,
            ),

            // The two sources above in one, and no category withheld: {@see self::RESULT_LINES}.
            self::RESULT_LINES => $query
                ->whereNull('f.removed_at')
                ->where('f.move_state', 'posted')
                ->whereIn('f.internal_group', ['income', 'expense'])
                ->where('f.date', '>=', $range->startDate())
                ->where('f.date', '<=', $range->endDate()),

            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }

    /**
     * What the sources of the companies in the question tell, and only those that are believed for it.
     *
     * @param  list<array{alias: string, sql: string}>  $joins
     */
    private static function told(ToldSource $told, MetricContext $context, array $joins): Builder
    {
        $telling = Telling::of($told->id, $context);
        $whole = $told->whole();
        $companies = implode(',', array_map(intval(...), $telling->companies)) ?: '0';
        // The book an amount is turned over at, one for each company, so that no fact is met twice.
        $from = self::ofTheQuestion($told, $context, $companies)." left join (select distinct on (link.legal_entity_id) link.legal_entity_id, link.company_id, its.odoo_connection_id as connection_id
            from legal_entity_companies as link inner join companies as its on its.id = link.company_id
            where link.legal_entity_id in ({$companies}) and link.link_state = 'verified' order by link.legal_entity_id, link.company_id) as book on book.legal_entity_id = f.legal_entity_id";

        foreach ($joins as $join) {
            $from .= ' '.$join['sql'];
        }

        $query = DB::query()->fromRaw($from)
            ->whereIn('f.legal_entity_id', $telling->companies)
            ->whereNull($whole.'.gone_at')
            ->whereRaw($telling->believes($told->day));

        if (in_array($told->dataset, ['orders', 'charges'], true)) {
            // Not told whether it was a test is not a test.
            $query->whereRaw("({$whole}.is_test is not true)");
        }

        foreach ($told->where as $condition) {
            $query->whereRaw('('.str_replace(ToldSource::LAST_COUNTED, LastCounted::holds($telling->companies, $telling->wholeOn()), $condition).')');
        }

        if ($telling->voices !== []) {
            self::once($query, $told, $telling->counts());
        }

        return $told->isStanding ? $query : $query
            ->whereRaw("{$told->day} >= ?", [$context->range->startDate()])
            ->whereRaw("{$told->day} <= ?", [$context->range->endDate()]);
    }

    /**
     * The book in Odoo whose rates turn an amount of this company over: the same one the figures use.
     *
     * @return array{companyId: ?int, connectionId: ?int}
     */
    public static function bookOf(int $company): array
    {
        return ReadOnce::of("the book of {$company}", static function () use ($company): array {
            $book = DB::table('legal_entity_companies as link')->join('companies as its', 'its.id', '=', 'link.company_id')->where('link.legal_entity_id', $company)->where('link.link_state', 'verified')->orderBy('link.company_id')->first(['its.id', 'its.odoo_connection_id']);

            return ['companyId' => $book === null ? null : (int) $book->id, 'connectionId' => $book?->odoo_connection_id === null ? null : (int) $book->odoo_connection_id];
        });
    }

    /** What is worked out of the facts is worked out for the companies and days of the question and nothing more. */
    private static function ofTheQuestion(ToldSource $told, MetricContext $context, string $companies): string
    {
        if (! $told->isWorkedOut) {
            return $told->from();
        }

        $of = [$companies, CarbonImmutable::parse($context->range->startDate())->toDateString(), CarbonImmutable::parse($context->range->endDate())->toDateString()];

        return ($told->id === ToldSources::STORE_SOLD ? WhatALineBrought::from(...$of) : WhatAnOrderLeaves::from(...$of)).' as f inner join fabric_orders as h on h.id = f.parent_id';
    }

    /**
     * Leaves out what is told a second time: a fact of a source that was given on and is told by the row that counts, an
     * order that is the same sale as another, and what belongs to such an order where the other one tells its own.
     */
    private static function once(Builder $query, ToldSource $told, Heard $heard): void
    {
        $whole = $told->whole();
        $table = 'fabric_'.$told->dataset;

        // Only one row of a source is still there, and how things stand is told by that one.
        if (! $told->isStanding && ($again = $heard->isToldAgain($table, $whole)) !== null) {
            $query->whereRaw('not '.$again);
        }

        if ($told->dataset === 'orders') {
            foreach (app(CountsASaleOnce::class)->before($whole, 'twin', $heard) as $way) {
                $query->whereRaw("not exists (select 1 {$way})");
            }
        } elseif (in_array($told->dataset, self::OF_AN_ORDER, true)) {
            $its = "from {$table} as its where its.connect_source_id = twin.connect_source_id and its.legal_entity_id = twin.legal_entity_id and its.order_key = twin.key and its.gone_at is null and ".$heard->isBelieved('its', 'its.on_day');

            foreach (app(CountsASaleOnce::class)->before('ordered', 'twin', $heard) as $way) {
                $query->whereRaw("not exists (select 1 from fabric_orders as ordered where ordered.legal_entity_id = {$whole}.legal_entity_id and ordered.connect_source_id = {$whole}.connect_source_id and ordered.key = {$whole}.order_key and exists (select 1 {$way} and exists (select 1 {$its})))");
            }
        }
    }

    /**
     * Remove the expense categories this reader is not permitted to see.
     *
     * The expense source feeds grouped reports, and the rows a group is built from are the
     * source's and not the metric's — the same reasoning that makes deliveries and receipts two
     * sources rather than one with a direction column. Without this, a reader holding
     * `finance.view_expenses` and not `finance.view_payroll_expenses` could group the expense
     * figure by account and read every salary off the report, while the journal-line list withheld
     * exactly those rows. Two answers to one question, and the looser one wins.
     *
     * Payroll is the only category with a permission of its own today, so in practice this removes
     * payroll or nothing. It is written against the catalogue rather than against that one constant
     * so that a category added later is withheld by declaring a permission, not by someone
     * remembering this method exists.
     *
     * With no user — a scheduled job, a console command — nothing is withheld. Those paths carry no
     * reader to protect a figure from, which is why `MetricContext` makes the user nullable at all;
     * a job that silently dropped payroll from a company's expense total would be computing a wrong
     * figure rather than a safe one.
     */
    private static function withoutWithheldExpenses(Builder $query, MetricContext $context): Builder
    {
        $user = $context->user;

        if ($user === null) {
            return $query;
        }

        $withheld = ExpenseCategory::withheldFrom($user);

        if ($withheld === []) {
            return $query;
        }

        return ExpenseClassification::constrain($query, 'f', $withheld, negate: true);
    }

    /**
     * Remove the revenue categories this reader is not permitted to see.
     *
     * No revenue category declares a permission today, so this removes nothing, and it is here
     * anyway. The expense twin exists because payroll is a disclosure boundary; this exists because
     * the day a revenue category acquires one - §27 names only payroll, but a later section may name
     * another - the figure, the grouped report and §37's budgets should all withhold it because the
     * catalogue says so, not because somebody remembered to edit the source. `RevenueCategoryLabelTest`
     * asserts the present fact rather than assuming it, so the day it changes is a failing test.
     *
     * With no user - a scheduled job, a console command - nothing is withheld, as above: those paths
     * carry no reader to protect a figure from, and a job that silently dropped a category from a
     * company's revenue total would be computing a wrong figure rather than a safe one.
     */
    private static function withoutWithheldRevenue(Builder $query, MetricContext $context): Builder
    {
        $user = $context->user;

        if ($user === null) {
            return $query;
        }

        $withheld = RevenueCategory::withheldFrom($user);

        if ($withheld === []) {
            return $query;
        }

        return RevenueClassification::constrain($query, 'f', $withheld, negate: true);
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
        // Nothing of it comes out of Odoo, so no step of a synchronisation says how far it goes: {@see Telling} does.
        if (self::isTold($source)) {
            return [];
        }

        return match ($source) {
            self::SALES_LINES => ['sales_orders', 'sales_order_lines'],
            self::SALES_ORDERS => ['sales_orders'],
            self::INVOICE_LINES => ['invoices', 'invoice_items'],
            self::INVOICES => ['invoices'],
            self::PAYMENTS => ['payments'],
            self::TAX_LINES => ['invoices', 'invoice_taxes'],
            self::INVENTORY => ['quants'],
            // Both halves: a subscription's plan is what its billing cycle is read from, so a
            // period the plan step has not reached is a period this source cannot fully answer.
            self::SUBSCRIPTIONS => ['sales_orders', 'subscription_plans'],
            self::PURCHASE_LINES => ['purchase_orders', 'purchase_order_lines'],
            self::PURCHASE_ORDERS => ['purchase_orders'],
            self::DELIVERIES, self::RECEIPTS => ['shipments'],
            self::RETURNED_GOODS => ['stock_moves'],
            // The same step `WhatWasRead::LEDGER` names.
            self::OPERATING_EXPENSE_LINES, self::INCOME_LINES, self::RESULT_LINES => ['ledger_lines'],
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
        if (($told = ToldSources::find($source)) !== null) {
            return ['en' => $told->en, 'ar' => $told->ar];
        }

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
            self::SUBSCRIPTIONS => [
                'en' => 'Confirmed sales orders Odoo marks as subscriptions, as the last synchronisation recorded them. Not filtered by the reporting period: the mirror holds each subscription\'s current state and no history of it, so these figures describe how things stand and cannot be asked about a past period.',
                'ar' => 'طلبات البيع المؤكدة التي يصنّفها أودو اشتراكات، كما سجَّلتها آخر مزامنة. لا تُرشَّح بفترة التقرير: تحتفظ النسخة المحلية بالحالة الحالية لكل اشتراك دون تاريخها، لذلك تصف هذه الأرقام الوضع القائم ولا يمكن سؤالها عن فترة ماضية.',
            ],
            self::PURCHASE_LINES => [
                'en' => 'Lines of confirmed purchase orders (state Purchase or Done), measured on the order date.',
                'ar' => 'بنود أوامر الشراء المؤكدة (حالة «شراء» أو «منتهٍ»)، مقاسة على تاريخ الأمر.',
            ],
            self::PURCHASE_ORDERS => [
                'en' => 'Confirmed purchase orders (state Purchase or Done), measured on the order date.',
                'ar' => 'أوامر الشراء المؤكدة (حالة «شراء» أو «منتهٍ»)، مقاسة على تاريخ الأمر.',
            ],
            self::DELIVERIES => [
                'en' => 'Outgoing transfers that carry a scheduled date and were not cancelled, measured on the day they were promised for. Drafts included.',
                'ar' => 'التحويلات الصادرة التي تحمل تاريخاً مجدولاً ولم تُلغَ، مقاسة على اليوم الذي وُعد بالتسليم فيه. وتشمل المسودات.',
            ],
            self::RECEIPTS => [
                'en' => 'Incoming transfers that carry a scheduled date and were not cancelled, measured on the day they were due. Drafts included.',
                'ar' => 'التحويلات الواردة التي تحمل تاريخاً مجدولاً ولم تُلغَ، مقاسة على اليوم المستحق للاستلام فيه. وتشمل المسودات.',
            ],
            self::RETURNED_GOODS => [
                'en' => 'Completed goods movements Odoo marked as customer returns, measured on the day the goods moved. Quantities only: what a return was worth is on its credit note.',
                'ar' => 'حركات البضائع المنجزة التي صنّفها أودو مرتجعات عملاء، مقاسة على يوم حركة البضاعة. كميات فقط: أما قيمة المرتجع فعلى إشعار الدائن الخاص به.',
            ],
            self::INCOME_LINES => [
                'en' => 'Lines of posted journal entries on income accounts, in the company\'s own currency, measured on the accounting date. The figure that ties to the trial balance, which this can group by account and by revenue category.',
                'ar' => 'بنود القيود المحاسبية المرحَّلة على حسابات الإيراد، بعملة الشركة نفسها، مقاسة على التاريخ المحاسبي. وهو الرقم المطابق لميزان المراجعة، ويمكن تقسيمه هنا حسب الحساب وحسب تصنيف الإيراد.',
            ],
            self::RESULT_LINES => [
                'en' => 'Lines of posted journal entries on income and expense accounts, in the company\'s own currency, measured on the accounting date.',
                'ar' => 'بنود القيود المحاسبية المرحَّلة على حسابات الإيراد والمصروف، بعملة الشركة نفسها، مقاسة على التاريخ المحاسبي.',
            ],
            self::OPERATING_EXPENSE_LINES => [
                'en' => 'Lines of posted journal entries on expense accounts other than cost of revenue, in the company\'s own currency, measured on the accounting date.',
                'ar' => 'بنود القيود المحاسبية المرحَّلة على حسابات المصروفات، باستثناء تكلفة الإيراد، بعملة الشركة نفسها، مقاسة على التاريخ المحاسبي.',
            ],

            default => throw new \InvalidArgumentException("Unknown fact source '{$source}'."),
        };
    }
}

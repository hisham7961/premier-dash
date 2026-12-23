<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Money\Money;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * What one customer actually buys: their invoice lines, grouped by product.
 *
 * The owner's own words for why this exists — "كل المنتجات اللي بياخذها بفواتيره", every product
 * he takes on his invoices — are a question the customer page could not answer. The page showed
 * six money tiles and three tabs of document headers, so "what does this customer pull" had to be
 * answered by opening invoices one at a time and keeping a tally by hand.
 *
 * ## Invoices, not orders
 *
 * The lines read here are `invoice_items` behind posted customer invoices and credit notes —
 * {@see Invoice::INVOICED_SALES_TYPES}, the same two document types the customer profile's
 * "invoiced this period" tile counts, so the two figures cannot disagree about what an invoiced
 * sale is. A confirmed order that has not been billed is deliberately absent: it is not yet
 * something the customer took, and the owner asked about invoices. (Whether he also wants the
 * ordered-but-unbilled side is recorded as an open question against note ٣ and is one more
 * `basis` away if the answer is yes.)
 *
 * A credit note subtracts, through Odoo's own `sign` column rather than through arithmetic
 * invented here: a product bought ten times and returned twice reads as eight, which is what the
 * owner's own Odoo says. That is also why a row's quantity or value can legitimately be negative
 * — a product that was only ever returned in the window — and nothing here clamps it to zero.
 *
 * ## Why it is one query per answer and not one per product
 *
 * Every figure below is aggregated in SQL. The per-product quantities, dates, line counts and
 * companies come back as one row per product from a single grouped statement; the money comes
 * from {@see MoneyAggregator::sumByKey()}, which groups by (product, currency, day, company,
 * account) and folds either in the database or in PHP. A loop reading each product's invoices
 * would be the N+1 this shape exists to avoid, and on a distributor's biggest customer it would
 * be thousands of statements for one tab.
 *
 * ## The money
 *
 * Exact decimal throughout, never a float. A customer who buys in dirhams from one company and
 * dinars from another has one honest total per product or an explicitly unavailable one — never a
 * partially converted figure — because that is what `MoneyAggregator` promises and this class only
 * reads it. The displayed total is then the exact decimal sum of the rows themselves rather than a
 * fourth aggregate query: a total computed separately could land a thousandth away from the column
 * it sits under, and a reader adding up the rows on screen would be right and the total wrong.
 *
 * ## Company and account isolation
 *
 * Three separate predicates, all of them necessary and none of them redundant:
 *
 *  - the LINE's company is in the reader's resolved scope;
 *  - the INVOICE's company is too, because the join could otherwise be satisfied by a header
 *    outside the scope if the two were ever written apart;
 *  - the identity predicate is {@see PartnerIdentity::identityOnDocument()}, which is the pair
 *    `(odoo_connection_id, commercial partner)`. Odoo numbers every database's partners from 1,
 *    so matching on a bare partner id would have folded another connected account's partner 42
 *    into this customer's products. The pair cannot: an identity names exactly one account.
 *
 * `CompanyScope` is lifted on the line model the way every aggregate in this namespace lifts it,
 * and replaced by the explicit `whereIn` above — the scope's own predicate, written where the
 * join needs it qualified. `PresentInOdooScope` is NOT lifted, so a line Odoo no longer has stays
 * out; the invoice header carries the same test by hand, because a global scope only applies to
 * the model being queried and not to a table joined to it.
 * `Tests\Feature\Analytics\CustomerProductsTest` proves all of it, including the account case.
 */
final class CustomerProducts
{
    /**
     * How many products one answer may carry.
     *
     * A page of a hundred is already more than anyone reads, and the response says how many
     * products there are in total so a truncated list can say that it is one.
     */
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 500;

    /** The whole trading history, or the period the page is filtered to. */
    public const BASES = ['all_time', 'period'];

    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /**
     * One customer's products, biggest by value first.
     *
     * @param  'all_time'|'period'  $basis
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     products: ?int,
     *     total: ?Metric,
     *     lines_without_product: int,
     *     unavailable_reason: ?string,
     *     ceiling: ?int
     * }
     */
    public function forCustomer(
        MetricContext $context,
        CounterpartyKey $identity,
        string $basis = 'all_time',
        int $limit = self::DEFAULT_LIMIT,
    ): array {
        /*
         * Defence in depth, not the gate. The route already refuses a caller without
         * `sales.view_customers` with a 403, and `CustomerController::show()` has already
         * answered 404 for an identity outside this reader's companies. This repeats the
         * permission because every other aggregate in this namespace does, and because a
         * domain object that answers whoever calls it is one accidental call site away from
         * publishing a customer's purchasing to a reader who may not open the customer at all.
         *
         * `sales.view_customers` and not a finance key, deliberately. The catalogue describes
         * that permission as "Customer names, ranking and purchase history", and this is
         * purchase history; the profile beside it already serves the same customer's invoiced
         * value in the period on the same permission, so a stricter gate here would withhold
         * the breakdown of a total the reader has already been given.
         */
        if (! $context->hasCompanies()) {
            return self::nothing(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return self::nothing(Unavailable::NOT_PERMITTED);
        }

        $wholeHistory = $basis !== 'period';
        $ceiling = self::foldCeiling();

        $grouped = $this->perProductRows($context, $identity, $wholeHistory, $ceiling);

        /*
         * More distinct products than the engine will fold.
         *
         * Ranking by value means converting a figure for every product this customer has ever
         * bought, because the top of the list is not findable from a page: the value a page
         * would be cut on does not exist until the conversion is done. `QueryEngine` declines
         * that past `max_fold_rows` and says RESULT_TOO_LARGE, and this says the same rather
         * than quietly folding without limit and taking the request down with it. One extra row
         * is read so that "at the ceiling" and "past it" are told apart without a second count
         * query. In practice it is unreachable — one customer's distinct products are bounded
         * by the catalogue — but a ceiling that exists only in the engine is a ceiling this
         * screen does not have.
         */
        // Lines Odoo wrote with no product of its own: a free-text charge, or a product this
        // mirror has not got yet. They are not a product row and they are not silently gone
        // either — the caller states the count, so a reader can see that the list below does not
        // account for every line on every invoice.
        $withoutProduct = 0;
        $products = [];

        foreach ($grouped as $row) {
            if ($row->product_id === null) {
                $withoutProduct = (int) $row->line_count;

                continue;
            }

            $products[(int) $row->product_id] = $row;
        }

        /*
         * Counted after the product-less group has been split off, because the ceiling is about
         * how many PRODUCTS may be folded and that group is not one. It used to be compared
         * against `$grouped`, so a single courier line with no product of its own took a place
         * in the ceiling and a customer at exactly the limit was refused for being one over it.
         */
        if (count($products) > $ceiling) {
            return [...self::nothing(Unavailable::RESULT_TOO_LARGE), 'ceiling' => $ceiling];
        }

        if ($products === []) {
            return [...self::nothing(null), 'lines_without_product' => $withoutProduct];
        }

        $values = $this->aggregator->sumByKey(
            $this->lineQuery($context, $identity, $wholeHistory)->whereNotNull('invoice_items.product_id'),
            'invoice_items.product_id',
            $this->amountExpression($context),
            'invoice_items.currency_code',
            'invoice_items.invoice_date',
            $context->reportingCurrency,
            'invoice_items.company_id',
            'invoice_items.odoo_connection_id',
        );

        $rows = [];
        // The quantities stand in one column, so what is counted by the piece and by the dozen is told in one unit.
        $units = new AnswerUnits;

        foreach ($products as $productId => $row) {
            $units->note((string) $productId, 'quantity', (array) $row, BigDecimal::of((string) ($row->raw_quantity ?? '0')));
        }

        foreach ($products as $productId => $row) {
            // A product with lines but no figure in the fold has a figure that could not be
            // converted, not a figure of zero. `sumByKey` only omits a key whose cells it
            // declined, so the absence is reported as the absence it is.
            $value = $values[$productId] ?? Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);

            $rows[] = [
                'product_id' => $productId,
                'name' => $this->nameOf($row),
                'sku' => $row->product_sku !== null && $row->product_sku !== '' ? (string) $row->product_sku : null,
                // Which of the owner's companies billed this product to this customer. A
                // customer who buys the same dressing from two of them reads as two ids here,
                // and the row labels itself with both rather than claiming one.
                'company_ids' => self::ids($row->company_ids ?? null),
                'quantity' => $this->quantityOf($row, $units->converts($units->categoryOf((string) $productId, 'quantity')) ? AnswerUnits::REFERENCE : null),
                'value' => $value,
                'invoices' => (int) $row->invoice_count,
                'lines' => (int) $row->line_count,
                'first_invoice_date' => $row->first_invoice_date === null ? null : (string) $row->first_invoice_date,
                'last_invoice_date' => $row->last_invoice_date === null ? null : (string) $row->last_invoice_date,
                'rank' => PartnerIdentity::rankOf($value),
            ];
        }

        /*
         * Biggest first, with a figure that could not be converted below every known amount —
         * `compareRanks`, the same ordering the customer list uses. An unavailable figure is not
         * a small one, and sorting it as zero would plant it in the middle of the list as though
         * its position were a fact.
         */
        usort($rows, static fn (array $a, array $b): int => PartnerIdentity::compareRanks($b['rank'], $a['rank']));

        /*
         * The rows the reader gets, and then the total of those rows.
         *
         * It used to total `$rows` — every product — while `data` carried the slice, so a cut
         * list showed a footer that was not the sum of the column above it. Three places in this
         * codebase promise the opposite, this file's own `total()` docblock among them, and the
         * truncation note says the list was cut without saying the total was not.
         *
         * The share stays a share of the same total, so the shares on a cut list still add to
         * a hundred per cent of what the reader can see.
         */
        $visible = array_slice($rows, 0, max(1, min($limit, self::MAX_LIMIT)));

        $total = $this->total($visible, $context->reportingCurrency);

        $shown = array_map(fn (array $row): array => $this->withShare($row, $total), $visible);

        return [
            'rows' => $shown,
            'products' => count($rows),
            'total' => $total,
            'lines_without_product' => $withoutProduct,
            'unavailable_reason' => null,
            'ceiling' => null,
        ];
    }

    /**
     * One row per product: everything about it the database can answer without a rate.
     *
     * Grouped on `product_id` alone and NOT filtered to the rows that have one, so the lines Odoo
     * wrote without a product arrive as the null group and can be counted rather than quietly
     * dropped. One extra row past the ceiling, so the refusal above can tell "at the ceiling"
     * from "past it" without a second statement.
     *
     * @return list<object>
     */
    private function perProductRows(
        MetricContext $context,
        CounterpartyKey $identity,
        bool $wholeHistory,
        int $ceiling,
    ): array {
        $quantity = 'invoice_items.quantity * invoice_items.sign';

        // A down payment is a line of the document and its money is the customer's — it is counted
        // in `value` below, as it is in every money measure. What it is not is a unit of anything
        // shipped, so it is left out of the quantity and of the unit reading taken beside it.
        // {@see InvoiceItem::physicalQuantityPredicate()} is the one definition of that.
        $physical = InvoiceItem::physicalQuantityPredicate('invoice_items');

        $selects = [
            'invoice_items.product_id as product_id',
            'MAX(products.name) as product_name',
            // The line's own description, for a product the mirror has not got a row for yet.
            // Odoo writes the product's name onto the line, so this is the product's name as it
            // was billed rather than a placeholder invented here.
            'MAX(invoice_items.name) as line_name',
            'MAX(products.default_code) as product_sku',
            // Text, not an array: this is read back through `self::ids()` into a list of ints,
            // and a comma-joined string crosses every driver the same way.
            "string_agg(DISTINCT invoice_items.company_id::text, ',') as company_ids",
            'COUNT(*) as line_count',
            'COUNT(DISTINCT invoice_items.invoice_id) as invoice_count',
            // The dates the customer TOOK the product, which is what both clients call them —
            // "Last taken". A credit-note line carries `sign = -1`, and these were bare MIN and
            // MAX over every commercial line, so the day some of it went back was published as
            // the day the customer last took it. The quantity beside them has always netted
            // through the sign; the date had nothing to net with.
            'MIN(invoice_items.invoice_date) FILTER (WHERE invoice_items.sign > 0) as first_invoice_date',
            'MAX(invoice_items.invoice_date) FILTER (WHERE invoice_items.sign > 0) as last_invoice_date',
            "SUM({$quantity}) FILTER (WHERE {$physical}) as raw_quantity",
        ];

        // The five cases {@see UnitBasis} tells apart, asked per product. One product's lines can
        // still mix units — the same dressing billed by the box on one invoice and by the piece on
        // another — and a bare sum of the two is a fabricated figure with a plausible shape.
        //
        // The same down-payment predicate as the sum above, for the same reason the BI engine
        // carries it into its own companions: `uom_converted` is a second reading of the quantity
        // and replaces it outright where units convert.
        foreach (UnitBasis::columns($quantity, $physical) as $name => $expression) {
            $selects[] = "{$expression} as {$name}";
        }

        // Whether these rows are goods at all. `commercialLines()` above asks Odoo's own question
        // and counts the rows Odoo never answered — which is every row of a mirror written before
        // this field was requested, cost postings included. The figure is then three times the
        // truth and says nothing about it. {@see CommercialBasis} is where that is decided.
        //
        // Carrying `$physical` too, because these counts have to be over the rows the quantity is
        // over. Without it a deposit product — every row a down payment, so a known nought —
        // reported those rows as unclassified and lost the nought to a refusal that then named
        // lines no figure was standing on.
        foreach (CommercialBasis::columns('invoice_items', $physical) as $name => $expression) {
            $selects[] = "{$expression} as {$name}";
        }

        return $this->lineQuery($context, $identity, $wholeHistory)
            ->leftJoin('products', 'products.id', '=', 'invoice_items.product_id')
            ->leftJoin('units_of_measure as '.UnitBasis::ALIAS, UnitBasis::ALIAS.'.id', '=', 'invoice_items.uom_id')
            ->selectRaw(implode(', ', $selects))
            ->groupBy('invoice_items.product_id')
            ->limit($ceiling + 1)
            ->toBase()
            ->get()
            ->all();
    }

    /**
     * The customer's invoice lines, filtered to the companies, documents and period in question.
     *
     * Every predicate here is load-bearing; the class docblock says which boundary each one is.
     *
     * @return Builder<InvoiceItem>
     */
    private function lineQuery(MetricContext $context, CounterpartyKey $identity, bool $wholeHistory): Builder
    {
        $query = InvoiceItem::query()
            // The scope's own predicate, written where a joined query needs it qualified. The
            // rows are no wider than the scope would have made them: see the class docblock.
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('invoice_items.company_id', $context->companyIds)
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereIn('invoices.company_id', $context->companyIds)
            // A global scope reaches the model's own table and not a joined one, so the header
            // carries `PresentInOdooScope`'s test by hand: an invoice Odoo no longer has must
            // not keep contributing its lines to what this customer buys.
            ->whereNull('invoices.removed_at')
            ->whereIn('invoices.move_type', Invoice::INVOICED_SALES_TYPES)
            ->where('invoices.state', 'posted')
            ->whereRaw(PartnerIdentity::identityOnDocument('invoices').' = ?', [(string) $identity])
            // No document date is no conversion date, and the same exclusion the BI engine's
            // own invoice-line source makes. Odoo requires one on a posted invoice, so this is
            // a guard against a half-written mirror rather than a filter anybody meets.
            ->whereNotNull('invoice_items.invoice_date')
            // Lines of the document, not every line of the move that happens to name a product.
            // This screen answers "what does this customer take, and how much of it", so a cost
            // posting counted here does not add a stray row — it adds to the quantity of the very
            // product it costs, and the figure stays plausible while being a multiple of the
            // truth. Qualified because of the join above.
            ->commercialLines();

        if (! $wholeHistory) {
            $query->where('invoice_items.invoice_date', '>=', $context->range->startDate())
                ->where('invoice_items.invoice_date', '<=', $context->range->endDate());
        }

        return $query;
    }

    /**
     * Net of tax, or gross, as the reader's own tax basis asks.
     *
     * The same switch the profile's tiles answer to, so the products on this tab add up to the
     * invoiced figure above them on the same basis rather than on a basis of this tab's own.
     */
    private function amountExpression(MetricContext $context): string
    {
        $column = $context->includeTax ? 'price_total' : 'price_subtotal';

        return "invoice_items.{$column} * invoice_items.sign";
    }

    /** The product's name, falling back to how the line described it. */
    private function nameOf(object $row): string
    {
        foreach ([$row->product_name ?? null, $row->line_name ?? null] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return '—';
    }

    /**
     * How much of this product the customer took, in a unit it is honestly in.
     *
     * {@see UnitBasis::decide()} makes the call: one unit is reported in that unit, several
     * inside one category are converted with Odoo's own ratio, and units that do not convert
     * into each other are reported unavailable with the units named. A combined count of pieces
     * and kilograms is not a quantity.
     */
    private function quantityOf(object $row, ?string $into): Metric
    {
        $raw = (string) ($row->raw_quantity ?? '0');

        $metric = Metric::ok(BigDecimal::of(UnitBasis::trim($raw === '' ? '0' : $raw)));

        // Units first, classification last, and the order is not arbitrary: both demote the same
        // figure and the last to speak owns the sentence. Whether these rows are goods at all is
        // the more fundamental refusal, so it has the final word — and where it has only an
        // estimate to add it keeps `UnitBasis`' own basis rather than replacing it.
        return CommercialBasis::decide(UnitBasis::decide($metric, [...(array) $row, AnswerUnits::INTO => $into]), (array) $row);
    }

    /**
     * The total, summed from the rows the reader can see adding up.
     *
     * Exact decimal addition of figures already in one currency — no second aggregate query and
     * no second conversion. Summed separately, a total converted from coarser cells can land a
     * rounding unit away from the column it sits under, and then a reader who adds the rows up
     * themselves is right and the total is wrong.
     *
     * Unavailable the moment any one product's value is, for the reason `MoneyAggregator` gives
     * for refusing a partial sum: a total missing one product reads as a smaller spend than the
     * customer actually made, and nothing on screen would say which product is missing from it.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function total(array $rows, string $currency): Metric
    {
        $sum = BigDecimal::zero();

        foreach ($rows as $row) {
            $value = $row['value'];

            if (! $value instanceof Metric || ! $value->isAvailable()) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum->plus(BigDecimal::of((string) $value->decimal()));
        }

        return Metric::ok(Money::of((string) $sum, $currency), ['products' => count($rows)]);
    }

    /**
     * This product's share of what the customer spent, as a percentage.
     *
     * Worked out here rather than on the clients, and sent as a percentage rather than as a
     * fraction, because the alternative is three clients each multiplying a decimal string by a
     * hundred — which is arithmetic on a figure, and the one kind of arithmetic a client in this
     * codebase does not do. Four places, which is two more than anything prints, so a client can
     * round to one or two without rounding a rounded number.
     *
     * Null rather than zero wherever the question has no answer: an unavailable value, an
     * unavailable total, or a total that is not positive — which a customer whose credit notes
     * exceed their invoices in the window genuinely has, and a share of nothing is not nought
     * per cent.
     *
     * Not positive, and not merely non-zero. The guard used to be `! isZero()`, so a window in
     * which returns outweighed purchases divided by a negative total: the only product actually
     * bought read *"Share of spend −200.0%"* and the one returned read *"300.0%"*. Both are
     * arithmetic about a figure and neither is a statement about the business.
     * {@see FinanceMetrics::grossMarginPercent()} withholds over a non-positive base for the
     * same reason, in as many words.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withShare(array $row, Metric $total): array
    {
        unset($row['rank']);

        $value = $row['value'];
        $share = null;

        if ($value instanceof Metric && $value->isAvailable() && $total->isAvailable()) {
            $divisor = BigDecimal::of((string) $total->decimal());

            if ($divisor->isPositive()) {
                $share = (string) BigDecimal::of((string) $value->decimal())
                    ->multipliedBy(100)
                    ->dividedBy($divisor, 4, RoundingMode::HalfUp);
            }
        }

        return [...$row, 'share_percent' => $share];
    }

    /**
     * An answer with no products in it, and the reason there are none.
     *
     * A null reason means the customer simply has no invoice line with a product on it, which is
     * a fact about the customer rather than a refusal; the clients render the two differently.
     *
     * @return array{rows: list<array<string, mixed>>, products: ?int, total: ?Metric, lines_without_product: int, unavailable_reason: ?string, ceiling: ?int}
     */
    private static function nothing(?string $reason): array
    {
        return [
            'rows' => [],
            // Not zero where the answer was refused: "no products" and "the products were not
            // counted" are different statements, and a zero here would make the second read as
            // the first on every screen that prints it.
            'products' => $reason === null ? 0 : null,
            'total' => null,
            'lines_without_product' => 0,
            'unavailable_reason' => $reason,
            'ceiling' => null,
        ];
    }

    /**
     * The company ids `string_agg` returned, as a sorted list of ints.
     *
     * @return list<int>
     */
    private static function ids(?string $joined): array
    {
        if ($joined === null || trim($joined) === '') {
            return [];
        }

        $ids = array_map(intval(...), array_filter(explode(',', $joined), static fn (string $part): bool => trim($part) !== ''));
        sort($ids);

        return array_values(array_unique($ids));
    }

    /**
     * The ceiling on a fold, read from the engine's own setting.
     *
     * Deliberately the same number {@see CustomerDirectory::foldCeiling()} reads, because two
     * ceilings for one decision is two numbers to keep in step.
     */
    private static function foldCeiling(): int
    {
        $configured = config('premier.analytics.max_fold_rows');

        return is_int($configured) && $configured > 0 ? $configured : AnalyticsQuery::MAX_FOLD_ROWS;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\OrderLineBasis;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What is selling, by product, category and brand.
 *
 * Read from ORDER lines, not invoice lines: this answers "what did customers buy", which is
 * an operational question. The accounting view of the same sales is in FinanceMetrics, and
 * the two are never added.
 *
 * Section lines and notes (display_type) carry no quantity or price and are excluded, as are
 * cancelled orders.
 */
class ProductMetrics
{
    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly WhatWasRead $read,
    ) {}

    /**
     * Top sellers by revenue or by quantity.
     *
     * @param  'value'|'quantity'  $by
     * @return list<array{key: string, name: string, sku: ?string, value: ?string, quantity: ?string, quantity_state: string, quantity_reason: ?string, units: list<string>, state: string}>
     */
    public function topProducts(MetricContext $context, string $by = 'value', int $limit = 10): array
    {
        if ($this->guard($context) !== null) {
            return [];
        }

        $groups = $this->baseQuery($context)
            ->join('products', 'products.id', '=', 'sales_order_items.product_id')
            ->selectRaw('sales_order_items.product_id as dim_key,
                MAX(products.name) as dim_name,
                MAX(products.default_code) as dim_sku,
                sales_order_items.currency_code as agg_currency,
                sales_order_items.order_date::date as agg_date,
                sales_order_items.company_id as agg_company,
                SUM(sales_order_items.price_subtotal) as agg_amount,
                COUNT(*) as agg_count')
            ->groupBy('dim_key', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('dim_key');

        return $this->rank($groups, $this->orderedBy('sales_order_items.product_id', $context), $context, $by, $limit, 'product');
    }

    /**
     * Top brands.
     *
     * Brands are a LOCAL grouping: Odoo has no brand field, so this reads the brand the
     * owner assigned (or that the SKU-prefix rules proposed). Products with no brand are
     * grouped under "Unassigned" rather than dropped, so the figures still add up.
     *
     * @return list<array{key: string, name: string, sku: ?string, value: ?string, quantity: ?string, quantity_state: string, quantity_reason: ?string, units: list<string>, state: string}>
     */
    public function topBrands(MetricContext $context, string $by = 'value', int $limit = 10): array
    {
        if ($this->guard($context) !== null) {
            return [];
        }

        $groups = $this->baseQuery($context)
            ->leftJoin('product_brands', 'product_brands.id', '=', 'sales_order_items.product_brand_id')
            ->selectRaw("COALESCE(sales_order_items.product_brand_id::text, 'unassigned') as dim_key,
                MAX(COALESCE(product_brands.name, 'Unassigned')) as dim_name,
                NULL::text as dim_sku,
                sales_order_items.currency_code as agg_currency,
                sales_order_items.order_date::date as agg_date,
                sales_order_items.company_id as agg_company,
                SUM(sales_order_items.price_subtotal) as agg_amount,
                COUNT(*) as agg_count")
            ->groupBy('dim_key', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('dim_key');

        $ordered = $this->orderedBy("COALESCE(sales_order_items.product_brand_id::text, 'unassigned')", $context);

        return $this->rank($groups, $ordered, $context, $by, $limit, 'brand');
    }

    /**
     * Total quantity ordered in the period, in a unit it is honestly in.
     *
     * The label used to be a flat "units", which was a claim this figure could not support: a
     * line is written in whatever unit Odoo recorded on it, and a catalogue that sells powders
     * by the kilogram and dressings by the piece has no combined piece count at all. The same
     * {@see UnitBasis} the Business Intelligence engine's quantity metrics use makes that
     * decision here, so the home dashboard and the Statistics Center cannot disagree about it.
     */
    public function unitsSold(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context)) !== null) {
            return $guard;
        }

        return $this->read->marked(
            self::inItsUnit($this->ordered($context)->toBase()->first()),
            $context,
            WhatWasRead::ORDER_LINES,
        );
    }

    /**
     * What was ordered under each key, decided like the total above.
     *
     * Asked apart from the money, which comes by currency and day for its rate: how many units there are
     * does not add up over such groups.
     *
     * @return array<array-key, Metric>
     */
    private function orderedBy(string $key, MetricContext $context): array
    {
        $rows = $this->ordered($context)
            ->selectRaw("{$key} as dim_key")
            ->groupBy('dim_key')
            ->toBase()
            ->get();

        // Ten dozen stand beside a hundred pieces in this list, so the unit is the list's and not the row's.
        $units = new AnswerUnits;

        foreach ($rows as $row) {
            $units->note((string) $row->dim_key, 'quantity', (array) $row, BigDecimal::of((string) ($row->raw_qty ?? '0')));
        }

        return $rows->mapWithKeys(static function (object $row) use ($units): array {
            $category = $units->categoryOf((string) $row->dim_key, 'quantity');

            return [(string) $row->dim_key => self::inItsUnit($row, $units->converts($category) ? AnswerUnits::REFERENCE : null)];
        })->all();
    }

    /**
     * The quantity on these lines, and what decides whether it is one.
     *
     * A down payment is no unit of anything and is left out.
     *
     * @return Builder<SalesOrderItem>
     */
    private function ordered(MetricContext $context): Builder
    {
        $goods = SalesOrderItem::physicalQuantityPredicate('sales_order_items');
        $columns = [
            'raw_qty' => "SUM(sales_order_items.product_uom_qty) FILTER (WHERE {$goods})",
            ...OrderLineBasis::columns('sales_order_items', 'dim_product'),
            ...UnitBasis::columns('sales_order_items.product_uom_qty', $goods),
        ];

        return $this->baseQuery($context)
            ->leftJoin('units_of_measure as dim_uom', 'dim_uom.id', '=', 'sales_order_items.uom_id')
            ->leftJoin('products as dim_product', 'dim_product.id', '=', 'sales_order_items.product_id')
            ->selectRaw(implode(', ', array_map(
                static fn (string $name, string $expression): string => "{$expression} as {$name}",
                array_keys($columns),
                $columns,
            )));
    }

    private static function inItsUnit(?object $row, ?string $into = null): Metric
    {
        $metric = Metric::ok(BigDecimal::of((string) ($row?->raw_qty ?? '0') ?: '0'));

        return OrderLineBasis::decide(UnitBasis::decide($metric, [...(array) $row, AnswerUnits::INTO => $into]), (array) $row);
    }

    /**
     * @param  Collection<array-key, Collection<int, object>>  $groups
     * @param  array<array-key, Metric>  $ordered
     * @return list<array{key: string, name: string, sku: ?string, value: ?string, quantity: ?string, quantity_state: string, quantity_reason: ?string, units: list<string>, state: string}>
     */
    private function rank($groups, array $ordered, MetricContext $context, string $by, int $limit, string $kind): array
    {
        $result = [];

        foreach ($groups as $key => $rows) {
            $metric = $this->aggregator->fold($rows, $context->reportingCurrency);
            $quantity = $ordered[$key] ?? null;

            // Its last line was taken out between the two readings.
            if ($quantity === null) {
                continue;
            }

            $result[] = [
                'key' => (string) $key,
                'name' => (string) ($rows->first()->dim_name ?? '—'),
                'sku' => $rows->first()->dim_sku ?? null,
                'value' => $metric->decimal(),
                'quantity' => $quantity->decimal(),
                'quantity_state' => $quantity->state,
                'quantity_reason' => $quantity->reason,
                'units' => $quantity->meta['units'] ?? [],
                'state' => $metric->state,
                'kind' => $kind,
            ];
        }

        usort($result, static fn (array $a, array $b) => $by === 'quantity'
            // A quantity that is none is neither the most nor the least.
            ? ((($a['quantity'] === null) <=> ($b['quantity'] === null))
                ?: BigDecimal::of($b['quantity'] ?? '0')->compareTo(BigDecimal::of($a['quantity'] ?? '0')))
            : BigDecimal::of($b['value'] ?? '0')->compareTo(BigDecimal::of($a['value'] ?? '0')));

        return array_slice($result, 0, $limit);
    }

    /** @return Builder<SalesOrderItem> */
    private function baseQuery(MetricContext $context): Builder
    {
        return SalesOrderItem::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('sales_order_items.company_id', $context->companyIds)
            ->whereNull('sales_order_items.display_type')
            ->whereNotNull('sales_order_items.product_id')
            ->whereHas('salesOrder', fn ($q) => $q
                ->withoutGlobalScope(CompanyScope::class)
                ->whereIn('state', SalesOrder::ELIGIBLE_STATES))
            ->where('sales_order_items.order_date', '>=', $context->range->utcStart())
            ->where('sales_order_items.order_date', '<', $context->range->utcEndExclusive());
    }

    private function guard(MetricContext $context): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::PRODUCTS_VIEW)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return $this->read->missing($context, WhatWasRead::ORDER_LINES);
    }
}

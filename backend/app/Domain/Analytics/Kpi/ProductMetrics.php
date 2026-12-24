<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\OrderLineBasis;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

        $lines = $this->baseQuery($context)->join('products', 'products.id', '=', 'sales_order_items.product_id');

        return $this->rank($lines, 'sales_order_items.product_id', 'MAX(products.name)', 'MAX(products.default_code)', $context, $by, $limit, 'product');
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

        $lines = $this->baseQuery($context)->leftJoin('product_brands', 'product_brands.id', '=', 'sales_order_items.product_brand_id');

        return $this->rank($lines, "COALESCE(sales_order_items.product_brand_id::text, 'unassigned')", "MAX(COALESCE(product_brands.name, 'Unassigned'))", 'NULL::text', $context, $by, $limit, 'brand');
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
     * The first of them by what they brought in or by how many, each amount at the rate of its own day.
     *
     * The database adds up and only the ones shown are named: a year of trade is a row for every product,
     * day and currency, and folding those here took twenty seconds and more memory than a request has.
     *
     * @param  Builder<SalesOrderItem>  $lines  already joined to what names them
     * @return list<array<string, mixed>>
     */
    private function rank(Builder $lines, string $key, string $name, string $sku, MetricContext $context, string $by, int $limit, string $kind): array
    {
        $ordered = $this->orderedBy($key, $context);
        $values = array_intersect_key($this->aggregator->sumByKey(
            $lines, $key, 'sales_order_items.price_subtotal', 'sales_order_items.currency_code', BusinessTime::localDate('sales_order_items.order_date'),
            $context->reportingCurrency, 'sales_order_items.company_id', 'sales_order_items.odoo_connection_id',
        ), $ordered);

        $by = $by === 'quantity' ? $ordered : $values;
        // An amount nobody can give stands after every one that is known, and never as nought.
        $ranks = array_map(static fn (string|int $one): array => ['key' => $one, 'rank' => PartnerIdentity::rankOf($by[$one])], array_keys($values));
        usort($ranks, static fn (array $a, array $b): int => PartnerIdentity::compareRanks($b['rank'], $a['rank']) ?: strnatcmp((string) $a['key'], (string) $b['key']));

        $shown = array_column(array_slice($ranks, 0, $limit), 'key');
        $names = $shown === [] ? collect() : $lines->clone()->toBase()
            ->selectRaw("{$key} as dim_key, {$name} as dim_name, {$sku} as dim_sku")
            ->whereIn(DB::raw($key), $shown)
            ->groupByRaw($key)
            ->get()
            ->keyBy('dim_key');

        return array_map(static fn (string|int $one): array => [
            'key' => (string) $one,
            'name' => (string) ($names[$one]->dim_name ?? '—'),
            'sku' => $names[$one]->dim_sku ?? null,
            'value' => $values[$one]->decimal(),
            'quantity' => $ordered[$one]->decimal(),
            'quantity_state' => $ordered[$one]->state,
            'quantity_reason' => $ordered[$one]->reason,
            'units' => $ordered[$one]->meta['units'] ?? [],
            'state' => $values[$one]->state,
            'kind' => $kind,
        ], $shown);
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

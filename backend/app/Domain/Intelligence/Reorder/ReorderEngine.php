<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Forecast\StockoutScanner;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Redactor;
use App\Models\PurchaseOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * V3 §34, wired: the position, the wait, the policy and the forecast, turned into recommendations.
 *
 * Every figure here is produced by something that already exists and is already tested on its own.
 * This assembles them — one pass over each table, whatever the number of products — and hands each
 * product's four inputs to {@see ReorderCalculator}. It holds no arithmetic of its own beyond the
 * purchase cost.
 *
 * ## A reorder question is about today
 *
 * The period picker does not move this. What is on the shelf is on the shelf now, the wait starts
 * now, and a recommendation measured against a window that closed in March would be an answer to a
 * question nobody asked. So the history read here is the last {@see HISTORY_MONTHS} months ending
 * today, regardless of the range the caller carries, and the caller's range is used for nothing.
 * The companies in the caller's scope decide which shelves are looked at, which is the part of a
 * {@see MetricContext} this does read.
 *
 * ## The demand comes from §33's forecast, in one query
 *
 * `qty_ordered` — quantity on confirmed sales order lines — grouped by company, by product and by
 * month, through the ordinary {@see QueryEngine}. One query for every product asked about, sliced
 * into a series per company and product and projected by the same {@see ForecastEngine} the
 * forecast screen uses. Running a different average here would be a second engine answering the
 * same question, which §16's prohibition on duplicate calculation engines exists to stop.
 *
 * Demand is what customers asked for rather than what was delivered: a line ordered and not yet
 * shipped is demand that happened. A month the engine could not measure is dropped rather than
 * read as a month nobody ordered in, and a month still filling up is dropped too — a forecast fitted
 * to a half-finished month reads a slowdown that is only the calendar.
 *
 * ## Why the policy is read twice
 *
 * A wait is decided by {@see LeadTimeReader}, which is also what discovers which supplier a product
 * is bought from — and a supplier's own rule cannot be matched to a product before that supplier is
 * known. So the policy is resolved once to learn the waits entered against products, the reader is
 * given those and the waits entered against suppliers, and the policy is resolved again with the
 * suppliers the reader found. Both reads are one indexed query over a settings table of tens of
 * rows. The alternative — deciding a wait in two places — is the kind of duplication that ends with
 * two screens disagreeing about the same product.
 *
 * ## Permissions
 *
 * The position needs `inventory.view` and the demand needs `sales.view`. A reader holding the first
 * and not the second gets positions and no quantities, each saying which permission the demand
 * needed, rather than a figure of nought: §27's rule is that an aggregate is a disclosure and a
 * refusal names itself.
 */
final class ReorderEngine
{
    /** Months of history read for the forecast. Two years, so a yearly season is visible twice. */
    public const HISTORY_MONTHS = 24;

    /** Buckets projected ahead. Six months covers any wait this mirror can measure. */
    public const HORIZON = 6;

    /**
     * Products in one request.
     *
     * The grouped demand query does not care, but the stock-out scan is per product by nature — a
     * stock-out is a fact about one shelf — so the cost of an answer rises with this number. A
     * hundred products is a long page of recommendations and about as much work as belongs in a
     * synchronous answer.
     */
    public const MAX_PRODUCTS = 100;

    public function __construct(
        private readonly PositionReader $positions,
        private readonly LeadTimeReader $leadTimes,
        private readonly PolicyReader $policies,
        private readonly QueryEngine $engine,
        private readonly ForecastEngine $forecasts,
        private readonly StockoutScanner $stockouts,
    ) {}

    /**
     * @param  list<int>  $productIds
     * @return array<int, array<int, ReorderRecommendation>> company id, then product id
     */
    public function recommend(array $productIds, MetricContext $context): array
    {
        $productIds = array_values(array_slice(array_unique($productIds), 0, self::MAX_PRODUCTS));

        if ($productIds === [] || ! $context->hasCompanies() || ! $context->can(Permissions::INVENTORY_VIEW)) {
            return [];
        }

        $today = CarbonImmutable::now(BusinessTime::zone());
        $history = $context->withRange(DateRange::of(
            $today->startOfMonth()->subMonthsNoOverflow(self::HISTORY_MONTHS),
            $today,
        ));

        $positions = $this->positions->read($productIds, $context, inUnitOfProduct: true);

        $entered = $this->enteredWaits($this->policies->read($productIds, $context));
        $leads = $this->leadTimes->read(
            $productIds,
            $context,
            $entered,
            $this->policies->supplierLeadTimes($context),
        );

        $policies = $this->policies->read($productIds, $context, $this->suppliersFound($leads));
        $demand = $this->demand($productIds, $history, $today);
        $suppressed = $this->suppressedHistory($demand, $history);
        $costs = $this->lastPurchasePrices($productIds, $context);

        $calculator = new ReorderCalculator;
        $out = [];

        // Driven by the positions rather than by the lists, because a pair with no position has
        // nothing to recommend. `PositionReader` answers for every company and product asked about
        // — a company that has never touched a product reads as nought, not as missing — so this
        // covers the same pairs, and it cannot reach for a key that is not there.
        foreach ($positions as $companyId => $byProduct) {
            foreach ($byProduct as $productId => $position) {
                $result = $calculator->decide(
                    $position->productName,
                    $position,
                    $leads[$companyId][$productId] ?? LeadTime::unknown(
                        'No completed purchase of this product has been imported for this company, '
                            .'so how long its supplier takes has never been observed here.',
                        'لم يُستورد أي شراء مكتمل لهذا المنتج في هذه الشركة، فلم يُلاحظ قطّ هنا '
                            .'كم يستغرق مورّده.',
                    ),
                    $policies[$companyId][$productId] ?? ReorderPolicy::defaults($productId, $companyId),
                    $demand[$companyId][$productId] ?? DemandRate::unavailable(
                        'No sales of this product have been imported for this company, so there is '
                            .'no history from which to project demand.',
                        'لم تُستورد أي مبيعات لهذا المنتج في هذه الشركة، فلا تاريخ يُتوقَّع منه الطلب.',
                    ),
                    $today,
                    $suppressed[$companyId][$productId] ?? false,
                );

                $out[$companyId][$productId] = $this->priced($result, $costs[$companyId][$productId] ?? null);
            }
        }

        return $out;
    }

    /**
     * Which of these products each company can have on a shelf at all. A product of one account is none of
     * another, and nought of it there would be a figure about nothing.
     *
     * @param  list<int>  $productIds
     * @param  list<int>  $companyIds
     * @return array<int, list<int>> by the company
     */
    public static function productsOfEach(array $productIds, array $companyIds): array
    {
        $found = array_fill_keys($companyIds, []);

        foreach (DB::table('products as p')->join('companies as c', 'c.odoo_connection_id', '=', 'p.odoo_connection_id')
            ->whereIn('p.id', $productIds)->whereIn('c.id', $companyIds)->orderBy('p.id')->get(['p.id as product', 'c.id as company']) as $row) {
            $found[(int) $row->company][] = (int) $row->product;
        }

        return $found;
    }

    /**
     * What §34 calls the estimated purchase cost, attached only where it can be called reliable.
     *
     * A quantity nobody is being asked to order has no cost, and a cost on a refusal would be a
     * figure attached to the absence of a figure.
     *
     * The price is of one of the unit that was bought and the quantity is in the unit of the product:
     * multiplied by the size of the one and divided, once, by the size of the other.
     *
     * @param  array{price: ?BigDecimal, bought: BigDecimal, kept: BigDecimal, currency: string, date: ?string}|null  $cost
     */
    private function priced(ReorderRecommendation $result, ?array $cost): ReorderRecommendation
    {
        if ($cost === null || ! $result->actionable() || $result->suggestedQuantity === null) {
            return $result;
        }

        if ($cost['price'] === null) {
            return $result->withWarning(
                'What this order would cost is not stated: the last purchase was priced in a unit that cannot be converted into the one the stock is counted in.',
                'لم تُذكر تكلفة هذا الطلب، لأن آخر شراء سُعِّر بوحدة لا يمكن تحويلها إلى الوحدة التي يُعدّ بها المخزون.',
            );
        }

        $amount = $result->suggestedQuantity->multipliedBy($cost['price']);

        return $result->costing(
            $cost['kept']->isEqualTo($cost['bought'])
                ? $amount
                : $amount->multipliedBy($cost['kept'])->dividedBy($cost['bought'], 12, RoundingMode::HalfUp),
            $cost['currency'],
            $cost['date'],
        );
    }

    /**
     * The demand forecast for each company and product, from one grouped query.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<int, DemandRate>>
     */
    private function demand(array $productIds, MetricContext $history, CarbonImmutable $today): array
    {
        if (! $history->can(Permissions::SALES_VIEW)) {
            return $this->everyPairRefused(
                $productIds,
                $history,
                'How much of this product is wanted is a question about sales, and this reader does '
                    .'not hold the sales permission. The shelf and the supplier\'s wait are shown; '
                    .'what cannot be shown is any quantity derived from demand.',
                'كم يُطلب من هذا المنتج سؤالٌ عن المبيعات، وهذا القارئ لا يملك صلاحية المبيعات. '
                    .'الرفّ ومهلة المورّد معروضان؛ والمتعذّر هو أي كمية مشتقّة من الطلب.',
            );
        }

        try {
            $query = AnalyticsQuery::asked([
                'metrics' => ['qty_ordered'],
                'dimensions' => ['company', 'product'],
                'grain' => Grain::MONTH,
                'filters' => ['product' => $productIds],
                'totals' => false,
                // In the unit of the shelf it is set against.
            ], $history->user, $history)->overWholeSet()->inUnitOfProduct();
        } catch (InvalidAnalyticsQuery $refused) {
            return $this->everyPairRefused(
                $productIds,
                $history,
                'No demand could be projected: '.Redactor::string($refused->getMessage()),
                // Where the reason has no Arabic of its own, an Arabic reader is not given the English one.
                $refused->arabic === null ? 'تعذّر توقّع الطلب.' : 'تعذّر توقّع الطلب: '.Redactor::string($refused->arabic),
            );
        }

        $result = $this->engine->run($query, $history);
        $kept = ProductUnit::of($productIds);
        $unlike = [];
        $rows = is_array($result->rows) ? $result->rows : iterator_to_array($result->rows);

        // A bucket still filling up is not a measurement of a month. Dropped here rather than in
        // each series, because whether a month has ended is the same question for every product.
        $usableTo = $today->endOfDay();
        $complete = [];
        $series = [];

        foreach ($rows as $row) {
            $company = $row->keys['company'] ?? null;
            $product = $row->keys['product'] ?? null;
            $value = $row->metrics['qty_ordered'] ?? null;

            if ($company === null || $product === null || $row->bucket === null) {
                continue;
            }

            // Unmeasured, not nought: a month the engine could not measure is not a month in which
            // nobody ordered, and reading it as one would drag every rate below it down.
            if ($value === null || ! $value->isAvailable() || $value->decimal() === null) {
                if ($value?->reason === Unavailable::UNITS_DO_NOT_CONVERT) {
                    $unlike[(int) $company][(int) $product] = true;
                }

                continue;
            }

            $complete[$row->bucket] ??= Grain::bucketEnd(Grain::MONTH, $row->bucket)
                ->lessThanOrEqualTo($usableTo);

            if ($complete[$row->bucket] === false) {
                continue;
            }

            if (! isset($kept[(int) $product]) && ($value->meta['units'] ?? []) !== []) {
                $unlike[(int) $company][(int) $product] = true;

                continue;
            }

            $series[(int) $company][(int) $product][$row->bucket] = $value->decimal();
        }

        $out = [];

        foreach ($unlike as $companyId => $byProduct) {
            foreach (array_keys($byProduct) as $productId) {
                if (! isset($series[$companyId][$productId])) {
                    $out[$companyId][$productId] = self::demandInAnotherUnit();
                }
            }
        }

        foreach ($series as $companyId => $byProduct) {
            foreach ($byProduct as $productId => $buckets) {
                ksort($buckets);

                $out[$companyId][$productId] = DemandRate::of(
                    // A quantity sold cannot be negative. Without the floor a declining history is
                    // extrapolated straight through nought and the rate below read as "no demand".
                    $this->forecasts->project(Series::of($buckets), Grain::MONTH, self::HORIZON, nonNegative: true),
                    Grain::MONTH,
                );
            }
        }

        return $out;
    }

    /** Sales in a unit that has no ratio to the one the shelf is counted in say nothing about the shelf. */
    private static function demandInAnotherUnit(): DemandRate
    {
        return DemandRate::unavailable(
            'This product is sold in a unit that cannot be converted into the one its stock is counted in, '
                .'because Odoo gives no ratio between the two. So what is sold cannot be set against what is on the shelf.',
            'يُباع هذا المنتج بوحدة لا يمكن تحويلها إلى الوحدة التي يُعدّ بها مخزونه، لأن أودو لا يعطي نسبة بينهما. '
                .'فلا يمكن مقارنة ما يُباع بما على الرفّ.',
        );
    }

    /**
     * Which products were out of stock during the history their forecast was measured on.
     *
     * §33's scanner answers for one product at a time, because a stock-out is a fact about one
     * shelf. It is asked only where a rate was actually produced: the warning qualifies a figure,
     * and where the forecast refused there is no figure to qualify — so a reader without the sales
     * permission causes no inventory scan either.
     *
     * The scan covers the companies in scope together, which is the question being asked: the
     * demand series behind the rate is one company's, and the scan is run per company for that
     * reason.
     *
     * @param  array<int, array<int, DemandRate>>  $demand
     * @return array<int, array<int, bool>>
     */
    private function suppressedHistory(array $demand, MetricContext $history): array
    {
        $out = [];

        foreach ($demand as $companyId => $byProduct) {
            $one = $history->withCompanies([$companyId]);

            foreach ($byProduct as $productId => $rate) {
                if (! $rate->available) {
                    continue;
                }

                if ($this->stockouts->scan([$productId], Grain::MONTH, $one)->flagged() !== []) {
                    $out[$companyId][$productId] = true;
                }
            }
        }

        return $out;
    }

    /**
     * The last price actually paid for each product, which is the only cost §34 can call reliable.
     *
     * Not `products.standard_price`, which is Odoo's own valuation and moves with a costing method
     * this mirror does not reproduce, and not an average over the year, which is a figure no order
     * was ever placed at. What the next purchase order will cost is closest to what the last one
     * cost, and the date it was placed travels with it so a reader can see how old the figure is.
     *
     * The currency is the order's own and nothing is converted: a cost quoted in the currency it
     * was agreed in is a fact, and a converted one is a fact plus a rate.
     *
     * @param  list<int>  $productIds
     *                                 It is the price after the discount of the line, for one of the unit the line was written in.
     * @return array<int, array<int, array{price: ?BigDecimal, bought: BigDecimal, kept: BigDecimal, currency: string, date: ?string}>>
     */
    private function lastPurchasePrices(array $productIds, MetricContext $context): array
    {
        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->leftJoin('products as p', 'p.id', '=', 'f.product_id')
            // A line without a unit of its own is in the product's, as everywhere on this page.
            ->leftJoin('units_of_measure as u', fn ($join) => $join->whereRaw('u.id = coalesce(f.uom_id, p.uom_id)'))
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            // A draft or cancelled order is a price nobody agreed to.
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            // A free line — a sample, a replacement — is not what the product costs.
            ->where('f.price_unit', '>', 0)
            ->whereRaw('coalesce(f.discount, 0) < 100')
            ->where('f.product_qty', '<>', 0)
            ->orderByDesc('h.date_order')
            ->orderByDesc('h.id')
            ->selectRaw(
                'f.company_id, f.product_id, f.price_unit, f.discount, f.product_qty, f.price_subtotal, f.currency_code, h.date_order, '
                    .'f.uom_id as line_unit, '
                    .'case when '.UnitBasis::usable('u').' then '.UnitBasis::group('u').' end as grp, '
                    .'case when '.UnitBasis::usable('u').' then '.UnitBasis::toReference('u').' end as ratio'
            )
            ->get();

        $kept = ProductUnit::of($productIds);
        $out = [];

        foreach ($rows as $row) {
            // Newest first, so the first row seen for a pair is its latest purchase.
            if (isset($out[(int) $row->company_id][(int) $row->product_id])) {
                continue;
            }

            $unit = $kept[(int) $row->product_id] ?? null;
            // Without a unit on either side the quantity and the price are both as they were recorded.
            $comparable = $unit === null ? $row->line_unit === null : $row->grp === $unit->group;

            $out[(int) $row->company_id][(int) $row->product_id] = [
                'price' => $comparable ? self::netPrice($row) : null,
                'bought' => BigDecimal::of((string) ($comparable && $unit !== null ? $row->ratio : '1')),
                'kept' => $comparable && $unit !== null ? $unit->ratio : BigDecimal::one(),
                'currency' => (string) $row->currency_code,
                'date' => $row->date_order === null ? null : substr((string) $row->date_order, 0, 10),
            ];
        }

        return $out;
    }

    /**
     * What one unit of the line cost once the discount was off.
     *
     * Worked out from the price and the discount, which are exact; the total of the line is rounded
     * to the currency. Where the two part by more than a rounding the price was given with the tax
     * in it, and the total of the line, which is without, is what the goods cost.
     */
    private static function netPrice(object $row): BigDecimal
    {
        $price = BigDecimal::of((string) $row->price_unit);
        $discount = BigDecimal::of((string) ($row->discount ?? '0'));

        if (! $discount->isZero()) {
            $price = $price->multipliedBy(BigDecimal::of(100)->minus($discount))->dividedBy(100, 12, RoundingMode::HalfUp);
        }

        $quantity = BigDecimal::of((string) $row->product_qty);
        $total = BigDecimal::of((string) ($row->price_subtotal ?? '0'));

        return $total->isPositive() && $price->multipliedBy($quantity)->minus($total)->abs()->isGreaterThan('0.01')
            ? $total->dividedBy($quantity, 12, RoundingMode::HalfUp)
            : $price;
    }

    /**
     * @param  array<int, array<int, ReorderPolicy>>  $policies
     * @return array<int, array<int, string>>
     */
    private function enteredWaits(array $policies): array
    {
        $out = [];

        foreach ($policies as $companyId => $byProduct) {
            foreach ($byProduct as $productId => $policy) {
                if ($policy->leadTimeDays !== null) {
                    $out[$companyId][$productId] = (string) $policy->leadTimeDays;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, LeadTime>>  $leads
     * @return array<int, array<int, int>>
     */
    private function suppliersFound(array $leads): array
    {
        $out = [];

        foreach ($leads as $companyId => $byProduct) {
            foreach ($byProduct as $productId => $lead) {
                if ($lead->supplierId !== null) {
                    $out[$companyId][$productId] = $lead->supplierId;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, array<int, DemandRate>>
     */
    private function everyPairRefused(
        array $productIds,
        MetricContext $context,
        string $reason,
        string $reasonAr,
    ): array {
        $out = [];

        foreach ($context->companyIds as $companyId) {
            foreach ($productIds as $productId) {
                $out[$companyId][$productId] = DemandRate::unavailable($reason, $reasonAr);
            }
        }

        return $out;
    }
}

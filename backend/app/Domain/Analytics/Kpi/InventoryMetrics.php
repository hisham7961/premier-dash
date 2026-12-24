<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Money\Money;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stock on hand, what it is worth, and what needs attention.
 *
 * "On hand" means quantity in INTERNAL, LEAF locations only. Odoo's location tree has view
 * nodes that aggregate their children, and virtual locations (customer, supplier,
 * production, inventory loss, transit) that hold the other side of every movement. Counting
 * either would overstate stock — a unit sitting in the customer location has already been
 * delivered, and the demo set deliberately includes one such quant to keep that filter
 * honest.
 */
class InventoryMetrics
{
    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly WhatWasRead $read,
    ) {}

    /** Total units on hand. A quantity, not money, so no currency conversion is involved. */
    public function quantityOnHand(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::INVENTORY_VIEW)) !== null) {
            return $guard;
        }

        /*
         * The unit is decided here, not asserted.
         *
         * This tile used to sum `quantity` and label the result `units`, which is a claim it had
         * never checked: Odoo records the unit on the product, so a company selling bottles by the
         * bottle and chemicals by the kilogram had both added into one number under a unit neither
         * of them is. The BI engine's `stock_quantity` answers the same question and has decided it
         * in {@see UnitBasis} since V2.1 — one unit is reported in its own name, several units in
         * one category are converted with Odoo's own ratio and reported in the reference unit, and
         * two categories are **unavailable** rather than added. The two surfaces disagreed about
         * one question, which is the defect; they now share the decision, which is the fix.
         */
        $columns = UnitBasis::columns('inventory_balances.quantity');

        $basis = $this->onHandQuery($context)
            ->leftJoin('products as dim_product', 'dim_product.id', '=', 'inventory_balances.product_id')
            ->leftJoin('units_of_measure as '.UnitBasis::ALIAS, UnitBasis::ALIAS.'.id', '=', 'dim_product.uom_id')
            ->toBase()
            ->selectRaw(implode(', ', array_map(
                static fn (string $sql, string $alias): string => $sql.' as '.$alias,
                array_values($columns),
                array_keys($columns),
            )).', SUM(inventory_balances.quantity) as total')
            ->first();

        $total = BigDecimal::of(UnitBasis::trim((string) ($basis->total ?? '0')));

        return $this->read->marked(UnitBasis::decide(Metric::ok($total), (array) ($basis ?? [])), $context, WhatWasRead::STOCK);
    }

    /**
     * What the stock is worth.
     *
     * Preferred source is the valuation Odoo records on the quant itself. Where the
     * integration user cannot read valuation — it needs stock accounting to be enabled and
     * the field to be readable — the figure is unavailable, and an estimate from current
     * standard cost is offered separately rather than substituted for it.
     */
    public function stockValue(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::INVENTORY_VIEW_VALUATION)) !== null) {
            return $guard;
        }

        $query = $this->onHandQuery($context)->whereNotNull('value')->whereNotNull('currency_code');

        if ((clone $query)->doesntExist()) {
            return Metric::unavailable(
                Unavailable::VALUATION_NOT_AVAILABLE,
                'Odoo is not reporting a value on stock quantities for these companies.',
                detailAr: 'لا يذكر أودو قيمةً لكميات المخزون في هذه الشركات.',
            );
        }

        // The guard above drops a valued balance that carries no currency, and a figure that
        // drops rows has to say how many — the same reasoning the estimate below applies to
        // products with no cost. Without this the authoritative valuation is short by exactly
        // the balances Odoo priced in a currency it did not name, and reads as whole.
        $valuedWithoutCurrency = (int) $this->onHandQuery($context)
            ->whereNotNull('value')
            ->whereNull('currency_code')
            ->count();

        // Valuation has no transaction date of its own: it is a position as at now, so
        // today's rate is the right one to convert it at.
        $metric = $this->read->marked($this->aggregator->sum(
            $query,
            'value',
            'currency_code',
            'CURRENT_DATE',
            $context->reportingCurrency,
        ), $context, WhatWasRead::STOCK);

        return $valuedWithoutCurrency === 0
            ? $metric
            : $metric->withMeta(['balances_without_currency' => $valuedWithoutCurrency]);
    }

    /**
     * Stock value approximated as quantity × the product's current standard cost.
     *
     * Always `estimated`, never `ok`: the cost used is today's, not the cost at which each
     * unit was actually bought, and the UI badges it accordingly.
     *
     * The cost comes from `product_company_costs` where there is one, because `standard_price`
     * is company-dependent in Odoo: the same product costs different amounts in each company,
     * and the stock being valued here belongs to one of them. `products.standard_price` is the
     * fallback, which is the right answer for a single-company deployment and the only answer
     * available before the per-company pass has run.
     *
     * A cost and the currency it is denominated in travel together. A per-company cost was read
     * in that company's own currency, which `product_company_costs.currency_code` records;
     * `products.currency_code` is the product's SELLING currency as the first company in the sync
     * context reported it, and pairing the two priced one company's cost in another's and then
     * converted it again — the error being the whole of the exchange rate. So the currency is
     * taken from whichever row the amount came from, and a per-company row that names no currency
     * is uncosted rather than converted at a currency nobody recorded for it.
     */
    public function estimatedStockValue(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::INVENTORY_VIEW_VALUATION)) !== null) {
            return $guard;
        }

        $cost = 'COALESCE(product_company_costs.standard_price, products.standard_price)';

        // Whichever row the amount was taken from names the currency it is in. Keyed on the
        // amount and not on the currency, so a per-company row with an amount and no currency
        // falls through to the currency test below rather than borrowing the product's.
        $currency = 'CASE WHEN product_company_costs.standard_price IS NOT NULL '
            .'THEN product_company_costs.currency_code ELSE products.currency_code END';

        // Odoo has no empty cost: a product nobody has costed reads as 0.00, exactly like a
        // product that is genuinely free. Multiplying stock by that zero would quietly drop
        // those lines from the valuation while the total still presented itself as whole, so
        // they are left out of the sum and counted instead — the figure says what it covers.
        $usable = "{$cost} IS NOT NULL AND {$cost} > 0";

        $base = fn () => $this->onHandQuery($context)
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->leftJoin('product_company_costs', function ($join): void {
                $join->on('product_company_costs.product_id', '=', 'inventory_balances.product_id')
                    ->on('product_company_costs.company_id', '=', 'inventory_balances.company_id');
            });

        // Both currency columns are nullable, and a cost with no currency is not a cost this
        // can price. Left in, it reached `Money::of('')` through the aggregator and threw, so
        // one product out of eight thousand turned the whole inventory view into a 500. Left
        // out silently, the total would present itself as whole while being short by them. So
        // they are excluded and counted, exactly like the products with no cost above.
        $rows = $base()
            ->whereRaw($usable)
            ->whereRaw("({$currency}) IS NOT NULL")
            ->selectRaw("({$currency}) as agg_currency, CURRENT_DATE as agg_date, inventory_balances.company_id as agg_company, SUM(inventory_balances.quantity * {$cost}) as agg_amount, COUNT(*) as agg_count")
            ->groupBy('agg_currency', 'agg_company')
            ->get();

        $withoutCost = (int) $base()
            ->whereRaw("NOT ({$usable})")
            ->distinct()
            ->count('inventory_balances.product_id');

        $withoutCurrency = (int) $base()
            ->whereRaw($usable)
            ->whereRaw("({$currency}) IS NULL")
            ->distinct()
            ->count('inventory_balances.product_id');

        if ($rows->isEmpty()) {
            return Metric::unavailable(
                Unavailable::NO_COST_BASIS,
                'No product costs are recorded for the stock on hand.',
                [
                    'products_without_cost' => $withoutCost,
                    'products_without_currency' => $withoutCurrency,
                ],
                'لا تكلفة مسجّلة لأي من المنتجات المتاحة في المخزون.',
            );
        }

        $metric = $this->aggregator->fold($rows, $context->reportingCurrency);

        if (! $metric->isAvailable()) {
            return $metric;
        }

        $money = $metric->money();

        return $money === null
            ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE)
            : $this->read->marked(Metric::estimated($money, 'current_standard_cost', [
                ...$metric->meta,
                'products_without_cost' => $withoutCost,
                'products_without_currency' => $withoutCurrency,
            ]), $context, WhatWasRead::STOCK);
    }

    /**
     * Products carrying stock that no low-stock rule covers.
     *
     * Without this, a product with no rule above it is indistinguishable from a product that is
     * comfortably stocked: both are simply absent from the low-stock list. That is the wrong
     * silence. A dashboard that shows "0 products low" when half the catalogue has never had a
     * threshold set is telling the owner something it does not know.
     *
     * So the unconfigured ones are counted and named separately. They are not alerts — nothing
     * is wrong with them — they are the part of the answer the platform cannot give yet.
     *
     * @return array{count: int, products: list<array{product_id: int, company_id: int, sku: ?string, name: string, quantity: string}>, covered: int}
     */
    public function unconfiguredThresholds(MetricContext $context, int $limit = 50): array
    {
        if ($this->guard($context, Permissions::INVENTORY_VIEW) !== null) {
            return ['count' => 0, 'products' => [], 'covered' => 0];
        }

        $onHand = $this->onHandQuery($context)
            ->selectRaw('product_id, company_id, SUM(quantity) as qty')
            ->groupBy('product_id', 'company_id');

        /*
         * Same three-way COALESCE the low-stock query uses, inverted: a product is unconfigured
         * when none of product, brand or company supplies a threshold. Keeping the join shape
         * identical is what guarantees the two lists partition the catalogue rather than overlap.
         *
         * Each level is matched on its own company as well as on its own subject, which the
         * product and brand levels were not. `inventory_thresholds.company_id` is nullable and the
         * admin screen offers it: a null means every company the owner holds — deliberate, since
         * one owner keeps several companies over one catalogue — and a company named on the row
         * means that company. Matched on the product alone, a rule naming the first company set
         * the second company's threshold for that product, so a hundred units sat on a low-stock
         * list against a five-thousand threshold nobody there had asked for; and two companies
         * each setting their own rule made the left join match both rows, listing the product
         * twice in a list whose whole purpose is to be short enough to act on.
         */
        $base = fn () => DB::query()
            ->fromSub($onHand, 'oh')
            ->join('products', 'products.id', '=', 'oh.product_id')
            ->leftJoin('inventory_thresholds as t_product', function ($join): void {
                $join->on('t_product.product_id', '=', 'oh.product_id')
                    ->where('t_product.is_active', true)
                    ->where(static fn ($scope) => $scope
                        ->whereNull('t_product.company_id')
                        ->orOn('t_product.company_id', '=', 'oh.company_id'));
            })
            ->leftJoin('inventory_thresholds as t_brand', function ($join): void {
                $join->on('t_brand.product_brand_id', '=', 'products.product_brand_id')
                    ->whereNull('t_brand.product_id')
                    ->where('t_brand.is_active', true)
                    ->where(static fn ($scope) => $scope
                        ->whereNull('t_brand.company_id')
                        ->orOn('t_brand.company_id', '=', 'oh.company_id'));
            })
            ->leftJoin('inventory_thresholds as t_company', function ($join): void {
                $join->on('t_company.company_id', '=', 'oh.company_id')
                    ->whereNull('t_company.product_id')
                    ->whereNull('t_company.product_brand_id')
                    ->where('t_company.is_active', true);
            });

        $missing = fn ($query) => $query
            ->whereNull('t_product.low_stock_qty')
            ->whereNull('t_brand.low_stock_qty')
            ->whereNull('t_company.low_stock_qty');

        $count = (int) $missing($base())->where('oh.qty', '>', 0)->count();

        $covered = (int) $base()
            ->where('oh.qty', '>', 0)
            ->whereNotNull(DB::raw('COALESCE(t_product.low_stock_qty, t_brand.low_stock_qty, t_company.low_stock_qty)'))
            ->count();

        $rows = $missing($base())
            ->where('oh.qty', '>', 0)
            ->selectRaw('oh.product_id, oh.company_id, oh.qty, products.default_code as sku, products.name')
            ->orderByRaw('oh.qty ASC')
            ->limit($limit)
            ->get();

        return [
            'count' => $count,
            'covered' => $covered,
            'products' => $rows->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'company_id' => (int) $row->company_id,
                'sku' => $row->sku,
                'name' => (string) $row->name,
                'quantity' => (string) $row->qty,
            ])->values()->all(),
        ];
    }

    /**
     * Products at or below their low-stock threshold.
     *
     * Thresholds are a LOCAL concept: Odoo's reordering rules are a different thing with
     * different semantics, and nothing here is written back. The most specific active rule
     * wins — product before brand, brand before company-wide.
     *
     * A product with nothing left on the shelf is the lowest there is. Odoo keeps no row for a stock
     * of nothing, so the list is made of what a company has or had on its shelf and of what a rule
     * names, and not of the rows Odoo still has. Where the stock of an account has not been read to
     * its end, only what was found is listed: the rest is unknown and no nought.
     *
     * @return list<array{product_id: int, sku: ?string, name: string, quantity: string, threshold: string, company_id: int}>
     */
    public function lowStock(MetricContext $context, int $limit = 50): array
    {
        if ($this->guard($context, Permissions::INVENTORY_VIEW) !== null) {
            return [];
        }

        return $this->lowStockForCompanies($context->companyIds, $limit);
    }

    /**
     * The same list, for an explicit set of companies and with NO permission check.
     *
     * The notification engine needs this: an alert is raised about a company, and the
     * permission gate is applied once per recipient when it decides who hears about it.
     * Nothing in the HTTP layer may call this — use lowStock(), which guards first.
     *
     * @param  list<int>  $companyIds
     * @return list<array{product_id: int, sku: ?string, name: string, quantity: string, threshold: string, company_id: int}>
     */
    public function lowStockForCompanies(array $companyIds, int $limit = 50): array
    {
        if ($companyIds === []) {
            return [];
        }

        if (! DB::table('inventory_thresholds')->where('is_active', true)->whereNotNull('low_stock_qty')->exists()) {
            return [];
        }

        // Nothing on the shelf is only known where the shelf has been read to its end.
        $read = array_values(array_filter($companyIds, fn (int $company): bool => $this->read->inFull([$company], WhatWasRead::STOCK)));

        $onHand = $this->onHandFor($companyIds)
            ->selectRaw('product_id, company_id, SUM(quantity) as qty')
            ->groupBy('product_id', 'company_id');

        $rows = DB::query()
            ->fromSub($this->shelvesOf($companyIds, $read), 'shelf')
            ->join('products', 'products.id', '=', 'shelf.product_id')
            ->leftJoinSub($onHand, 'oh', static function ($join): void {
                $join->on('oh.product_id', '=', 'shelf.product_id')->on('oh.company_id', '=', 'shelf.company_id');
            });
        $threshold = $this->joinLowStockRule($rows);

        $rows = $rows
            ->whereRaw("COALESCE(oh.qty, 0) <= {$threshold}")
            // More than the highest amount anybody set is under none of them, so its own is not looked for.
            ->where(DB::raw('COALESCE(oh.qty, 0)'), '<=', DB::table('inventory_thresholds')->where('is_active', true)->selectRaw('max(low_stock_qty)')
                ->where(static fn ($for) => $for->whereNull('company_id')->orWhereIn('company_id', $companyIds)))
            ->where(static fn ($known) => $known
                ->whereNotNull('oh.qty')
                ->orWhere(static fn ($none) => $none
                    ->whereIn('shelf.company_id', $read)
                    ->whereNull('products.removed_at')
                    ->where('products.active', true)
                    ->where('products.is_storable', true)))
            ->selectRaw("shelf.product_id, shelf.company_id, COALESCE(oh.qty, 0) as qty, products.default_code as sku,
                products.name, {$threshold} as threshold")
            ->orderByRaw('COALESCE(oh.qty, 0) ASC')
            ->orderBy('products.name')
            ->orderBy('shelf.product_id')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($row) => [
            'product_id' => (int) $row->product_id,
            'company_id' => (int) $row->company_id,
            'sku' => $row->sku,
            'name' => (string) $row->name,
            'quantity' => (string) $row->qty,
            'threshold' => (string) $row->threshold,
        ])->values()->all();
    }

    /**
     * Lots expiring within the warning window, soonest first.
     *
     * @return list<array{lot: string, product: string, expiry_date: ?string, days_remaining: int, quantity: string}>
     */
    public function expiringLots(MetricContext $context, int $withinDays = 60, int $limit = 50): array
    {
        if ($this->guard($context, Permissions::INVENTORY_VIEW) !== null) {
            return [];
        }

        $today = CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait'))->startOfDay();

        $rows = InventoryLot::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->joinSub($this->physicalStockByLot($context->companyIds), 'lot_stock', 'lot_stock.inventory_lot_id', '=', 'inventory_lots.id')
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', $today->addDays($withinDays)->toDateString())
            ->leftJoin('products', 'products.id', '=', 'inventory_lots.product_id')
            ->selectRaw('inventory_lots.name as lot, inventory_lots.expiration_date,
                COALESCE(products.name, \'—\') as product,
                SUM(lot_stock.quantity) as quantity')
            ->groupBy('inventory_lots.name', 'inventory_lots.expiration_date', 'products.name')
            ->havingRaw('SUM(lot_stock.quantity) > 0')
            ->orderBy('inventory_lots.expiration_date')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row) use ($today) {
            // Parsed in the business timezone, the same zone `$today` is in. Parsed without
            // one it lands on UTC midnight, three hours off a Kuwait midnight, and the day
            // count truncates to the wrong side for a lot that has already expired.
            $expiry = $row->expiration_date !== null ? $this->businessDate((string) $row->expiration_date) : null;

            return [
                'lot' => (string) $row->lot,
                'product' => (string) $row->product,
                'expiry_date' => $expiry?->toDateString(),
                'days_remaining' => $expiry !== null ? (int) $today->diffInDays($expiry, false) : 0,
                'quantity' => (string) $row->quantity,
            ];
        })->values()->all();
    }

    /**
     * Expiring lots for an explicit set of companies, with NO permission check, identified
     * by row rather than by name.
     *
     * Deliberately a different shape from expiringLots(): the dashboard groups by lot name,
     * because two lots of the same name in two companies read as one line to a person,
     * while an alert needs the row's own identity to avoid telling the owner twice about
     * the same lot — and to deduplicate across runs. The permission gate is applied by the
     * notification dispatcher, once per recipient. Nothing in the HTTP layer may call this.
     *
     * Each lot is measured against its OWN warning window, resolved product before brand
     * before company — the same precedence the low-stock rules use, and the one the
     * thresholds screen promises. Without that, a search bound wide enough for the company
     * that wants ninety days' notice would alert everybody else at ninety days too, and an
     * alert three months early is indistinguishable from noise.
     *
     * Where no rule applies at all the fallback is used, and the row says which window it
     * was judged against so the alert can be explained rather than merely trusted.
     *
     * ## One rule per lot, chosen before anything is multiplied by it
     *
     * This used to read the rules through three left joins, and carried two defects the
     * low-stock query had already had corrected. The product and brand joins matched on the
     * product and the brand alone, with no company condition, so a company that had set no
     * rule at all was judged against another company's window — warned three months early,
     * with `warning_is_default` false asserting the deadline was its own choice. And
     * `SUM(inventory_balances.quantity)` was aggregated AFTER a one-to-many join to those
     * rules, so ten units on the shelf read as twenty when two rules matched and thirty when
     * three did. The second survives the first: a company's own product rule and a
     * platform-wide product rule both match legitimately, and the quantity still doubled.
     *
     * So the window is resolved by a LATERAL that returns exactly one row — the most specific
     * active rule — and the stock is pre-aggregated per lot before it is joined. Nothing in
     * the query fans out, which is why there is no GROUP BY left to get wrong.
     *
     * The precedence is the one `PolicyReader` documents
     * and applies: the product, then its brand, then the company, and at each width a rule
     * naming a company beats one that names none, because a null `company_id` means every
     * company the owner holds and is the broader claim. Ties go to the lower `priority`, then
     * to the rule written last. A rule naming a warehouse is skipped for the reason
     * `PolicyReader` gives — reading it as the company's rule would apply a setting more
     * widely than its own row says, which is this very defect one column over — and so is a
     * rule naming a supplier, whose only subjects are the wait, a minimum order and an order
     * multiple; `expiry_warning_days` carries a column default, so a supplier's lead-time rule
     * would otherwise impose a thirty-day expiry window nobody typed.
     *
     * @param  list<int>  $companyIds
     * @param  int  $withinDays  Outer bound on the search, whatever the rules say.
     * @return list<array{lot_id: int, company_id: ?int, lot: string, product: string, product_id: ?int, expiry_date: string, days_remaining: int, quantity: string, warning_days: int, warning_is_default: bool}>
     */
    public function expiringLotsForCompanies(array $companyIds, int $withinDays = 60, int $limit = 200): array
    {
        if ($companyIds === []) {
            return [];
        }

        $today = CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait'))->startOfDay();
        $fallback = (int) config('premier.notifications.expiry_fallback_days', 30);

        $rows = InventoryLot::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->joinSub($this->physicalStockByLot($companyIds), 'lot_stock', 'lot_stock.inventory_lot_id', '=', 'inventory_lots.id')
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', $today->addDays($withinDays)->toDateString())
            ->leftJoin('products', 'products.id', '=', 'inventory_lots.product_id')
            ->leftJoinLateral($this->expiryWindowRule(), 't_rule')
            ->whereRaw(
                'inventory_lots.expiration_date <= ?::date + COALESCE(t_rule.expiry_warning_days, ?)',
                [$today->toDateString(), $fallback],
            )
            ->where('lot_stock.quantity', '>', 0)
            ->selectRaw('inventory_lots.id as lot_id, lot_stock.company_id,
                inventory_lots.name as lot, inventory_lots.expiration_date,
                inventory_lots.product_id,
                COALESCE(products.name, \'—\') as product,
                t_rule.expiry_warning_days as warning_days,
                lot_stock.quantity as quantity')
            ->orderBy('inventory_lots.expiration_date')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row) use ($today, $fallback): array {
            $expiry = $this->businessDate((string) $row->expiration_date);

            return [
                'lot_id' => (int) $row->lot_id,
                'company_id' => $row->company_id !== null ? (int) $row->company_id : null,
                'lot' => (string) $row->lot,
                'product' => (string) $row->product,
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'expiry_date' => $expiry->toDateString(),
                'days_remaining' => (int) $today->diffInDays($expiry, false),
                'quantity' => (string) $row->quantity,
                'warning_days' => (int) ($row->warning_days ?? $fallback),
                'warning_is_default' => $row->warning_days === null,
            ];
        })->values()->all();
    }

    /** Distinct products carrying stock. */
    public function productsInStock(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context, Permissions::INVENTORY_VIEW)) !== null) {
            return $guard;
        }

        return $this->read->marked(Metric::ok(
            (int) $this->onHandQuery($context)->where('quantity', '>', 0)->distinct()->count('product_id'),
        ), $context, WhatWasRead::STOCK);
    }

    /**
     * Real, physical stock: internal usage, leaf locations only.
     *
     * @return Builder<InventoryBalance>
     */
    private function onHandQuery(MetricContext $context): Builder
    {
        return $this->onHandFor($context->companyIds);
    }

    /**
     * A stored date column as a calendar date in the business timezone.
     *
     * Day counts elsewhere in this class are taken against `now()` in the business timezone,
     * so a date parsed in any other zone produces an answer that is right most of the time
     * and off by one when the sign changes.
     */
    private function businessDate(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse(
            substr($value, 0, 10),
            config('premier.business_timezone', 'Asia/Kuwait'),
        )->startOfDay();
    }

    /**
     * Every shelf a low-stock rule may speak about: a company and a product.
     *
     * What stands or once stood there, by the rows Odoo has or had. To that come the products a
     * company has moved and the ones a rule names, of which no row was ever read because they had
     * run out before the first reading. A rule for a brand or a whole company says nothing about a
     * product that company never had: a catalogue shared by two companies is not sold out in the
     * one that does not carry it.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $read  the ones whose stock has been read to its end
     */
    private function shelvesOf(array $companyIds, array $read): \Illuminate\Database\Query\Builder
    {
        $held = DB::table('inventory_balances')
            ->whereIn('company_id', $companyIds)
            ->whereNotNull('product_id')
            ->select('company_id', 'product_id');

        if ($read === []) {
            return $held->distinct();
        }

        return $held->union(
            DB::table('products as p')
                ->join('companies as c', 'c.odoo_connection_id', '=', 'p.odoo_connection_id')
                ->whereIn('c.id', $read)
                ->whereRaw('(p.company_id is null or p.company_id = c.id)')
                ->whereNull('p.removed_at')
                ->where('p.active', true)
                ->where('p.is_storable', true)
                ->whereRaw('not exists (select 1 from inventory_balances b where b.company_id = c.id and b.product_id = p.id)')
                ->whereRaw('exists (select 1 from inventory_thresholds t where t.is_active and t.low_stock_qty is not null
                    and (t.company_id is null or t.company_id = c.id)
                    and (t.product_id = p.id or (t.product_id is null and (t.product_brand_id is null or t.product_brand_id = p.product_brand_id)
                        and exists (select 1 from inventory_movements m where m.product_id = p.id and m.company_id = c.id and m.removed_at is null))))')
                ->select('c.id as company_id', 'p.id as product_id'),
        );
    }

    /**
     * The one low-stock rule that applies to a product in a company: the product's, then its
     * brand's, then the company's, and at each width one that names the company before one that
     * names none. A rule without a low-stock figure leaves the question to the next one.
     *
     * The best rule of each width is taken once for all shelves and joined. Asked shelf by shelf, a catalogue
     * of thousands went through every rule for each of its products.
     *
     * @return string what the rule allows, as SQL, empty where no rule speaks
     */
    private function joinLowStockRule(\Illuminate\Database\Query\Builder $shelves): string
    {
        $about = ['t.product_id' => 'shelf.product_id', 't.product_brand_id' => 'products.product_brand_id'];
        $threshold = [];

        foreach ([['t.product_id', true], ['t.product_id', false], ['t.product_brand_id', true], ['t.product_brand_id', false], [null, true]] as $width => [$subject, $named]) {
            $of = array_filter([$named ? 't.company_id' : null, $subject]);
            $rules = DB::table('inventory_thresholds as t')
                ->selectRaw('distinct on ('.implode(', ', $of).') '.implode(', ', $of).', t.low_stock_qty')
                ->where('t.is_active', true)
                ->whereNotNull('t.low_stock_qty')
                ->whereNull('t.company_id', not: $named)
                // A rule that names a product is about that product, also where it names a brand as well.
                ->whereNull('t.product_id', not: $subject === 't.product_id')
                ->when($subject !== 't.product_id', static fn ($wider) => $wider->whereNull('t.product_brand_id', not: $subject !== null))
                ->orderByRaw(implode(', ', $of).', t.priority, t.id desc');

            $shelves->leftJoinSub($rules, "rule_{$width}", static function ($join) use ($width, $subject, $named, $about): void {
                if ($named) {
                    $join->on("rule_{$width}.company_id", '=', 'shelf.company_id');
                }

                if ($subject !== null) {
                    $join->on("rule_{$width}.".substr($subject, 2), '=', $about[$subject]);
                }
            });
            $threshold[] = "rule_{$width}.low_stock_qty";
        }

        return 'COALESCE('.implode(', ', $threshold).')';
    }

    /**
     * The one expiry rule that applies to a lot, as a correlated LATERAL.
     *
     * Correlates with `inventory_lots`, `products` and the stock of the lot in the outer query, so it
     * can only be used where all three are in scope. Returns at most one row, which is the whole point: resolving the
     * rule in a join is what multiplied the lot's quantity by the number of rules that matched it.
     *
     * The three arms are the three widths a rule can be written at for a lot — its product, its
     * brand, the company — and each is matched on its own subject AND on its own company. The
     * company arm requires a named company, as the low-stock query's company level does: a row
     * naming no company, no product and no brand says nothing about anybody and is not a blanket
     * rule. `priority` then `id` break a tie, which is `PolicyReader`'s rule as well, so the two
     * readers of this table cannot answer differently.
     */
    private function expiryWindowRule(): \Illuminate\Database\Query\Builder
    {
        return DB::table('inventory_thresholds as t')
            ->select('t.expiry_warning_days')
            ->where('t.is_active', true)
            ->whereNull('t.warehouse_id')
            ->whereNull('t.supplier_id')
            ->whereRaw('(t.company_id is null or t.company_id = lot_stock.company_id)')
            ->whereRaw('(
                (t.product_id is not null and t.product_id = inventory_lots.product_id)
                or (t.product_id is null and t.product_brand_id is not null
                    and t.product_brand_id = products.product_brand_id)
                or (t.product_id is null and t.product_brand_id is null
                    and t.company_id = lot_stock.company_id)
            )')
            ->orderByRaw('case when t.product_id is not null then 0
                when t.product_brand_id is not null then 1 else 2 end')
            ->orderByRaw('case when t.company_id is not null then 0 else 1 end')
            ->orderBy('t.priority')
            ->orderByDesc('t.id')
            ->limit(1);
    }

    /**
     * Physical stock per lot and company, summed before anything joins it.
     *
     * Read through the model rather than as a raw join, so `PresentInOdooScope` applies: a quant
     * Odoo no longer has is not stock about to expire. The company is the one on whose shelf the
     * lot lies, which every quant names; the lot itself names none where Odoo shares it.
     *
     * @param  list<int>  $companyIds
     */
    private function physicalStockByLot(array $companyIds): Builder
    {
        return $this->onHandFor($companyIds)
            ->whereNotNull('inventory_balances.inventory_lot_id')
            ->selectRaw('inventory_balances.inventory_lot_id, inventory_balances.company_id, SUM(inventory_balances.quantity) as quantity')
            ->groupBy('inventory_balances.inventory_lot_id', 'inventory_balances.company_id');
    }

    /**
     * @param  list<int>  $companyIds
     */
    private function onHandFor(array $companyIds): Builder
    {
        return InventoryBalance::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('inventory_balances.company_id', $companyIds)
            ->physical();
    }

    private function guard(MetricContext $context, string $permission): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can($permission)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return $this->read->missing($context, WhatWasRead::STOCK);
    }
}

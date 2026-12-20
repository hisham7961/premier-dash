<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Kpi\MetricContext;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the replenishment policy that applies to each product, in each company.
 *
 * `inventory_thresholds` holds rules written at four widths — one product, one supplier, a brand,
 * a company, or every company the owner holds. This turns that pile into one answer per product,
 * per company, with each figure labelled by the rule that set it.
 *
 * ## Per company, and why that is not optional
 *
 * V3 §34 asks for recommendations *"per company, product, and warehouse"*, and §58 forbids
 * combining companies by default. A measurement may be added across the companies in view — that
 * is what a scope is for — but a recommendation to buy cannot be, because the buying is done by one
 * company with one supplier under one policy. Two companies selling the same product, one holding
 * five hundred and one holding none, have a combined position that says do nothing and a real
 * answer that says one of them is out of stock today.
 *
 * So a policy resolves per (company, product) even where the rules happen to be identical, and the
 * company it resolved for is on the answer.
 *
 * ## Precedence
 *
 * Most specific first: the product, then its supplier, then its brand, then the company, then a
 * rule naming no company at all. A rule that names a company beats one that does not at the same
 * width, because `company_id` null means *every company the owner holds* and is the broader claim.
 * Ties go to the lower `priority`, then to the rule written last.
 *
 * Supplier sits above brand deliberately: the three fields a supplier rule may carry — the wait, a
 * minimum order, an order multiple — are facts about that supplier's trade, and a brand says
 * nothing about them. A supplier rule carries no service level and no coverage days, which are
 * decisions about a product's own risk; validation refuses them on a supplier row and this reader
 * would ignore them if one arrived anyway.
 *
 * ## Fields resolve one at a time
 *
 * The most specific rule that *says something* about a field wins that field; a rule silent on it
 * is passed over for that field alone. Resolving the whole policy from a single winning rule would
 * mean that setting an order multiple on one product dropped it out of its company's service level
 * without saying so — a setting that quietly unsets four others is a trap, not a setting.
 *
 * ## Rules naming a warehouse are skipped
 *
 * The column exists and `ThresholdController` neither offers it nor reads it: stock is judged per
 * company here, not per warehouse. A warehouse rule read as though it applied to the whole company
 * would apply a setting more widely than its own row says, which is precisely the defect fixed in
 * the low-stock joins. So such a rule is left alone until there is a warehouse-level answer to
 * apply it to.
 */
final class PolicyReader
{
    /** The only fields a rule scoped to a supplier may set. */
    private const SUPPLIER_FIELDS = ['lead_time_days', 'minimum_order_qty', 'order_multiple'];

    /**
     * @param  list<int>  $productIds
     * @param  array<int, array<int, int>>  $supplierByProduct  company id, then product id, to a `partners.id`
     * @return array<int, array<int, ReorderPolicy>> company id, then product id, to its policy
     */
    public function read(array $productIds, MetricContext $context, array $supplierByProduct = []): array
    {
        if ($productIds === [] || ! $context->hasCompanies()) {
            return [];
        }

        $brands = $this->brandsOf($productIds);
        $rules = $this->rules($productIds, array_values(array_unique(array_filter($brands))), $context);

        $out = [];

        foreach ($context->companyIds as $companyId) {
            foreach ($productIds as $productId) {
                $out[$companyId][$productId] = $this->resolve(
                    $companyId,
                    $productId,
                    $brands[$productId] ?? null,
                    $supplierByProduct[$companyId][$productId] ?? null,
                    $rules,
                );
            }
        }

        return $out;
    }

    /**
     * The spending caps configured for the companies in view and for their suppliers.
     *
     * A budget is a cap on a group of recommendations rather than a property of one product, so it
     * is resolved here on its own: the groups V3 §34 names are the company and the supplier, and a
     * budget written against a single product would not be a budget. The figures are the company's
     * own currency, because that is the currency a purchase order is written in.
     *
     * @return array{companies: array<int, string>, suppliers: array<int, string>}
     */
    public function budgets(MetricContext $context): array
    {
        if (! $context->hasCompanies()) {
            return ['companies' => [], 'suppliers' => []];
        }

        $rows = DB::table('inventory_thresholds')
            ->where('is_active', true)
            ->whereNull('warehouse_id')
            ->whereNull('product_id')
            ->whereNull('product_brand_id')
            ->whereNotNull('purchase_budget')
            ->whereIn('company_id', $context->companyIds)
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get(['company_id', 'supplier_id', 'purchase_budget']);

        $companies = [];
        $suppliers = [];

        foreach ($rows as $row) {
            // Ordered so the first row seen at each key is the one that wins.
            if ($row->supplier_id !== null) {
                $suppliers[(int) $row->supplier_id] ??= (string) $row->purchase_budget;

                continue;
            }

            $companies[(int) $row->company_id] ??= (string) $row->purchase_budget;
        }

        return ['companies' => $companies, 'suppliers' => $suppliers];
    }

    /**
     * The lead times entered against a supplier rather than a product.
     *
     * Read on its own because of an ordering problem with no elegant answer: a wait is resolved by
     * `LeadTimeReader`, which is also what discovers which supplier a product belongs to, and a
     * supplier's own rule cannot be matched before that supplier is known. The reader takes this
     * map as an argument, so the rule reaches the one place that decides a wait rather than being
     * applied a second time afterwards.
     *
     * @return array<int, array<int, string>> company id, then `partners.id`, to the entered days
     */
    public function supplierLeadTimes(MetricContext $context): array
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $rows = DB::table('inventory_thresholds')
            ->where('is_active', true)
            ->whereNull('warehouse_id')
            ->whereNull('product_id')
            ->whereNull('product_brand_id')
            ->whereNotNull('supplier_id')
            ->whereNotNull('lead_time_days')
            ->whereIn('company_id', $context->companyIds)
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get(['company_id', 'supplier_id', 'lead_time_days']);

        $out = [];

        foreach ($rows as $row) {
            // Ordered so the first row seen at each key wins, as everywhere else here.
            $out[(int) $row->company_id][(int) $row->supplier_id] ??= (string) $row->lead_time_days;
        }

        return $out;
    }

    /**
     * @param  array<int, list<object>>  $rules
     */
    private function resolve(
        int $companyId,
        int $productId,
        ?int $brandId,
        ?int $supplierId,
        array $rules,
    ): ReorderPolicy {
        $policy = ReorderPolicy::defaults($productId, $companyId);
        $chain = $this->chain($companyId, $productId, $brandId, $supplierId, $rules);

        foreach ($chain as [$level, $candidates]) {
            foreach ($candidates as $rule) {
                $policy = $policy->filledFrom($rule, $level, $this->settableOn($level));
            }
        }

        return $policy;
    }

    /**
     * The rules that could apply, widest-last, each list already in winning order.
     *
     * @param  array<int, list<object>>  $rules
     * @return list<array{0: string, 1: list<object>}>
     */
    private function chain(
        int $companyId,
        int $productId,
        ?int $brandId,
        ?int $supplierId,
        array $rules,
    ): array {
        $forCompany = static fn (object $rule): bool => $rule->company_id === null
            || (int) $rule->company_id === $companyId;

        $at = function (string $level, callable $matches) use ($rules, $forCompany): array {
            $found = array_values(array_filter(
                $rules[$level] ?? [],
                static fn (object $rule): bool => $forCompany($rule) && $matches($rule),
            ));

            // A rule naming this company is the narrower claim and is applied first; within each,
            // the lower priority, then the one written last.
            usort($found, static function (object $a, object $b): int {
                return [$a->company_id === null, (int) $a->priority, -(int) $a->id]
                    <=> [$b->company_id === null, (int) $b->priority, -(int) $b->id];
            });

            return [$level, $found];
        };

        return [
            $at('product', static fn (object $r): bool => (int) $r->product_id === $productId),
            $at('supplier', static fn (object $r): bool => $supplierId !== null
                && (int) $r->supplier_id === $supplierId),
            $at('brand', static fn (object $r): bool => $brandId !== null
                && (int) $r->product_brand_id === $brandId),
            $at('company', static fn (object $r): bool => $r->company_id !== null),
            $at('all companies', static fn (object $r): bool => $r->company_id === null),
        ];
    }

    /**
     * @return list<string>
     */
    private function settableOn(string $level): array
    {
        return $level === 'supplier' ? self::SUPPLIER_FIELDS : ReorderPolicy::FIELDS;
    }

    /**
     * Active rules of every width that could bear on these products, grouped by width.
     *
     * One query. The alternative — a query per product, or a correlated lookup per field — would
     * read the same handful of rows hundreds of times over for a catalogue of any size.
     *
     * @param  list<int>  $productIds
     * @param  list<int>  $brandIds
     * @return array<int, list<object>>
     */
    private function rules(array $productIds, array $brandIds, MetricContext $context): array
    {
        $rows = DB::table('inventory_thresholds')
            ->where('is_active', true)
            ->whereNull('warehouse_id')
            ->where(fn ($scope) => $scope
                ->whereNull('company_id')
                ->orWhereIn('company_id', $context->companyIds))
            ->where(function ($shape) use ($productIds, $brandIds): void {
                $shape->whereIn('product_id', $productIds)
                    ->orWhereNotNull('supplier_id')
                    ->orWhere(fn ($brand) => $brand
                        ->whereNull('product_id')
                        ->whereIn('product_brand_id', $brandIds === [] ? [0] : $brandIds))
                    ->orWhere(fn ($wide) => $wide
                        ->whereNull('product_id')
                        ->whereNull('product_brand_id')
                        ->whereNull('supplier_id'));
            })
            ->get([
                'id', 'company_id', 'product_id', 'product_brand_id', 'supplier_id', 'priority',
                'service_level', 'safety_stock_method', 'safety_stock_days', 'min_coverage_days',
                'max_coverage_days', 'review_days', 'lead_time_days', 'minimum_order_qty',
                'order_multiple',
            ]);

        $grouped = [];

        foreach ($rows as $row) {
            // The first scope column the row names is the width it was written at. A row naming
            // two is refused by validation; classified here so a hand-written one still lands
            // somewhere rather than being read at every width at once.
            $level = match (true) {
                $row->product_id !== null => 'product',
                $row->supplier_id !== null => 'supplier',
                $row->product_brand_id !== null => 'brand',
                default => 'company',
            };

            $grouped[$level][] = $row;

            if ($level === 'company') {
                $grouped['all companies'][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * Each product's brand, which is what a brand rule matches on.
     *
     * @param  list<int>  $productIds
     * @return array<int, int|null>
     */
    private function brandsOf(array $productIds): array
    {
        $rows = DB::table('products')
            ->whereIn('id', $productIds)
            ->get(['id', 'product_brand_id']);

        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row->id] = $row->product_brand_id === null ? null : (int) $row->product_brand_id;
        }

        return $out;
    }
}

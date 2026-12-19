<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Catalogue\ProductStanding;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Products.
 *
 * Cost is a separate permission from the product itself. Someone who checks stock levels does
 * not thereby learn what the business pays its suppliers, so `standard_price` is withheld — and
 * so is sorting by it, because sorting a list by a hidden field leaks its ordering.
 *
 * ## Whose cost
 *
 * `standard_price` is `company_dependent=True` in Odoo: the same product costs a different amount
 * in each company, Odoo stores the field as a map keyed by company id, and an API user reading it
 * gets `allowed_company_ids[0]`'s value. One mirror row cannot hold two costs, so
 * `products.standard_price` holds whichever company the sync read in —
 * `SyncRunner::syncCompanyDependentFields()` exists for exactly this reason and fills
 * `product_company_costs` with the rest.
 *
 * This controller used to read the bare column and label it `cost`. On a connection with two
 * active companies that meant the owner read one company's cost as "the product's cost" here and
 * a different, correctly resolved figure in the margin and valuation tiles, which do join
 * `product_company_costs`; and a reader granted only the second company was served the first
 * company's figure, because a shared product carries no company and the bare column carries no
 * qualifier either.
 *
 * So the cost is resolved against the request's company scope, and it says which company it is
 * for. Where the scope spans companies whose costs differ there is no such thing as "the cost",
 * and the figure is withheld with `differs_by_company` and the companies listed — which is the
 * same rule every other figure on this platform follows when it cannot be stated as one number.
 */
final class ProductController extends Controller
{
    private const SORTABLE = [
        'name' => 'name',
        'sku' => 'default_code',
        'price' => 'list_price',
        'synced_at' => 'synced_at',
    ];

    /**
     * Sorting by cost still sorts by the bare column, deliberately.
     *
     * The resolved per-company cost is not a column, so ordering by it would mean a join and a
     * sort over a `COALESCE` for every row in the catalogue. `standard_price` is one company's
     * cost and the ordering it gives is close enough to be useful for browsing — and it is an
     * ORDERING, not a figure: no number presented to the reader comes from it. The figures in the
     * rows are resolved per company by {@see self::costsFor()}.
     */
    private const SORTABLE_WITH_COST = [
        ...self::SORTABLE,
        'cost' => 'standard_price',
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ProductStanding $standing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $canSeeCost = $request->user()->hasPermission(Permissions::PRODUCTS_VIEW_COST);
        $sortable = $canSeeCost ? self::SORTABLE_WITH_COST : self::SORTABLE;

        $request->validate([
            ...ListQuery::rules($sortable),
            'search' => ['sometimes', 'string', 'max:120'],
            'brand_id' => ['sometimes', 'integer'],
            'unbranded' => ['sometimes', 'boolean'],
            'storable_only' => ['sometimes', 'boolean'],
            'include_archived' => ['sometimes', 'boolean'],
            'company_id' => ['sometimes', 'integer'],
        ]);

        $query = Product::query()
            ->with('brand:id,name,color')
            // No explicit company filter here. Products come from Odoo with company_id NULL
            // when they are shared across companies, which is every product in this catalogue,
            // and the global CompanyScope is the thing that knows to admit NULL alongside the
            // permitted ids. Adding a plain whereIn on top silently returned nothing at all.
            ->when(! $request->boolean('include_archived'), fn ($q) => $q->where('active', true))
            ->when($request->filled('company_id'), function ($q) use ($request): void {
                // A shared product belongs to the asked-for company as much as to any other,
                // so narrowing by company keeps the shared rows.
                $companyId = $request->integer('company_id');
                $q->where(fn ($inner) => $inner->where('company_id', $companyId)->orWhereNull('company_id'));
            })
            ->when($request->filled('brand_id'), fn ($q) => $q->where('product_brand_id', $request->integer('brand_id')))
            ->when($request->boolean('unbranded'), fn ($q) => $q->whereNull('product_brand_id'))
            ->when($request->boolean('storable_only'), fn ($q) => $q->where('is_storable', true))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('default_code', 'ilike', $term)
                    ->orWhere('barcode', 'ilike', $term));
            });

        $page = ListQuery::apply($query, $request, $sortable, 'name', 'asc');

        // One query for the whole page rather than one per row.
        $costs = $canSeeCost
            ? $this->costsFor(array_map(static fn (Product $p): int => (int) $p->id, $page->items()))
            : [];

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (Product $product): array => $this->present($product, $canSeeCost, $costs))
                ->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, $sortable, 'name', 'asc'),
                'company_scope' => $this->companies->ids(),
                'cost_visible' => $canSeeCost,
                'cost_unavailable_reason' => $canSeeCost ? null : 'not_permitted',
            ],
        ]);
    }

    public function show(AnalyticsRequest $request, Product $product): JsonResponse
    {
        // A shared product (company_id NULL) is visible to anyone who may see any company;
        // route binding already applied the global scope, so reaching here means it passed.
        abort_unless(
            $product->company_id === null || $this->companies->allows((int) $product->company_id),
            404,
        );

        $canSeeCost = $request->user()->hasPermission(Permissions::PRODUCTS_VIEW_COST);
        $detail = $this->present(
            $product->load('brand:id,name,color'),
            $canSeeCost,
            $canSeeCost ? $this->costsFor([(int) $product->id]) : [],
        );

        /*
         * V3 §25's "source", named rather than left as the bare `company_id` the list carries.
         *
         * A product Odoo shares between the companies of one database carries no company at
         * all, and `companies` is then empty rather than guessed at: the account is what the
         * product belongs to, and the account is what gets named.
         */
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $product->company_id === null ? null : (int) $product->company_id,
            $product->odoo_connection_id === null ? null : (int) $product->odoo_connection_id,
        );

        /*
         * V3 §25's "selling companies". Which company Odoo pinned the product to and which of
         * the owner's companies actually sell it are different questions, and for a product
         * shared across a database the first has no answer at all. This one is derived from the
         * order lines: a company with an order line for this product sells it.
         *
         * `odoo_connection_id` is matched as well as `product_id` so that a line mis-stamped in
         * another Odoo account cannot add a company here — `product_id` is a local key and so
         * already implies the account, which makes this the belt to that brace rather than the
         * only guard.
         *
         * Three things narrow the companies, and it is worth being exact about which does the
         * work. `SalesOrderItem` carries `CompanyScoped`, so its global scope has already
         * narrowed the rows before the `whereIn` below is read; the `whereIn` is defence in
         * depth against a future caller that bypasses the scope; and
         * `RecordSourceResource::sellingCompanies()` intersects the result with the grant a
         * third time. Each alone is enough: `a_company_outside_the_grant_is_not_listed_as
         * _selling_it` stays green with any two removed and fails only with all three off,
         * which was checked by hand rather than assumed.
         *
         * Behind `sales.view`, because it is a sales fact: a reader who may see the product and
         * not its sales is told the field is there and why it is withheld, the same shape
         * `pricing_unavailable_reason` uses on a purchase order.
         */
        if ($request->user()->hasPermission(Permissions::SALES_VIEW)) {
            $sellers = SalesOrderItem::query()
                ->where('product_id', $product->id)
                ->where('odoo_connection_id', $product->odoo_connection_id)
                ->whereIn('company_id', $this->companies->ids())
                ->distinct()
                ->pluck('company_id')
                ->map(intval(...))
                ->all();

            $detail['selling_companies'] = RecordSourceResource::sellingCompanies($this->companies, $sellers);
            $detail['selling_companies_unavailable_reason'] = null;
        } else {
            $detail['selling_companies'] = [];
            $detail['selling_companies_unavailable_reason'] = 'not_permitted';
        }

        if ($request->user()->hasPermission(Permissions::INVENTORY_VIEW)) {
            $onHand = $product->inventoryBalances()
                ->physical()
                ->whereIn('company_id', $this->companies->ids())
                ->sum('quantity');

            $detail['quantity_on_hand'] = (string) $onHand;
        }

        // How it has sold, assembled out of the BI engine rather than beside it — so the figure
        // here and the same question in the Data Explorer are the same figure.
        $context = $request->metricContext();
        $detail['performance'] = $this->standing->for($product->id, $context);

        return response()->json([
            'data' => $detail,
            'meta' => [
                'range' => $context->range,
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, for the figures on this page that are
                // stated in it rather than in the product's — the trend, the buyers and the
                // period totals. The KPI figures carry their own `decimals`; this is for the
                // chart and the bar list, which take one number for the whole series.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
            ],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $costs  product id => the resolved cost payload
     * @return array<string, mixed>
     */
    private function present(Product $product, bool $canSeeCost, array $costs = []): array
    {
        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->default_code,
            'barcode' => $product->barcode,
            'company_id' => $product->company_id,
            'type' => $product->product_type,
            'is_storable' => $product->is_storable,
            'unit' => $product->uom_name,
            'list_price' => (string) $product->list_price,
            'currency' => $product->currency_code,
            // How many places that currency has. Without it the clients printed three, which
            // is right for the dinar and wrong for every other currency this business trades in.
            'currency_decimals' => CurrencyPrecision::for(
                (string) $product->currency_code,
                (int) $product->odoo_connection_id,
            ),
            'brand' => $product->brand === null ? null : [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
                'color' => $product->brand->color,
            ],
            'brand_locked' => $product->brand_locked,
            'active' => $product->active,
            'synced_at' => $product->synced_at?->toIso8601String(),
        ];

        if ($canSeeCost) {
            $payload += $costs[(int) $product->id] ?? $this->costFallback($product);
        }

        return $payload;
    }

    /**
     * The cost of each product in the request's company scope, and which company it is for.
     *
     * `product_company_costs` holds the per-company value where the sync's company-dependent pass
     * has run — which it does only for a connection with two or more active companies, because one
     * company's cost IS `products.standard_price` and there is nothing to disambiguate.
     * `products.standard_price` is the fallback, and it is the right answer in that case and the
     * only answer available before the pass has run.
     *
     * Three shapes come back, and which one depends on what the scope can actually be asked:
     *
     *  - one company in scope, or several that agree: the figure, with the company named.
     *  - several that disagree: no figure. `cost_unavailable_reason` is `differs_by_company` and
     *    `cost_by_company` lists each. Serving one of them as "the cost" is the defect this
     *    method replaced; averaging them would be worse, because an average of two costs is not a
     *    cost of anything.
     *  - no company in scope at all: no figure, reason `no_company_scope`. Reachable only with an
     *    empty grant, where every other figure is withheld too.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<string, mixed>>
     */
    private function costsFor(array $productIds): array
    {
        $companyIds = $this->companies->ids();

        if ($productIds === []) {
            return [];
        }

        if ($companyIds === []) {
            return array_fill_keys($productIds, [
                'cost' => null,
                'cost_company_id' => null,
                'cost_company' => null,
                'cost_currency' => null,
                'cost_currency_decimals' => null,
                'cost_unavailable_reason' => 'no_company_scope',
            ]);
        }

        $names = Company::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $companyIds)
            ->pluck('name', 'id')
            ->all();

        // The product's own row is the fallback for the amount AND for the currency it is in:
        // where the company-dependent pass has not run, `products.standard_price` IS the cost
        // and `products.currency_code` is what it is written in.
        $products = Product::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $productIds)
            ->get(['id', 'standard_price', 'currency_code', 'odoo_connection_id']);

        $fallbacks = $products->pluck('standard_price', 'id')->all();
        $fallbackCurrencies = $products->pluck('currency_code', 'id')->all();
        $fallbackConnections = $products->pluck('odoo_connection_id', 'id')->all();

        $rows = DB::table('product_company_costs')
            ->whereIn('product_id', $productIds)
            ->whereIn('company_id', $companyIds)
            ->get(['product_id', 'company_id', 'standard_price', 'currency_code', 'odoo_connection_id']);

        /** @var array<int, array<int, string>> $perCompany */
        $perCompany = [];
        /** @var array<int, array<int, array{0: ?string, 1: int}>> $perCompanyCurrency */
        $perCompanyCurrency = [];

        foreach ($rows as $row) {
            $perCompany[(int) $row->product_id][(int) $row->company_id] = (string) $row->standard_price;
            /*
             * The currency the cost was RECORDED in, which is not the currency the product is
             * sold in. Both clients rendered the cost with `currency`, the selling currency, so
             * a product sold in dinars and costed in dirhams by one company had its cost priced
             * in the wrong currency on screen — the same defect the stock valuation had, one
             * surface over. `currency_code` on this table is nullable, so a row that names none
             * says so rather than borrowing one.
             */
            $perCompanyCurrency[(int) $row->product_id][(int) $row->company_id] = [
                $row->currency_code === null ? null : (string) $row->currency_code,
                (int) $row->odoo_connection_id,
            ];
        }

        $resolved = [];

        foreach ($productIds as $productId) {
            $fallback = $fallbacks[$productId] ?? null;
            $byCompany = [];

            foreach ($companyIds as $companyId) {
                $byCompany[$companyId] = $perCompany[$productId][$companyId] ?? ($fallback === null ? null : (string) $fallback);
            }

            $distinct = array_values(array_unique(array_map(strval(...), $byCompany), SORT_STRING));

            if (count($distinct) === 1) {
                // One company, or several that agree. Where several agree the company named is the
                // first in scope, which is the one a reader with no selector is reading as.
                $companyId = (int) array_key_first($byCompany);

                [$costCurrency, $costConnection] = $perCompanyCurrency[$productId][$companyId]
                    ?? [$fallbackCurrencies[$productId] ?? null, $fallbackConnections[$productId] ?? 0];

                $resolved[$productId] = [
                    'cost' => $byCompany[$companyId],
                    'cost_company_id' => $companyId,
                    'cost_company' => $names[$companyId] ?? null,
                    'cost_currency' => $costCurrency,
                    'cost_currency_decimals' => $costCurrency === null
                        ? null
                        : CurrencyPrecision::for($costCurrency, $costConnection),
                    'cost_unavailable_reason' => null,
                ];

                continue;
            }

            $resolved[$productId] = [
                'cost' => null,
                'cost_company_id' => null,
                'cost_company' => null,
                'cost_currency' => null,
                'cost_currency_decimals' => null,
                'cost_unavailable_reason' => 'differs_by_company',
                'cost_by_company' => array_map(
                    function (int $id) use ($byCompany, $names, $perCompanyCurrency, $productId, $fallbackCurrencies, $fallbackConnections): array {
                        [$code, $connection] = $perCompanyCurrency[$productId][$id]
                            ?? [$fallbackCurrencies[$productId] ?? null, $fallbackConnections[$productId] ?? 0];

                        return [
                            'company_id' => $id,
                            'company' => $names[$id] ?? null,
                            'cost' => $byCompany[$id],
                            'currency' => $code,
                            'currency_decimals' => $code === null ? null : CurrencyPrecision::for($code, $connection),
                        ];
                    },
                    $companyIds,
                ),
            ];
        }

        return $resolved;
    }

    /**
     * What a product gets when `costsFor()` was not asked about it.
     *
     * Only reachable from a caller that passed no map, which nothing in this controller does.
     * It withholds rather than reading the bare column, because the bare column with no qualifier
     * is the thing that was wrong.
     *
     * @return array<string, mixed>
     */
    private function costFallback(Product $product): array
    {
        return [
            'cost' => null,
            'cost_company_id' => null,
            'cost_company' => null,
            'cost_currency' => null,
            'cost_currency_decimals' => null,
            'cost_unavailable_reason' => 'no_company_scope',
        ];
    }
}

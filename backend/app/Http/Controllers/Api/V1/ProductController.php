<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Catalogue\ProductStanding;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Models\Product;
use App\Models\SalesOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Products.
 *
 * Cost is a separate permission from the product itself. Someone who checks stock levels does
 * not thereby learn what the business pays its suppliers, so `standard_price` is withheld — and
 * so is sorting by it, because sorting a list by a hidden field leaks its ordering.
 */
final class ProductController extends Controller
{
    private const SORTABLE = [
        'name' => 'name',
        'sku' => 'default_code',
        'price' => 'list_price',
        'synced_at' => 'synced_at',
    ];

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

        return response()->json([
            'data' => collect($page->items())->map(fn (Product $product): array => $this->present($product, $canSeeCost))->all(),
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
        $detail = $this->present($product->load('brand:id,name,color'), $canSeeCost);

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
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Product $product, bool $canSeeCost): array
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
            $payload['cost'] = (string) $product->standard_price;
        }

        return $payload;
    }
}

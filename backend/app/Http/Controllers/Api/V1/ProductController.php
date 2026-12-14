<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Catalogue\ProductStanding;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Support\ListQuery;
use App\Models\Product;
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

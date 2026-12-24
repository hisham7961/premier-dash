<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Sync\PostSyncPasses;
use App\Http\Controllers\Controller;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use App\Models\ProductCategory;
use App\Models\Scopes\ConnectionScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Brands are this platform's own idea, not Odoo's.
 *
 * Odoo has no brand field, so the owner groups products into brands here and each brand carries
 * rules that claim products by SKU prefix, category or an explicit list. Nothing is written to
 * Odoo. A product assigned by hand is locked and no rule will take it back, which is what makes
 * re-running the matcher safe after a sync brings in new products.
 */
final class BrandController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly CompanyContext $companies) {}

    public function index(): JsonResponse
    {
        $brands = ProductBrand::query()
            ->with('mappings')
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // The categories a rule may name, each with the account it is in: only of the accounts this person looks after.
        $accounts = OdooConnection::query()->whereIn('id', $this->companies->administeredConnectionIds())->orderBy('name')->pluck('name', 'id');
        $categories = ProductCategory::query()
            ->withoutGlobalScope(ConnectionScope::class)
            ->whereIn('odoo_connection_id', $accounts->keys())
            ->orderBy('odoo_connection_id')
            ->orderByRaw('coalesce(complete_name, name)')
            ->get()
            ->map(static fn (ProductCategory $category): array => [
                'odoo_connection_id' => $category->odoo_connection_id,
                'account' => $accounts[$category->odoo_connection_id] ?? null,
                'number' => (string) $category->odoo_id,
                'name' => $category->complete_name ?? $category->name,
            ]);
        $named = $categories->keyBy(static fn (array $category): string => $category['odoo_connection_id'].':'.$category['number']);

        return response()->json([
            'data' => $brands->map(fn (ProductBrand $brand): array => [
                'id' => $brand->id,
                'name' => $brand->name,
                'name_ar' => $brand->name_ar,
                'slug' => $brand->slug,
                'color' => $brand->color,
                'is_active' => $brand->is_active,
                'sort_order' => $brand->sort_order,
                'product_count' => $brand->products_count,
                'mappings' => $brand->mappings->map(fn (ProductBrandMapping $m): array => [
                    'id' => $m->id,
                    'match_type' => $m->match_type,
                    'match_field' => $m->match_field,
                    'match_value' => $m->match_value,
                    'odoo_connection_id' => $accounts->has($m->odoo_connection_id) ? $m->odoo_connection_id : null,
                    'category' => $m->match_type === 'category' ? ($named[$m->odoo_connection_id.':'.$m->match_value] ?? null) : null,
                    // Several accounts have a category of this number and the rule names none of them.
                    'needs_account' => $m->match_type === 'category' && $m->odoo_connection_id === null,
                    'priority' => $m->priority,
                    'is_active' => $m->is_active,
                ])->all(),
            ])->all(),
            'meta' => [
                'unassigned_products' => Product::query()->whereNull('product_brand_id')->count(),
                'match_types' => ['sku_prefix', 'category', 'name_contains', 'explicit'],
                'categories' => $categories->values()->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('product_brands', 'name')],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $brand = new ProductBrand;
        $brand->name = $data['name'];
        $brand->name_ar = $data['name_ar'] ?? null;
        $brand->slug = Str::slug($data['name']);
        $brand->color = $data['color'] ?? null;
        $brand->is_active = true;
        $brand->sort_order = $data['sort_order'] ?? ((int) (ProductBrand::max('sort_order') ?? 0) + 10);
        $brand->save();

        $this->audit->log('admin.brand_created', $brand, context: ['name' => $brand->name]);

        return response()->json(['data' => ['id' => $brand->id, 'slug' => $brand->slug]], 201);
    }

    public function update(Request $request, ProductBrand $brand): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('product_brands', 'name')->ignore($brand->id)],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $before = $brand->getAttributes();
        $brand->fill($data);
        $brand->save();

        KpiCacheVersion::bump();

        $this->audit->logChange('admin.brand_updated', $brand, $before);

        return response()->json(['data' => ['id' => $brand->id, 'name' => $brand->name]]);
    }

    public function destroy(ProductBrand $brand): JsonResponse
    {
        $assigned = Product::query()->where('product_brand_id', $brand->id)->count();

        // Deleting a brand would silently change every historical figure broken down by brand.
        // Deactivating keeps those reports readable while removing it from the pickers.
        if ($assigned > 0) {
            return response()->json([
                'error' => 'brand_in_use',
                'message' => "This brand is assigned to {$assigned} products. Deactivate it instead, so past reports still make sense.",
                'message_ar' => "عدد المنتجات المرتبطة بهذه العلامة: {$assigned}. عطّلها بدلاً من حذفها كي تبقى التقارير السابقة مفهومة.",
                'product_count' => $assigned,
            ], 422);
        }

        $this->audit->log('admin.brand_deleted', $brand, context: ['name' => $brand->name]);
        $brand->mappings()->delete();
        $brand->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function storeMapping(Request $request, ProductBrand $brand): JsonResponse
    {
        $data = $request->validate([
            'match_type' => ['required', Rule::in(['sku_prefix', 'category', 'name_contains', 'explicit'])],
            'match_field' => ['nullable', 'string', 'max:60'],
            // The number of a category is another category in the next account, so a rule on one names it.
            'odoo_connection_id' => [
                Rule::requiredIf($request->input('match_type') === 'category'),
                Rule::prohibitedIf($request->input('match_type') !== 'category'),
                'integer', Rule::in($this->companies->administeredConnectionIds()),
            ],
            // The same rule twice is one rule and a second row. Nothing refused it: the table
            // carried no unique key — the 2026_12_25_093000 migration adds one — and this method
            // saved whatever it was handed, so two clicks on a form left two rows in the owner's
            // brand editor that behave as one and have to be deleted by hand. Answered here as a
            // 422 naming the field rather than as a duplicate-key error out of the driver,
            // because this is the path an owner actually reaches it by.
            'match_value' => [
                'required', 'string', 'max:190',
                Rule::unique('product_brand_mappings', 'match_value')
                    ->where('product_brand_id', $brand->id)
                    ->where('match_type', $request->input('match_type'))
                    ->where(static fn ($rule) => $request->input('match_type') === 'category'
                        ? $rule->where('odoo_connection_id', $request->integer('odoo_connection_id'))
                        : $rule),
                ...($request->input('match_type') === 'category' ? ['integer'] : []),
            ],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $mapping = new ProductBrandMapping;
        $mapping->product_brand_id = $brand->id;
        $mapping->match_type = $data['match_type'];
        $mapping->odoo_connection_id = $data['odoo_connection_id'] ?? null;
        $mapping->match_field = $data['match_field'] ?? null;
        $mapping->match_value = $data['match_value'];
        $mapping->priority = $data['priority'] ?? 100;
        $mapping->is_active = true;
        $mapping->save();

        $this->audit->log('admin.brand_mapping_created', $mapping, context: [
            'brand' => $brand->name,
            'match' => "{$data['match_type']}:{$data['match_value']}",
        ]);

        return response()->json([
            'data' => ['id' => $mapping->id],
            'meta' => ['note' => 'Run the brand matcher to apply this to existing products. Products assigned by hand are never reassigned.'],
        ], 201);
    }

    public function destroyMapping(ProductBrand $brand, ProductBrandMapping $mapping): JsonResponse
    {
        abort_unless($mapping->product_brand_id === $brand->id, 404);

        $this->audit->log('admin.brand_mapping_deleted', $mapping, context: ['brand' => $brand->name]);
        $mapping->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Assign products to a brand by hand. This wins over every rule, now and later.
     */
    public function assignProducts(Request $request, ProductBrand $brand): JsonResponse
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'product_ids.*' => ['integer'],
        ]);

        $products = Product::query()->whereIn('id', $data['product_ids'])->pluck('odoo_connection_id', 'id');

        $count = DB::transaction(static function () use ($products, $brand): int {
            $count = Product::query()->whereKey($products->keys())->update([
                'product_brand_id' => $brand->id,
                'brand_locked' => true,
            ]);

            // Their sales, invoices and purchases carry the brand too, and a report by brand reads it there.
            foreach ($products->keys()->groupBy(static fn (int $id): int => (int) $products[$id]) as $account => $ids) {
                PostSyncPasses::brandsOntoLines((int) $account, $ids->all());
            }

            return $count;
        });

        KpiCacheVersion::bump();

        $this->audit->log('admin.brand_products_assigned', $brand, context: [
            'brand' => $brand->name,
            'count' => $count,
        ]);

        return response()->json(['data' => ['assigned' => $count]]);
    }
}

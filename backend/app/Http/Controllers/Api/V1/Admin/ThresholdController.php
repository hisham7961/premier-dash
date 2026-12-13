<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Http\Controllers\Controller;
use App\Models\InventoryThreshold;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Low-stock and expiry rules.
 *
 * Rules are layered from general to specific: per company, then per brand, then per product.
 * The most specific rule that matches a product wins, which is why a company can say "warn me
 * under 600 units" while one fast-moving product says "warn me under 5,000".
 *
 * There is no platform-wide default on purpose. A product with no rule above it is never
 * reported as low, because a default invented here would fire on products whose normal stock
 * level nobody has looked at yet, and an alert list that is wrong is an alert list people stop
 * reading. The `warehouse_id` column exists in the schema but is not offered here and is not
 * read by the low-stock query: stock levels are judged per company, not per warehouse.
 */
final class ThresholdController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    public function index(): JsonResponse
    {
        $thresholds = InventoryThreshold::query()
            ->with(['company:id,name,display_name_override', 'product:id,name,default_code'])
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $this->companies->ids()))
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $thresholds->map(fn (InventoryThreshold $t): array => [
                'id' => $t->id,
                'scope' => $this->describeScope($t),
                'company_id' => $t->company_id,
                'company' => $t->company?->displayName(),
                'product_id' => $t->product_id,
                'product' => $t->product === null ? null : [
                    'name' => $t->product->name,
                    'sku' => $t->product->default_code,
                ],
                'product_brand_id' => $t->product_brand_id,
                'low_stock_qty' => (string) $t->low_stock_qty,
                'expiry_warning_days' => $t->expiry_warning_days,
                'priority' => $t->priority,
                'is_active' => $t->is_active,
            ])->all(),
            'meta' => [
                'levels' => ['product', 'brand', 'company'],
                'precedence' => 'The most specific active rule wins: product, then brand, then company. A product with no rule above it is not reported as low.',
                'precedence_ar' => 'تُطبَّق القاعدة الأكثر تحديداً: المنتج، ثم العلامة التجارية، ثم الشركة. المنتج الذي لا توجد له قاعدة لا يُدرج ضمن المخزون المنخفض.',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);

        $threshold = new InventoryThreshold;
        $threshold->fill($data);
        $threshold->is_active = $data['is_active'] ?? true;
        $threshold->priority = $data['priority'] ?? $this->defaultPriority($data);
        $threshold->save();

        KpiCacheVersion::bump();

        $this->audit->log('admin.threshold_created', $threshold, context: ['scope' => $this->describeScope($threshold)]);

        return response()->json(['data' => ['id' => $threshold->id, 'scope' => $this->describeScope($threshold)]], 201);
    }

    public function update(Request $request, InventoryThreshold $threshold): JsonResponse
    {
        $this->authoriseScope($threshold);

        $data = $this->validated($request, creating: false);
        $before = $threshold->getAttributes();

        $threshold->fill($data);
        $threshold->save();

        KpiCacheVersion::bump();

        $this->audit->logChange('admin.threshold_updated', $threshold, $before);

        return response()->json(['data' => ['id' => $threshold->id]]);
    }

    public function destroy(InventoryThreshold $threshold): JsonResponse
    {
        $this->authoriseScope($threshold);

        $this->audit->log('admin.threshold_deleted', $threshold, context: ['scope' => $this->describeScope($threshold)]);
        $threshold->delete();

        KpiCacheVersion::bump();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'company_id' => ['nullable', Rule::in($this->companies->ids())],
            'product_id' => ['nullable', Rule::exists('products', 'id')],
            'product_brand_id' => ['nullable', Rule::exists('product_brands', 'id')],
            'low_stock_qty' => [$required, 'numeric', 'min:0', 'max:99999999'],
            'expiry_warning_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * A more specific rule gets a lower number, so ordering by priority puts it first.
     *
     * @param  array<string, mixed>  $data
     */
    private function defaultPriority(array $data): int
    {
        return match (true) {
            ($data['product_id'] ?? null) !== null => 10,
            ($data['product_brand_id'] ?? null) !== null => 30,
            ($data['company_id'] ?? null) !== null => 70,
            default => 100,
        };
    }

    private function describeScope(InventoryThreshold $t): string
    {
        return match (true) {
            $t->product_id !== null => 'product',
            $t->product_brand_id !== null => 'brand',
            $t->company_id !== null => 'company',
            default => 'all companies',
        };
    }

    private function authoriseScope(InventoryThreshold $threshold): void
    {
        // A company-specific rule may only be touched by someone who can see that company. A
        // platform-wide rule affects companies the caller may not see, so it stays with the owner.
        if ($threshold->company_id !== null) {
            abort_unless($this->companies->allows($threshold->company_id), 403);

            return;
        }

        abort_unless(request()->user()?->is_owner === true, 403, 'Only the owner can change a rule that applies to every company.');
    }
}

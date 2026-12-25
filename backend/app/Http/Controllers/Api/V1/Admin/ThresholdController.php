<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Intelligence\Reorder\ReorderPolicy;
use App\Domain\Intelligence\Reorder\ServiceLevel;
use App\Domain\Support\RefusedInBoth;
use App\Http\Controllers\Controller;
use App\Http\Support\SpokenValidator;
use App\Models\InventoryThreshold;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Low-stock, expiry and replenishment rules.
 *
 * Rules are layered from general to specific: per company, then per brand, then per product.
 * The most specific rule that matches a product wins, which is why a company can say "warn me
 * under 600 units" while one fast-moving product says "warn me under 5,000".
 *
 * A rule may also carry the replenishment policy V3 §34 asks to be configurable — a service level,
 * a safety stock method, coverage bounds, a review frequency, an entered lead time, packaging and a
 * purchase budget. Those resolve through `PolicyReader` by the same precedence, one field at a
 * time: a rule silent on a field does not claim it.
 *
 * Two widths carry restrictions, because a setting that is meaningless at a width should be refused
 * rather than stored and ignored. A rule scoped to a **supplier** may carry only what a supplier
 * constrains — the wait, a minimum order, an order multiple, a budget — and not a service level or
 * coverage days, which are decisions about a product's own risk. A **purchase budget** may be
 * written only against a named company or one of its suppliers: a budget is a cap on a group of
 * orders in one currency, and against a single product, or against every company at once, it would
 * be neither.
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
            ->with([
                'company:id,name,display_name_override',
                'product:id,name,default_code',
                'supplier:id,name',
            ])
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
                'supplier_id' => $t->supplier_id,
                'supplier' => $t->supplier?->name,
                'low_stock_qty' => $t->low_stock_qty === null ? null : (string) $t->low_stock_qty,
                'expiry_warning_days' => $t->expiry_warning_days,
                'service_level' => $t->service_level === null ? null : (string) $t->service_level,
                'safety_stock_method' => $t->safety_stock_method,
                'safety_stock_days' => $t->safety_stock_days,
                'min_coverage_days' => $t->min_coverage_days,
                'max_coverage_days' => $t->max_coverage_days,
                'review_days' => $t->review_days,
                'lead_time_days' => $t->lead_time_days === null ? null : (string) $t->lead_time_days,
                'minimum_order_qty' => $t->minimum_order_qty === null ? null : (string) $t->minimum_order_qty,
                'order_multiple' => $t->order_multiple === null ? null : (string) $t->order_multiple,
                'purchase_budget' => $t->purchase_budget === null ? null : (string) $t->purchase_budget,
                'priority' => $t->priority,
                'is_active' => $t->is_active,
            ])->all(),
            'meta' => [
                'levels' => ['product', 'supplier', 'brand', 'company'],
                'precedence' => 'The most specific active rule wins, one field at a time: product, then supplier, then brand, then company. A rule that is silent on a setting does not claim it. A product with no rule above it is not reported as low.',
                'precedence_ar' => 'تُطبَّق القاعدة الأكثر تحديداً لكل حقل على حدة: المنتج، ثم المورِّد، ثم العلامة التجارية، ثم الشركة. والقاعدة الساكتة عن إعداد لا تطالب به. والمنتج الذي لا توجد له قاعدة لا يُدرج ضمن المخزون المنخفض.',
                'service_levels' => ServiceLevel::available(),
                'safety_stock_methods' => ReorderPolicy::SAFETY_METHODS,
                'supplier_rule_fields' => ['lead_time_days', 'minimum_order_qty', 'order_multiple', 'purchase_budget'],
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

        $data = $this->validated($request, creating: false, threshold: $threshold);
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
    private function validated(Request $request, bool $creating, ?InventoryThreshold $threshold = null): array
    {
        // A rule has to say something. Before the policy columns a low-stock quantity was the only
        // thing it could say, so it was simply required; now a rule may set a packaging multiple
        // and nothing else, and requiring a quantity besides would make it assert a low-stock level
        // its author never chose.
        $saysSomething = $creating
            ? 'required_without_all:service_level,safety_stock_method,min_coverage_days,'
                .'max_coverage_days,review_days,lead_time_days,minimum_order_qty,order_multiple,'
                .'purchase_budget'
            : 'sometimes';

        $data = $request->validate([
            'company_id' => ['nullable', Rule::in($this->companies->ids())],
            'product_id' => ['nullable', $this->seenIn('products')],
            'product_brand_id' => ['nullable', Rule::exists('product_brands', 'id')],
            'supplier_id' => ['nullable', $this->seenIn('partners')->where('is_supplier', true)],
            'low_stock_qty' => [$saysSomething, 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'expiry_warning_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],

            'service_level' => ['sometimes', 'nullable', Rule::in(ServiceLevel::available())],
            'safety_stock_method' => ['sometimes', 'nullable', Rule::in(ReorderPolicy::SAFETY_METHODS)],
            'safety_stock_days' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $request->input('safety_stock_method') === ReorderPolicy::SAFETY_COVERAGE_DAYS),
                'integer', 'min:0', 'max:3650',
            ],
            'min_coverage_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'max_coverage_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650', 'gte:min_coverage_days'],
            'review_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'lead_time_days' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'minimum_order_qty' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'order_multiple' => ['sometimes', 'nullable', 'numeric', 'min:0.000001', 'max:99999999'],
            'purchase_budget' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999999'],

            'priority' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $this->assertWidthCanCarry($data, $threshold);
        $this->assertTheOwnerSetsItForAll($data, $threshold, $request->user());

        return $data;
    }

    /**
     * Refuse a rule for every company to whoever is not the owner.
     *
     * Such a rule says what counts as low in companies its author was never given, in another Odoo
     * account too. The owner alone may change one or take it away, so making one, or letting one of a
     * company's own go wide, is the owner's as well. The row is read as it will be afterwards.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertTheOwnerSetsItForAll(array $data, ?InventoryThreshold $threshold, User $by): void
    {
        $company = array_key_exists('company_id', $data) ? $data['company_id'] : $threshold?->company_id;

        throw_if($company === null && ! $by->actsAsOwner(), new RefusedInBoth(
            'A rule that names no company applies to every company, so only the owner can set one. '
                .'Choose the company this rule is for.',
            'القاعدة التي لا تُحدَّد لها شركة تسري على كل الشركات، فلا يضعها إلا المالك. اختر الشركة التي تخصها هذه القاعدة.',
        ));
    }

    /**
     * A product or a partner the caller can see, by the two questions {@see CompanyScope} asks.
     *
     * Scoped for the same reason every other read is: a rule naming a record the caller cannot see
     * would be a rule they could neither read back nor explain. A null `company_id` means shared across
     * the companies of the Odoo account it came from, so the account is asked about as well: without
     * it, what every other account shares would be on offer too.
     */
    private function seenIn(string $table): Exists
    {
        return Rule::exists($table, 'id')->where(fn ($scope) => $scope
            ->whereIn('company_id', $this->companies->ids())
            ->orWhere(fn ($shared) => $shared
                ->whereNull('company_id')
                ->whereIn('odoo_connection_id', $this->companies->connectionIds())));
    }

    /**
     * Refuse a setting at a width where it would mean nothing.
     *
     * Stored and ignored is the worst of the three options: an administrator who sets a service
     * level on a supplier rule and sees it saved has been told it will be used. The other two are
     * to honour it, which would apply a product decision to every product that supplier sells, or
     * to refuse it here and say why.
     *
     * The width is read from the row as it will be after this request, not from the request alone,
     * because a PATCH that adds a budget to an existing supplier rule names no scope column at all.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertWidthCanCarry(array $data, ?InventoryThreshold $threshold): void
    {
        $after = fn (string $column): mixed => array_key_exists($column, $data)
            ? $data[$column]
            : $threshold?->{$column};

        $set = fn (string $field): bool => ($data[$field] ?? null) !== null;

        if ($after('supplier_id') !== null) {
            $refused = array_values(array_filter(
                ['service_level', 'safety_stock_method', 'safety_stock_days', 'min_coverage_days', 'max_coverage_days', 'review_days'],
                $set,
            ));

            throw_if($refused !== [], new RefusedInBoth(
                'A rule scoped to a supplier carries what that supplier '
                    .'constrains — the wait, a minimum order, an order multiple, a budget. '
                    .implode(', ', $refused).' describe a product\'s own risk and are set on the '
                    .'product, its brand or the company.',
                'لا تحمل قاعدة المورّد إلا ما يحدده المورّد: مدة التوريد وأقل كمية للطلب ومضاعفات الطلب والميزانية. أما ما يلي '
                    .'فيُحدَّد للمنتج أو علامته أو الشركة: '
                    .implode('، ', array_map(static fn (string $field): string => SpokenValidator::nameOf($field, 'ar'), $refused)).'.',
            ));
        }

        if (! $set('purchase_budget')) {
            return;
        }

        throw_if($after('product_id') !== null || $after('product_brand_id') !== null, new RefusedInBoth(
            'A purchase budget caps a run of orders, so it is set on a company or on one of its '
                .'suppliers. A budget against a single product or brand would not be a budget.',
            'تحدّ ميزانية الشراء من مجموع الطلبات، ولذلك تُحدَّد لشركة أو لأحد مورّديها، لا لمنتج واحد أو علامة واحدة.',
        ));

        throw_if($after('company_id') === null, new RefusedInBoth(
            'A purchase budget is an amount in one company\'s own currency, so the rule carrying '
                .'it has to name the company. A rule naming no company applies to every company the '
                .'owner holds, which have no single currency between them.',
            'ميزانية الشراء مبلغ بعملة شركة بعينها، فاختر الشركة. القاعدة التي لا تُحدَّد لها شركة تسري على كل الشركات، وليست لها كلها عملة واحدة.',
        ));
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
            ($data['supplier_id'] ?? null) !== null => 20,
            ($data['product_brand_id'] ?? null) !== null => 30,
            ($data['company_id'] ?? null) !== null => 70,
            default => 100,
        };
    }

    private function describeScope(InventoryThreshold $t): string
    {
        return match (true) {
            $t->product_id !== null => 'product',
            $t->supplier_id !== null => 'supplier',
            $t->product_brand_id !== null => 'brand',
            $t->company_id !== null => 'company',
            default => 'all companies',
        };
    }

    private function authoriseScope(InventoryThreshold $threshold): void
    {
        // A company-specific rule may only be touched by someone who can see that company, and to
        // anybody else it is a number nobody has: the list never told them of it. A platform-wide rule
        // affects companies the caller may not see, so it stays with the owner.
        if ($threshold->company_id !== null) {
            abort_unless($this->companies->allows($threshold->company_id), 404);

            return;
        }

        abort_unless(request()->user()?->actsAsOwner() === true, 403, 'Only the owner can change a rule that applies to every company.');
    }
}

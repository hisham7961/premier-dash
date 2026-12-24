<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\CompanyContext;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\DB;

/**
 * What the mirror says a product or a plan is, beside its figures: its numbers, its unit and its brand.
 *
 * Given back by the number of the row here, for a caller that has them from a question it was allowed to ask.
 */
final readonly class ProductCards
{
    public function __construct(private CompanyContext $companies) {}

    /**
     * @param  list<int>  $ids  of `products`
     * @param  list<int>  $companyIds  the books they were found in. What stands in others is not given
     * @return array<int, array{id: int, account: int, number: int, name: string, sku: string|null, barcode: string|null, unit: string|null, category: string|null, brand_id: int|null, type: string|null, variant: array<string, mixed>|null}>
     */
    public function ofProducts(array $ids, array $companyIds): array
    {
        return $companyIds === [] || $ids === [] ? [] : $this->companies->runOver($companyIds, static function () use ($ids): array {
            $cards = [];
            $products = Product::query()->whereKey($ids)->get();
            // A number names a category inside one account only, so it is looked up together with its account.
            $categories = ProductCategory::query()->whereIn('odoo_id', $products->pluck('category_odoo_id')->filter()->unique())->get()
                ->keyBy(static fn (ProductCategory $of): string => $of->odoo_connection_id.':'.$of->odoo_id);

            foreach ($products as $one) {
                $cards[(int) $one->id] = [
                    'id' => (int) $one->id, 'account' => (int) $one->odoo_connection_id, 'number' => (int) $one->odoo_id, 'name' => (string) $one->name,
                    'sku' => $one->default_code, 'barcode' => $one->barcode, 'unit' => $one->uom_name, 'category' => $categories->get($one->odoo_connection_id.':'.$one->category_odoo_id)?->name,
                    'brand_id' => $one->product_brand_id === null ? null : (int) $one->product_brand_id, 'type' => $one->product_type,
                    'variant' => is_array($one->variant_attributes) ? $one->variant_attributes : null,
                ];
            }

            return $cards;
        });
    }

    /**
     * The rows here of products of one account, by their number in it.
     *
     * @param  list<int>  $numbers
     * @return list<int>
     */
    public function idsOf(int $account, array $numbers): array
    {
        return array_values($this->rowsOf($account, $numbers));
    }

    /**
     * The same, each under its number in the account.
     *
     * @param  list<int>  $numbers
     * @return array<int, int>
     */
    public function rowsOf(int $account, array $numbers): array
    {
        return DB::table('products')->where('odoo_connection_id', $account)->whereIn('odoo_id', $numbers)->orderBy('id')->pluck('id', 'odoo_id')->map(intval(...))->all();
    }

    /**
     * How long a plan runs, for plans found in these accounts.
     *
     * @param  list<int>  $numbers  of the plans in their account
     * @return array<int, array{every: int, unit: string}> by that number
     */
    public function periodsOfPlans(int $account, array $numbers): array
    {
        return SubscriptionPlan::query()->where('odoo_connection_id', $account)->whereIn('odoo_id', $numbers)->get()
            ->filter(static fn (SubscriptionPlan $one): bool => $one->billing_period_value !== null && in_array($one->billing_period_unit, ['day', 'week', 'month', 'year'], true))
            ->mapWithKeys(static fn (SubscriptionPlan $one): array => [(int) $one->odoo_id => ['every' => (int) $one->billing_period_value, 'unit' => (string) $one->billing_period_unit]])->all();
    }
}

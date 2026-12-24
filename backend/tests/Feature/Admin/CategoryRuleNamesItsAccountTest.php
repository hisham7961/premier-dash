<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Sync\PostSyncPasses;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The number of a category is another category in the next Odoo account, so a rule on one names both.
 */
final class CategoryRuleNamesItsAccountTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$connection, $this->company] = $this->seedCompanies();
        $this->account = $this->readyToSynchronise($connection);
    }

    /** The categories stand in two accounts under one number, and a person looks after both. */
    private function brand(string $name = 'Aster'): ProductBrand
    {
        return ProductBrand::query()->create(['name' => $name, 'slug' => strtolower($name), 'is_active' => true]);
    }

    private function second(): OdooConnection
    {
        return OdooConnection::query()->findOrFail(DB::table('odoo_connections')->insertGetId(['name' => 'Second', 'provider' => 'json2', 'base_url' => 'https://second.example.test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function category(OdooConnection $account, int $number, string $name): void
    {
        DB::table('product_categories')->insert(['odoo_connection_id' => $account->id, 'odoo_id' => $number, 'name' => $name, 'complete_name' => $name, 'active' => true, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function change(string $way): void
    {
        $migration = require database_path('migrations/2027_05_03_090000_a_category_rule_names_its_account_and_a_purchase_line_its_kind.php');
        $migration->{$way}();
    }

    #[Test]
    public function a_category_rule_is_about_the_category_of_one_account(): void
    {
        $brand = $this->brand();
        $other = $this->second();
        $here = $this->product($this->account, 905, ['category_odoo_id' => 7]);
        $there = $this->product($other, 31, ['category_odoo_id' => 7]);
        ProductBrandMapping::query()->create(['product_brand_id' => $brand->id, 'match_type' => 'category', 'match_value' => '7', 'odoo_connection_id' => $this->account->id, 'priority' => 100, 'is_active' => true]);

        (new PostSyncPasses($this->account))->runAll();
        (new PostSyncPasses($other))->runAll();

        self::assertSame($brand->id, $here->fresh()->product_brand_id);
        self::assertNull($there->fresh()->product_brand_id, 'Number 7 of the second account is another category.');
    }

    #[Test]
    public function a_rule_on_a_category_is_saved_with_its_account_and_said_with_its_name(): void
    {
        $brand = $this->brand();
        $this->category($this->account, 7, 'Dressings');
        $this->actingAs($this->userWithEverything([$this->company->id]));
        $url = "/api/v1/admin/brands/{$brand->id}/mappings";

        $this->postJson($url, ['match_type' => 'category', 'match_value' => '7'])->assertUnprocessable()->assertJsonValidationErrors('odoo_connection_id');
        $this->postJson($url, ['match_type' => 'sku_prefix', 'match_value' => 'A-', 'odoo_connection_id' => $this->account->id])->assertUnprocessable();
        $this->postJson($url, ['match_type' => 'category', 'match_value' => '7', 'odoo_connection_id' => $this->account->id])->assertCreated();
        $this->postJson($url, ['match_type' => 'category', 'match_value' => '7', 'odoo_connection_id' => $this->account->id])->assertUnprocessable();

        $rule = $this->getJson('/api/v1/admin/brands')->assertOk()->assertJsonPath('meta.categories.0.name', 'Dressings')->json('data.0.mappings.0');
        self::assertSame(['Dressings', $this->account->name, false], [$rule['category']['name'], $rule['category']['account'], $rule['needs_account']]);
    }

    #[Test]
    public function a_rule_that_stood_is_given_the_only_account_with_that_number_and_waits_where_there_are_two(): void
    {
        $this->change('down');
        $other = $this->second();
        $this->category($this->account, 7, 'Dressings');
        $this->category($this->account, 8, 'Gloves');
        $this->category($other, 8, 'Paper');
        $brand = $this->brand();
        $rule = static fn (string $number): int => (int) DB::table('product_brand_mappings')->insertGetId(['product_brand_id' => $brand->id, 'match_type' => 'category', 'match_value' => $number, 'priority' => 100, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        [$one, $two] = [$rule('7'), $rule('8')];

        $this->change('up');

        self::assertSame([$this->account->id, true], [ProductBrandMapping::query()->find($one)->odoo_connection_id, ProductBrandMapping::query()->find($one)->is_active]);
        self::assertSame([null, false], [ProductBrandMapping::query()->find($two)->odoo_connection_id, ProductBrandMapping::query()->find($two)->is_active]);

        $this->actingAs($this->userWithEverything([$this->company->id]));
        self::assertSame([false, true], array_column($this->getJson('/api/v1/admin/brands')->json('data.0.mappings'), 'needs_account'));
    }

    /** @param array<string, mixed> $more */
    private function product(OdooConnection $account, int $odooId, array $more = []): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => $odooId, 'name' => "Product {$odooId}", 'product_type' => 'consu',
            'is_storable' => true, 'currency_code' => 'KWD', 'synced_at' => now(), ...$more,
        ]);
    }
}

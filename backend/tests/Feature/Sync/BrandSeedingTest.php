<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\PostSyncPasses;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A brand rule is one rule — CFO/money-agg.
 *
 * `seedBrandsFromSkuPrefixes()` keys `firstOrCreate` on (product_brand_id, match_type,
 * match_value) and the table carried no unique index on those three columns, so nothing in the
 * database refused a second copy. No reported figure moves — the rules are applied as
 * independent UPDATEs filtered on `product_brand_id IS NULL`, so a duplicate matches nothing
 * the first copy has not already claimed — but the owner's brand editor shows the rule twice
 * and they have to delete one by hand.
 */
final class BrandSeedingTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection] = $this->seedCompanies();
        $this->connection = $connection;

        // Three products per prefix, which is the threshold the pass itself applies.
        foreach (['ACME-1', 'ACME-2', 'ACME-3', 'ZENX-1', 'ZENX-2', 'ZENX-3'] as $index => $sku) {
            Product::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => 700 + $index,
                'company_id' => null,
                'name' => 'Product '.$sku,
                'default_code' => $sku,
                'product_type' => 'consu',
                'is_storable' => true,
                'uom_name' => 'Units',
                'list_price' => '9.000',
                'standard_price' => '4.000',
                'currency_code' => 'KWD',
                'active' => true,
                'synced_at' => now(),
            ]);
        }
    }

    #[Test]
    public function seeding_the_same_prefix_twice_leaves_one_mapping(): void
    {
        PostSyncPasses::seedBrandsFromSkuPrefixes($this->connection);
        PostSyncPasses::seedBrandsFromSkuPrefixes($this->connection);

        // The ROWS, not only the count: a count can be right while the rows are a duplicate of
        // one prefix and none of the other.
        $rows = ProductBrandMapping::query()
            ->join('product_brands', 'product_brands.id', '=', 'product_brand_mappings.product_brand_id')
            ->orderBy('product_brand_mappings.match_value')
            ->get(['product_brands.slug', 'product_brand_mappings.match_type', 'product_brand_mappings.match_value'])
            ->map(fn ($row): array => [$row->slug, $row->match_type, $row->match_value])
            ->all();

        self::assertSame([
            ['acme', 'sku_prefix', 'ACME-'],
            ['zenx', 'sku_prefix', 'ZENX-'],
        ], $rows);
    }

    #[Test]
    public function the_database_refuses_a_duplicate_rule_outright(): void
    {
        PostSyncPasses::seedBrandsFromSkuPrefixes($this->connection);

        $brand = ProductBrand::query()->where('slug', 'acme')->firstOrFail();

        // What pins the index itself rather than `firstOrCreate` finding the row when nothing is
        // racing it: an insert that bypasses the application is refused by the database.
        $this->expectException(QueryException::class);

        DB::table('product_brand_mappings')->insert([
            'product_brand_id' => $brand->id,
            'match_type' => 'sku_prefix',
            'match_value' => 'ACME-',
            'priority' => 100,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function one_brand_may_still_hold_several_different_rules(): void
    {
        PostSyncPasses::seedBrandsFromSkuPrefixes($this->connection);

        $brand = ProductBrand::query()->where('slug', 'acme')->firstOrFail();

        // The key is the three columns together, so the same brand matching on a second value,
        // or on a different kind of match, is not a duplicate of anything.
        ProductBrandMapping::query()->create([
            'product_brand_id' => $brand->id,
            'match_type' => 'sku_prefix',
            'match_value' => 'ACM2-',
            'priority' => 100,
            'is_active' => true,
        ]);

        ProductBrandMapping::query()->create([
            'product_brand_id' => $brand->id,
            'match_type' => 'name_contains',
            'match_value' => 'ACME-',
            'priority' => 100,
            'is_active' => true,
        ]);

        self::assertSame(3, ProductBrandMapping::query()->where('product_brand_id', $brand->id)->count());
    }
}

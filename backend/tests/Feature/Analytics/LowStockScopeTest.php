<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A low-stock rule applies where its own row says it applies.
 *
 * `inventory_thresholds` carries a nullable `company_id`, and the controller offers it: a null
 * means every company the owner holds, which is deliberate — one owner, several companies, one
 * catalogue. A company named on the row means that company.
 *
 * The join that reads these rules matched on the product alone, so a rule naming one company set
 * every company's threshold for that product, and two rules for the same product listed the
 * product twice. Both are held here.
 */
final class LowStockScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private int $productId;

    private InventoryMetrics $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->inventory = app(InventoryMetrics::class);

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 501, 'company_id' => null,
            'name' => 'Gauze roll', 'default_code' => 'GAU-1', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '1.000',
            'standard_price' => '0.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        $this->balance($this->companyId, '100', 7001);
        $this->balance($this->otherCompanyId, '100', 7002);
    }

    #[Test]
    public function a_rule_naming_one_company_does_not_set_another_companys_threshold(): void
    {
        /*
         * The first company wants to be warned below five thousand of a fast-moving line. The
         * second holds the same hundred units and has set no rule at all, so it should not be on
         * anybody's low-stock list — a company with no rule above a product is never reported as
         * low, which is the controller's own stated rule and the reason there is no default.
         */
        $this->rule(companyId: $this->companyId, quantity: '5000');

        self::assertSame(
            [$this->companyId],
            array_column($this->inventory->lowStockForCompanies([$this->companyId]), 'company_id'),
        );

        self::assertSame([], $this->inventory->lowStockForCompanies([$this->otherCompanyId]));
    }

    #[Test]
    public function a_rule_naming_no_company_applies_to_every_company_the_owner_holds(): void
    {
        // The other half of the same rule, and the reason the fix is a company condition rather
        // than a company requirement: a null company means the owner's whole catalogue.
        $this->rule(companyId: null, quantity: '5000');

        $rows = $this->inventory->lowStockForCompanies([$this->companyId, $this->otherCompanyId]);

        self::assertEqualsCanonicalizing(
            [$this->companyId, $this->otherCompanyId],
            array_column($rows, 'company_id'),
        );
    }

    #[Test]
    public function two_rules_for_one_product_do_not_list_it_twice(): void
    {
        /*
         * The visible symptom of the same defect. Each company setting its own rule for a product
         * made the left join match both rows, and the product appeared once per rule — a
         * duplicate in a list whose whole purpose is to be short enough to act on.
         */
        $this->rule(companyId: $this->companyId, quantity: '5000');
        $this->rule(companyId: $this->otherCompanyId, quantity: '6000', id: 2);

        $rows = $this->inventory->lowStockForCompanies([$this->companyId]);

        self::assertCount(1, $rows);
        self::assertSame('5000.000000', $rows[0]['threshold']);
    }

    #[Test]
    public function a_brand_rule_naming_one_company_does_not_set_another_companys_threshold(): void
    {
        /*
         * The same condition on the brand level, which is a level in its own right and not a
         * fallback: an owner who sets one rule for a whole brand in one company has said nothing
         * about that brand in another.
         */
        $brand = DB::table('product_brands')->insertGetId([
            'name' => 'Pharma Co', 'slug' => 'pharma-co', 'is_active' => true,
            'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->where('id', $this->productId)->update(['product_brand_id' => $brand]);

        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'product_brand_id' => $brand,
            'low_stock_qty' => '5000', 'expiry_warning_days' => 30,
            'priority' => 50, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertCount(1, $this->inventory->lowStockForCompanies([$this->companyId]));
        self::assertSame([], $this->inventory->lowStockForCompanies([$this->otherCompanyId]));
    }

    #[Test]
    public function the_nearest_rule_wins_and_one_that_says_nothing_about_low_stock_leaves_it_to_the_next(): void
    {
        $brand = DB::table('product_brands')->insertGetId([
            'name' => 'Pharma Co', 'slug' => 'pharma-co', 'is_active' => true,
            'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $another = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 502, 'company_id' => null,
            'name' => 'Tape', 'default_code' => 'TAP-1', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '1.000',
            'standard_price' => '0.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
        DB::table('products')->where('id', $this->productId)->update(['product_brand_id' => $brand]);
        $this->balance($this->companyId, '100', 7003, $another);
        $this->balance($this->otherCompanyId, '100', 7004, $another);

        // From the widest to the nearest: each is heard as soon as it stands, and none after it is heard again.
        $steps = [
            [900, ['company_id' => $this->companyId]],
            [800, ['product_brand_id' => $brand]],
            [700, ['company_id' => $this->companyId, 'product_brand_id' => $brand]],
            [600, ['product_id' => $this->productId]],
            [500, ['company_id' => $this->companyId, 'product_id' => $this->productId]],
            // Beside another rule of the same width the smaller number of its order goes first, then the newer one.
            [400, ['company_id' => $this->companyId, 'product_id' => $this->productId, 'priority' => 40]],
            [300, ['company_id' => $this->companyId, 'product_id' => $this->productId, 'priority' => 40]],
        ];

        foreach ($steps as [$amount, $rule]) {
            $this->written($rule + ['low_stock_qty' => (string) $amount]);
            // Neither of these speaks about this product: one is off, the other says nothing about low stock.
            $this->written($rule + ['low_stock_qty' => '1', 'is_active' => false, 'priority' => 1]);
            $this->written($rule + ['low_stock_qty' => null, 'priority' => 1]);

            $rows = $this->inventory->lowStockForCompanies([$this->companyId, $this->otherCompanyId]);
            $mine = array_values(array_filter($rows, fn (array $row): bool => $row['company_id'] === $this->companyId && $row['product_id'] === $this->productId));

            self::assertCount(1, $mine);
            self::assertSame($amount.'.000000', $mine[0]['threshold']);
        }

        // A rule that names a product is about that product, also where it names its brand as well.
        $this->written(['company_id' => $this->otherCompanyId, 'product_id' => $another, 'product_brand_id' => $brand, 'low_stock_qty' => '250']);
        $theirs = $this->inventory->lowStockForCompanies([$this->otherCompanyId]);

        self::assertEquals([$this->productId => '600.000000', $another => '250.000000'], array_column($theirs, 'threshold', 'product_id'));
    }

    #[Test]
    public function a_product_counted_as_unconfigured_is_one_this_company_has_no_rule_for(): void
    {
        /*
         * The inverse list, which the two must partition rather than overlap — its own comment
         * says so. With the rule naming the first company, the product is configured there and
         * unconfigured in the second, and before the fix it was configured in both.
         */
        $this->rule(companyId: $this->companyId, quantity: '5000');

        self::assertSame(0, $this->unconfiguredCount([$this->companyId]));
        self::assertSame(1, $this->unconfiguredCount([$this->otherCompanyId]));
    }

    /** @param list<int> $companyIds */
    private function unconfiguredCount(array $companyIds): int
    {
        $user = $this->userWithEverything($companyIds);

        return $this->inventory->unconfiguredThresholds(
            MetricContext::from(
                app(CompanyContext::class)->resolve($user, $companyIds),
                DateRange::of('2026-01-01', '2026-12-31'),
                'KWD',
            ),
        )['count'];
    }

    private function rule(?int $companyId, string $quantity, int $id = 1): void
    {
        $this->written([
            'company_id' => $companyId, 'product_id' => $this->productId,
            'low_stock_qty' => $quantity, 'priority' => 10 + $id,
        ]);
    }

    /** @param array<string, mixed> $rule */
    private function written(array $rule): void
    {
        DB::table('inventory_thresholds')->insert($rule + [
            'expiry_warning_days' => 30, 'priority' => 50, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $companyId, string $quantity, int $odooId, ?int $productId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'product_id' => $productId ?? $this->productId,
            'product_odoo_id' => 501, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

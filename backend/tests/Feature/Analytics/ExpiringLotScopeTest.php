<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Intelligence\Reorder\PolicyReader;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An expiry window is the one this company set, and the quantity is what is on the shelf.
 *
 * `expiringLotsForCompanies()` is the alert path — `ExpiringStockDetector` calls it one company at
 * a time — and it read the threshold table through three left joins that the low-stock query had
 * already had corrected. Two defects came out of that, and the second survives the first:
 *
 *  1. The product and brand joins matched on the product and the brand alone, with no company
 *     condition, so a company that had set no expiry rule at all was judged against another
 *     company's window — warned three months early, with `warning_is_default` false asserting the
 *     deadline was their own choice.
 *  2. `SUM(inventory_balances.quantity)` was aggregated AFTER the one-to-many join to the rules, so
 *     ten units on the shelf read as twenty when two rules matched and thirty when three did. The
 *     company condition alone does not close this: a company's own product rule and a
 *     platform-wide product rule both match legitimately, and the quantity still doubled.
 *
 * The rules are now resolved to exactly one row per lot before anything is multiplied by it, with
 * the precedence {@see PolicyReader} already documents and
 * applies: product, then brand, then the company, and a rule naming a company beating one that
 * names none at the same width.
 */
final class ExpiringLotScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $productId;

    private int $lotId;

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
            'odoo_connection_id' => $connection->id, 'odoo_id' => 601, 'company_id' => null,
            'name' => 'Amoxicillin 500mg', 'default_code' => 'AMX-500', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '2.000',
            'standard_price' => '1.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        // One lot of ten units, in the first company, sixty days from expiry.
        $this->lotId = $this->lot($this->companyId, 'LOT-A', 60, 8001);
        $this->balance($this->companyId, $this->lotId, '10', 9001);
    }

    /**
     * Ten units on the shelf are ten units, whatever the rules say.
     *
     * Each company sets its own thirty-day window for the same product — the ordinary state of an
     * owner holding two companies over one catalogue. Both rows matched the product join and the
     * balance was summed once per match.
     */
    #[Test]
    public function the_quantity_is_the_lots_own_quantity_however_many_rules_match(): void
    {
        $this->rule(companyId: $this->companyId, days: 90);
        $this->rule(companyId: $this->otherCompanyId, days: 90);

        $rows = $this->inventory->expiringLotsForCompanies([$this->companyId]);

        self::assertCount(1, $rows);
        self::assertSame('10.000000', $rows[0]['quantity']);
    }

    /**
     * The limb the company condition does not reach.
     *
     * The company's own rule and a platform-wide rule are both legitimate matches at the product
     * width — nothing is wrong with the data — and the quantity still doubled, because the sum ran
     * after the join. One lot is one row and one quantity.
     */
    #[Test]
    public function one_lot_is_one_row_when_its_own_rule_and_a_platform_rule_both_match(): void
    {
        $this->rule(companyId: $this->companyId, days: 90);
        $this->rule(companyId: null, days: 90);

        $rows = $this->inventory->expiringLotsForCompanies([$this->companyId]);

        self::assertCount(1, $rows);
        self::assertSame('10.000000', $rows[0]['quantity']);
    }

    /**
     * A company with no rule of its own is judged against the fallback, and nothing else.
     *
     * The second company wants ninety days' notice of this product. The first has said nothing, so
     * its lot is sixty days out against the thirty-day fallback and is not expiring yet. It was
     * reported as expiring, carrying `warning_days` 90 and `warning_is_default` false — a deadline
     * the first company never set, presented as its own choice.
     */
    #[Test]
    public function another_companys_window_does_not_decide_this_companys_alert(): void
    {
        $this->rule(companyId: $this->otherCompanyId, days: 90);

        self::assertSame([], $this->inventory->expiringLotsForCompanies([$this->companyId]));
    }

    /**
     * And the other half of that rule, which is why the fix is a condition and not a requirement.
     *
     * A rule naming no company means every company the owner holds — the admin screen says so and
     * `LowStockScopeTest` pins the same property for the low-stock list. It must still reach this
     * lot, or the fix would have been made by ignoring rules rather than by scoping them.
     */
    #[Test]
    public function a_rule_naming_no_company_still_sets_every_companys_window(): void
    {
        $this->rule(companyId: null, days: 90);

        $rows = $this->inventory->expiringLotsForCompanies([$this->companyId]);

        self::assertCount(1, $rows);
        self::assertSame(90, $rows[0]['warning_days']);
        self::assertFalse($rows[0]['warning_is_default']);
    }

    /**
     * Precedence, which only exists once one row has to be chosen.
     *
     * A rule naming this company is the narrower claim and wins over one naming none, at the same
     * width — `PolicyReader`'s documented order. The company asked to be warned ten days out; the
     * platform-wide rule says ninety; the lot is sixty days out and is therefore not yet expiring.
     */
    #[Test]
    public function a_rule_naming_this_company_beats_one_naming_none(): void
    {
        $this->rule(companyId: null, days: 90);
        $this->rule(companyId: $this->companyId, days: 10);

        self::assertSame([], $this->inventory->expiringLotsForCompanies([$this->companyId]));
    }

    /**
     * A product rule beats a brand rule, and a brand rule beats the company's blanket rule.
     *
     * Three widths over one lot, each of them matching. Only the product's own window may decide.
     */
    #[Test]
    public function the_product_rule_wins_over_the_brand_and_the_company(): void
    {
        $brand = DB::table('product_brands')->insertGetId([
            'name' => 'Pharma Co', 'slug' => 'pharma-co', 'is_active' => true,
            'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('products')->where('id', $this->productId)->update(['product_brand_id' => $brand]);

        $this->rule(companyId: $this->companyId, days: 90, at: 'company');
        $this->rule(companyId: $this->companyId, days: 80, at: 'brand', brandId: $brand);
        $this->rule(companyId: $this->companyId, days: 70, at: 'product');

        $rows = $this->inventory->expiringLotsForCompanies([$this->companyId]);

        self::assertCount(1, $rows);
        self::assertSame(70, $rows[0]['warning_days']);
    }

    /**
     * A rule written against one warehouse does not set the whole company's window.
     *
     * Found while fixing the two limbs above rather than named by the finding. `PolicyReader`
     * skips a warehouse rule for exactly this reason — "a warehouse rule read as though it applied
     * to the whole company would apply a setting more widely than its own row says, which is
     * precisely the defect fixed in the low-stock joins" — and this query did not. It is the same
     * sentence as the company condition, one column over.
     */
    #[Test]
    public function a_rule_naming_a_warehouse_does_not_set_the_companys_window(): void
    {
        $warehouse = DB::table('warehouses')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 4001,
            'company_id' => $this->companyId, 'name' => 'Shuwaikh', 'code' => 'SHU',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->rule(companyId: $this->companyId, days: 90, at: 'product', warehouseId: $warehouse);

        self::assertSame([], $this->inventory->expiringLotsForCompanies([$this->companyId]));
    }

    /**
     * One rule, at one width — the width is named rather than inferred.
     *
     * An earlier form of this helper inferred "product" whenever no brand was passed, which made
     * the intended company-wide rule in the precedence case a second product rule and the case
     * fail against a correct implementation. A fixture that has to be read twice to see what it
     * asserts is a fixture that will assert the wrong thing.
     */
    private function rule(
        ?int $companyId,
        int $days,
        string $at = 'product',
        ?int $brandId = null,
        ?int $warehouseId = null,
    ): void {
        static $priority = 0;
        $priority++;

        DB::table('inventory_thresholds')->insert([
            'company_id' => $companyId,
            'product_id' => $at === 'product' ? $this->productId : null,
            'product_brand_id' => $at === 'brand' ? $brandId : null,
            'warehouse_id' => $warehouseId,
            'low_stock_qty' => '5',
            'expiry_warning_days' => $days,
            'priority' => 10 + $priority,
            'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lot(int $companyId, string $name, int $daysOut, int $odooId): int
    {
        return (int) DB::table('inventory_lots')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => $name, 'product_id' => $this->productId,
            'product_odoo_id' => 601,
            'expiration_date' => CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait'))
                ->startOfDay()->addDays($daysOut)->toDateString(),
            'product_qty' => '10',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $companyId, int $lotId, string $quantity, int $odooId): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'inventory_lot_id' => $lotId,
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

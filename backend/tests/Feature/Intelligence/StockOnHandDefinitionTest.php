<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One definition of stock on hand.
 *
 * Two lived in the project. The BI engine — which answers the Statistics Centre, the Data Explorer,
 * the Reports Centre and the AI — summed every quant in a location of `internal` usage.
 * `InventoryBalance::scopePhysical`, which answers the dashboard and the Inventory page, added a
 * second condition: the location must also be a leaf, `is_leaf = true`, where `is_leaf` is false for
 * any internal location with an active child.
 *
 * The justification written on the model was that otherwise *"a parent view location would double
 * count everything beneath it"* — but a view location is excluded already, by name, in
 * `NON_PHYSICAL_USAGES`. The leaf condition was therefore doing something else entirely: dropping
 * stock held directly in an internal location that happens to have a child.
 *
 * That is not an exotic shape. A standard Odoo warehouse puts receipts into WH/Stock; the first
 * time anyone adds WH/Stock/Shelf 1, WH/Stock stops being a leaf and keeps every quant it already
 * held. `stock.quant` rows are storage records per (product, location, lot) and Odoo does not roll
 * them up to parents — `qty_available` is computed by summing downwards — so adding every internal
 * location double-counts nothing, and filtering to leaves silently loses whatever sits at the top.
 *
 * The demo generator never nests an internal location, which is why no screen disagreed and no test
 * caught it: `premier_bench` holds 40,000 quants on leaf locations and none on a non-leaf. The
 * fixtures here construct the nesting deliberately.
 */
final class StockOnHandDefinitionTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private QueryEngine $engine;

    private int $productId;

    private int $productOdooId = 701;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->engine = app(QueryEngine::class);

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $this->productOdooId, 'company_id' => null,
            'name' => 'Dates 1kg', 'default_code' => 'DAT-1K', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '100.000',
            'standard_price' => '60.000', 'currency_code' => 'KWD', 'active' => true,
            'synced_at' => now(),
        ])->id;

        // WH/Stock holds 30 and has a shelf beneath it holding 70. Both are internal; only the
        // shelf is a leaf. The warehouse holds 100.
        $this->location(50, 'WH/Stock', usage: 'internal', parent: null);
        $this->location(51, 'WH/Stock/Shelf 1', usage: 'internal', parent: 50);
        $this->location(52, 'Partner Locations/Customers', usage: 'customer', parent: null);

        $this->balance(1, locationOdooId: 50, usage: 'internal', quantity: '30');
        $this->balance(2, locationOdooId: 51, usage: 'internal', quantity: '70');
    }

    /**
     * The agreement, which is the finding.
     *
     * Whatever the right number is, the dashboard and the BI engine have to say it.
     */
    #[Test]
    public function the_engine_and_the_model_scope_agree_on_what_is_on_hand(): void
    {
        self::assertSame('100', $this->stockQuantity());
        self::assertSame('100', $this->physicalScopeTotal());
    }

    /**
     * Stock resting at the top of a nested warehouse is still stock.
     *
     * This is the quantity the leaf condition used to discard.
     */
    #[Test]
    public function stock_held_directly_in_a_parent_location_is_counted(): void
    {
        InventoryBalance::query()->withoutCompanyScope()->where('location_odoo_id', 51)->delete();

        self::assertSame('30', $this->stockQuantity());
        self::assertSame('30', $this->physicalScopeTotal());
    }

    /**
     * Nothing is counted twice when a parent and its child both hold stock.
     *
     * The original concern, tested rather than assumed: 30 at the top and 70 on the shelf is 100,
     * not 130 and not 170.
     */
    #[Test]
    public function a_parent_and_its_child_are_added_once_each(): void
    {
        self::assertSame('100', $this->stockQuantity());
    }

    /**
     * A customer or supplier location is somebody else's stock.
     *
     * The usage filter is the one that carries the weight, and it is still there.
     */
    #[Test]
    public function stock_sitting_at_a_customer_is_not_on_hand(): void
    {
        $this->balance(3, locationOdooId: 52, usage: 'customer', quantity: '500');

        self::assertSame('100', $this->stockQuantity());
        self::assertSame('100', $this->physicalScopeTotal());
    }

    /**
     * A quant whose location row has not reached the mirror yet.
     *
     * The second limb of the same defect: `scopePhysical` reached the location table through
     * `whereExists`, so a quant pointing at a location the mirror had not read was dropped from the
     * dashboard entirely — not merely mis-bucketed. The quant itself already carries the usage it
     * was recorded under, which is what both engines now read.
     */
    #[Test]
    public function a_quant_whose_location_has_not_synced_is_not_silently_dropped(): void
    {
        $this->balance(4, locationOdooId: 999, usage: 'internal', quantity: '5');

        self::assertSame('105', $this->stockQuantity());
        self::assertSame('105', $this->physicalScopeTotal());
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    // ───────────────────────── the unit the tile used to assert ─────────────────────────

    /**
     * The tile is the third reader of this question, and it used to answer without units.
     *
     * `quantityOnHand()` summed `quantity` and labelled the result `units` — a claim it had never
     * checked. A company selling bottles by the bottle and chemicals by the kilogram had both
     * added into one number under a unit neither of them is.
     */
    #[Test]
    public function the_tile_refuses_to_add_two_unit_categories(): void
    {
        $bottles = $this->unit(10, 'Bottles', category: 1, reference: 'Bottles', factorInv: '1');
        $kilograms = $this->unit(20, 'kg', category: 2, reference: 'kg', factorInv: '1');

        $this->productWithUnit(702, 'Juice', $bottles);
        $this->productWithUnit(703, 'Chlorine', $kilograms);

        InventoryBalance::query()->withoutCompanyScope()->delete();
        $this->balanceFor(10, 702, '40');
        $this->balanceFor(11, 703, '15');

        $tile = app(InventoryMetrics::class)->quantityOnHand($this->context());

        self::assertFalse($tile->isAvailable(), '40 bottles and 15 kilograms were added into one number.');
        self::assertSame('units_do_not_convert', (string) $tile->reason);

        // And the engine answers the same way, which is the point: one question, one answer.
        $engine = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['stock_quantity']], $this->user, $this->context()->range),
            $this->context(),
        )->totals['stock_quantity'];

        self::assertFalse($engine->isAvailable());
        self::assertSame((string) $engine->reason, (string) $tile->reason);
    }

    #[Test]
    public function the_tile_converts_within_one_category_and_names_the_reference_unit(): void
    {
        // A box of twelve and loose units, in one category. 2 boxes and 6 loose is 30 units.
        $each = $this->unit(30, 'Units', category: 1, reference: 'Units', factorInv: '1');
        $boxes = $this->unit(31, 'Boxes', category: 1, reference: 'Units', factorInv: '12');

        $this->productWithUnit(704, 'Loose', $each);
        $this->productWithUnit(705, 'Boxed', $boxes);

        InventoryBalance::query()->withoutCompanyScope()->delete();
        $this->balanceFor(12, 704, '6');
        $this->balanceFor(13, 705, '2');

        $tile = app(InventoryMetrics::class)->quantityOnHand($this->context());

        self::assertTrue($tile->isAvailable(), (string) $tile->reason);
        self::assertSame('30', (string) $tile->decimal());
        self::assertSame('30', $this->stockQuantity());
    }

    #[Test]
    public function the_tile_names_the_real_unit_rather_than_the_word_units(): void
    {
        $boxes = $this->unit(40, 'Boxes', category: 1, reference: 'Units', factorInv: '12');
        $this->productWithUnit(706, 'Boxed only', $boxes);

        InventoryBalance::query()->withoutCompanyScope()->delete();
        $this->balanceFor(14, 706, '5');

        $tile = app(InventoryMetrics::class)->quantityOnHand($this->context());

        self::assertTrue($tile->isAvailable(), (string) $tile->reason);
        self::assertSame('5', (string) $tile->decimal());

        // One unit, every row placed: reported in that unit's own name, unconverted — five boxes,
        // which is what the owner's own Odoo screen says. The literal string 'units' is gone.
        self::assertSame(['Boxes'], $tile->meta['units'] ?? null);
        self::assertArrayNotHasKey('unit', $tile->meta);
    }

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    private function unit(int $odooId, string $name, int $category, string $reference, string $factorInv): int
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $category,
            'category_name' => 'Category '.$category,
            'factor_inv' => $factorInv,
            'factor' => '1',
            'uom_type' => $factorInv === '1' ? 'reference' : 'bigger',
            'reference_name' => $reference,
            'active' => true,
            'synced_at' => now(),
        ])->id;
    }

    private function productWithUnit(int $odooId, string $name, int $uomId): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'SKU-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_id' => $uomId, 'currency_code' => 'KWD', 'active' => true,
            'synced_at' => now(),
        ])->id;
    }

    private function balanceFor(int $odooId, int $productOdooId, string $quantity): void
    {
        $product = Product::query()->withoutCompanyScope()->where('odoo_id', $productOdooId)->firstOrFail();

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $productOdooId,
            'location_odoo_id' => 51,
            'location_usage' => 'internal',
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'value' => '0',
            'currency_code' => 'KWD',
            'inventory_date' => '2026-06-03 08:00:00',
            'synced_at' => now(),
        ]);
    }

    private function stockQuantity(): string
    {
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['stock_quantity']], $this->user, $context->range),
            $context,
        );

        $metric = $result->totals['stock_quantity'];

        self::assertTrue($metric->isAvailable(), 'stock_quantity unavailable: '.(string) $metric->reason);

        return (string) $metric->decimal();
    }

    /** What the dashboard's own house rule totals over the same rows. */
    private function physicalScopeTotal(): string
    {
        $sum = InventoryBalance::query()->withoutCompanyScope()->physical()
            ->where('company_id', $this->companyId)
            ->sum('quantity');

        return (string) (int) $sum;
    }

    private function location(int $odooId, string $name, string $usage, ?int $parent): void
    {
        InventoryLocation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'complete_name' => $name,
            'usage' => $usage,
            'parent_odoo_id' => $parent,
            'is_leaf' => $parent === null && $odooId === 50 ? false : true,
            'depth' => $parent === null ? 0 : 1,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function balance(int $odooId, int $locationOdooId, string $usage, string $quantity): void
    {
        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'product_id' => $this->productId,
            'product_odoo_id' => $this->productOdooId,
            'location_odoo_id' => $locationOdooId,
            'location_usage' => $usage,
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'value' => '0',
            'currency_code' => 'KWD',
            'inventory_date' => '2026-06-03 08:00:00',
            'synced_at' => now(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Reorder\InventoryPosition;
use App\Domain\Intelligence\Reorder\PositionReader;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §34's documented inventory position, and the double subtraction it names.
 *
 * The fixture is one product with 100 on the shelf, 40 of them reserved against a 40-unit order
 * that has not shipped, and 25 on their way from a supplier. The right position is 85: a hundred
 * here, forty owed, twenty-five coming. The wrong one — Odoo's available 60 less the same 40 —
 * is 45, and it is wrong by exactly the quantity the warehouse was most careful about.
 */
final class InventoryPositionTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private int $productId;

    private PositionReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->reader = app(PositionReader::class);

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 601, 'company_id' => null,
            'name' => 'Amoxicillin 500mg', 'default_code' => 'AMX-500', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        $this->balance(quantity: '100', reserved: '40');
        $this->salesOrder(ordered: '40', delivered: '0');
        $this->purchaseOrder(ordered: '25', received: '0', planned: '2026-07-20 00:00:00');
    }

    #[Test]
    public function reserved_stock_is_counted_once_and_not_twice(): void
    {
        $position = $this->read();

        self::assertTrue($position->convertible);
        self::assertSame('100.000', $this->figure($position, 'on_hand'));
        self::assertSame('40.000', $this->figure($position, 'reserved'));
        self::assertSame('60.000', $this->figure($position, 'odoo_available'));
        self::assertSame('40.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('25.000', $this->figure($position, 'incoming'));

        // 100 − 40 + 25. Not 60 − 40 + 25, which is the double subtraction §34 names and which
        // would read as a 45-unit position on a line with 60 units free of any promise.
        self::assertSame('85.000', $this->figure($position, 'position'));
        self::assertSame('60.000', $this->figure($position, 'free'));
    }

    /** Nought on hand against sales reads as a shelf that ran empty, and of a service there is no shelf. */
    #[Test]
    public function of_what_odoo_keeps_no_stock_of_no_quantity_is_told_and_the_reason_is(): void
    {
        DB::table('products')->update(['is_storable' => false, 'product_type' => 'service']);
        self::assertTrue($this->read()->isReadable(), 'a line of stock says that it is counted, whatever its kind says');

        DB::table('inventory_balances')->delete();
        $position = $this->read();

        self::assertFalse($position->isReadable());
        self::assertSame(['readable' => false], array_intersect_key($position->jsonSerialize(), array_flip(['readable', 'on_hand', 'position', 'free'])));
        // What was ordered of it is known from the orders.
        self::assertSame(['40.0000', '25.0000'], [(string) $position->outstandingDemand->toScale(4), (string) $position->incoming->toScale(4)]);
        self::assertStringContainsString('Odoo keeps no stock of this product', (string) $position->reason);
        self::assertStringContainsString('لا يحتفظ أودو بمخزون لهذا المنتج', (string) $position->reasonAr);

        // What is counted and has no line is an empty shelf, which is an answer.
        DB::table('products')->update(['is_storable' => true, 'product_type' => 'consu']);
        self::assertSame(['0.000', true], [$this->figure($this->read(), 'on_hand'), $this->read()->isReadable()]);
    }

    /** The plan of what to buy is what a page draws and what the assistant is given as facts. */
    #[Test]
    public function the_plan_of_what_to_buy_gives_no_figure_that_the_position_does_not_have(): void
    {
        $owner = $this->userWith([], [$this->companyId], true);
        $told = fn (): array => array_intersect_key(
            $this->actingAs($owner)->getJson('/api/v1/analytics/reorder?products[]='.$this->productId.'&companies='.$this->companyId)->assertOk()->json('data.0'),
            array_flip(['on_hand', 'free', 'incoming', 'inventory_position']),
        );
        self::assertSame(['on_hand' => '100.000', 'free' => '60.000', 'incoming' => '25.000', 'inventory_position' => '85.000'], $told());

        DB::table('inventory_balances')->delete();
        DB::table('products')->update(['is_storable' => false, 'product_type' => 'service']);
        self::assertSame(['on_hand' => null, 'free' => null, 'incoming' => '25.000', 'inventory_position' => null], $told());

        // Units that do not convert into one another leave nothing to add up, the incoming neither.
        $unit = fn (int $odooId, string $name, int $category): int => (int) DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'name' => $name, 'category_odoo_id' => $category, 'unit_group' => 'category:'.$category,
            'reference_name' => $name, 'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('products')->update(['is_storable' => true, 'product_type' => 'consu', 'uom_id' => $unit(12, 'Units', 1)]);
        DB::table('sales_order_items')->update(['uom_id' => $unit(11, 'kg', 2)]);
        self::assertSame(['on_hand' => null, 'free' => null, 'incoming' => null, 'inventory_position' => null], $told());
    }

    #[Test]
    public function the_definition_travels_with_the_figure_in_both_languages(): void
    {
        // §34 asks for a documented position. A definition in a file nobody reading the number
        // will open is not one, so it is in the payload beside the number it defines.
        $payload = $this->read()->jsonSerialize();

        self::assertStringContainsString('Reserved stock is counted once', $payload['definition']);
        self::assertStringContainsString('المخزون المحجوز يُحتسب مرة واحدة', $payload['definition_ar']);
        self::assertSame(InventoryPosition::definition()['definition'], $payload['definition']);
    }

    #[Test]
    public function a_part_delivered_order_owes_only_what_is_left(): void
    {
        DB::table('sales_order_items')->update(['qty_delivered' => '30']);

        $position = $this->read();

        self::assertSame('10.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('115.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function an_over_delivered_line_does_not_lend_the_position_a_quantity(): void
    {
        /*
         * Delivering 45 against an order for 40 leaves −5 outstanding, and summed as it stands
         * that would lift the position of a product that is short. What went out beyond the order
         * is already off the shelf and counted in the on-hand figure; it is not owed back.
         */
        DB::table('sales_order_items')->update(['qty_delivered' => '45']);

        $position = $this->read();

        self::assertSame('0.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('125.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function an_over_received_purchase_line_does_not_lend_the_position_a_quantity(): void
    {
        /*
         * The mirror of the over-delivery case, and it happens for real: a wholesaler ships a
         * full carton against an order for part of one. Summed as it stands, 25 ordered and 30
         * received leaves −5 incoming and takes five units off a position that has them on the
         * shelf, because the extra five are already counted in the on-hand figure.
         */
        DB::table('purchase_order_items')->update(['qty_received' => '30']);

        $position = $this->read();

        self::assertSame('0.000', $this->figure($position, 'incoming'));
        self::assertSame('60.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function a_received_purchase_line_stops_being_incoming(): void
    {
        DB::table('purchase_order_items')->update(['qty_received' => '25']);

        $position = $this->read();

        self::assertSame('0.000', $this->figure($position, 'incoming'));
        self::assertNull($position->nextIncomingDate);
        self::assertSame('60.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function only_a_confirmed_order_is_a_promise_or_an_arrival(): void
    {
        // A quotation is not a promise and a purchase request is not an arrival. Counting either
        // would move the position on a document anyone can still delete.
        DB::table('sales_orders')->update(['state' => 'draft']);
        DB::table('purchase_orders')->update(['state' => 'draft']);

        $position = $this->read();

        self::assertSame('0.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('0.000', $this->figure($position, 'incoming'));
        self::assertSame('100.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function the_nearest_date_anything_is_still_expected_on_is_reported(): void
    {
        $this->purchaseOrder(
            ordered: '10', received: '0', planned: '2026-07-05 00:00:00', odooId: 4002,
        );
        $this->purchaseOrder(
            ordered: '60', received: '60', planned: '2026-07-01 00:00:00', odooId: 4003,
        );

        $position = $this->read();

        self::assertSame('35.000', $this->figure($position, 'incoming'));
        // The 1st belongs to a line already received in full, which is expected on no date at
        // all; the earliest date still owing anything is the 5th.
        self::assertSame('2026-07-05', $position->nextIncomingDate);
    }

    #[Test]
    public function stock_reserved_by_something_this_mirror_cannot_see_is_reported_and_not_netted(): void
    {
        /*
         * A manufacturing order or an internal transfer can hold a reservation, and this mirror
         * holds neither. Where the reservation runs past the open sales demand, the excess is
         * stock spoken for by something the position cannot see — so the position is optimistic
         * by that much and says so. Netting it would subtract every ordinary sales reservation
         * too, which `outstanding_demand` has already counted in full.
         */
        DB::table('inventory_balances')->update(['reserved_quantity' => '70', 'available_quantity' => '30']);

        $position = $this->read();

        self::assertSame('30.000', $this->figure($position, 'reserved_beyond_demand'));
        self::assertSame('85.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function quantities_in_units_that_do_not_convert_refuse_a_position(): void
    {
        $kilograms = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 11, 'name' => 'kg',
            'category_odoo_id' => 2, 'unit_group' => 'category:2', 'reference_name' => 'kg',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $pieces = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 12, 'name' => 'Units',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $kilograms]);

        $position = $this->read();

        self::assertFalse($position->convertible);
        self::assertStringContainsString('units that do not convert', (string) $position->reason);
        self::assertNotSame('', (string) $position->reasonAr);
        self::assertFalse($position->jsonSerialize()['readable']);
    }

    #[Test]
    public function a_promise_in_boxes_is_subtracted_in_pieces(): void
    {
        $pieces = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 13, 'name' => 'Units',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $boxes = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 14, 'name' => 'Boxes',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '0.1', 'factor_inv' => '10', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        // Four boxes of ten against a shelf of a hundred pieces: the same forty units.
        DB::table('sales_order_items')->update(['uom_id' => $boxes, 'product_uom_qty' => '4']);

        $position = $this->read();

        self::assertTrue($position->convertible);
        self::assertSame('40.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('85.000', $this->figure($position, 'position'));
        self::assertSame('Units', $position->unit);

        // Two units in one category, so the position is reported in the category's reference
        // unit — the same answer `UnitBasis` gives the stock tile and the BI engine for a
        // product counted in two units. The assertion above is the figure; this is the scale it
        // is on, and it was not stated before.
        self::assertSame('100.000', $this->figure($position, 'on_hand'));
    }

    /**
     * The three readings of a position are on one scale, and the label names it.
     *
     * The fixture this test needs is the one the shipped `a_promise_in_boxes...` case above does
     * NOT build: there, the PRODUCT is counted in pieces and only the LINE is in boxes, so the
     * missing conversion on the on-hand side is a no-op and the test passes over the defect. Here
     * the product's own unit is the box — the ordinary state of a wholesaler, and the state Odoo's
     * UoM domain is built for — and the readings came out on two different scales: the shelf was
     * left in boxes, the promise was converted to pieces, and the one unit label said "Units"
     * whichever scale the numbers were on. A hundred boxes with four boxes promised reported sixty
     * free, so the engine recommended buying stock already on the shelf.
     *
     * The scale chosen is the one {@see UnitBasis} already decides
     * for every other reader of a quantity: one unit is reported in its own name and nothing is
     * converted, several units in one category are converted to the reference. Not because either
     * is prettier, but because three other surfaces have already made that choice — the stock
     * tile, the BI `stock_quantity`, and `qty_ordered`, which is the forecast this very engine
     * sizes an order against. A position on a scale of its own would be compared with a demand
     * rate on another.
     */
    #[Test]
    public function a_position_in_the_products_own_unit_is_read_on_one_scale(): void
    {
        [, $boxes] = $this->unitsOfMeasure();

        // The product itself is stocked, sold and bought in boxes of ten.
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $boxes]);
        DB::table('sales_order_items')->update(['uom_id' => $boxes, 'product_uom_qty' => '4']);

        $position = $this->read();

        self::assertTrue($position->convertible);
        self::assertSame('Boxes', $position->unit, 'the label has to name the scale the figures are on');
        self::assertSame('100.000', $this->figure($position, 'on_hand'));
        self::assertSame('40.000', $this->figure($position, 'reserved'));
        self::assertSame('60.000', $this->figure($position, 'odoo_available'));
        self::assertSame('4.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('25.000', $this->figure($position, 'incoming'));

        // 100 − 4 + 25, all of them boxes. Read across two scales this was 100 − 40 + 25 = 85
        // with 60 free, which is a recommendation to buy what is already there.
        self::assertSame('121.000', $this->figure($position, 'position'));
        self::assertSame('96.000', $this->figure($position, 'free'));
    }

    /**
     * A line that names no unit is counted in the product's own, as the code has always said.
     *
     * Odoo leaves `uom_id` unset often enough that this is the ordinary case, and
     * `outstandingDemand()`'s own comment says what it means: "an unset unit means the product's
     * own". That was implemented as a conversion factor of 1 — which is the product's own scale
     * only when the product's unit happens to be its category's reference.
     *
     * This is the case that settles the shape of the fix. The refuter's prescription was to
     * convert the on-hand figure up to the reference and leave the other two as they are; on this
     * fixture that reads a hundred boxes as a thousand pieces and subtracts four *boxes* from it,
     * for 996 free where 96 are free. Measured, not argued: it is why the factor is resolved from
     * the product where the line is silent, and why the scale is chosen once for all three
     * readings rather than fixed at the reference.
     */
    #[Test]
    public function a_line_with_no_unit_of_its_own_is_counted_in_the_products_unit(): void
    {
        [, $boxes] = $this->unitsOfMeasure();

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $boxes]);
        // Four boxes promised, with Odoo leaving the line's own unit unset.
        DB::table('sales_order_items')->update(['uom_id' => null, 'product_uom_qty' => '4']);

        $position = $this->read();

        self::assertSame('Boxes', $position->unit);
        self::assertSame('100.000', $this->figure($position, 'on_hand'));
        self::assertSame('4.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('25.000', $this->figure($position, 'incoming'));
        self::assertSame('96.000', $this->figure($position, 'free'));
    }

    /**
     * Several units in one category, which is the other half of the same decision.
     *
     * The shelf is in boxes, the promise in pieces and the arrival in boxes. There is no single
     * unit to report in, so everything converts to the category's reference with Odoo's own ratio
     * — and the on-hand figure has to convert too, which is the limb that was missing.
     */
    #[Test]
    public function several_units_in_one_category_put_every_reading_on_the_reference(): void
    {
        [$pieces, $boxes] = $this->unitsOfMeasure();

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $boxes]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces, 'product_uom_qty' => '20']);
        DB::table('purchase_order_items')->update(['uom_id' => $boxes, 'product_qty' => '25']);

        $position = $this->read();

        self::assertTrue($position->convertible);
        self::assertSame('Units', $position->unit);
        self::assertSame('1000.000', $this->figure($position, 'on_hand'));
        self::assertSame('400.000', $this->figure($position, 'reserved'));
        self::assertSame('20.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('250.000', $this->figure($position, 'incoming'));
        self::assertSame('1230.000', $this->figure($position, 'position'));
    }

    /**
     * The cross-surface property the whole unit apparatus exists to hold.
     *
     * One product, a hundred boxes of it, and three readers of the same question: the home
     * dashboard's stock tile, the BI engine's `stock_quantity`, and this position. All three must
     * answer with the same figure in the same unit, because a reader who sees them side by side
     * is entitled to assume they are one fact. The position was the one that did not.
     */
    #[Test]
    public function the_tile_the_bi_engine_and_the_position_agree_on_one_product_held_in_boxes(): void
    {
        [, $boxes] = $this->unitsOfMeasure();
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $boxes]);

        $user = $this->userWithEverything([$this->companyId]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        );

        $tile = app(InventoryMetrics::class)->quantityOnHand($context);
        self::assertTrue($tile->isAvailable());
        self::assertSame('100', (string) $tile->decimal());
        self::assertSame(['Boxes'], $tile->meta['units'] ?? null);

        $engine = app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => ['stock_quantity']], $user, $context->range),
            $context,
        );
        $stock = $engine->totals['stock_quantity'];
        self::assertTrue($stock->isAvailable(), (string) $stock->reason);
        self::assertSame('100', (string) $stock->decimal());
        self::assertSame(['Boxes'], $stock->meta['units'] ?? null);

        $position = $this->read();
        self::assertSame('100.000', $this->figure($position, 'on_hand'));
        self::assertSame('Boxes', $position->unit);
    }

    /**
     * One term spanning two unit categories is refused, and refused every time.
     *
     * Not named by the finding this file was reopened for, and closed by the same change: `fold()`
     * kept one unit group per reading by plain assignment, so the last row's group survived and a
     * disagreement INSIDE one term — a single order carrying a line in pieces and a line in
     * kilograms — was erased before the guard could see it, while the quantities were added
     * anyway. Ten pieces and four kilograms were published as a demand of fourteen.
     *
     * Worse than the figure: which row survived is which row Postgres returned last from a GROUP
     * BY with no ORDER BY, so the same data was answered two ways on different runs. The loop
     * below is deliberate — a guard that refuses on some runs is not a guard.
     *
     * (Filed separately as `INV-position-folds-incompatible-units-inside-one-term`, P2, in another
     * cluster's list. Both findings live in `fold()` and one change closes them, so it is pinned
     * here rather than left for a second pass over the same twenty lines.)
     */
    #[Test]
    public function one_term_spanning_two_unit_categories_refuses_the_position_every_time(): void
    {
        $pieces = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 13, 'name' => 'Units',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $kilograms = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 20, 'name' => 'Kilograms',
            'category_odoo_id' => 2, 'unit_group' => 'category:2', 'reference_name' => 'Kilograms',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces, 'product_uom_qty' => '10', 'qty_delivered' => '0']);

        // A second open line on the same product, in kilograms, both of them owed.
        $this->salesOrder(ordered: '4', delivered: '0', odooId: 2005);
        DB::table('sales_order_items')->where('odoo_id', 20050)->update(['uom_id' => $kilograms]);

        for ($run = 0; $run < 5; $run++) {
            $position = $this->read();

            self::assertFalse($position->convertible, "run {$run}");
            self::assertFalse($position->jsonSerialize()['readable'], "run {$run}");
        }
    }

    /**
     * Pieces and boxes of ten, in one category, as Odoo publishes them.
     *
     * @return array{0: int, 1: int}
     */
    private function unitsOfMeasure(): array
    {
        $pieces = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 13, 'name' => 'Units',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $boxes = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 14, 'name' => 'Boxes',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '0.1', 'factor_inv' => '10', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$pieces, $boxes];
    }

    #[Test]
    public function another_companys_stock_promises_and_arrivals_are_not_in_this_position(): void
    {
        $this->balance(quantity: '900', reserved: '0', odooId: 3002, companyId: $this->otherCompanyId);
        $this->salesOrder(ordered: '900', delivered: '0', odooId: 2002, companyId: $this->otherCompanyId);
        $this->purchaseOrder(
            ordered: '900', received: '0', planned: '2026-06-01 00:00:00',
            odooId: 4009, companyId: $this->otherCompanyId,
        );

        $position = $this->read();

        self::assertSame('100.000', $this->figure($position, 'on_hand'));
        self::assertSame('40.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('25.000', $this->figure($position, 'incoming'));
        self::assertSame('2026-07-20', $position->nextIncomingDate);
        self::assertSame('85.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function stock_outside_an_internal_location_is_not_on_the_shelf(): void
    {
        $this->balance(quantity: '500', reserved: '0', odooId: 3003, usage: 'customer');

        self::assertSame('100.000', $this->figure($this->read(), 'on_hand'));
    }

    #[Test]
    public function a_line_whose_unit_odoo_never_set_keeps_its_quantity(): void
    {
        /*
         * The conversion factor is null when there is no unit row, and null multiplies a quantity
         * away: the line would leave the sum without appearing anywhere as missing — a promise to
         * a customer silently worth nothing, on the most ordinary row in Odoo. An unset unit means
         * the product's own.
         */
        DB::table('sales_order_items')->update(['uom_id' => null, 'uom_odoo_id' => null]);
        DB::table('purchase_order_items')->update(['uom_id' => null, 'uom_odoo_id' => null]);

        $position = $this->read();

        self::assertSame('40.000', $this->figure($position, 'outstanding_demand'));
        self::assertSame('25.000', $this->figure($position, 'incoming'));
        self::assertSame('85.000', $this->figure($position, 'position'));
    }

    #[Test]
    public function each_company_gets_its_own_position_rather_than_one_between_them(): void
    {
        /*
         * The reason a position is read per company rather than across the scope. V3 §34 asks for
         * recommendations "per company, product, and warehouse" and §58 forbids combining companies
         * by default, and this is what the combination would cost: the second company holds none of
         * this product and owes forty units of it, so its own position is forty short, while added
         * to the first company's hundred the pair comes to a comfortable surplus and a reorder read
         * off it would say do nothing. A measurement may be added across the companies in view —
         * that is what a scope is for — but the buying is done by one company.
         */
        $this->salesOrder(ordered: '40', delivered: '0', odooId: 2003, companyId: $this->otherCompanyId);

        $positions = $this->reader->read([$this->productId], MetricContext::from(
            app(CompanyContext::class)->resolve(
                $this->userWithEverything([$this->companyId, $this->otherCompanyId]),
                [$this->companyId, $this->otherCompanyId],
            ),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        ));

        self::assertSame('85.000', $this->figure($positions[$this->companyId][$this->productId], 'position'));
        self::assertSame('100.000', $this->figure($positions[$this->companyId][$this->productId], 'on_hand'));

        $other = $positions[$this->otherCompanyId][$this->productId];
        self::assertSame($this->otherCompanyId, $other->companyId);
        self::assertSame('0.000', $this->figure($other, 'on_hand'));
        self::assertSame('40.000', $this->figure($other, 'outstanding_demand'));
        self::assertSame('-40.000', $this->figure($other, 'position'));
    }

    #[Test]
    public function a_product_a_company_has_no_record_of_reads_as_nought_and_not_as_missing(): void
    {
        /*
         * Nought on hand, nothing promised, nothing coming. A company that has never touched this
         * product has a position, and it is nought — distinct from a product whose units do not
         * convert, which refuses, and from one outside the scope, which is absent.
         */
        $positions = $this->reader->read([$this->productId], MetricContext::from(
            app(CompanyContext::class)->resolve(
                $this->userWithEverything([$this->otherCompanyId]),
                [$this->otherCompanyId],
            ),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        ));

        $position = $positions[$this->otherCompanyId][$this->productId];

        self::assertTrue($position->convertible);
        self::assertSame('0.000', $this->figure($position, 'position'));
        self::assertNull($position->jsonSerialize()['next_incoming_date']);
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    private function read(): InventoryPosition
    {
        $positions = $this->reader->read([$this->productId], MetricContext::from(
            app(CompanyContext::class)->resolve(
                $this->userWithEverything([$this->companyId]),
                [$this->companyId],
            ),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        ));

        self::assertArrayHasKey($this->companyId, $positions);
        self::assertArrayHasKey($this->productId, $positions[$this->companyId]);

        return $positions[$this->companyId][$this->productId];
    }

    private function figure(InventoryPosition $position, string $key): string
    {
        return (string) $position->jsonSerialize()[$key];
    }

    private function balance(
        string $quantity,
        string $reserved,
        int $odooId = 3001,
        ?int $companyId = null,
        string $usage = 'internal',
    ): void {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => $usage,
            'quantity' => $quantity, 'reserved_quantity' => $reserved,
            'available_quantity' => (string) ((float) $quantity - (float) $reserved),
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function salesOrder(
        string $ordered,
        string $delivered,
        int $odooId = 2001,
        ?int $companyId = null,
    ): void {
        $companyId ??= $this->companyId;

        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => '2026-06-01 10:00:00', 'state' => 'sale',
            'invoice_status' => 'to invoice', 'delivery_status' => 'pending',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $companyId,
            'product_id' => $this->productId, 'product_odoo_id' => 601, 'name' => 'Amoxicillin',
            'product_uom_qty' => $ordered, 'qty_delivered' => $delivered, 'qty_invoiced' => '0',
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => '2026-06-01 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function purchaseOrder(
        string $ordered,
        string $received,
        string $planned,
        int $odooId = 4001,
        ?int $companyId = null,
    ): void {
        $companyId ??= $this->companyId;

        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'PO/'.$odooId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler',
            'date_order' => '2026-06-10 10:00:00', 'date_planned' => $planned,
            'state' => 'purchase', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $companyId,
            'product_id' => $this->productId, 'product_odoo_id' => 601, 'name' => 'Amoxicillin',
            'product_qty' => $ordered, 'qty_received' => $received, 'qty_invoiced' => '0',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'date_planned' => $planned, 'order_date' => '2026-06-10 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

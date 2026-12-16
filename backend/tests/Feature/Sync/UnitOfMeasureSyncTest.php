<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Sync\Mappers\InvoiceLineMapper;
use App\Domain\Sync\Mappers\SalesOrderLineMapper;
use App\Domain\Sync\Mappers\UomMapper;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The unit of measure, from Odoo's record to the column a quantity metric reads.
 *
 * Odoo keeps the unit on the *line*, not only on the product, and renamed the field between
 * major versions — `product_uom` through 17.0, `product_uom_id` from 18.0. A mapper that reads
 * only one of the two does not fail: `$record['product_uom_id'] ?? null` is a perfectly good
 * null, every line is mirrored with no unit, and the mixed-unit detector then reports a single
 * unit and happily adds dozens to pieces. These tests read the Odoo side of the mappers, so a
 * field that moved shows up as a changed answer rather than as silence.
 */
final class UnitOfMeasureSyncTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection] = $this->seedCompanies();

        $this->connection = $connection;
        $this->company = Company::query()->where('odoo_id', 1)->firstOrFail();
    }

    // ── the unit table itself ──────────────────────────────────────────────────────

    #[Test]
    public function both_halves_of_odoos_ratio_are_mirrored_exactly(): void
    {
        $row = $this->mapUnit([
            'id' => 2,
            'name' => 'Dozens',
            'category_id' => [1, 'Unit'],
            // Odoo holds the one the owner typed and computes the other. For a unit bigger than
            // the reference that is factor_inv; `factor` arrives already rounded.
            'factor' => 0.08333333333333333,
            'factor_inv' => 12.0,
            'rounding' => 0.01,
            'uom_type' => 'bigger',
            'active' => true,
        ]);

        self::assertSame(1, $row['category_odoo_id']);
        self::assertSame('Unit', $row['category_name']);
        self::assertSame('bigger', $row['uom_type']);
        self::assertSame(0, bccomp((string) $row['factor_inv'], '12', 12));
        self::assertNotNull($row['factor']);
    }

    #[Test]
    public function a_unit_odoo_gave_no_ratio_for_is_mirrored_as_unconvertible(): void
    {
        $row = $this->mapUnit([
            'id' => 77,
            'name' => 'Pallet',
            'category_id' => [4, 'Packaging'],
            'uom_type' => 'bigger',
            'active' => true,
        ]);

        // Known to exist, known not to convert. The engine must be able to tell those apart
        // from a unit it has never heard of, so the row is written either way.
        self::assertNull($row['factor']);
        self::assertNull($row['factor_inv']);

        UnitOfMeasure::query()->create([...$row, 'odoo_connection_id' => $this->connection->id]);

        self::assertFalse(UnitOfMeasure::query()->where('odoo_id', 77)->firstOrFail()->isConvertible());
    }

    #[Test]
    public function every_unit_learns_the_name_of_its_categorys_reference(): void
    {
        $this->storeUnit(1, 'Units', 1, '1', '1', 'reference');
        $this->storeUnit(2, 'Dozens', 1, '0.083333333333', '12', 'bigger');
        $this->storeUnit(21, 'Kilograms', 3, '1', '1', 'reference');
        $this->storeUnit(22, 'Grams', 3, '1000', '0.001', 'smaller');
        // A category whose reference unit has not synced yet.
        $this->storeUnit(90, 'Half pallet', 9, '0.5', '2', 'smaller');

        $touched = app(PostSyncPasses::class, ['connection' => $this->connection])->nameUnitReferences();

        self::assertSame(4, $touched);
        self::assertSame('Units', $this->unit(2)->reference_name);
        self::assertSame('Kilograms', $this->unit(22)->reference_name);
        self::assertSame('Units', $this->unit(1)->reference_name);
        // Nothing invented for the category with no reference: the engine reports a mixed total
        // there as unconvertible rather than labelling it with a guess.
        self::assertNull($this->unit(90)->reference_name);
    }

    #[Test]
    public function the_pass_is_idempotent_and_touches_nothing_on_a_second_run(): void
    {
        $this->storeUnit(1, 'Units', 1, '1', '1', 'reference');
        $this->storeUnit(2, 'Dozens', 1, '0.083333333333', '12', 'bigger');

        $passes = app(PostSyncPasses::class, ['connection' => $this->connection]);

        self::assertSame(2, $passes->nameUnitReferences());
        self::assertSame(0, $passes->nameUnitReferences());
    }

    // ── the unit on the line ───────────────────────────────────────────────────────

    #[Test]
    public function an_order_line_carries_the_unit_odoo_18_and_19_put_on_it(): void
    {
        $unit = $this->storeUnit(2, 'Dozens', 1, '0.083333333333', '12', 'bigger');

        $row = $this->mapOrderLine(['product_uom_id' => [2, 'Dozens']]);

        self::assertSame(2, $row['uom_odoo_id']);
        self::assertSame($unit->id, $row['uom_id']);
    }

    #[Test]
    public function an_order_line_from_before_the_rename_is_read_too(): void
    {
        $unit = $this->storeUnit(2, 'Dozens', 1, '0.083333333333', '12', 'bigger');

        // 17.0 and earlier called the same field product_uom.
        $row = $this->mapOrderLine(['product_uom' => [2, 'Dozens']]);

        self::assertSame($unit->id, $row['uom_id']);
    }

    #[Test]
    public function a_line_whose_unit_has_not_synced_keeps_odoos_id_and_a_null_link(): void
    {
        $row = $this->mapOrderLine(['product_uom_id' => [2, 'Dozens']]);

        // Unknown, not assumed: the id is kept so the next sync's post pass can resolve it,
        // and the engine reads the null link as "this mirror cannot place this line".
        self::assertSame(2, $row['uom_odoo_id']);
        self::assertNull($row['uom_id']);
    }

    #[Test]
    public function a_line_odoo_gave_no_unit_for_is_not_assumed_to_be_pieces(): void
    {
        $this->storeUnit(1, 'Units', 1, '1', '1', 'reference');

        $row = $this->mapOrderLine([]);

        self::assertNull($row['uom_odoo_id']);
        self::assertNull($row['uom_id']);
    }

    #[Test]
    public function an_invoice_line_carries_its_own_unit(): void
    {
        $unit = $this->storeUnit(2, 'Dozens', 1, '0.083333333333', '12', 'bigger');
        $product = $this->storeProduct();
        $invoice = $this->storeInvoice();

        $record = [
            'id' => 9100,
            'move_id' => [$invoice->odoo_id, $invoice->name],
            'company_id' => [1, 'First Company'],
            'product_id' => [$product->odoo_id, $product->name],
            'name' => 'Olive Oil 1L',
            'quantity' => '3',
            'product_uom_id' => [2, 'Dozens'],
            'price_unit' => '60.000',
            'discount' => 0,
            'price_subtotal' => '180.000',
            'price_total' => '189.000',
            'currency_id' => [1, 'KWD'],
        ];

        $mapper = app(InvoiceLineMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload([$record], $resolver);
        $row = $mapper->map($record, $this->connection, $resolver);

        self::assertNotNull($row);
        self::assertSame($unit->id, $row['uom_id']);
        self::assertSame(2, $row['uom_odoo_id']);
    }

    // ── the field contract ─────────────────────────────────────────────────────────

    #[Test]
    public function the_registry_asks_odoo_for_the_unit_on_every_line_model(): void
    {
        foreach (['sale.order.line', 'account.move.line', 'stock.move', 'purchase.order.line'] as $model) {
            $fields = ModelRegistry::allFields($model);

            self::assertNotEmpty(
                array_intersect(['product_uom_id', 'product_uom'], $fields),
                "{$model} is read without the field that says which unit the quantity is in.",
            );
        }
    }

    #[Test]
    public function the_registry_syncs_the_unit_table_before_anything_that_points_at_it(): void
    {
        $order = ModelRegistry::syncOrder();

        self::assertContains('uom.uom', $order);

        $units = array_search('uom.uom', $order, true);

        foreach (['product.product', 'sale.order.line', 'account.move.line'] as $model) {
            self::assertLessThan(
                array_search($model, $order, true),
                $units,
                "uom.uom must be mirrored before {$model}, or every line of the first sync has a null unit.",
            );
        }
    }

    // ── helpers ────────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function mapUnit(array $record): array
    {
        $mapper = app(UomMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload([$record], $resolver);

        $row = $mapper->map($record, $this->connection, $resolver);

        self::assertNotNull($row, 'the fixture unit should map');

        return $row;
    }

    /**
     * @param  array<string, mixed>  $unitFields
     * @return array<string, mixed>
     */
    private function mapOrderLine(array $unitFields): array
    {
        $product = $this->storeProduct();
        $order = $this->storeOrder();

        $record = [
            'id' => 9000,
            'order_id' => [$order->odoo_id, $order->name],
            'company_id' => [1, 'First Company'],
            'product_id' => [$product->odoo_id, $product->name],
            'name' => 'Olive Oil 1L',
            'product_uom_qty' => '3',
            'qty_delivered' => '0',
            'qty_invoiced' => '0',
            'price_unit' => '60.000',
            'discount' => 0,
            'price_subtotal' => '180.000',
            'price_total' => '189.000',
            'price_tax' => '9.000',
            'currency_id' => [1, 'KWD'],
            ...$unitFields,
        ];

        $mapper = app(SalesOrderLineMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload([$record], $resolver);

        $row = $mapper->map($record, $this->connection, $resolver);

        self::assertNotNull($row, 'the fixture line should map');

        return $row;
    }

    private function storeUnit(int $odooId, string $name, int $category, string $factor, string $factorInv, string $type): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $category,
            'category_name' => 'Category '.$category,
            'factor' => $factor,
            'factor_inv' => $factorInv,
            'rounding' => '0.010000',
            'uom_type' => $type,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function unit(int $odooId): UnitOfMeasure
    {
        return UnitOfMeasure::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('odoo_id', $odooId)
            ->firstOrFail();
    }

    private function storeProduct(): Product
    {
        return Product::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 901],
            [
                'company_id' => null,
                'name' => 'Olive Oil 1L',
                'default_code' => 'SKU-901',
                'product_type' => 'consu',
                'is_storable' => true,
                'uom_name' => 'Units',
                'list_price' => '5.000',
                'standard_price' => '3.000',
                'currency_code' => 'KWD',
                'active' => true,
                'synced_at' => now(),
            ],
        );
    }

    private function storeOrder(): SalesOrder
    {
        return SalesOrder::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 5001],
            [
                'company_id' => $this->company->id,
                'name' => 'SO/2026/0001',
                'partner_odoo_id' => 101,
                'commercial_partner_odoo_id' => 101,
                'partner_name' => 'Gulf Trading',
                'date_order' => '2026-06-02 09:00:00',
                'state' => 'sale',
                'invoice_status' => 'to invoice',
                'delivery_status' => 'partially',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_untaxed' => '0',
                'amount_tax' => '0',
                'amount_total' => '0',
                'synced_at' => now(),
            ],
        );
    }

    private function storeInvoice(): Invoice
    {
        return Invoice::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 6001],
            [
                'company_id' => $this->company->id,
                'name' => 'INV/2026/0001',
                'partner_odoo_id' => 101,
                'commercial_partner_odoo_id' => 101,
                'partner_name' => 'Gulf Trading',
                'move_type' => 'out_invoice',
                'date' => '2026-06-02',
                'invoice_date' => '2026-06-02',
                'invoice_date_due' => '2026-07-02',
                'state' => 'posted',
                'payment_state' => 'not_paid',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_untaxed' => '180.000',
                'amount_tax' => '9.000',
                'amount_total' => '189.000',
                'amount_residual' => '189.000',
                'synced_at' => now(),
            ],
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Tax;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An invoice line says what was sold, in what, at what price, and what tax was charged on it.
 *
 * The owner asked for ten things on each line — product, reference, quantity, unit, the price
 * before the discount, the discount, the price after it, the net, the tax and the gross — and
 * added the condition that decides the shape of all of them: *if a field is unavailable, present
 * an honest unavailable state rather than inventing a value.*
 *
 * Four of the ten were already served and two more were served and never drawn. What was missing
 * is everything that makes a line checkable against the paper: the product's own name and
 * reference, the unit the quantity is counted in, the price one unit actually cost after the
 * discount, and the tax.
 *
 * Three of those are derived rather than stored, and each is derived from figures Odoo recorded
 * and from nothing else:
 *
 *  - the unit is the line's own where it names one and the product's otherwise, which is what an
 *    unset line unit means everywhere else in this platform;
 *  - the price after the discount is `price_unit` less `discount`, which is the arithmetic Odoo
 *    itself used to reach `price_subtotal`;
 *  - the tax is `price_total` less `price_subtotal`, which is the difference between two figures
 *    Odoo posted — never a rate this application applied to a base, which §11 forbids.
 *
 * The last of those has a failure mode worth a test of its own. Both columns default to zero and
 * neither is nullable, and `price_total` is optional in `ModelRegistry`, so an instance that does
 * not serve it leaves a line whose total is zero beneath a subtotal that is not. The difference
 * is then the whole subtotal with its sign flipped — a 900.000 sale printed as 900.000 of tax.
 */
final class InvoiceLineDetailTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $invoiceId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $cartons = $this->unit('Cartons of 12', 'Units', '0.083333');
        $units = $this->unit('Units', null, '1');

        $inCartons = $this->product(9301, 'Hydrating serum', 'SER-1200', $units);
        $loose = $this->product(9302, 'Vitamin concentrate', 'VIT-240', $units);
        $noUnit = $this->product(9303, 'Sample sachet', null, null);

        $vat = Tax::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 4401,
            'company_id' => $this->companyId,
            'name' => 'VAT 5%',
            'invoice_label' => 'VAT 5%',
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'amount' => '5.0000',
            'classification' => 'rated',
            'active' => true,
            'synced_at' => now(),
        ]);

        $this->invoiceId = DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8801,
            'company_id' => $this->companyId,
            'name' => 'INV-8801',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-09',
            'date' => '2026-06-09',
            'currency_code' => 'KWD',
            'amount_untaxed' => '4860.000',
            'amount_tax' => '243.000',
            'amount_total' => '5103.000',
            'amount_residual' => '5103.000',
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // One sale of 1,200 units at 6.000 less 45%, which is the arithmetic that turns 7,200
        // into the 3,960.000 the document shows, plus 5% tax on that.
        $this->line(11, $inCartons, 'Hydrating serum 50ml', $cartons,
            quantity: '1200', price: '6.000', discount: '45', subtotal: '3960.000',
            total: '4158.000', taxes: [$vat->odoo_id]);

        // Sold in the product's own unit, undiscounted, and Odoo charged no tax on it.
        $this->line(12, $loose, 'Vitamin concentrate 10ml', null,
            quantity: '240', price: '3.750', discount: '0', subtotal: '900.000',
            total: '900.000', taxes: []);

        // No unit anywhere, and a line synchronised before this mirror read tax references at all.
        $this->line(13, $noUnit, 'Sample sachet', null,
            quantity: '50', price: '0', discount: '0', subtotal: '0',
            total: '0', taxes: null);

        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    #[Test]
    public function a_line_names_the_product_and_the_reference_that_identifies_it(): void
    {
        $line = $this->lines()['Hydrating serum 50ml'];

        self::assertSame('Hydrating serum', $line['product_name']);
        self::assertSame('SER-1200', $line['sku']);

        // The words the customer read stay the words the customer read. The two are different
        // facts and the screen shows both.
        self::assertSame('Hydrating serum 50ml', $line['description']);
    }

    #[Test]
    public function a_line_names_the_unit_its_quantity_is_counted_in(): void
    {
        $lines = $this->lines();

        self::assertSame('Cartons of 12', $lines['Hydrating serum 50ml']['unit']);
        self::assertSame('line', $lines['Hydrating serum 50ml']['unit_basis']);

        // Never the category reference: 1,200 cartons published as 1,200 units is the mistake
        // this key exists to prevent.
        self::assertNotSame('Units', $lines['Hydrating serum 50ml']['unit']);
    }

    #[Test]
    public function a_line_with_no_unit_of_its_own_is_counted_in_the_products(): void
    {
        $line = $this->lines()['Vitamin concentrate 10ml'];

        self::assertSame('Units', $line['unit']);
        self::assertSame('product', $line['unit_basis']);
    }

    #[Test]
    public function a_line_whose_product_names_no_unit_either_says_so_rather_than_guessing(): void
    {
        $line = $this->lines()['Sample sachet'];

        self::assertNull($line['unit']);
        self::assertNull($line['unit_basis']);
        self::assertSame('no_unit_recorded', $line['unit_unavailable_reason']);

        // The product is named and simply has no reference, which is a third answer again:
        // the goods are identified and the owner has not given them a code.
        self::assertSame('Sample sachet', $line['product_name']);
        self::assertNull($line['sku']);
    }

    /**
     * The discount is the whole explanation of a line that looks wrong, and it is why the owner
     * asked for the price both before and after it.
     */
    #[Test]
    public function a_discounted_line_says_what_one_unit_actually_cost(): void
    {
        $line = $this->lines()['Hydrating serum 50ml'];

        self::assertSame('6.000000', $line['unit_price']);
        self::assertSame('45.0000', $line['discount_percent']);
        self::assertSame('3.300000', $line['net_unit_price']);

        // And the three agree with the net Odoo posted: 1,200 × 3.300 = 3,960.
        self::assertSame(
            '3960.000000',
            bcmul($line['quantity'], $line['net_unit_price'], 6),
        );
        self::assertSame('3960.000000', $line['subtotal']);
    }

    #[Test]
    public function an_undiscounted_line_is_not_put_through_the_arithmetic_at_all(): void
    {
        $line = $this->lines()['Vitamin concentrate 10ml'];

        self::assertSame('0.0000', $line['discount_percent']);
        self::assertSame($line['unit_price'], $line['net_unit_price']);
    }

    #[Test]
    public function the_tax_on_a_line_is_the_difference_between_the_totals_odoo_recorded(): void
    {
        $line = $this->lines()['Hydrating serum 50ml'];

        self::assertSame('3960.000000', $line['subtotal']);
        self::assertSame('4158.000000', $line['total']);
        self::assertSame('198.000000', $line['tax']);
        self::assertArrayNotHasKey('tax_unavailable_reason', $line);
    }

    #[Test]
    public function a_tax_is_named_with_the_rate_odoo_recorded_it_at(): void
    {
        $line = $this->lines()['Hydrating serum 50ml'];

        self::assertSame([
            ['odoo_id' => 4401, 'name' => 'VAT 5%', 'rate' => '5%'],
        ], $line['taxes']);
    }

    /**
     * Two different answers that would both print as a dash, and must not be the same answer.
     * `[]` is a decision Odoo recorded; null is a gap in this mirror's own history.
     */
    #[Test]
    public function a_line_odoo_charged_no_tax_on_is_told_apart_from_one_never_read(): void
    {
        $lines = $this->lines();

        self::assertSame([], $lines['Vitamin concentrate 10ml']['taxes']);
        self::assertNull($lines['Sample sachet']['taxes']);
    }

    #[Test]
    public function a_tax_named_on_a_line_and_absent_from_the_mirror_is_still_named(): void
    {
        $this->line(14, $this->product(9304, 'Gift box', 'GFT-1', null), 'Gift box', null,
            quantity: '1', price: '1.000', discount: '0', subtotal: '1.000',
            total: '1.050', taxes: [4401, 9999]);

        $line = $this->lines()['Gift box'];

        self::assertCount(2, $line['taxes'], 'a line carrying two taxes must not read as carrying one');
        self::assertSame(9999, $line['taxes'][1]['odoo_id']);
        self::assertNull($line['taxes'][1]['name']);
        self::assertSame('not_recorded', $line['taxes'][1]['rate']);
    }

    /**
     * `price_total` is optional in `ModelRegistry` and the column defaults to zero, so an instance
     * that does not serve it leaves a line whose total is zero beneath a subtotal that is not. A
     * tax and the base it was charged on share a sign; a difference that does not is not a tax.
     */
    #[Test]
    public function a_line_whose_total_was_never_recorded_does_not_publish_its_subtotal_as_tax(): void
    {
        $this->line(15, $this->product(9305, 'Unserved totals', 'UNS-1', null), 'Unserved totals', null,
            quantity: '10', price: '90.000', discount: '0', subtotal: '900.000',
            total: '0', taxes: []);

        $line = $this->lines()['Unserved totals'];

        self::assertNull($line['tax']);
        self::assertSame('line_total_is_below_its_subtotal', $line['tax_unavailable_reason']);

        // And the figures it was derived from are published untouched, neither corrected nor hidden.
        self::assertSame('900.000000', $line['subtotal']);
        self::assertSame('0.000000', $line['total']);
    }

    #[Test]
    public function a_credit_notes_line_carries_its_tax_with_the_same_sign_as_its_base(): void
    {
        DB::table('invoices')->where('id', $this->invoiceId)->update(['move_type' => 'out_refund']);

        $this->line(16, $this->product(9306, 'Returned serum', 'RET-1', null), 'Returned serum', null,
            quantity: '10', price: '6.000', discount: '0', subtotal: '-60.000',
            total: '-63.000', taxes: [4401]);

        $line = $this->lines()['Returned serum'];

        self::assertSame('-3.000000', $line['tax']);
        self::assertArrayNotHasKey('tax_unavailable_reason', $line);
    }

    /**
     * `invoice_items` has no `sequence` column, so without an explicit order the same invoice can
     * list its lines differently on two consecutive requests — which, on a document somebody is
     * reconciling against paper, reads as rows appearing and disappearing.
     */
    #[Test]
    public function the_lines_come_back_in_the_same_order_every_time(): void
    {
        $first = array_column($this->itemsOf(), 'description');
        $second = array_column($this->itemsOf(), 'description');

        self::assertSame($first, $second);
        self::assertSame(
            ['Hydrating serum 50ml', 'Vitamin concentrate 10ml', 'Sample sachet'],
            $first,
        );
    }

    /**
     * The other half of the same correction: the ledger's record of what the sale cost is not a
     * line of the document, and must not appear among them however complete the rest becomes.
     */
    #[Test]
    public function the_cost_of_the_sale_is_still_not_among_the_lines(): void
    {
        $this->line(17, $this->product(9307, 'Costed serum', 'CST-1', null), 'Cost of goods sold', null,
            quantity: '1200', price: '1.500', discount: '0', subtotal: '1800.000',
            total: '1800.000', taxes: [], displayType: 'cogs');

        self::assertCount(3, $this->itemsOf());
        self::assertArrayNotHasKey('Cost of goods sold', $this->lines());
    }

    /** @return array<int, array<string, mixed>> */
    private function itemsOf(): array
    {
        return $this->getJson('/api/v1/invoices/'.$this->invoiceId)->assertOk()->json('data.items');
    }

    /** @return array<string, array<string, mixed>> */
    private function lines(): array
    {
        $byDescription = [];

        foreach ($this->itemsOf() as $item) {
            $byDescription[$item['description']] = $item;
        }

        return $byDescription;
    }

    private function unit(string $name, ?string $reference, string $factor): UnitOfMeasure
    {
        static $odooId = 400;
        $odooId++;

        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'reference_name' => $reference,
            'category_odoo_id' => 1,
            'factor' => $factor,
            'factor_inv' => bcdiv('1', $factor, 12),
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name, ?string $sku, ?UnitOfMeasure $unit): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => $sku, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => $unit?->name, 'uom_id' => $unit?->id,
            'uom_odoo_id' => $unit?->odoo_id,
            'list_price' => '6.000', 'standard_price' => '1.500', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    /**
     * @param  list<int>|null  $taxes  null models a line written before this mirror read tax
     *                                 references; `[]` models a line Odoo charged no tax on
     */
    private function line(
        int $odooId,
        Product $product,
        string $name,
        ?UnitOfMeasure $unit,
        string $quantity,
        string $price = '0',
        string $discount = '0',
        string $subtotal = '0',
        string $total = '0',
        ?array $taxes = [],
        ?string $displayType = 'product',
    ): void {
        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 95000 + $odooId,
            'invoice_id' => $this->invoiceId,
            'move_odoo_id' => 8801,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'uom_id' => $unit?->id,
            'uom_odoo_id' => $unit?->odoo_id,
            'name' => $name,
            'display_type' => $displayType,
            'quantity' => $quantity,
            'price_unit' => $price,
            'discount' => $discount,
            'price_subtotal' => $subtotal,
            'price_total' => $total,
            'tax_odoo_ids' => $taxes === null ? null : json_encode($taxes),
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => '2026-06-09',
            'sign' => 1,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

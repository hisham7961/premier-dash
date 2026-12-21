<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Fixtures\DemoDatasetGenerator;
use App\Domain\Odoo\Support\FixtureStore;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The demo dataset is what the owner judges the product by before a single real figure
 * arrives, so a purchase order whose header says "not arrived" over lines that are fully
 * received is not a cosmetic problem: it teaches the reader to distrust the screen.
 *
 * These are the invariants Odoo itself maintains, checked against our own generator.
 */
final class DemoDatasetConsistencyTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = storage_path('framework/testing/demo-'.uniqid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);
        parent::tearDown();
    }

    #[Test]
    public function a_purchase_order_header_agrees_with_its_own_lines(): void
    {
        $store = new FixtureStore($this->path);
        (new DemoDatasetGenerator($store, months: 2))->generate();

        $lines = [];

        foreach ($store->records('purchase.order.line') as $line) {
            $orderId = is_array($line['order_id']) ? $line['order_id'][0] : $line['order_id'];
            $lines[$orderId][] = $line;
        }

        $checked = 0;

        foreach ($store->records('purchase.order') as $order) {
            $own = $lines[$order['id']] ?? [];

            if ($own === []) {
                continue;
            }

            $ordered = array_sum(array_map(static fn ($l) => (float) $l['product_qty'], $own));
            $received = array_sum(array_map(static fn ($l) => (float) $l['qty_received'], $own));
            $invoiced = array_sum(array_map(static fn ($l) => (float) $l['qty_invoiced'], $own));

            $expected = match (true) {
                $order['state'] !== 'purchase' => false,
                $received <= 0 => 'pending',
                $received >= $ordered => 'full',
                default => 'partial',
            };

            $this->assertSame(
                $expected,
                $order['receipt_status'],
                "Order {$order['name']} says its receipt is '".var_export($order['receipt_status'], true)
                ."' while {$received} of {$ordered} units have arrived."
            );

            if ($order['invoice_status'] === 'invoiced') {
                $this->assertGreaterThan(
                    0,
                    $invoiced,
                    "Order {$order['name']} is marked billed but no line carries an invoiced quantity."
                );
            }

            if ($order['state'] !== 'purchase') {
                $this->assertSame(0.0, $received, "A {$order['state']} order cannot have received goods.");
            }

            $checked++;
        }

        $this->assertGreaterThan(20, $checked, 'The generator produced too few purchase orders to judge.');
    }

    #[Test]
    public function every_order_and_purchase_line_is_named_after_a_real_product(): void
    {
        $store = new FixtureStore($this->path);
        (new DemoDatasetGenerator($store, months: 2))->generate();

        $names = [];

        foreach ($store->records('product.product') as $product) {
            $names[$product['id']] = $product['name'];
        }

        foreach (['sale.order.line', 'purchase.order.line'] as $model) {
            foreach ($store->records($model) as $line) {
                $productId = is_array($line['product_id']) ? $line['product_id'][0] : $line['product_id'];

                $this->assertArrayHasKey($productId, $names, "{$model} points at a product that does not exist.");
                $this->assertSame(
                    $names[$productId],
                    $line['name'],
                    "A {$model} is described as '{$line['name']}' rather than by its product."
                );
            }
        }
    }

    /**
     * An invoice line of this dataset says what kind of line it is.
     *
     * Every line carried `display_type => false`, which is what an Odoo before 17 sends and which
     * the mirror stores as null. Null means *the instance said nothing* rather than *an ordinary
     * line*, so every quantity read off the demo dataset was refused as unclassified — the demo
     * account looked exactly like a mirror written before the field was requested, which is the
     * state the owner's real account was in. Nothing failed: the figures simply went away.
     */
    #[Test]
    public function an_invoice_line_of_this_dataset_says_what_kind_of_line_it_is(): void
    {
        $store = new FixtureStore($this->path);
        (new DemoDatasetGenerator($store, months: 2))->generate();

        $product = 0;
        $unclassified = [];

        foreach ($store->records('account.move.line') as $line) {
            $kind = $line['display_type'] ?? false;
            $hasProduct = ($line['product_id'] ?? false) !== false;
            $hasQuantity = ($line['quantity'] ?? '0') !== '0';

            if ($kind === 'product') {
                $product++;

                continue;
            }

            // A line with a product AND a quantity is a sale, whatever else it is: those are the
            // rows every quantity measure counts, and one of them saying nothing is the defect.
            if ($hasProduct && $hasQuantity) {
                $unclassified[] = $line['id'];
            }
        }

        self::assertGreaterThan(0, $product, 'the dataset has no product lines at all to check');
        self::assertSame([], $unclassified, 'these lines carry a product and a quantity and no kind');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The quantity figure, over a table that holds more than the lines of the document.
 *
 * `tests/Feature/Sync/CommercialInvoiceLinesTest.php` proves the mirror stops writing cost lines
 * into `invoice_items`. That is the fix; this is the net under it. Rows written before the fix are
 * still in the owner's database, and `SUM(quantity)` is read by the Data Explorer, the forecast,
 * the ABC analysis, the returns report, the product page and the assistant. So the engine asks the
 * question too, and these tests pin that it does.
 *
 * The rows below are inserted directly, which is the point: they are what a pre-fix sync left
 * behind, not what a post-fix one would write.
 *
 * ## What makes this hard to see without a test
 *
 * The cost pair is equal and opposite in money, so **every monetary assertion passes whether or
 * not the fix is in place**. `invoiced_revenue` is tested here alongside the quantity precisely to
 * record that: it is the figure that was never wrong, and a suite that checked only money would
 * have gone on being green through all of this. Quantity is the one column where the pair does not
 * cancel, because both halves carry a positive quantity.
 */
final class CommercialQuantityTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $productId;

    private int $productOdooId;

    private int $invoiceId;

    private User $user;

    private QueryEngine $engine;

    /** The quantity actually sold, once, on the one line a customer would recognise. */
    private const SOLD = 1_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9_401,
            'company_id' => null,
            'name' => 'Synthetic product',
            'default_code' => 'SKU-9401',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '1.500',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $this->productId = $product->id;
        $this->productOdooId = (int) $product->odoo_id;

        $this->invoiceId = $this->anInvoice();
        $this->anInvoiceCarryingItsOwnCostEntry();

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function the_invoiced_quantity_counts_the_goods_and_not_the_cost_of_them(): void
    {
        $result = $this->ask(['invoiced_qty']);

        self::assertSame(
            (float) self::SOLD,
            $this->figure($result, 'invoiced_qty'),
            "This figure reaches the Data Explorer, the forecast, the ABC analysis and the\n"
            ."assistant, which will state it as fact. A cost posting counted here does not look\n"
            .'like an error — it looks like a larger business.',
        );
    }

    #[Test]
    public function the_revenue_was_right_before_this_fix_and_is_right_after_it(): void
    {
        $result = $this->ask(['invoiced_revenue']);

        // 1,000 at 5.000 less 20%. The cost pair contributes +1,500 and -1,500 and so has never
        // changed this number — which is exactly why nothing noticed the quantity.
        self::assertSame(
            4_000.0,
            $this->figure($result, 'invoiced_revenue'),
            'Revenue must now be right by construction rather than by two errors cancelling.',
        );
    }

    #[Test]
    public function a_line_the_mirror_cannot_classify_is_still_counted(): void
    {
        // Every row written before `display_type` existed holds null, and null means "this mirror
        // does not know" — not "not a sale". Excluding it would empty every quantity figure in the
        // application on the day the column shipped, which is a far louder failure than the quiet
        // one being fixed. 200 more units, on a row that says nothing about itself.
        $this->line(odooId: 8_804, displayType: null, quantity: '200', unit: '5.000', subtotal: '1000.000');

        self::assertSame(
            (float) self::SOLD + 200.0,
            $this->figure($this->ask(['invoiced_qty']), 'invoiced_qty'),
            'A null `display_type` is an unknown, and an unknown line is counted as it always was.',
        );
    }

    // ── fixtures ───────────────────────────────────────────────────────────────────

    /** The one document all three lines belong to. Made once, before the scope is resolved. */
    private function anInvoice(): int
    {
        return (int) Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8_800,
            'company_id' => $this->companyId,
            'name' => 'INV/TEST/8800',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 8_000,
            'commercial_partner_odoo_id' => 8_000,
            'partner_name' => 'Synthetic Customer',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '4000.000',
            'amount_tax' => '0',
            'amount_total' => '4000.000',
            'amount_residual' => '0',
            'amount_untaxed_signed' => '4000.000',
            'amount_total_signed' => '4000.000',
            'amount_residual_signed' => '0',
            'synced_at' => now(),
        ])->id;
    }

    /**
     * One sale, as Odoo posts it where stock is valued at the point of invoicing.
     *
     * The cost legs carry the revenue line's product and its quantity, because Odoo records what
     * was costed. `price_unit` on the second is negated, which is how the two halves balance.
     */
    private function anInvoiceCarryingItsOwnCostEntry(): void
    {
        // What was sold: 1,000 at 5.000 less 20%.
        $this->line(odooId: 8_801, displayType: 'product', quantity: (string) self::SOLD, unit: '5.000', subtotal: '4000.000', discount: '20.0');

        // The cost of it, in two halves, on the same move.
        $this->line(odooId: 8_802, displayType: 'cogs', quantity: (string) self::SOLD, unit: '1.500', subtotal: '1500.000');
        $this->line(odooId: 8_803, displayType: 'cogs', quantity: (string) self::SOLD, unit: '-1.500', subtotal: '-1500.000');
    }

    private function line(
        int $odooId,
        ?string $displayType,
        string $quantity,
        string $unit,
        string $subtotal,
        string $discount = '0',
    ): void {
        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'invoice_id' => $this->invoiceId,
            'move_odoo_id' => 8_800,
            'company_id' => $this->companyId,
            'product_id' => $this->productId,
            'product_odoo_id' => $this->productOdooId,
            'name' => 'Synthetic product',
            'display_type' => $displayType,
            'quantity' => $quantity,
            'price_unit' => $unit,
            'discount' => $discount,
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => '2026-06-10',
            'sign' => 1,
            'synced_at' => now(),
        ]);
    }

    // ── helpers ────────────────────────────────────────────────────────────────────

    /** @param  list<string>  $metrics */
    private function ask(array $metrics): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => [],
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    private function figure(QueryResult $result, string $metric): float
    {
        $value = $result->totals[$metric] ?? null;

        self::assertInstanceOf(Metric::class, $value, "The engine returned no {$metric}.");
        self::assertSame(Metric::OK, $value->state, "{$metric} is not a measured figure: ".$value->reason);

        return (float) (string) $value->value;
    }
}

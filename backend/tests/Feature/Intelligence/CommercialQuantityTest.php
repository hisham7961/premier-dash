<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /**
     * A row the mirror cannot classify is still counted — and the figure stops calling itself a fact.
     *
     * This test used to end there, and the sentence it ended on was right: excluding a null-kind
     * row would empty every quantity in the application on the day the column shipped, which is a
     * far louder failure than the quiet one being fixed. What neither the code nor this test
     * considered was the third answer. Counting it and **saying so** costs nothing and is true;
     * counting it silently is how the owner read three times the quantity they had sold, months
     * after the correction, with nothing on the screen to say the number was not known.
     *
     * So the value is unchanged — 200 more units, on a row that says nothing about itself — and the
     * state is no longer `ok`.
     */
    #[Test]
    public function a_line_the_mirror_cannot_classify_is_counted_and_the_figure_says_it_is_unverified(): void
    {
        $this->line(odooId: 8_804, displayType: null, quantity: '200', unit: '5.000', subtotal: '1000.000');

        $metric = $this->ask(['invoiced_qty'])->totals['invoiced_qty'];

        self::assertInstanceOf(Metric::class, $metric);
        self::assertSame(
            Metric::ESTIMATED,
            $metric->state,
            'one of the rows behind this figure cannot be classified, so it is an estimate and not a fact',
        );
        self::assertSame(
            (float) self::SOLD + 200.0,
            (float) (string) $metric->value,
            'and the unknown line is still counted, exactly as it always was',
        );

        self::assertSame(1, $metric->meta['unclassified_rows'] ?? null);
        self::assertStringContainsString('record no kind of line', (string) $metric->basis);
        self::assertNotSame('', trim((string) $metric->basisAr), 'and it says so in Arabic too');
    }

    /**
     * The owner's reopened P1, in the engine: a mirror where nothing is classified.
     *
     * Every row of an installation written before this field was requested carries no kind, cost
     * postings included — so one sale of a thousand reads as three thousand, and the money, being
     * two equal and opposite halves, stays right. There is no basis on which to call three thousand
     * approximately a thousand, so this is not an estimate.
     */
    #[Test]
    public function a_mirror_that_classifies_nothing_has_no_quantity_to_publish(): void
    {
        DB::table('invoice_items')->update(['display_type' => null]);

        $metric = $this->ask(['invoiced_qty'])->totals['invoiced_qty'];

        self::assertInstanceOf(Metric::class, $metric);
        self::assertSame(Metric::UNAVAILABLE, $metric->state);
        self::assertSame(Unavailable::LINES_NOT_CLASSIFIED, $metric->reason);
        self::assertNull($metric->value, 'and no number stands in for it');

        // The money was never wrong and is not withheld: the cost pair cancels out of every total.
        self::assertSame(
            4_000.0,
            $this->figure($this->ask(['invoiced_revenue']), 'invoiced_revenue'),
            'withholding the revenue would be a second error, introduced while reporting the first',
        );
    }

    #[Test]
    public function a_down_payment_leaves_the_quantity_and_stays_in_the_revenue(): void
    {
        // §13's P1's last quantity limitation. Odoo writes a down payment as an ordinary
        // `display_type = 'product'` line carrying a down-payment service product at quantity 1,
        // and writes the deduction that cancels it on the final invoice the same way. Excluding the
        // **row** would make the invoice total wrong, which is worse than the error being fixed — so
        // the row stays and only the quantity measures leave it out.
        $this->line(
            odooId: 8_805,
            displayType: 'product',
            quantity: '1',
            unit: '500.000',
            subtotal: '500.000',
            isDownPayment: true,
        );

        self::assertSame(
            (float) self::SOLD,
            $this->figure($this->ask(['invoiced_qty']), 'invoiced_qty'),
            'A down payment is one unit of nothing shipped; counting it inflates every quantity '
            .'figure the Data Explorer, the forecast and the assistant read.',
        );

        // And the money is unchanged by its presence being *known*: 4,000 from the goods plus the
        // 500 this line really is. A fix that dropped the row would have shown 4,000 here and made
        // the document disagree with Odoo.
        self::assertSame(
            4_500.0,
            $this->figure($this->ask(['invoiced_revenue']), 'invoiced_revenue'),
            'The down payment is revenue. Only the quantity measures leave it out.',
        );
    }

    #[Test]
    public function a_line_odoo_called_an_ordinary_sale_is_still_counted(): void
    {
        // The other direction, so the exclusion is read as "down payments" and not as "lines with
        // the column set". `false` is Odoo's own answer on an instance that holds the field.
        $this->line(
            odooId: 8_806,
            displayType: 'product',
            quantity: '50',
            unit: '5.000',
            subtotal: '250.000',
            isDownPayment: false,
        );

        self::assertSame(
            (float) self::SOLD + 50.0,
            $this->figure($this->ask(['invoiced_qty']), 'invoiced_qty'),
        );
    }

    #[Test]
    public function a_line_an_older_odoo_said_nothing_about_is_counted(): void
    {
        // Null is a third answer: the field is requested as optional, so an instance that does not
        // carry it is never asked and the key never arrives — and every row written before the
        // column existed is null too. Treating silence as a down payment would drop ordinary sales
        // from every quantity on such an installation, which is the larger error in the opposite
        // direction. The same judgement `display_type`'s null already gets.
        //
        // This test used to demand a measured figure as well. The quality page told the owner that such
        // a quantity is reported as unverified, and it was not: counted, and an estimate.
        $this->line(
            odooId: 8_807,
            displayType: 'product',
            quantity: '30',
            unit: '5.000',
            subtotal: '150.000',
            isDownPayment: null,
        );

        $metric = $this->ask(['invoiced_qty'])->totals['invoiced_qty'];

        self::assertInstanceOf(Metric::class, $metric);
        self::assertSame((float) self::SOLD + 30.0, (float) (string) $metric->value, 'counted, as it always was');
        self::assertSame(Metric::ESTIMATED, $metric->state, 'and nobody has said that it is goods');
        self::assertSame(1, $metric->meta[CommercialBasis::UNANSWERED] ?? null);
        self::assertStringContainsString('whether they are a down payment', (string) $metric->basis);
        self::assertNotSame('', trim((string) $metric->basisAr));
    }

    /**
     * The conversion a mixed-unit company gets, which is a *second* reading of this same figure.
     *
     * {@see UnitBasis} answers five cases, and in case 3 — several units of one category, every
     * line placed — the figure shown is not the sum that was filtered at all: it is
     * `uom_converted`, a separate aggregate computed beside it. So a down payment excluded from
     * the sum and not from the companion comes back into the published number on exactly the
     * companies that bill in more than one unit, and nowhere else. That is a defect no assertion
     * about the raw sum can see, because the raw sum is correct and discarded.
     *
     * Twelve units of a dozen and one dozen of a deposit: 1,000 pieces, 120 pieces of goods, and
     * nothing from the deposit. With the companion unfiltered this reads 1,132.
     */
    #[Test]
    public function a_down_payment_is_left_out_of_the_converted_quantity_as_well_as_the_raw_one(): void
    {
        $pieces = $this->unit(odooId: 7_701, name: 'Units', factorInv: '1');
        $dozens = $this->unit(odooId: 7_702, name: 'Dozens', factorInv: '12', type: 'bigger');

        // Every line already in place is in pieces, so no line is left unplaceable and the
        // conversion case is reached rather than the partial one. Written through the connection
        // rather than the model: the company scope resolves from a request's own context, and
        // there is none here, so an Eloquent update would match nothing.
        DB::table('invoice_items')->update(['uom_id' => $pieces]);

        $this->line(odooId: 8_810, displayType: 'product', quantity: '10', unit: '60.000', subtotal: '600.000', isDownPayment: false, uomId: $dozens);
        $this->line(odooId: 8_811, displayType: 'product', quantity: '1', unit: '500.000', subtotal: '500.000', isDownPayment: true, uomId: $dozens);

        $result = $this->ask(['invoiced_qty']);
        $metric = $result->totals['invoiced_qty'];

        self::assertInstanceOf(Metric::class, $metric);
        self::assertSame(Metric::OK, $metric->state, 'one category, every line placed: a conversion');
        self::assertSame(['Units'], $metric->meta['units'] ?? null);
        self::assertSame('Units', $metric->meta['converted_to'] ?? null, 'case 3, not case 2 or 5');
        self::assertSame(
            (float) self::SOLD + 120.0,
            $this->figure($result, 'invoiced_qty'),
            'The converted figure is a second aggregate, and it has to carry the same exclusion as '
            .'the sum it replaces.',
        );
    }

    // ── fixtures ───────────────────────────────────────────────────────────────────

    /** One unit of measure, in the one category these tests convert within. */
    private function unit(int $odooId, string $name, string $factorInv, string $type = 'reference'): int
    {
        return (int) UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => 7_700,
            'category_name' => 'Synthetic category',
            'unit_group' => 'category:7700',
            'factor' => $factorInv === '1' ? '1' : bcdiv('1', $factorInv, 12),
            'factor_inv' => $factorInv,
            'uom_type' => $type,
            'reference_name' => 'Units',
            'active' => true,
        ])->id;
    }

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
        // What a mirror holds after one full synchronisation. Null is nobody's answer, and a figure
        // that counts such a line is an estimate.
        ?bool $isDownPayment = false,
        ?int $uomId = null,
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
            'is_downpayment' => $isDownPayment,
            'uom_id' => $uomId,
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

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
use App\Models\CurrencyRate;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhatWasRead;
use Tests\TestCase;

/**
 * A measured zero and an unmeasured figure, told apart by declaration rather than by row count.
 *
 * `SUM` answers null for two different reasons and the engine must not guess which one it is
 * looking at. Counting the rows in the group cannot tell them apart, because a money metric
 * whose expression carries a `FILTER` is null precisely when the filter matched nothing — a
 * clean month with no credit notes — while the group is full of the ordinary invoices the
 * filter excluded. Only the metric itself knows whether its measure column is nullable, so
 * `MetricDefinition::$nullableMeasure` says so and the engine reads the declaration.
 *
 * Both directions are proved here for both engine paths, the direct one and the converting one:
 * a filtered metric with no matching row is zero, and a nullable-measure metric over rows that
 * carry no figure is unavailable.
 */
final class FilteredMoneyMetricTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhatWasRead;

    private int $connectionId;

    private int $kuwait;

    private int $emirates;

    private int $productId;

    private int $productOdooId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;
        $this->emirates = $second->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9811,
            'company_id' => null,
            'name' => 'Surgical masks',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '2.000',
            'standard_price' => '1.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $this->productId = $product->id;
        $this->productOdooId = (int) $product->odoo_id;

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── A filter that matched nothing is a zero ──────────────────────────────────────

    #[Test]
    public function a_clean_month_returns_a_zero_return_value_and_not_a_data_gap(): void
    {
        // Two ordinary invoices, no credit note. The owner's most reassuring figure.
        $this->line('out_invoice', '60.000');
        $this->line('out_invoice', '40.000');

        $result = $this->ask(['returned_value', 'returned_qty', 'invoiced_revenue_gross_of_returns', 'return_rate']);

        $value = $result->totals['returned_value'];

        self::assertTrue($value->isAvailable(), 'No credit notes is zero returns, not an unmeasurable figure.');
        self::assertSame(Metric::OK, $value->state);
        self::assertSame('0.000', $value->money()?->toResponseString());

        // The quantity of those same returns, from the same FILTER, in the same payload.
        self::assertTrue($result->totals['returned_qty']->isAvailable());
        self::assertSame('0', (string) $result->totals['returned_qty']->decimal());

        // And the rate recomputed from the pair.
        self::assertSame('100.000', $result->totals['invoiced_revenue_gross_of_returns']->money()?->toResponseString());
        self::assertTrue($result->totals['return_rate']->isAvailable());
        self::assertSame('0.00', $result->totals['return_rate']->decimal());
    }

    #[Test]
    public function the_payload_the_returns_panel_hands_the_screen_says_ok_for_both_figures(): void
    {
        $this->line('out_invoice', '60.000');
        $this->line('out_invoice', '40.000');

        $totals = $this->ask(['returned_value', 'returned_qty'])->totals;

        self::assertSame('ok', $totals['returned_value']->jsonSerialize()['state']);
        self::assertSame('ok', $totals['returned_qty']->jsonSerialize()['state']);
        self::assertSame('0.000', $totals['returned_value']->jsonSerialize()['value']);
    }

    #[Test]
    public function the_other_side_of_the_same_filter_is_zero_in_a_credit_note_only_month(): void
    {
        // Only a credit note in scope, so `FILTER (WHERE move_type <> 'out_refund')` matches
        // nothing while the group holds a row.
        $this->line('out_refund', '25.000');

        $result = $this->ask(['returned_value', 'invoiced_revenue_gross_of_returns']);

        self::assertSame('25.000', $result->totals['returned_value']->money()?->toResponseString());

        $gross = $result->totals['invoiced_revenue_gross_of_returns'];
        self::assertTrue($gross->isAvailable(), 'A month of nothing but credits invoiced nothing — a figure, not a gap.');
        self::assertSame('0.000', $gross->money()?->toResponseString());
    }

    #[Test]
    public function a_real_return_is_still_measured(): void
    {
        $this->line('out_invoice', '100.000');
        $this->line('out_refund', '20.000');

        $result = $this->ask(['returned_value', 'invoiced_revenue_gross_of_returns', 'return_rate']);

        self::assertSame('20.000', $result->totals['returned_value']->money()?->toResponseString());
        self::assertSame('100.000', $result->totals['invoiced_revenue_gross_of_returns']->money()?->toResponseString());
        self::assertSame('20.00', $result->totals['return_rate']->decimal());
    }

    #[Test]
    public function the_converting_path_draws_the_same_distinction(): void
    {
        $this->rate('AED', '12.25');

        // Two currencies in scope forces the per-currency fold, which is a second copy of the
        // same decision and was wrong in the same way.
        $this->line('out_invoice', '60.000', currency: 'KWD');
        $this->line('out_invoice', '1225.00', currency: 'AED', companyId: $this->emirates);

        $result = $this->ask(['returned_value', 'invoiced_revenue_gross_of_returns']);

        $value = $result->totals['returned_value'];

        self::assertTrue($value->isAvailable(), 'Zero credit notes converts to zero in any currency.');
        self::assertSame('0.000', $value->money()?->toResponseString());
        self::assertSame('160.000', $result->totals['invoiced_revenue_gross_of_returns']->money()?->toResponseString());
    }

    #[Test]
    public function the_converting_path_still_measures_a_real_return(): void
    {
        $this->rate('AED', '12.25');

        $this->line('out_invoice', '60.000', currency: 'KWD');
        $this->line('out_refund', '1225.00', currency: 'AED', companyId: $this->emirates);

        $value = $this->ask(['returned_value'])->totals['returned_value'];

        self::assertTrue($value->isAvailable());
        self::assertSame('100.000', $value->money()?->toResponseString());
    }

    // ── A nullable measure over rows that exist is not a zero ────────────────────────

    #[Test]
    public function stock_the_mirror_holds_no_valuation_for_is_still_unavailable(): void
    {
        $this->stock(quantity: '30', value: null);
        $this->stock(quantity: '12', value: null);

        $value = $this->ask(['inventory_value'])->totals['inventory_value'];

        self::assertFalse($value->isAvailable(), 'Rows the platform holds, a figure it does not.');
        self::assertSame('valuation_not_available', $value->reason);
    }

    #[Test]
    public function stock_that_carries_a_valuation_reports_it(): void
    {
        $this->stock(quantity: '30', value: '450.000');
        $this->stock(quantity: '12', value: '180.000');

        $value = $this->ask(['inventory_value'])->totals['inventory_value'];

        self::assertSame(Metric::OK, $value->state);
        self::assertSame('630.000', $value->money()?->toResponseString());
    }

    #[Test]
    public function an_empty_warehouse_is_worth_zero_and_says_so(): void
    {
        $this->wasRead($this->connectionId, 'quants');

        $value = $this->ask(['inventory_value'])->totals['inventory_value'];

        self::assertTrue($value->isAvailable());
        self::assertSame('0.000', $value->money()?->toResponseString());
    }

    // ── plumbing ─────────────────────────────────────────────────────────────────────

    /** @param list<string> $metrics */
    private function ask(array $metrics): QueryResult
    {
        return $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => $metrics, 'limit' => 50], $this->user, $this->range()),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
                $this->range(),
                'KWD',
            ),
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    /** One posted customer document carrying exactly one line. */
    private function line(string $moveType, string $subtotal, string $currency = 'KWD', ?int $companyId = null): void
    {
        static $odooId = 71000;

        $odooId++;
        $companyId ??= $this->kuwait;

        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'INV-'.$odooId,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 7100,
            'commercial_partner_odoo_id' => 7100,
            'partner_name' => 'Cedar Clinic',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => $subtotal,
            'amount_tax' => '0',
            'amount_total' => $subtotal,
            'amount_residual' => '0',
            'amount_untaxed_signed' => $subtotal,
            'amount_total_signed' => $subtotal,
            'amount_residual_signed' => '0',
            'synced_at' => now(),
        ]);

        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $odooId,
            'company_id' => $companyId,
            'product_id' => $this->productId,
            'product_odoo_id' => $this->productOdooId,
            'name' => 'Surgical masks',
            'quantity' => '10',
            'price_unit' => '1',
            'discount' => '0',
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => $currency,
            'move_type' => $moveType,
            'move_state' => 'posted',
            'invoice_date' => '2026-06-10',
            'sign' => $moveType === 'out_refund' ? -1 : 1,
            'synced_at' => now(),
        ]);
    }

    private function stock(string $quantity, ?string $value): void
    {
        static $odooId = 72000;

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'company_id' => $this->kuwait,
            'product_id' => $this->productId,
            'product_odoo_id' => $this->productOdooId,
            'location_odoo_id' => 55,
            'location_usage' => 'internal',
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'value' => $value,
            'currency_code' => 'KWD',
            'inventory_date' => '2026-06-03 08:00:00',
            'synced_at' => now(),
        ]);
    }

    private function rate(string $currency, string $rate): void
    {
        $this->rateRow($currency, 'KWD', $rate);
        $this->rateRow('KWD', $currency, (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp));
    }

    private function rateRow(string $currency, string $base, string $rate): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'rate_date' => '2026-06-01',
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }
}

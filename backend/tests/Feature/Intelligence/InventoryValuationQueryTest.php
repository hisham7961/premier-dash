<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\CurrencyRate;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhatWasRead;
use Tests\TestCase;

/**
 * What the V2 engine is allowed to say about stock, and in which currency it says it.
 *
 * Three separate ways the engine reported a figure it had not measured:
 *
 * - Stock is a snapshot. `FactSource::query()` applies no date filter to it, so a comparison ran
 *   the identical query twice and told the owner the balance on a past date was the figure it is
 *   now and has not moved since. Nothing in the mirror records a past balance at all.
 * - `inventory_balances.value` is null unless Odoo exposes valuation to the integration user, and
 *   `SUM` over an all-null column answers null. That null was being turned into a verified zero,
 *   while the cycle-1 dashboard reported the same data as `valuation_not_available`.
 * - Every money metric on the invoice header reads an `amount_*_signed` column, which Odoo writes
 *   in the company's own currency, while the source declared the document's currency. A dinar
 *   figure on a dirham company's invoice was converted at the dinar's own rate, which is no rate.
 *
 * The fixture is two companies — Kuwaiti, reporting in KWD, and Emirati, whose own books are in
 * AED — and a shelf of stock whose valuation Odoo did not give us.
 */
final class InventoryValuationQueryTest extends TestCase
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
            'odoo_id' => 9701,
            'company_id' => null,
            'name' => 'Nitrile gloves',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '1.000',
            'standard_price' => '0.500',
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

    // ── A balance has no earlier period ──────────────────────────────────────────────

    #[Test]
    public function a_comparison_of_a_balance_the_mirror_has_no_history_for_is_refused(): void
    {
        $this->stock(quantity: '30', value: null);

        try {
            app(ComparisonEngine::class)->run(
                $this->question(['stock_quantity']),
                $this->context(),
                ComparisonMode::LAST_YEAR,
            );

            self::fail('A snapshot compared against last year answers from this year\'s rows twice.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame('compare', $e->field);
            self::assertSame(422, $e->status);
            self::assertStringContainsString('stock as it stands now, not a flow', $e->getMessage());
            self::assertStringContainsString('what the balance was on a past date', $e->getMessage());
        }
    }

    #[Test]
    public function the_valuation_of_that_balance_is_refused_the_same_way(): void
    {
        $this->stock(quantity: '30', value: '450.000');

        $this->expectException(InvalidAnalyticsQuery::class);
        $this->expectExceptionMessage("'Inventory value' is stock as it stands now, not a flow.");

        app(ComparisonEngine::class)->run(
            $this->question(['inventory_value']),
            $this->context(),
            ComparisonMode::PREVIOUS,
        );
    }

    #[Test]
    public function a_flow_is_still_compared_as_it_always_was(): void
    {
        // June: 100.000 KWD invoiced. May: nothing. The guard must refuse snapshots and only
        // snapshots — a comparison of a period figure is the whole point of the engine.
        $this->invoice($this->kuwait, 9801, '2026-06-10', 'KWD', 'KWD', '100.000');

        $answer = app(ComparisonEngine::class)->run(
            $this->question(['invoiced_total']),
            $this->context(),
            ComparisonMode::PREVIOUS,
        );

        self::assertSame('100.000', $answer['current']->totals['invoiced_total']->money()->toResponseString());
        self::assertSame('0.000', $answer['comparison']->totals['invoiced_total']->money()->toResponseString());
    }

    #[Test]
    public function the_statistics_panel_refuses_the_comparison_rather_than_offering_it(): void
    {
        $this->stock(quantity: '30', value: '450.000');

        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/statistics/panels/stock_by_warehouse?'.http_build_query([
            'range' => 'custom',
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'compare' => ComparisonMode::LAST_YEAR,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_query')
            ->assertJsonStructure(['errors' => ['compare']]);
    }

    // ── A null measure is not a zero ─────────────────────────────────────────────────

    #[Test]
    public function stock_whose_valuation_odoo_never_exposed_is_unavailable_and_not_zero(): void
    {
        // Two shelves of real stock. Odoo gave the integration user no valuation for either.
        $this->stock(quantity: '30', value: null);
        $this->stock(quantity: '12', value: null);

        $result = $this->ask(['stock_quantity', 'inventory_value']);

        $value = $result->totals['inventory_value'];

        self::assertFalse(
            $value->isAvailable(),
            'A sum over rows that exist and carry no figure is not a figure of nothing.',
        );
        self::assertSame('valuation_not_available', $value->reason, 'The same word the dashboard uses for the same gap.');
        self::assertNull($value->decimal());
        self::assertSame(2, $value->meta['unvalued_rows'] ?? null);

        // The quantity beside it was measured, and must still be reported.
        self::assertTrue($result->totals['stock_quantity']->isAvailable());
        self::assertSame('42', (string) $result->totals['stock_quantity']->value);
    }

    #[Test]
    public function the_assistant_is_handed_the_same_refusal_and_not_a_state_of_ok(): void
    {
        $this->stock(quantity: '30', value: null);
        $this->stock(quantity: '12', value: null);

        $payload = $this->ask(['inventory_value'])->totals['inventory_value']->jsonSerialize();

        self::assertSame('unavailable', $payload['state']);
        self::assertNull($payload['value']);
        self::assertSame('valuation_not_available', $payload['reason']);
        self::assertSame('Stock valuation is not recorded in your Odoo database. None of the 2 stock records in scope carries a value.', $payload['detail']);
    }

    #[Test]
    public function no_stock_at_all_is_a_true_zero_rather_than_a_refusal(): void
    {
        // Nothing on the shelves. Stock worth nothing is a figure, and the engine must still
        // give it — the two cases that both reach the engine as a null SUM are not the same.
        $this->wasRead($this->connectionId, 'quants');

        $result = $this->ask(['inventory_value']);

        $value = $result->totals['inventory_value'];

        self::assertTrue($value->isAvailable(), 'An empty warehouse really is worth nothing.');
        self::assertSame('0.000', $value->money()->toResponseString());
    }

    #[Test]
    public function a_part_valued_shelf_is_an_estimate_that_names_how_much_it_covers(): void
    {
        $this->stock(quantity: '30', value: '450.000');
        $this->stock(quantity: '12', value: null);

        $value = $this->ask(['inventory_value'])->totals['inventory_value'];

        self::assertSame(Metric::ESTIMATED, $value->state);
        self::assertSame('450.000', $value->money()->toResponseString());
        self::assertSame(50, $value->meta['valuation_coverage_percent'] ?? null);
        self::assertStringContainsString('excluded rather than valued at nothing', (string) $value->basis);
    }

    #[Test]
    public function a_flow_over_a_period_with_no_records_is_still_zero(): void
    {
        // The distinction the engine now draws must not swallow the honest zero. Nothing was
        // invoiced in June; that is activity of none, not a figure the platform cannot produce.
        $this->wasRead($this->connectionId, 'invoices');

        $result = $this->ask(['invoiced_total', 'invoice_count']);

        self::assertTrue($result->totals['invoiced_total']->isAvailable());
        self::assertSame('0.000', $result->totals['invoiced_total']->money()->toResponseString());
        self::assertSame(0, $result->totals['invoice_count']->value);
    }

    // ── The currency the signed columns are actually in ──────────────────────────────

    #[Test]
    public function an_invoice_total_is_read_in_the_company_s_own_currency_not_the_document_s(): void
    {
        $this->rate('AED', '12.25');

        // The Emirati company raises an invoice priced in dinars. Odoo writes the *_signed
        // columns in the company's own currency, so 1,225.00 of them are dirhams, which is
        // 100.000 KWD at 12.25. Read under the document's code the engine saw 1,225 dinars
        // already in the reporting currency and reported twelve times the true figure.
        $this->invoice($this->emirates, 9901, '2026-06-03', document: 'KWD', company: 'AED', signed: '1225.00');

        $result = $this->ask(['invoiced_total'], [$this->emirates]);

        self::assertTrue($result->totals['invoiced_total']->isAvailable());
        self::assertSame('100.000', $result->totals['invoiced_total']->money()->toResponseString());
        self::assertSame(['AED'], $result->totals['invoiced_total']->meta['currencies'] ?? null);
    }

    #[Test]
    public function the_outstanding_balance_of_the_same_document_converts_the_same_way(): void
    {
        $this->rate('AED', '12.25');

        $this->invoice(
            $this->emirates,
            9902,
            '2026-06-03',
            document: 'KWD',
            company: 'AED',
            signed: '1225.00',
            residual: '612.50',
        );

        $result = $this->ask(['outstanding_balance'], [$this->emirates]);

        self::assertSame('50.000', $result->totals['outstanding_balance']->money()->toResponseString());
    }

    #[Test]
    public function an_amount_whose_currency_nobody_recorded_is_not_assumed_to_need_no_rate(): void
    {
        // Odoo gave us a valuation and no currency for it. Adding it as though it were already
        // in the reporting currency is an exchange rate of 1.0 asserted on no evidence.
        $this->stock(quantity: '30', value: '450.000', currency: null);

        $value = $this->ask(['inventory_value'])->totals['inventory_value'];

        self::assertFalse($value->isAvailable());
        self::assertSame('missing_exchange_rate', $value->reason);
    }

    // ── plumbing ─────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<int>|null  $companies
     */
    private function ask(array $metrics, ?array $companies = null): QueryResult
    {
        return $this->engine->run($this->question($metrics), $this->context($companies));
    }

    /** @param list<string> $metrics */
    private function question(array $metrics): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(['metrics' => $metrics, 'limit' => 50], $this->user, $this->range());
    }

    /** @param list<int>|null $companies */
    private function context(?array $companies = null): MetricContext
    {
        $companies ??= [$this->kuwait, $this->emirates];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, $companies),
            $this->range(),
            'KWD',
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function stock(string $quantity, ?string $value, ?string $currency = 'KWD'): void
    {
        static $odooId = 94000;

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
            'currency_code' => $currency,
            'inventory_date' => '2026-06-03 08:00:00',
            'synced_at' => now(),
        ]);
    }

    private function invoice(
        int $companyId,
        int $odooId,
        string $date,
        string $document,
        string $company,
        string $signed,
        string $residual = '0',
    ): void {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'INV-'.$odooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 9000,
            'commercial_partner_odoo_id' => 9000,
            'partner_name' => 'Cedar Clinic',
            'invoice_date' => $date,
            'date' => $date,
            'currency_code' => $document,
            'company_currency_code' => $company,
            'amount_untaxed' => $signed,
            'amount_tax' => '0',
            'amount_total' => $signed,
            'amount_residual' => $residual,
            'amount_untaxed_signed' => $signed,
            'amount_total_signed' => $signed,
            'amount_residual_signed' => $residual,
            'synced_at' => now(),
        ]);
    }

    /**
     * Odoo keeps rates relative to each company's own functional currency, so both directions
     * are seeded: the Emirati company converts its dirhams to dinars through its own base.
     */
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

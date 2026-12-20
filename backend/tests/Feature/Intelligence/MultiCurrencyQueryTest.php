<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\CurrencyRate;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two companies, two currencies, one reported figure.
 *
 * The Kuwaiti company sells 100.000 KWD on 3 June. The Emirati company sells 1,000.00 AED on the
 * same day, at a rate of 12.25 AED to the dinar, which is 81.633 KWD to three places. Combined, the
 * owner should see 181.633 KWD — and should see nothing at all if the rate for that day is missing,
 * because a total that quietly drops one company's trade is worse than no total.
 *
 *   100.000 KWD
 * + 1000.00 AED ÷ 12.25 = 81.63265…  →  81.633 KWD at the dinar's three places
 * = 181.633 KWD
 */
final class MultiCurrencyQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $kuwait;

    private int $emirates;

    private int $connectionId;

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
            'odoo_id' => 701,
            'company_id' => null,
            'name' => 'Shared Product',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '1.000',
            'standard_price' => '0.500',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $this->sell($this->kuwait, 7101, 'KWD', '100.000', $product);
        $this->sell($this->emirates, 7102, 'AED', '1000.00', $product);

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function two_currencies_are_converted_before_they_are_added(): void
    {
        $this->rate('AED', '12.25');

        $result = $this->ask(['revenue']);

        self::assertTrue($result->totals['revenue']->isAvailable());
        self::assertSame('181.633', $result->totals['revenue']->money()->toResponseString());
        self::assertSame('KWD', $result->totals['revenue']->money()->currency);
    }

    #[Test]
    public function each_company_keeps_its_own_trade_in_the_reporting_currency(): void
    {
        $this->rate('AED', '12.25');

        $result = $this->ask(['revenue'], dimensions: ['company']);

        $byCompany = [];

        foreach ($result->rows as $row) {
            $byCompany[(int) $row->keys['company']] = $row->metrics['revenue']->money()->toResponseString();
        }

        self::assertSame('100.000', $byCompany[$this->kuwait]);
        self::assertSame('81.633', $byCompany[$this->emirates], '1,000.00 AED at 12.25 to the dinar.');
    }

    #[Test]
    public function a_missing_rate_makes_the_total_unavailable_rather_than_short(): void
    {
        // No rate is recorded at all.
        $result = $this->ask(['revenue']);

        self::assertFalse(
            $result->totals['revenue']->isAvailable(),
            'A total that silently omits the unconvertible company is a wrong number wearing the costume of a right one.',
        );
        self::assertSame('missing_exchange_rate', $result->totals['revenue']->reason);
    }

    #[Test]
    public function the_company_whose_currency_needs_no_rate_still_reports(): void
    {
        $result = $this->ask(['revenue'], dimensions: ['company']);

        $byCompany = [];

        foreach ($result->rows as $row) {
            $byCompany[(int) $row->keys['company']] = $row->metrics['revenue'];
        }

        self::assertTrue($byCompany[$this->kuwait]->isAvailable());
        self::assertSame('100.000', $byCompany[$this->kuwait]->money()->toResponseString());
        self::assertFalse($byCompany[$this->emirates]->isAvailable());
        self::assertSame('missing_exchange_rate', $byCompany[$this->emirates]->reason);
    }

    #[Test]
    public function reporting_in_the_other_currency_converts_the_other_way(): void
    {
        $this->rate('AED', '12.25');

        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue']], $this->user, $this->range()),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
                $this->range(),
                'AED',
            ),
        );

        // 100.000 KWD × 12.25 = 1,225.00 AED, plus the 1,000.00 already in dirhams.
        self::assertSame('2225.00', $result->totals['revenue']->money()->toResponseString());
        self::assertSame(2, $result->meta['currency_decimals'], 'The dirham has two places, the dinar three.');
    }

    #[Test]
    public function a_single_currency_scope_still_reports_without_any_rate(): void
    {
        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue'], 'grain' => Grain::DAY, 'limit' => 40], $this->user, $this->range()),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait]),
                $this->range(),
                'KWD',
            ),
        );

        self::assertSame('100.000', $result->totals['revenue']->money()->toResponseString());
    }

    // ------------------------------------------------------------------ helpers

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function ask(array $metrics, array $dimensions = []): QueryResult
    {
        return $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => $metrics,
                'dimensions' => $dimensions,
            ], $this->user, $this->range()),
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

    /**
     * Odoo keeps rates relative to each company's own functional currency, so a two-company,
     * two-currency business has two rate tables: the dirham against the dinar for the Kuwaiti
     * company, and the dinar against the dirham for the Emirati one. Both are seeded, because the
     * engine converts each company's amounts through that company's own base.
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
            'rate_date' => '2026-06-03',
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }

    #[Test]
    public function conversion_uses_each_company_s_own_base_currency(): void
    {
        // Only the Emirati company's table is seeded. The Kuwaiti company's dinars need no rate to be
        // reported in dinars, so the figure must still come out whole — which it only can if the
        // engine knows which company each amount belongs to.
        $this->rateRow('KWD', 'AED', '0.081632653061');

        $result = $this->ask(['revenue']);

        self::assertTrue($result->totals['revenue']->isAvailable());
        self::assertSame('181.633', $result->totals['revenue']->money()->toResponseString());
    }

    private function sell(int $companyId, int $odooId, string $currency, string $amount, Product $product): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500 + $companyId,
            'commercial_partner_odoo_id' => 500 + $companyId,
            'partner_name' => 'Customer '.$companyId,
            'date_order' => '2026-06-03 10:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'full',
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => $amount,
            'amount_tax' => '0',
            'amount_total' => $amount,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '0',
            'price_unit' => $amount,
            'discount' => '0',
            'price_subtotal' => $amount,
            'price_total' => $amount,
            'price_tax' => '0',
            'purchase_price' => null,
            'currency_code' => $currency,
            'sequence' => 10,
            'order_date' => CarbonImmutable::parse('2026-06-03 10:00:00'),
            'synced_at' => now(),
        ]);
    }
}

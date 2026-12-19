<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which spread the deviation score was divided by, on the card that prints it.
 *
 * The scan is a modified Z-score on the median absolute deviation — except where more than half
 * the buckets are identical, which makes that deviation zero and sends it to a mean absolute
 * deviation instead. With exactly one of n buckets differing by g, that mean is g/n, so the score
 * is the consistency constant times n: 9.57 at twelve buckets, whatever g is. A one per cent
 * flicker and a tripling therefore published the same 9.57, beside a stated threshold of 3.5 and
 * a method sentence naming the median deviation — a statistic presented as a discriminator that
 * could not discriminate, under a sentence describing an arithmetic that had not been done.
 *
 * So the card now says which spread was used, withholds the score where it means nothing, and
 * publishes the gap as a share of the typical figure in its place.
 */
final class AnomalySpreadBasisTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $alpha;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-911',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $this->synced();
    }

    #[Test]
    public function the_card_names_the_mean_deviation_when_that_is_what_was_used(): void
    {
        // Ten identical days and one at nine times the rest: more than half identical, so the
        // median deviation is nothing and the fallback branch produced the finding.
        foreach (range(1, 10) as $day) {
            $this->order(sprintf('2026-06-%02d', $day), '100.000');
        }

        $this->order('2026-06-11', '900.000');

        $insight = $this->anomaly('2026-06-01', '2026-06-11');

        self::assertSame('2026-06-11', $insight->figures['bucket']);
        self::assertSame(Insight::UP, $insight->direction);

        // The sentence names the spread that was actually divided by, in both languages.
        self::assertStringContainsString('the mean absolute deviation', $insight->method['en']);
        self::assertStringNotContainsString('the median absolute deviation', $insight->method['en']);
        self::assertStringContainsString('الانحراف المطلق المتوسط', $insight->method['ar']);
        self::assertStringContainsString('More than half the periods are identical', $insight->method['en']);

        // And the score is withheld, because here it follows the number of buckets and not the
        // gap. What stands in its place is a figure a reader can compare: 800 on a typical 100.
        self::assertNull($insight->figures['score']);
        self::assertSame('800.00', $insight->figures['gap_share_percent']);
        self::assertSame('the mean absolute deviation', $insight->figures['spread_basis']);
    }

    #[Test]
    public function the_card_names_the_median_deviation_and_prints_the_score_where_it_discriminates(): void
    {
        // A genuinely variable fortnight: no value is repeated enough to make the median
        // deviation zero, so the score is the statistic it is published as.
        foreach ([80, 120, 90, 130, 85, 125, 95, 88, 122, 92] as $index => $value) {
            $this->order(sprintf('2026-06-%02d', $index + 1), $value.'.000');
        }

        $this->order('2026-06-11', '900.000');

        $insight = $this->anomaly('2026-06-01', '2026-06-11');

        self::assertStringContainsString('the median absolute deviation', $insight->method['en']);
        self::assertStringContainsString('الانحراف المطلق الوسيط', $insight->method['ar']);
        self::assertStringNotContainsString('More than half the periods are identical', $insight->method['en']);
        self::assertNotNull($insight->figures['score']);
        self::assertSame('the median absolute deviation', $insight->figures['spread_basis']);
    }

    private function anomaly(string $start, string $end): Insight
    {
        $user = $this->owner();
        $found = app(InsightEngine::class)->detect($this->context($user, $start, $end), $user);

        foreach ($found['insights'] as $insight) {
            if ($insight->kind === 'anomalous_period') {
                return $insight;
            }
        }

        self::fail('No anomalous_period insight. Unavailable: '.implode(', ', array_keys($found['unavailable'])));
    }

    private function owner(): User
    {
        return $this->userWithEverything([$this->alpha->id]);
    }

    private function context(User $user, string $start, string $end): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($user),
            DateRange::of($start, $end),
            'KWD',
            false,
        );
    }

    private function order(string $date, string $net): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $this->alpha->id,
            'name' => 'SO/'.(7000 + $n),
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => 'Gulf Trading',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->alpha->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '3.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function synced(string $when = '-10 minutes'): void
    {
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => $this->alpha->id, 'step_key' => 'sale.order'],
            ['model' => 'sale.order', 'last_success_at' => now()->modify($when)],
        );
    }
}

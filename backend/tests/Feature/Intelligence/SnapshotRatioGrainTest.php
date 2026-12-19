<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\InventoryBalance;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A balance cannot be plotted over time, and neither can a ratio that is standing on one.
 *
 * The time-grain guard tested the aggregation of the metrics that were ASKED FOR, so a RATIO —
 * which is a class of its own and allows a time axis, correctly, because a rate per month is a
 * meaningful thing — sailed through while the snapshot it divides by did not. `QueryEngine` nulls
 * the grain for a snapshot source, so the stock row came back with no bucket and never merged with
 * the bucketed sales rows; `complete()` then filled the gap with `zeroFor()`, which answers a money
 * measure with a hard nought; and `ratio()` divided that fabricated nought by a real 300.000 of
 * costed sales and published 0.00 as a figure — not estimated, not unavailable.
 *
 * An owner reading a monthly chart of days of stock cover saw a flat 0.00 beside 200.000 of stock
 * sitting in the warehouse. Zero days of cover is the figure that triggers an emergency reorder.
 * Where the sides are reversed — `inventory_turnover`, whose denominator is the snapshot — the
 * division by nought was caught and the month was labelled "No activity in either period", in a
 * month in which goods were sold.
 *
 * The protection was already in the file, eleven lines above the guard that needed it:
 * `AnalyticsQuery` walks `componentsOf()` recursively to check that the reader may open every
 * component of a ratio, and `MetricDefinition::componentIds()` exists for the purpose. The grain
 * guard now walks the same list. It tests `FactSource::isSnapshot()` rather than the aggregation,
 * which also closes `subscribed_customers` — NON_ADDITIVE over the same snapshot source, accepted
 * on a time axis on its own account.
 *
 * Fixture, June and July 2026, one company, everything in KWD:
 *
 *   200.000 of stock on the shelf, 300.000 of cost of sales in June and 300.000 in July.
 *   Ungrouped over both months: cover = 200 × 61 / 600 = 20.33 days, turns = 600 / 200 = 3.00.
 */
final class SnapshotRatioGrainTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $unit = $this->unit();
        $brand = ProductBrand::query()->create([
            'name' => 'Medline', 'name_ar' => 'ميدلاين', 'slug' => 'medline',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $product = $this->product($brand, $unit);

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 2000, 'company_id' => $this->companyId,
            'name' => 'Al Rayan Trading', 'display_name' => 'Al Rayan Trading', 'is_company' => true,
            'is_customer' => true, 'is_supplier' => false, 'active' => true,
        ]);

        // 30 units sold at a cost of 10.000 in each of the two months.
        $this->line($this->order('SO/2026/0001', '2026-06-10'), $product, '30', '10.000');
        $this->line($this->order('SO/2026/0002', '2026-07-10'), $product, '30', '10.000');

        $this->quant($product, '20', '200.000');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    /**
     * The headline case: days of cover, by month.
     *
     * The refusal names the COMPONENT, because naming the ratio would tell the reader that days of
     * cover cannot be plotted over time, which is not the reason — a rate per month is a perfectly
     * good thing to draw. What cannot be drawn is the stock figure underneath it.
     */
    #[Test]
    public function days_of_cover_cannot_be_asked_by_month(): void
    {
        $refusal = $this->refusalFor(['stock_cover_days'], Grain::MONTH);

        self::assertSame('grain', $refusal->field);
        self::assertStringContainsString('Inventory value', $refusal->getMessage());
        self::assertStringContainsString('balance, not a flow', $refusal->getMessage());
    }

    /**
     * The same for every other derived figure standing on a snapshot, and for the snapshot
     * metrics the aggregation test missed.
     *
     * Enumerated over the whole registry rather than listed by hand, so a metric added later over
     * a snapshot source cannot quietly reopen the hole. `revenue_per_subscribed_customer` stands
     * on `recurring_revenue`, and `subscribed_customers` is NON_ADDITIVE over the subscription
     * snapshot and was accepted on its own account.
     */
    #[Test]
    public function every_metric_standing_on_a_snapshot_is_refused_a_time_axis(): void
    {
        $checked = 0;

        foreach (MetricRegistry::all() as $definition) {
            $parts = [$definition->id, ...$this->componentsOf($definition->id)];

            $snapshot = array_filter(
                $parts,
                static fn (string $id): bool => FactSource::isSnapshot(MetricRegistry::get($id)->source),
            );

            if ($snapshot === []) {
                continue;
            }

            $checked++;

            $refusal = $this->refusalFor([$definition->id], Grain::MONTH);
            self::assertSame('grain', $refusal->field, $definition->id);
            self::assertStringContainsString('balance, not a flow', $refusal->getMessage(), $definition->id);
        }

        // The three derived figures the blast radius named, the two snapshot measures themselves
        // and their companions. If this count collapses the enumeration above has stopped
        // enumerating.
        self::assertGreaterThanOrEqual(6, $checked, 'the registry stopped holding snapshot metrics');

        foreach (['inventory_turnover', 'stock_cover_days', 'revenue_per_subscribed_customer', 'subscribed_customers'] as $id) {
            self::assertContains($id, array_map(
                static fn ($d): string => $d->id,
                array_filter(MetricRegistry::all(), fn ($d): bool => $this->standsOnASnapshot($d->id)),
            ), $id);
        }
    }

    /**
     * And the figures themselves are untouched, which is the other half of the fix.
     *
     * A guard that refused the ungrouped question too would have closed the hole by removing the
     * feature. These are the hand-checked figures: 200 of stock, 600 of cost over the 61 days of
     * June and July.
     */
    #[Test]
    public function the_ungrouped_figures_are_unchanged(): void
    {
        $result = $this->ask(['cost_of_sales', 'inventory_value', 'stock_cover_days', 'inventory_turnover']);

        self::assertSame('600.000', $result->totals['cost_of_sales']->money()?->toResponseString());
        self::assertSame('200.000', $result->totals['inventory_value']->money()?->toResponseString());
        self::assertSame('20.33', (string) $result->totals['stock_cover_days']->value);
        self::assertSame('3.00', (string) $result->totals['inventory_turnover']->value);
    }

    /**
     * A flow over the same months still draws, so the guard has not been made too wide.
     */
    #[Test]
    public function a_flow_is_still_welcome_on_a_time_axis(): void
    {
        $result = $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => ['cost_of_sales', 'revenue'],
                'grain' => Grain::MONTH,
                'tax' => TaxPresentation::EXCLUDING,
            ], $this->user, $this->range()),
            $this->context(),
        );

        $rows = is_array($result->rows) ? $result->rows : iterator_to_array($result->rows);

        self::assertCount(2, $rows);

        foreach ($rows as $row) {
            self::assertSame('300.000', $row->metrics['cost_of_sales']->money()?->toResponseString());
        }
    }

    /**
     * Missing data is still not a zero, and a true absence is still not a refusal.
     *
     * `zeroFor()` is what filled the hole with a nought, and the refuter's prescription was to have
     * it answer `unavailable` for any nullable money measure. Measured, that is the wrong change:
     * `moneyFromRecord`'s own docblock settles the empty case the other way — "no quants at all is
     * an empty warehouse, which really is worth nothing" — and `zeroFor` is also what answers a
     * GROUP that genuinely holds no rows. A product with sales and no stock has stock worth
     * nothing, and turning that into "not available" would trade one wrong answer for another.
     *
     * With the grain guard above in place there is no longer a path by which a snapshot's absence
     * reaches `zeroFor` at all, so the nought it returns is only ever a real one. This case pins
     * both halves: the group with no quants reads zero, and the group whose quants Odoo never
     * valued reads unavailable.
     */
    #[Test]
    public function a_group_with_no_stock_is_worth_nothing_and_a_group_odoo_never_valued_is_not(): void
    {
        $unvalued = $this->product(
            ProductBrand::query()->first()->id,
            UnitOfMeasure::query()->first(),
            odooId: 903,
            name: 'Unvalued dressing',
        );
        $this->line($this->order('SO/2026/0003', '2026-06-12'), $unvalued, '5', '10.000');
        $this->quant($unvalued, '7', null);

        // A third product that sold and has no quant at all.
        $none = $this->product(
            ProductBrand::query()->first()->id,
            UnitOfMeasure::query()->first(),
            odooId: 904,
            name: 'Sold out gauze',
        );
        $this->line($this->order('SO/2026/0004', '2026-06-13'), $none, '3', '10.000');

        $result = $this->ask(['cost_of_sales', 'inventory_value'], dimensions: ['product']);
        $rows = is_array($result->rows) ? $result->rows : iterator_to_array($result->rows);

        $byName = [];

        foreach ($rows as $row) {
            $byName[(string) $row->labels['product']] = $row->metrics['inventory_value'];
        }

        self::assertArrayHasKey('Sold out gauze', $byName);
        self::assertTrue($byName['Sold out gauze']->isAvailable(), 'an empty shelf is worth nothing');
        self::assertSame('0.000', $byName['Sold out gauze']->money()?->toResponseString());

        self::assertArrayHasKey('Unvalued dressing', $byName);
        self::assertFalse(
            $byName['Unvalued dressing']->isAvailable(),
            'stock Odoo never valued is not stock worth nothing',
        );
    }

    // ── Fixtures ───────────────────────────────────────────────────────────────────────

    /** @return list<string> */
    private function componentsOf(string $id): array
    {
        $out = [];

        foreach (MetricRegistry::get($id)->componentIds() as $component) {
            $out = [...$out, $component, ...$this->componentsOf($component)];
        }

        return array_values(array_unique($out));
    }

    private function standsOnASnapshot(string $id): bool
    {
        foreach ([$id, ...$this->componentsOf($id)] as $part) {
            if (FactSource::isSnapshot(MetricRegistry::get($part)->source)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $metrics */
    private function refusalFor(array $metrics, string $grain): InvalidAnalyticsQuery
    {
        try {
            AnalyticsQuery::fromArray([
                'metrics' => $metrics,
                'grain' => $grain,
                'tax' => TaxPresentation::EXCLUDING,
            ], $this->user, $this->range());
        } catch (InvalidAnalyticsQuery $refused) {
            return $refused;
        }

        self::fail(implode(', ', $metrics).' was accepted on a '.$grain.' axis.');
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = []): QueryResult
    {
        return $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => $metrics,
                'dimensions' => $dimensions,
                'limit' => 20,
                'tax' => TaxPresentation::EXCLUDING,
            ], $this->user, $this->range()),
            $this->context(),
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-07-31');
    }

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            $this->range(),
            'KWD',
        );
    }

    private function unit(): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 1, 'name' => 'Boxes',
            'category_odoo_id' => 1, 'category_name' => 'Boxes', 'factor' => '1', 'factor_inv' => '1',
            'rounding' => '0.010000', 'uom_type' => 'reference', 'reference_name' => 'Boxes',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function product(
        int $brandId,
        UnitOfMeasure $uom,
        int $odooId = 901,
        string $name = 'Syringe 5ml',
    ): Product {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => $name, 'product_brand_id' => $brandId,
            'uom_id' => $uom->id, 'uom_odoo_id' => $uom->odoo_id, 'uom_name' => $uom->name,
            'list_price' => '20.000', 'standard_price' => '10.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function order(string $number, string $date): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => crc32($number),
            'company_id' => $this->companyId, 'name' => $number,
            'partner_odoo_id' => 2000, 'commercial_partner_odoo_id' => 2000,
            'partner_name' => 'Al Rayan Trading', 'date_order' => $date.' 09:00:00',
            'state' => 'sale', 'invoice_status' => 'to invoice', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0', 'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $qty, ?string $cost): void
    {
        static $odooId = 60000;

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'product_brand_id' => $product->product_brand_id,
            'name' => $product->name, 'uom_id' => $product->uom_id, 'uom_odoo_id' => $product->uom_odoo_id,
            'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
            'price_unit' => '15.000', 'discount' => '0', 'price_subtotal' => '450.000',
            'price_total' => '450.000', 'price_tax' => '0', 'purchase_price' => $cost,
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function quant(Product $product, string $quantity, ?string $value): void
    {
        static $odooId = 80000;

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => ++$odooId,
            'company_id' => $this->companyId, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'location_odoo_id' => 55,
            'location_usage' => 'internal', 'quantity' => $quantity, 'reserved_quantity' => '0',
            'available_quantity' => $quantity, 'value' => $value, 'currency_code' => 'KWD',
            'inventory_date' => now(), 'synced_at' => now(),
        ]);
    }
}

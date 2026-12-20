<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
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
 * V3 §16's last two figures: inventory turnover and stock coverage.
 *
 * Both span a period and a snapshot — what went out over the month against what is on the shelf
 * now — and the engine already merges rows from several sources by their dimension keys before it
 * recomputes the derived figures, so neither needs new SQL. What they do need is honesty about the
 * denominator: the accounting ratio divides by AVERAGE stock over the period, and this mirror
 * holds one current snapshot of stock with no history of it. The figures therefore measure against
 * closing stock and say so in their own names.
 *
 * Stock coverage is the one figure in the registry whose arithmetic needs the length of the
 * reporting period, which is what `MetricDefinition::SCALE_DAYS` is for.
 *
 * June 2026, one company, everything in KWD so nothing is converted:
 *
 *   Syringes   120 sold @ cost 10.000   = 1,200.000 cost of sales   200.000 on the shelf
 *   Gloves      30 sold @ cost 10.000   =   300.000 cost of sales   300.000 on the shelf
 *
 *   Cost of sales   1,500.000      Stock value   500.000      Days in June   30
 *   Turns           1,500 / 500                             = 3.00
 *   Days of cover   500 × 30 / 1,500                        = 10.00
 */
final class InventoryTurnoverQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private Product $syringe;

    private Product $glove;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $box = $this->unit(1, 'Boxes');
        $brand = ProductBrand::query()->create(['name' => 'Medline', 'name_ar' => 'ميدلاين', 'slug' => 'medline', 'is_active' => true, 'sort_order' => 1])->id;

        $this->syringe = $this->product(901, 'Syringe 5ml', $brand, $box);
        $this->glove = $this->product(902, 'Examination gloves', $brand, $box);

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 2000, 'company_id' => $this->companyId,
            'name' => 'Al Rayan Trading', 'display_name' => 'Al Rayan Trading', 'is_company' => true,
            'is_customer' => true, 'is_supplier' => false, 'active' => true,
        ]);

        $order = $this->order('SO/2026/0001', '2026-06-10');
        $this->line($order, $this->syringe, qty: '120', net: '1800.000', cost: '10.000');
        $this->line($order, $this->glove, qty: '30', net: '450.000', cost: '10.000');

        $this->quant($this->syringe, '20', '200.000');
        $this->quant($this->glove, '30', '300.000');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The figures ────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_two_figures_are_the_ones_worked_out_by_hand(): void
    {
        $result = $this->ask(['cost_of_sales', 'inventory_value', 'inventory_turnover', 'stock_cover_days']);

        self::assertSame('1500.000', $result->totals['cost_of_sales']->money()?->toResponseString());
        self::assertSame('500.000', $result->totals['inventory_value']->money()?->toResponseString());
        self::assertSame('3.00', $this->plain($result->totals['inventory_turnover']));
        self::assertSame('10.00', $this->plain($result->totals['stock_cover_days']));
    }

    /** The one figure whose arithmetic depends on how long the period is. */
    #[Test]
    public function days_of_cover_scales_with_the_length_of_the_period(): void
    {
        // The same stock and the same consumption, read over ten days instead of thirty. Ten days
        // that consumed 1,500 means the 500 on the shelf lasts a third as long.
        $june = $this->ask(['stock_cover_days', 'inventory_turnover']);
        $tenDays = $this->ask(['stock_cover_days', 'inventory_turnover'], range: DateRange::of('2026-06-05', '2026-06-14'));

        self::assertSame('10.00', $this->plain($june->totals['stock_cover_days']));
        self::assertSame('3.33', $this->plain($tenDays->totals['stock_cover_days']));

        // Turns do not: a rate over a period is already the period's own.
        self::assertSame('3.00', $this->plain($june->totals['inventory_turnover']));
        self::assertSame('3.00', $this->plain($tenDays->totals['inventory_turnover']));
    }

    /** A snapshot takes no date range; a flow does. The pair is the point of the figures. */
    #[Test]
    public function the_stock_side_is_a_snapshot_and_the_cost_side_is_not(): void
    {
        $outside = $this->ask(
            ['cost_of_sales', 'inventory_value', 'inventory_turnover', 'stock_cover_days'],
            range: DateRange::of('2026-07-01', '2026-07-31'),
        );

        self::assertSame('500.000', $outside->totals['inventory_value']->money()?->toResponseString(), 'the shelf is still full');

        // `cost_of_sales` answers a period in which nothing was sold with `no_cost_basis` rather
        // than nought, which is its own long-standing rule and not this figure's to change: there
        // were no costed lines because there were no lines. Both derived figures inherit it, which
        // is the behaviour wanted — "the stock turned over 0.00 times in July" would be a claim
        // about trading that did not happen.
        self::assertFalse($outside->totals['cost_of_sales']->isAvailable());
        self::assertSame('no_cost_basis', $outside->totals['cost_of_sales']->reason);

        foreach (['inventory_turnover', 'stock_cover_days'] as $id) {
            self::assertFalse($outside->totals[$id]->isAvailable(), $id);
            self::assertSame('no_cost_basis', $outside->totals[$id]->reason, $id);
        }
    }

    // ── What the figures refuse to say ─────────────────────────────────────────────────

    /** §58: never treat missing data as zero. Stock Odoo never valued is not stock worth nothing. */
    #[Test]
    public function stock_whose_value_odoo_never_exposed_yields_no_turnover_rather_than_an_infinite_one(): void
    {
        InventoryBalance::withoutGlobalScopes()->update(['value' => null]);

        $result = $this->ask(['inventory_value', 'inventory_turnover', 'stock_cover_days']);

        foreach (['inventory_value', 'inventory_turnover', 'stock_cover_days'] as $id) {
            self::assertFalse($result->totals[$id]->isAvailable(), "{$id} must not report a figure");
        }

        // And the reason travels from the component that could not be read, rather than being
        // replaced by a generic one at each step.
        self::assertSame(
            $result->totals['inventory_value']->reason,
            $result->totals['inventory_turnover']->reason,
        );
    }

    #[Test]
    public function a_period_whose_lines_carry_no_cost_does_not_report_turns_of_nought(): void
    {
        SalesOrderItem::withoutGlobalScopes()->update(['purchase_price' => null]);

        $result = $this->ask(['cost_of_sales', 'inventory_turnover']);

        self::assertFalse($result->totals['cost_of_sales']->isAvailable(), 'no line carries a cost');
        self::assertFalse($result->totals['inventory_turnover']->isAvailable());
    }

    /** Where only some lines carry a cost, the figure stands and says so — and so does the ratio. */
    #[Test]
    public function turnover_built_on_an_estimated_cost_is_itself_an_estimate(): void
    {
        SalesOrderItem::withoutGlobalScopes()
            ->where('product_id', $this->glove->id)
            ->update(['purchase_price' => null]);

        $result = $this->ask(['cost_of_sales', 'inventory_turnover']);

        self::assertTrue($result->totals['cost_of_sales']->isEstimated(), 'one line of two carries a cost');
        self::assertTrue($result->totals['inventory_turnover']->isEstimated());
        self::assertSame('2.40', $this->plain($result->totals['inventory_turnover']), '1,200 over 500');
    }

    // ── Reading them per product ───────────────────────────────────────────────────────

    /**
     * The two sides are separate queries, merged on the grouping they share.
     */
    #[Test]
    public function turnover_reads_per_product_from_two_sources_at_once(): void
    {
        $result = $this->ask(['inventory_turnover', 'stock_cover_days'], ['product']);

        // Syringes: 1,200 of cost against 200 on the shelf — six turns, five days of cover.
        $syringe = $this->rowFor($result, $this->syringe->id);
        self::assertSame('6.00', $this->plain($syringe->metrics['inventory_turnover']));
        self::assertSame('5.00', $this->plain($syringe->metrics['stock_cover_days']));

        // Gloves: 300 against 300 — one turn, and the shelf lasts the month.
        $glove = $this->rowFor($result, $this->glove->id);
        self::assertSame('1.00', $this->plain($glove->metrics['inventory_turnover']));
        self::assertSame('30.00', $this->plain($glove->metrics['stock_cover_days']));
    }

    /** A ratio is recomputed at every level and never averaged across the rows above. */
    #[Test]
    public function the_total_is_not_the_average_of_the_products(): void
    {
        $result = $this->ask(['inventory_turnover'], ['product']);

        // The two products turn 6.00 and 1.00; their average is 3.50. The answer is 1,500 of cost
        // over 500 of stock.
        self::assertSame('3.00', $this->plain($result->totals['inventory_turnover']));
    }

    #[Test]
    public function stock_held_but_never_sold_reports_no_turns_rather_than_none_at_all(): void
    {
        $dressing = $this->product(903, 'Dressing pack', $this->syringe->product_brand_id, $this->unit(2, 'Packs'));
        $this->quant($dressing, '40', '400.000');

        $result = $this->ask(['inventory_value', 'cost_of_sales', 'inventory_turnover'], ['product']);

        $row = $this->rowFor($result, $dressing->id);
        self::assertSame('400.000', $row->metrics['inventory_value']->money()?->toResponseString());
        self::assertSame('0.000', $row->metrics['cost_of_sales']->money()?->toResponseString(), 'none of it was sold');
        self::assertSame('0.00', $this->plain($row->metrics['inventory_turnover']), 'stock that never moved turned nought times');
    }

    // ── Permissions ────────────────────────────────────────────────────────────────────

    /**
     * These are the first figures in the registry built from two different permissions, and
     * `permitted()` is what the interface reads to decide what to offer.
     */
    #[Test]
    public function a_reader_who_may_value_stock_but_not_see_cost_is_not_offered_turnover(): void
    {
        $valuer = $this->userWith([Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION], [$this->companyId]);

        $offered = array_keys(MetricRegistry::permitted($valuer));
        self::assertContains('inventory_value', $offered);
        self::assertNotContains('inventory_turnover', $offered);
        self::assertNotContains('stock_cover_days', $offered);

        // And asking anyway is refused by name, rather than answered with a figure built from
        // something the reader may not see.
        $this->expectException(InvalidAnalyticsQuery::class);
        $this->expectExceptionMessage("computed from 'cost_of_sales'");

        AnalyticsQuery::fromArray(
            ['metrics' => ['inventory_turnover'], 'dimensions' => [], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING],
            $valuer,
            DateRange::of('2026-06-01', '2026-06-30'),
        );
    }

    #[Test]
    public function a_reader_holding_both_permissions_is_offered_both_figures(): void
    {
        $both = $this->userWith([
            Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION,
            Permissions::SALES_VIEW, Permissions::FINANCE_VIEW_PROFIT,
        ], [$this->companyId]);

        $offered = array_keys(MetricRegistry::permitted($both));

        self::assertContains('inventory_turnover', $offered);
        self::assertContains('stock_cover_days', $offered);
    }

    // ── The scale itself ───────────────────────────────────────────────────────────────

    #[Test]
    public function the_days_scale_is_used_only_where_a_period_is_actually_measured(): void
    {
        $used = 0;

        foreach (MetricRegistry::all() as $id => $metric) {
            if (($metric->ratio['scale'] ?? null) !== MetricDefinition::SCALE_DAYS) {
                continue;
            }

            $used++;
            $periods = array_filter(
                $metric->componentIds(),
                static fn (string $c): bool => ! FactSource::isSnapshot(MetricRegistry::get($c)->source),
            );

            self::assertNotSame([], $periods, "{$id} scales by the period's days and measures no period");
        }

        self::assertSame(1, $used, 'stock coverage is the only figure that needs the period length');
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = [], ?DateRange $range = null): QueryResult
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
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

    private function plain(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.' ('.($metric->reason ?? '').').');

        return (string) $metric->value;
    }

    private function rowFor(QueryResult $result, int $productId): ResultRow
    {
        foreach ($result->rows as $row) {
            if ((int) ($row->keys['product'] ?? 0) === $productId) {
                return $row;
            }
        }

        self::fail("No row for product {$productId}.");
    }

    private function unit(int $odooId, string $name): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $odooId,
            'category_name' => $name,
            'factor' => '1',
            'factor_inv' => '1',
            'rounding' => '0.010000',
            'uom_type' => 'reference',
            'reference_name' => $name,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name, int $brandId, UnitOfMeasure $uom): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'product_brand_id' => $brandId,
            'uom_id' => $uom->id,
            'uom_odoo_id' => $uom->odoo_id,
            'uom_name' => $uom->name,
            'list_price' => '20.000',
            'standard_price' => '10.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function order(string $number, string $date): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => 2000,
            'commercial_partner_odoo_id' => 2000,
            'partner_name' => 'Al Rayan Trading',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $qty, string $net, ?string $cost): void
    {
        static $odooId = 60000;

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
            'uom_id' => $product->uom_id,
            'uom_odoo_id' => $product->uom_odoo_id,
            'product_uom_qty' => $qty,
            'qty_delivered' => $qty,
            'qty_invoiced' => '0',
            'price_unit' => '15.000',
            'discount' => '0',
            'price_subtotal' => $net,
            'price_total' => $net,
            'price_tax' => '0',
            'purchase_price' => $cost,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function quant(Product $product, string $quantity, ?string $value): void
    {
        static $odooId = 80000;

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'location_odoo_id' => 55,
            'location_usage' => 'internal',
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'value' => $value,
            'currency_code' => 'KWD',
            'inventory_date' => now(),
            'synced_at' => now(),
        ]);
    }
}

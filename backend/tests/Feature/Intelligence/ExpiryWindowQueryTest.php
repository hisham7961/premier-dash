<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §16: expiration analysis, read off the stock that is actually on hand.
 *
 * `ExpiringStockDetector` has raised one alert per lot since V2, against the owner's own
 * `expiry_warning_days` rules. What the product could not do was total it: how much stock sits in
 * each expiry band, by product or by brand or by warehouse, as a figure to look at rather than a
 * stream of alerts.
 *
 * This is a dimension rather than a fact source because the stock is already per lot —
 * `inventory_balances.inventory_lot_id` — so every inventory figure becomes expiry-aware at once
 * and the value of stock about to expire is `inventory_value` grouped by the bands, with the
 * valuation honesty that figure already carries.
 *
 * The fixture holds one brand of stock, in boxes, all in internal locations:
 *
 *   Lot A   expired 10 days ago       40 boxes   → already expired
 *   Lot B   expires in 45 days        25 boxes   → within 90 days
 *   Lot C   expires in 120 days       10 boxes   → within 180 days
 *   Lot D   expires in 400 days        5 boxes   → more than 180 days
 *   Lot E   no expiry date recorded   30 boxes   → lot carries no expiry date
 *   (none)  no lot at all             12 boxes   → not tracked by lot
 *   Lot F   expired 5 days ago, in the other company's warehouse
 *
 * Every date is at least ten days from a band boundary, so the figures do not depend on which
 * side of midnight the suite happens to run.
 */
final class ExpiryWindowQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private Product $product;

    private User $user;

    private QueryEngine $engine;

    private int $odooId = 7000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $box = $this->unit(1, 'Boxes');
        $brand = ProductBrand::query()->create(['name' => 'Medline', 'name_ar' => 'ميدلاين', 'slug' => 'medline', 'is_active' => true, 'sort_order' => 1])->id;
        $this->product = $this->product(901, 'Amoxicillin 500mg', $brand, $box);

        $today = BusinessTime::today();

        $this->quant($this->lot('LOT-A', $today->subDays(10)), '40');
        $this->quant($this->lot('LOT-B', $today->addDays(45)), '25');
        $this->quant($this->lot('LOT-C', $today->addDays(120)), '10');
        $this->quant($this->lot('LOT-D', $today->addDays(400)), '5');
        $this->quant($this->lot('LOT-E', null), '30');
        $this->quant(null, '12');
        $this->quant($this->lot('LOT-F', $today->subDays(5), $this->otherCompanyId), '90', $this->otherCompanyId);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The bands ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function stock_on_hand_splits_into_the_bands_it_was_counted_into(): void
    {
        $bands = $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity');
        ksort($bands);

        self::assertSame([
            'expired' => '40',
            'later' => '5',
            'no_expiry' => '30',
            'not_tracked' => '12',
            'within_180' => '10',
            'within_90' => '25',
        ], $bands);
    }

    #[Test]
    public function the_bands_add_up_to_the_stock_on_hand(): void
    {
        $grouped = array_map(
            static fn (string $q): int => (int) $q,
            $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity'),
        );

        $total = $this->quantity($this->ask(['stock_quantity'])->totals['stock_quantity']);

        self::assertSame((int) $total, array_sum($grouped));
        self::assertSame(122, array_sum($grouped), '40 + 25 + 10 + 5 + 30 + 12');
    }

    /**
     * No date is not a date in the past.
     */
    #[Test]
    public function stock_whose_lot_carries_no_expiry_date_is_not_reported_as_expired(): void
    {
        $bands = $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity');

        self::assertSame('30', $bands['no_expiry']);
        self::assertSame('40', $bands['expired'], 'the 30 unlabelled boxes are not among them');
        self::assertSame('40', $this->quantity($this->ask(['expired_quantity'])->totals['expired_quantity']));
    }

    /**
     * A product Odoo does not track by lot is a different answer from a lot with no date on it,
     * and the two are not filed together.
     */
    #[Test]
    public function stock_not_tracked_by_lot_is_told_apart_from_a_lot_with_no_date(): void
    {
        $bands = $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity');

        self::assertSame('12', $bands['not_tracked']);
        self::assertSame('30', $bands['no_expiry']);
        self::assertArrayNotHasKey('unknown', $bands);
    }

    #[Test]
    public function each_band_reads_in_both_languages(): void
    {
        $labels = DimensionRegistry::get('expiry_window')->valueLabels;

        foreach (['expired', 'within_30', 'within_90', 'within_180', 'later', 'no_expiry', 'not_tracked'] as $band) {
            self::assertArrayHasKey($band, $labels, $band);
            self::assertNotSame('', $labels[$band]['en'] ?? '', $band);
            self::assertNotSame('', $labels[$band]['ar'] ?? '', $band);
        }

        self::assertSame('Already expired', $labels['expired']['en']);
        self::assertSame('منتهية الصلاحية', $labels['expired']['ar']);
    }

    /** The boundaries are where they are documented to be, judged from the database's own day. */
    #[Test]
    public function the_boundaries_fall_where_the_bands_say_they_do(): void
    {
        $today = BusinessTime::today();

        // One lot moved to each side of the thirty-day boundary, five days clear of it.
        InventoryLot::withoutGlobalScopes()->where('name', 'LOT-B')
            ->update(['expiration_date' => $today->addDays(25)->toDateString()]);

        self::assertSame('25', $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity')['within_30']);

        InventoryLot::withoutGlobalScopes()->where('name', 'LOT-B')
            ->update(['expiration_date' => $today->addDays(35)->toDateString()]);

        $bands = $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity');
        self::assertArrayNotHasKey('within_30', $bands);
        self::assertSame('25', $bands['within_90']);
    }

    // ── What the bands are read with ───────────────────────────────────────────────────

    /**
     * The point of making this a dimension: the money question needs no metric of its own, and
     * inherits the valuation honesty `inventory_value` already carries.
     */
    #[Test]
    public function the_value_of_expiring_stock_is_the_stock_value_grouped_by_band(): void
    {
        InventoryBalance::withoutGlobalScopes()
            ->whereIn('inventory_lot_id', InventoryLot::withoutGlobalScopes()->where('name', 'LOT-A')->pluck('id'))
            ->update(['value' => '120.000', 'currency_code' => 'KWD']);

        $result = $this->ask(['inventory_value'], ['expiry_window']);

        $expired = $this->rowFor($result, 'expired');
        self::assertSame('120.000', $expired->metrics['inventory_value']->money()?->toResponseString());
    }

    /** Odoo writes no valuation for most integration users, and a band must not read as worth nothing. */
    #[Test]
    public function a_band_whose_stock_odoo_never_valued_reports_no_figure_rather_than_nought(): void
    {
        $result = $this->ask(['inventory_value'], ['expiry_window']);

        $expired = $this->rowFor($result, 'expired');
        self::assertFalse($expired->metrics['inventory_value']->isAvailable(), 'no quant carries a value');
    }

    #[Test]
    public function expiring_stock_reads_per_product_and_per_brand(): void
    {
        $second = $this->product(902, 'Paracetamol 500mg', $this->product->product_brand_id, $this->unit(2, 'Bottles'));
        $this->quant($this->lot('LOT-G', BusinessTime::today()->subDays(20)), '7', productId: $second->id);

        // Two products, both expired, in two units. The figure says so rather than adding them.
        $byProduct = $this->ask(['expired_quantity'], ['product']);
        self::assertSame('40', $this->quantity($this->rowFor($byProduct, (string) $this->product->id, 'product')->metrics['expired_quantity']));
        self::assertSame('7', $this->quantity($this->rowFor($byProduct, (string) $second->id, 'product')->metrics['expired_quantity']));

        $total = $this->ask(['expired_quantity'])->totals['expired_quantity'];
        self::assertFalse($total->isAvailable(), 'boxes and bottles do not add up to a number');
    }

    /** The unit companions are filtered with the figure, not over the whole warehouse. */
    #[Test]
    public function the_unit_named_is_the_unit_the_expired_stock_was_measured_in(): void
    {
        // A second unit in the warehouse, none of it expired.
        $loose = $this->product(903, 'Gauze roll', $this->product->product_brand_id, $this->unit(3, 'Rolls'));
        $this->quant($this->lot('LOT-H', BusinessTime::today()->addDays(300)), '500', productId: $loose->id);

        $metric = $this->ask(['expired_quantity'])->totals['expired_quantity'];

        self::assertTrue($metric->isAvailable(), 'only boxes expired, so the figure stands');
        self::assertSame('40', $this->quantity($metric));
        self::assertSame(['Boxes'], $metric->meta['units'] ?? null, 'the rolls are not named: none of them expired');
    }

    #[Test]
    public function another_company_expired_stock_is_not_in_these_figures(): void
    {
        self::assertSame('40', $this->quantity($this->ask(['expired_quantity'])->totals['expired_quantity']));

        self::assertSame(
            1,
            InventoryBalance::withoutGlobalScopes()->where('company_id', $this->otherCompanyId)->count(),
            'the fixture must hold stock this user may not see',
        );
    }

    #[Test]
    public function a_quant_removed_from_odoo_stops_counting(): void
    {
        InventoryBalance::withoutGlobalScopes()
            ->whereIn('inventory_lot_id', InventoryLot::withoutGlobalScopes()->where('name', 'LOT-A')->pluck('id'))
            ->update(['removed_at' => CarbonImmutable::now()]);

        $bands = $this->byBand($this->ask(['stock_quantity'], ['expiry_window']), 'stock_quantity');

        self::assertArrayNotHasKey('expired', $bands);
    }

    /** Stock outside the owner's own locations is not stock: the snapshot source says so already. */
    #[Test]
    public function stock_sitting_at_a_customer_or_a_supplier_is_not_counted(): void
    {
        InventoryBalance::withoutGlobalScopes()
            ->whereIn('inventory_lot_id', InventoryLot::withoutGlobalScopes()->where('name', 'LOT-A')->pluck('id'))
            ->update(['location_usage' => 'customer']);

        self::assertSame('0', $this->quantity($this->ask(['expired_quantity'])->totals['expired_quantity']));
    }

    #[Test]
    public function the_expiry_bands_are_offered_on_the_stock_snapshot_and_nowhere_else(): void
    {
        // The other one is the stock that connected stores and warehouses tell of: goods in hand as well, with a day they expire on.
        $stock = [FactSource::INVENTORY, ToldSources::STOCK];

        foreach ($stock as $source) {
            self::assertContains('expiry_window', DimensionRegistry::forSource($source));
        }

        foreach (FactSource::all() as $source) {
            if (in_array($source, $stock, true)) {
                continue;
            }

            self::assertNotContains('expiry_window', DimensionRegistry::forSource($source), $source);
        }
    }

    /** Figures about stock going bad are not an achievement to maximise. */
    #[Test]
    public function more_expired_stock_is_never_better(): void
    {
        self::assertFalse(MetricRegistry::get('expired_quantity')->higherIsBetter);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = []): QueryResult
    {
        // A snapshot takes no date range, and the engine refuses one; the range is required by the
        // query object and ignored by the source. See `FactSource::isSnapshot`.
        $range = DateRange::of('2026-06-01', '2026-06-30');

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

    /** @return array<string, string> band code → the figure, for the rows that have one */
    private function byBand(QueryResult $result, string $metric): array
    {
        $bands = [];

        foreach ($result->rows as $row) {
            $bands[(string) $row->labels['expiry_window']] = $this->quantity($row->metrics[$metric]);
        }

        return $bands;
    }

    private function rowFor(QueryResult $result, string $key, string $dimension = 'expiry_window'): ResultRow
    {
        foreach ($result->rows as $row) {
            if ((string) ($row->keys[$dimension] ?? $row->labels[$dimension] ?? '') === $key) {
                return $row;
            }
        }

        self::fail("No row for '{$key}' on dimension '{$dimension}'.");
    }

    private function quantity(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a quantity, got '.$metric->state.' ('.($metric->reason ?? '').').');

        $value = (string) $metric->value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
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
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function lot(string $name, ?CarbonImmutable $expiry, ?int $companyId = null): InventoryLot
    {
        return InventoryLot::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$this->odooId,
            'company_id' => $companyId ?? $this->companyId,
            'name' => $name,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'expiration_date' => $expiry?->toDateString(),
            // Odoo's removal date is a separate policy and is not what the bands read.
            'removal_date' => null,
            'product_qty' => '999',
            'synced_at' => now(),
        ]);
    }

    private function quant(?InventoryLot $lot, string $quantity, ?int $companyId = null, ?int $productId = null): void
    {
        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$this->odooId,
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $productId ?? $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'location_odoo_id' => 55,
            'location_usage' => 'internal',
            'inventory_lot_id' => $lot?->id,
            'lot_odoo_id' => $lot?->odoo_id,
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'value' => null,
            'currency_code' => null,
            'inventory_date' => now(),
            'synced_at' => now(),
        ]);
    }
}

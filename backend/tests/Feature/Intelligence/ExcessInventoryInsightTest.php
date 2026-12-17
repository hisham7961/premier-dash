<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\ExcessInventory;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which full shelves are too full, and against whose idea of too much.
 *
 * Seven products on 15 July 2026, each one a different answer:
 *
 * ```
 *                 on hand   demand/month   ceiling set   cover        card
 *   Dead stock        400        measured             —   none        yes — no day count exists
 *                                 nought
 *   Reagent kit   100,000              3             —   beyond 10 y  yes — no day count given
 *   Lozenge pack      900             30         90 days  ~912 days   yes — against the 90
 *   Vitamin C         600             30             —    ~608 days   yes — against 40 derived
 *   Cough syrup       300            300             —     ~30 days   no  — inside the window
 *   Gauze pad         400     no history             —          —     no  — nothing measured
 *   Amoxicillin         0             30             —          —     no  — nothing on the shelf
 * ```
 *
 * The dead stock and the gauze look alike on a stock screen and are opposite answers here. The
 * dead stock's months were measured and came to nothing, which is a rate; the gauze has no
 * measured months at all, which is silence. Reading the second as the first would report every
 * product whose history the mirror has not finished importing.
 *
 * The cough syrup is the boundary the detector exists to draw. Three hundred units is a month of
 * stock, and a business whose supplier takes ten days holding a month of stock is a business doing
 * its job — a detector that reported it would be reporting inventory for existing.
 */
final class ExcessInventoryInsightTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-07-15 09:00:00';

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    /** @var array<string, int> */
    private array $products = [];

    private int $unitId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::TODAY, 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        // The products are counted in a real unit, which is the ordinary case: the card reads
        // "100000.000 Units", and a fixture with no unit row would never exercise that branch.
        $this->unitId = UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 1, 'name' => 'Units',
            'category_odoo_id' => 1, 'category_name' => 'Unit', 'factor' => '1',
            'factor_inv' => '1', 'rounding' => '0.010000', 'uom_type' => 'reference',
            'reference_name' => 'Units', 'active' => true, 'synced_at' => now(),
        ])->id;
    }

    // ------------------------------------------------------------- the shapes

    #[Test]
    public function the_shelf_nothing_has_moved_off_is_the_strongest_finding_and_names_no_rate(): void
    {
        $this->sevenProducts();

        $insight = $this->detect()[0];

        self::assertSame('Dead stock', $insight->figures['product']);
        self::assertSame('nothing_going_out', $insight->figures['cover_basis']);
        // Measured months that came to nothing. There is no number of days here, and inventing
        // one would be a claim about a rate of nought.
        self::assertNull($insight->figures['cover_days']);
        self::assertSame('0.000', $insight->figures['demand_per_day']);
        self::assertFalse($insight->figures['beyond_forecast']);
        self::assertSame('Nothing has gone out of Dead stock', $insight->title['en']);
        self::assertStringContainsString('came to nothing', $insight->body['en']);
        self::assertStringContainsString(
            'That says nothing has gone out, not that the stock cannot be sold.',
            $insight->body['en'],
        );
    }

    #[Test]
    public function the_shelf_the_measured_rate_does_not_empty_inside_ten_years_names_no_day_count(): void
    {
        $this->sevenProducts();

        $insight = $this->detect()[1];

        self::assertSame('Reagent kit', $insight->figures['product']);
        self::assertSame('beyond_horizon', $insight->figures['cover_basis']);
        // No day count at all. "Thirty thousand days of stock" is arithmetic, not a finding.
        self::assertNull($insight->figures['cover_days']);
        self::assertSame('Reagent kit has over 10 years of stock', $insight->title['en']);
        self::assertStringContainsString('100000.000 Units free', $insight->body['en']);
        self::assertSame(Insight::NOTABLE, $insight->severity);
        self::assertSame(Insight::UP, $insight->direction);
        self::assertSame((string) $this->products['reagent'], $insight->subject);
    }

    #[Test]
    public function a_cover_beyond_the_ceiling_is_reported_in_days(): void
    {
        $this->sevenProducts();

        $named = $this->named();
        self::assertSame(['Dead stock', 'Reagent kit', 'Lozenge pack', 'Vitamin C 1000mg'], $named);

        $vitamin = $this->detect()[3];
        self::assertSame('measured', $vitamin->figures['cover_basis']);
        self::assertIsInt($vitamin->figures['cover_days']);
        self::assertGreaterThan(400, $vitamin->figures['cover_days']);
        self::assertSame($vitamin->figures['cover_days'].' days of stock', mb_substr(
            $vitamin->title['en'],
            mb_strlen('Vitamin C 1000mg has '),
        ));
    }

    #[Test]
    public function the_fullest_shelf_outranks_the_merely_full_one(): void
    {
        $this->sevenProducts();

        $insights = $this->detect();

        // A shelf nothing moves off ranks above one the rate does not empty inside ten years,
        // which ranks above one it empties in two and a half years, which ranks above twenty
        // months. Ten years at a measured rate is still a rate; nothing at all is not.
        self::assertGreaterThan($insights[1]->weight, $insights[0]->weight);
        self::assertGreaterThan($insights[2]->weight, $insights[1]->weight);
        self::assertGreaterThan($insights[3]->weight, $insights[2]->weight);
    }

    // ------------------------------------------------------------ the ceiling

    #[Test]
    public function the_ceiling_the_owner_set_is_the_one_used_and_the_card_says_so(): void
    {
        $this->sevenProducts();

        $lozenge = $this->detect()[2];

        self::assertSame('Lozenge pack', $lozenge->figures['product']);
        self::assertSame('configured', $lozenge->figures['ceiling_basis']);
        self::assertSame(90, $lozenge->figures['ceiling_days']);
        self::assertStringContainsString('the 90-day ceiling set for it', $lozenge->body['en']);
    }

    #[Test]
    public function with_no_ceiling_set_the_supply_window_derives_one_and_the_card_says_that_too(): void
    {
        $this->sevenProducts();

        $vitamin = $this->detect()[3];

        // Ten days of supplier wait, reviewed continuously, four windows: forty days.
        self::assertSame('supply_window', $vitamin->figures['ceiling_basis']);
        self::assertSame(40, $vitamin->figures['ceiling_days']);
        self::assertStringContainsString(
            '40 days — 4 times the 10-day window an order has to cover',
            $vitamin->body['en'],
        );
    }

    #[Test]
    public function a_ceiling_generous_enough_to_cover_the_shelf_keeps_it_off_the_page(): void
    {
        $this->sevenProducts();
        // The owner says three years of this product is deliberate. Two years of cover is then
        // not a finding, and the detector has no better answer than the one the business gave.
        DB::table('inventory_thresholds')
            ->where('product_id', $this->products['vitamin'])
            ->update(['max_coverage_days' => 1095]);

        self::assertNotContains('Vitamin C 1000mg', $this->named());
    }

    #[Test]
    public function with_no_ceiling_and_no_measured_wait_a_cover_in_days_is_not_reported(): void
    {
        $this->product('vitamin', 703, 'Vitamin C 1000mg');
        $this->balance('vitamin', '600');
        $this->flatMonths('vitamin', 24, '30');
        // No receipts, so no supplier wait was ever measured and the supply window is nought.
        // Four times nought is nought, and a ceiling of a single day would report every product
        // in the catalogue as excess. There is nothing here to call twenty months excessive
        // against, so nothing is said.
        $this->ceiling('vitamin', null);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function with_no_ceiling_and_no_measured_wait_a_shelf_nothing_moves_off_is_still_reported(): void
    {
        $this->product('dead', 700, 'Dead stock');
        $this->balance('dead', '400');
        $this->flatMonths('dead', 24, '0');
        $this->ceiling('dead', null);

        // This shape needs no ceiling: a shelf nothing has moved off in two years is too much
        // stock under any supply window, and the card says the comparison is missing rather than
        // borrowing a figure to compare against.
        $insight = $this->detect()[0];

        self::assertSame('Dead stock', $insight->figures['product']);
        self::assertSame('none', $insight->figures['ceiling_basis']);
        self::assertNull($insight->figures['ceiling_days']);
        self::assertSame('400.000 Units free. ', mb_substr($insight->body['en'], 0, 20));
        self::assertStringContainsString(
            'nothing here to call the quantity excessive against',
            implode(' ', array_column($insight->limitations, 'en')),
        );
    }

    // ---------------------------------------------------------- the boundaries

    #[Test]
    public function a_month_of_stock_against_a_ten_day_wait_is_not_excess(): void
    {
        $this->sevenProducts();

        // Inside the window an order has to cover, four times over. Reporting it would report
        // inventory for existing.
        self::assertNotContains('Cough syrup', $this->named());
    }

    #[Test]
    public function a_product_whose_demand_could_not_be_measured_is_not_reported_as_excess(): void
    {
        $this->sevenProducts();

        // Four hundred on the shelf and not one sale in the mirror. That is a question about the
        // history, and §30 asks it; this detector does not answer it with a guess.
        self::assertNotContains('Gauze pad', $this->named());
    }

    #[Test]
    public function an_empty_shelf_is_never_excess(): void
    {
        $this->sevenProducts();

        self::assertNotContains('Amoxicillin 500mg', $this->named());
    }

    #[Test]
    public function a_business_whose_stock_all_turns_over_is_quiet(): void
    {
        $this->product('syrup', 704, 'Cough syrup');
        $this->balance('syrup', '300');
        $this->flatMonths('syrup', 24, '300');
        $this->receipts('syrup', 7041);

        self::assertSame([], $this->detect());
    }

    // ------------------------------------------------------------- isolation

    #[Test]
    public function another_companys_full_shelf_is_not_this_companys_excess(): void
    {
        $this->product('vitamin', 703, 'Vitamin C 1000mg');
        $this->balance('vitamin', '600', $this->otherCompanyId);
        $this->flatMonths('vitamin', 24, '30', $this->otherCompanyId);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function a_finding_carries_only_the_company_it_was_measured_in(): void
    {
        $this->sevenProducts();

        foreach ($this->detect() as $insight) {
            self::assertSame([$this->companyId], $insight->companyIds);
        }
    }

    // ---------------------------------------------------- what every card says

    #[Test]
    public function the_card_says_what_a_shelf_snapshot_cannot_tell_the_reader(): void
    {
        $this->sevenProducts();

        $insight = $this->detect()[3];

        $said = implode(' ', array_column($insight->limitations, 'en'));
        self::assertStringContainsString('most capital tied up', $said);
        self::assertStringContainsString('seasonal', $said);
        self::assertStringContainsString('held for a contract', $said);
        // Six months are projected and this cover is twenty months, so the card says which part
        // of the figure is forecast and which is the last rate carried forward.
        self::assertTrue($insight->figures['beyond_forecast']);
        self::assertStringContainsString('extrapolation rather than forecast', $said);

        foreach ($insight->limitations as $limitation) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $limitation['ar']);
        }

        // Nothing here is urgent and nothing here says to stop buying: the card says what to read
        // before buying more, which is a thing an owner can do this morning.
        self::assertStringContainsString('before ordering any more', $insight->action['en']);
        self::assertStringContainsString('held for a contract', $insight->action['en']);

        self::assertStringContainsString('less what is already promised', $insight->method['en']);
        self::assertStringContainsString('could not be measured at all is not reported', $insight->method['en']);
        self::assertTrue(ReportCatalogue::has($insight->report['id']));
        self::assertSame('/stock', $insight->where['route']);
    }

    #[Test]
    public function no_finding_is_urgent(): void
    {
        $this->sevenProducts();

        foreach ($this->detect() as $insight) {
            self::assertSame(Insight::NOTABLE, $insight->severity);
        }
    }

    #[Test]
    public function the_detector_is_behind_the_inventory_permission(): void
    {
        self::assertSame(Permissions::INVENTORY_VIEW, app(ExcessInventory::class)->permission());
        self::assertSame('excess_inventory', app(ExcessInventory::class)->key());
    }

    // -------------------------------------------------------------- fixtures

    /** The seven products in the table above. */
    private function sevenProducts(): void
    {
        foreach ([
            'dead' => [700, 'Dead stock', '400', '0', null],
            'reagent' => [701, 'Reagent kit', '100000', '3', null],
            'lozenge' => [702, 'Lozenge pack', '900', '30', 90],
            'vitamin' => [703, 'Vitamin C 1000mg', '600', '30', null],
            'syrup' => [704, 'Cough syrup', '300', '300', null],
            'gauze' => [705, 'Gauze pad', '400', null, null],
            'amoxicillin' => [706, 'Amoxicillin 500mg', '0', '30', null],
        ] as $key => [$odooId, $name, $onHand, $monthly, $ceiling]) {
            $this->product($key, $odooId, $name);
            $this->balance($key, $onHand);

            if ($monthly !== null) {
                $this->flatMonths($key, 24, $monthly);
            }

            // A threshold row carries the ceiling. The vitamin gets one with no ceiling set, so
            // the "generous ceiling" test has a row to write to.
            $this->ceiling($key, $ceiling);

            // Two receipts that each took ten days, so the supply window is measured rather than
            // assumed and the derived ceiling is forty days.
            $this->receipts($key, $odooId * 10);
        }
    }

    /** @return list<string> */
    private function named(): array
    {
        return array_map(
            static fn (Insight $insight): string => (string) $insight->figures['product'],
            $this->detect(),
        );
    }

    /** @return list<Insight> */
    private function detect(): array
    {
        $found = $this->detector();

        self::assertIsArray($found, 'The detector reported unavailable: '.json_encode($found));

        return $found;
    }

    private function detector(): array|Unavailable
    {
        $user = $this->userWithEverything([$this->companyId]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-07-01', '2026-07-15'),
            'KWD',
        );

        return app(ExcessInventory::class)->detect($context, $user);
    }

    private function product(string $key, int $odooId, string $name): void
    {
        $this->products[$key] = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_id' => $this->unitId, 'uom_odoo_id' => 1,
            'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true,
            'synced_at' => now(),
        ])->id;
    }

    private function balance(string $key, string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 3000 + $this->products[$key] + ($companyId ?? 0),
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $this->products[$key],
            'product_odoo_id' => 700 + $this->products[$key], 'location_odoo_id' => 8,
            'location_usage' => 'internal', 'quantity' => $quantity, 'reserved_quantity' => '0',
            'available_quantity' => $quantity, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ceiling(string $key, ?int $days): void
    {
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId,
            'product_id' => $this->products[$key],
            'low_stock_qty' => '1',
            'max_coverage_days' => $days,
            'priority' => 10,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** `$count` months of flat demand, one delivered order a month. */
    private function flatMonths(string $key, int $count, string $monthly, ?int $companyId = null): void
    {
        $month = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait');

        for ($i = 0; $i < $count; $i++) {
            $this->salesOrder(
                $key,
                $month->subMonthsNoOverflow($i)->setTime(10, 0)->toDateTimeString(),
                $monthly,
                $companyId,
            );
        }
    }

    private function salesOrder(string $key, string $orderedAt, string $quantity, ?int $companyId = null): void
    {
        static $n = 0;
        $n++;

        $companyId ??= $this->companyId;

        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 30000 + $n,
            'company_id' => $companyId, 'name' => 'SO/'.(30000 + $n),
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $orderedAt, 'state' => 'sale',
            'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 300000 + $n,
            'sales_order_id' => $orderId, 'order_odoo_id' => 30000 + $n, 'company_id' => $companyId,
            'product_id' => $this->products[$key], 'product_odoo_id' => 700 + $this->products[$key],
            'name' => 'Line',
            // Delivered in full, so nothing is outstanding and the free stock is the shelf.
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $orderedAt,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Two purchases received in full ten days after they were placed. */
    private function receipts(string $key, int $odooId): void
    {
        $this->receipt($key, $odooId + 1, '2026-04-01', '2026-04-11');
        $this->receipt($key, $odooId + 2, '2026-05-01', '2026-05-11');
    }

    private function receipt(string $key, int $odooId, string $orderedOn, string $doneOn): void
    {
        $partnerId = DB::table('partners')->where('odoo_id', 700)->value('id')
            ?? DB::table('partners')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 700, 'company_id' => null,
                'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
                'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'PO/'.$odooId, 'partner_id' => $partnerId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $this->companyId, 'product_id' => $this->products[$key],
            'product_odoo_id' => 700 + $this->products[$key], 'name' => 'Line',
            'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 60000,
            'company_id' => $this->companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

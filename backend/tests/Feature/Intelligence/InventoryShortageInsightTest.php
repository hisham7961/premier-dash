<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\InventoryShortage;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which low-stock products are a shortage, and which are the reorder list's business.
 *
 * Four products on 15 July 2026, each one a different answer:
 *
 * ```
 *                 on hand   threshold   demand/day   wait   runs out   risk            card
 *   Amoxicillin         0          20          ~10   10 d   already    out_of_stock    yes, first
 *   Saline             50         100          ~10   10 d    6 days    critical        yes, second
 *   Bandage           500         600           ~1   10 d  over a year adequate        no
 *   Gauze               0           —          ~10   10 d   already    out_of_stock    no
 * ```
 *
 * The bandage is the boundary this detector exists to draw. It is under the threshold the owner
 * set, so the low-stock list reports it and the replenishment screen will suggest an order — and it
 * has well over a year of cover, so there is nothing an owner needs to be told this morning. A
 * detector that reported it would put the reorder screen on the insights page.
 *
 * The gauze is the other boundary, and the honest one: it is empty, and nobody asked to be warned
 * about it. The candidates are products with a low-stock threshold, which is a local setting, and
 * the card says so rather than implying a sweep of the catalogue.
 */
final class InventoryShortageInsightTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-07-15 09:00:00';

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    /** @var array<string, int> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::TODAY, 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
    }

    // ------------------------------------------------------ the two shortages

    #[Test]
    public function the_empty_shelf_and_the_one_emptying_before_a_delivery_could_land(): void
    {
        $this->fourProducts();

        $insights = $this->detect();

        self::assertCount(2, $insights);

        $empty = $insights[0];
        self::assertSame('Amoxicillin 500mg', $empty->figures['product']);
        self::assertSame(ReorderRecommendation::OUT_OF_STOCK, $empty->figures['risk']);
        self::assertSame('0.000', $empty->figures['on_hand']);
        self::assertSame('20.000', $empty->figures['threshold']);
        self::assertSame(Insight::URGENT, $empty->severity);
        self::assertSame(Insight::DOWN, $empty->direction);
        self::assertSame((string) $this->products['amoxicillin'], $empty->subject);
        self::assertSame('Amoxicillin 500mg has no stock available', $empty->title['en']);
        self::assertStringContainsString('Nothing is free to sell', $empty->body['en']);

        $soon = $insights[1];
        self::assertSame('Saline 500ml', $soon->figures['product']);
        self::assertSame(ReorderRecommendation::CRITICAL, $soon->figures['risk']);
        self::assertSame('50.000', $soon->figures['on_hand']);
        // Three hundred a month is a little under ten a day, so fifty units is five and a bit
        // days of cover and the engine dates the depletion on the sixth — there is still stock
        // on the fifth. The supplier has twice taken ten days, so ordering this morning does not
        // beat it, which is the whole of what "critical" means.
        self::assertSame('Saline 500ml runs out in 6 days', $soon->title['en']);
        self::assertStringContainsString('before anything ordered today could arrive', $soon->body['en']);
        self::assertNotNull($soon->figures['depletion_date']);
    }

    #[Test]
    public function the_empty_shelf_is_ranked_above_the_one_with_five_days_left(): void
    {
        $this->fourProducts();

        $insights = $this->detect();

        // Both urgent, so the severity cannot order them and the weight has to. Sooner is
        // heavier: nothing left outranks five days left.
        self::assertGreaterThan($insights[1]->weight, $insights[0]->weight);
        self::assertSame(365.0, $insights[0]->weight);
    }

    #[Test]
    public function a_quantity_kept_to_more_than_three_decimals_is_shown_to_three(): void
    {
        $this->product('resin', 605, 'Resin');
        $this->balance('resin', '12.345678');
        $this->flatMonths('resin', 24, '300');
        $this->threshold('resin', '100');
        $this->receipt('resin', 6051, '2026-04-01', '2026-04-11');
        $this->receipt('resin', 6052, '2026-05-01', '2026-05-11');

        self::assertSame('12.346', $this->detect()[0]->figures['on_hand']);
    }

    // ------------------------------------------------------- the two boundaries

    #[Test]
    public function a_product_under_its_threshold_with_a_year_of_cover_is_not_a_shortage(): void
    {
        $this->fourProducts();

        // Under the threshold, so the low-stock list has it and the replenishment screen will
        // suggest an order. Well over a year of cover, so it is not news.
        self::assertNotContains('Bandage roll', $this->named());
    }

    #[Test]
    public function a_product_with_no_threshold_is_not_examined_even_when_it_is_empty(): void
    {
        $this->fourProducts();

        // Empty, and nobody asked to be warned about it. The method says this rather than the
        // card implying the whole catalogue was swept.
        self::assertNotContains('Gauze pad', $this->named());
    }

    #[Test]
    public function a_business_with_no_thresholds_at_all_is_quiet_rather_than_unavailable(): void
    {
        $this->product('gauze', 604, 'Gauze pad');
        $this->balance('gauze', '0');
        $this->flatMonths('gauze', 24, '300');

        // No threshold anywhere. An "unavailable" card here would appear on every screen of
        // every business that has not configured one, which is most of them on day one.
        self::assertSame([], $this->detect());
    }

    // ------------------------------------------------------------ isolation

    #[Test]
    public function another_companys_empty_shelf_is_not_this_companys_shortage(): void
    {
        $this->product('amoxicillin', 601, 'Amoxicillin 500mg');
        $this->balance('amoxicillin', '0', $this->otherCompanyId);
        $this->threshold('amoxicillin', '20', $this->otherCompanyId);
        $this->flatMonths('amoxicillin', 24, '300', $this->otherCompanyId);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function a_finding_carries_only_the_company_it_was_measured_in(): void
    {
        $this->fourProducts();

        // Not the whole scope: a shortage is a fact about one company's shelf, and a card
        // stamped with both companies would file against a scope it never measured.
        foreach ($this->detect() as $insight) {
            self::assertSame([$this->companyId], $insight->companyIds);
        }
    }

    // ---------------------------------------------------- what every card says

    #[Test]
    public function the_card_says_what_the_snapshot_cannot_tell_the_reader(): void
    {
        $this->fourProducts();

        $insight = $this->detect()[0];

        $said = implode(' ', array_column($insight->limitations, 'en'));
        self::assertStringContainsString('Only products with a low-stock threshold', $said);
        self::assertStringContainsString('not yet synced', $said);
        self::assertStringContainsString('demand continues at the rate measured', $said);

        foreach ($insight->limitations as $limitation) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $limitation['ar']);
        }

        // §34 forbids a recommendation that reads as an order placed. The action tells the owner
        // what to check, and names nothing as ordered.
        self::assertStringContainsString('already on its way', $insight->action['en']);
        self::assertStringNotContainsString('order placed', $insight->action['en']);

        self::assertStringContainsString('survives the wait is the replenishment', $insight->method['en']);
        self::assertStringContainsString('no threshold set is not examined', $insight->method['en']);
        self::assertTrue(ReportCatalogue::has($insight->report['id']));
    }

    #[Test]
    public function the_detector_is_behind_the_inventory_permission(): void
    {
        self::assertSame(Permissions::INVENTORY_VIEW, app(InventoryShortage::class)->permission());
        self::assertSame('inventory_shortage', app(InventoryShortage::class)->key());
    }

    // -------------------------------------------------------------- fixtures

    /** The four products in the table above. */
    private function fourProducts(): void
    {
        foreach ([
            'amoxicillin' => [601, 'Amoxicillin 500mg', '0', '20', '300'],
            'saline' => [602, 'Saline 500ml', '50', '100', '300'],
            'bandage' => [603, 'Bandage roll', '500', '600', '30'],
            'gauze' => [604, 'Gauze pad', '0', null, '300'],
        ] as $key => [$odooId, $name, $onHand, $threshold, $monthly]) {
            $this->product($key, $odooId, $name);
            $this->balance($key, $onHand);
            $this->flatMonths($key, 24, $monthly);

            if ($threshold !== null) {
                $this->threshold($key, $threshold);
            }

            // Two receipts that each took ten days, so the measured supplier wait is ten and the
            // saline's five days of cover cannot be beaten by ordering this morning.
            $this->receipt($key, $odooId * 10 + 1, '2026-04-01', '2026-04-11');
            $this->receipt($key, $odooId * 10 + 2, '2026-05-01', '2026-05-11');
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

        return app(InventoryShortage::class)->detect($context, $user);
    }

    private function product(string $key, int $odooId, string $name): void
    {
        $this->products[$key] = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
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
            'product_odoo_id' => 600 + $this->products[$key], 'location_odoo_id' => 8,
            'location_usage' => 'internal', 'quantity' => $quantity, 'reserved_quantity' => '0',
            'available_quantity' => $quantity, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function threshold(string $key, string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_thresholds')->insert([
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $this->products[$key],
            'low_stock_qty' => $quantity,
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
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 20000 + $n,
            'company_id' => $companyId, 'name' => 'SO/'.(20000 + $n),
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $orderedAt, 'state' => 'sale',
            'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 200000 + $n,
            'sales_order_id' => $orderId, 'order_odoo_id' => 20000 + $n, 'company_id' => $companyId,
            'product_id' => $this->products[$key], 'product_odoo_id' => 600 + $this->products[$key],
            'name' => 'Line',
            // Delivered in full, so nothing is outstanding and the position is the shelf.
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $orderedAt,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A purchase received in full, so the wait it took is measurable. */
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
            'product_odoo_id' => 600 + $this->products[$key], 'name' => 'Line',
            'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 50000,
            'company_id' => $this->companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\SupplierPriceIncrease;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\UnitOfMeasure;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the business paid per unit, and the three ways that comparison goes wrong.
 *
 * **A supplier's average is not a price.** The first test here seeds a supplier whose two products
 * did not move a fils between the periods, and changes only how much of each was bought. Averaged
 * across the supplier that reads as an urgent 86.4% increase costing 380.100 KWD - measured, by
 * running this fixture against a version grouped by supplier alone. Compared per product it is what
 * it is, which is nothing. This is the test the detector's shape exists for.
 *
 * **Units that do not convert are not comparable.** A product bought as 100 boxes and then as 10
 * cartons has not risen elevenfold, and the mirror records which unit each line used but holds no
 * conversion between them. The pair is dropped. Its control seeds the identical price move in one
 * unit throughout and gets the finding, so the guard is shown to be the thing that silenced it.
 *
 * **Big is not the same as expensive.** A 100% rise on something bought twice and a 25% rise on the
 * main line are both reported, and the main line comes first, because the owner reading two cards
 * wants the one that cost 100.000 before the one that cost 20.000.
 *
 * Every figure is in dinars so nothing is converted. June 2026 is the period under test and
 * `DateRange::previous()` makes 2 to 31 May its comparison, which is why May's orders are dated the
 * tenth and not the first.
 */
final class SupplierPriceInsightTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD_START = '2026-06-01';

    private const PERIOD_END = '2026-06-30';

    private int $connectionId;

    private Company $alpha;

    private int $otherCompanyId;

    private UnitOfMeasure $box;

    private UnitOfMeasure $carton;

    private Product $syringe;

    private Product $glove;

    private Product $dressing;

    private Product $mask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;
        $this->otherCompanyId = $second->id;

        $this->box = $this->unit(1, 'Boxes');
        $this->carton = $this->unit(9, 'Cartons');

        $this->syringe = $this->product(901, 'Syringe 5ml');
        $this->glove = $this->product(902, 'Examination gloves');
        $this->dressing = $this->product(903, 'Dressing carton');
        $this->mask = $this->product(904, 'Surgical mask');

        $this->partner(3000, 'Gulf Medical');
        $this->partner(4000, 'Delta Pharma');
    }

    // ------------------------------------ the mix that is not a price change

    #[Test]
    public function the_average_is_never_taken_across_a_suppliers_products(): void
    {
        // Gulf Medical's syringes cost 4.000 in both periods and its gloves 2.000 in both. What
        // changed is the basket: ten syringes and two hundred gloves in May, the other way round
        // in June. A supplier-level average moves from 2.095 to 3.905 — 86% — and not one price
        // moved. This is a change of mix wearing the shape of a price increase.
        $this->bought('2026-05-10', 3000, $this->syringe, qty: '10', price: '4.000');
        $this->bought('2026-05-10', 3000, $this->glove, qty: '200', price: '2.000');
        $this->bought('2026-06-10', 3000, $this->syringe, qty: '200', price: '4.000');
        $this->bought('2026-06-10', 3000, $this->glove, qty: '10', price: '2.000');

        self::assertSame([], $this->detect());
    }

    // ------------------------------------------------------- the rise itself

    #[Test]
    public function a_unit_price_that_rose_is_reported_with_both_prices_and_what_it_cost(): void
    {
        $this->twoPeriods();

        $insights = $this->detect();

        self::assertCount(2, $insights);
        $insight = $insights[0];

        self::assertSame('Syringe 5ml', $insight->figures['product']);
        self::assertSame('Gulf Medical', $insight->figures['supplier']);
        self::assertSame('5.000 KWD', $insight->figures['price']);
        self::assertSame('4.000 KWD', $insight->figures['previous_price']);
        self::assertSame('25.0%', $insight->figures['change_percent']);
        // A hundred units at a dinar more each. Both halves of that are on the card, so the
        // figure can be checked by hand instead of believed.
        self::assertSame('100.000', $insight->figures['quantity']);
        self::assertSame('100.000 KWD', $insight->figures['extra_cost']);

        self::assertSame(Insight::URGENT, $insight->severity);
        self::assertSame(Insight::UP, $insight->direction);
        // Supplier and product, and the supplier half is now the counterparty identity — the
        // account and the commercial partner. Two accounts' supplier 3000 are two suppliers and
        // so two findings, where before they were one finding about a price neither of them set.
        self::assertSame($this->connectionId.':3000:'.$this->syringe->id, $insight->subject);

        // "The price paid", not "the supplier raised the price". Nothing on a purchase line says
        // who moved it or why, and §39 forbids inventing the cause.
        self::assertSame('The price paid for Syringe 5ml is up 25.0%', $insight->title['en']);
        self::assertStringContainsString('5.000 KWD a unit against 4.000 KWD', $insight->body['en']);
        self::assertStringNotContainsString('raised', $insight->title['en']);
    }

    #[Test]
    public function the_rise_is_ranked_by_what_it_costs_and_not_by_how_big_it_looks(): void
    {
        $this->twoPeriods();

        $insights = $this->detect();

        // The dressing doubled in price and the syringe rose a quarter, so by percentage the
        // dressing wins by four to one. By money it loses by five to one: two cartons at ten
        // dinars more is 20.000, and a hundred syringes at one dinar more is 100.000. Both are
        // urgent, so severity cannot separate them and the weight has to.
        self::assertSame('Syringe 5ml', $insights[0]->figures['product']);
        self::assertSame('Dressing carton', $insights[1]->figures['product']);
        self::assertSame('100.0%', $insights[1]->figures['change_percent']);
        self::assertSame('20.000 KWD', $insights[1]->figures['extra_cost']);
        self::assertSame(100.0, $insights[0]->weight);
        self::assertSame(20.0, $insights[1]->weight);
    }

    #[Test]
    public function a_small_rise_and_a_fall_are_both_left_off_the_screen(): void
    {
        $this->twoPeriods();

        $products = array_column(array_map(
            static fn (Insight $insight): array => $insight->figures,
            $this->detect(),
        ), 'product');

        // The mask rose 5%, under the threshold the method states. Gloves fell 15%, which is a
        // real movement and not a price increase — §39 asks for increases, and a detector that
        // reported falls under that name would be answering a different question.
        self::assertNotContains('Surgical mask', $products);
        self::assertNotContains('Examination gloves', $products);
    }

    // -------------------------------------------- units that do not convert

    #[Test]
    public function a_product_bought_in_two_units_of_measure_is_left_out_rather_than_compared(): void
    {
        // A hundred boxes at 1.000 in May, ten cartons at 12.000 in June. Read as a unit price
        // that is a 1,100% increase. Read as what it is, a carton is some number of boxes and
        // the mirror does not know which number, so there is no comparison to make.
        $this->bought('2026-05-10', 3000, $this->syringe, qty: '100', price: '1.000', uom: $this->box);
        $this->bought('2026-06-10', 3000, $this->syringe, qty: '10', price: '12.000', uom: $this->carton);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function the_same_price_move_in_one_unit_throughout_is_reported(): void
    {
        // The control for the guard above: identical prices and quantities, one unit of measure
        // on every line. Without this the test above would pass for any reason at all — a
        // detector that reported nothing ever would satisfy it.
        $this->bought('2026-05-10', 3000, $this->syringe, qty: '100', price: '1.000', uom: $this->box);
        $this->bought('2026-06-10', 3000, $this->syringe, qty: '10', price: '12.000', uom: $this->box);

        $insights = $this->detect();

        self::assertCount(1, $insights);
        // Separated, like every other figure on a card: `Figures::percent` is not `sprintf`.
        self::assertSame('1,100.0%', $insights[0]->figures['change_percent']);
    }

    #[Test]
    public function a_line_with_no_product_is_not_a_product_whose_price_moved(): void
    {
        // Odoo allows a purchase line that is free text — a delivery charge, a one-off service —
        // and the mirror keeps it with no product. Every such line in a period groups into one
        // row, so its "unit price" is whatever was typed divided by whatever was counted, across
        // unrelated things. There is no product there to have a price.
        $this->boughtWithoutAProduct('2026-05-10', 3000, qty: '1', price: '100.000');
        $this->boughtWithoutAProduct('2026-06-10', 3000, qty: '1', price: '400.000');

        self::assertSame([], $this->detect());
    }

    // ------------------------------------------------- nothing to compare to

    #[Test]
    public function buying_for_the_first_time_is_said_rather_than_reported_as_no_rises(): void
    {
        // June only. "No price increases" would be a claim about a comparison that was never
        // made, and a first purchase has no price to have risen from.
        $this->bought('2026-06-10', 3000, $this->syringe, qty: '100', price: '5.000');

        $found = $this->detector();

        self::assertInstanceOf(Unavailable::class, $found);
        self::assertSame(Unavailable::TOO_LITTLE_HISTORY, $found->reason);
        self::assertStringContainsString('periods with purchases', $found->said['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $found->said['ar']);
    }

    #[Test]
    public function a_period_with_no_purchases_at_all_is_not_a_missing_comparison(): void
    {
        // Nothing bought in either period. There is no history problem here, only an owner who
        // bought nothing, and an "unavailable" card about it would be noise on every screen of
        // every company that does not purchase through Odoo.
        self::assertSame([], $this->detect());
    }

    // ------------------------------------------------------------ isolation

    #[Test]
    public function another_companys_purchases_are_not_in_this_companys_comparison(): void
    {
        $this->bought('2026-05-10', 4000, $this->dressing, qty: '50', price: '1.000', companyId: $this->otherCompanyId);
        $this->bought('2026-06-10', 4000, $this->dressing, qty: '50', price: '9.000', companyId: $this->otherCompanyId);

        self::assertSame([], $this->detect());
    }

    // ----------------------------------------------------- what every card says

    #[Test]
    public function the_card_says_what_the_figure_cannot_tell_the_reader(): void
    {
        $this->twoPeriods();

        $insight = $this->detect()[0];

        $said = implode(' ', array_column($insight->limitations, 'en'));
        self::assertStringContainsString('not the price invoiced', $said);
        self::assertStringContainsString('does not record why a price moved', $said);
        self::assertStringContainsString('units do not convert', $said);

        foreach ($insight->limitations as $limitation) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $limitation['ar']);
        }

        // The method names both thresholds, so a reader knows what was not reported as well as
        // what was, and the unit guard, so a missing product is explained rather than absent.
        self::assertStringContainsString('Reported above 10%, urgent at 25%', $insight->method['en']);
        self::assertStringContainsString('more than one unit of measure', $insight->method['en']);
        self::assertStringContainsString('Never averaged across', $insight->method['en']);

        self::assertTrue(ReportCatalogue::has($insight->report['id']));
        self::assertStringContainsString('compare the lines', $insight->action['en']);
    }

    #[Test]
    public function the_detector_is_behind_the_supplier_pricing_permission(): void
    {
        // Not `purchases.view`: what the business pays a supplier per unit is the thing
        // `purchases.view_supplier_pricing` exists to protect, and the metric is behind it too.
        self::assertSame(
            Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
            app(SupplierPriceIncrease::class)->permission(),
        );
        self::assertSame('supplier_price_increase', app(SupplierPriceIncrease::class)->key());
    }

    // -------------------------------------------------------------- fixtures

    /**
     * Four products across two suppliers and two periods.
     *
     * ```
     *                           May         June      move      extra at June's quantity
     *   Syringe 5ml      100 @ 4.000  100 @ 5.000     +25%      100.000   urgent, first
     *   Dressing carton    2 @ 10.000   2 @ 20.000    +100%      20.000   urgent, second
     *   Surgical mask    300 @ 1.000  300 @ 1.050      +5%            —   under the threshold
     *   Examination glove 200 @ 2.000 200 @ 1.700     -15%            —   a fall, not a rise
     * ```
     */
    private function twoPeriods(): void
    {
        $this->bought('2026-05-10', 3000, $this->syringe, qty: '100', price: '4.000');
        $this->bought('2026-06-10', 3000, $this->syringe, qty: '100', price: '5.000');

        $this->bought('2026-05-10', 4000, $this->dressing, qty: '2', price: '10.000', uom: $this->carton);
        $this->bought('2026-06-10', 4000, $this->dressing, qty: '2', price: '20.000', uom: $this->carton);

        $this->bought('2026-05-10', 3000, $this->mask, qty: '300', price: '1.000');
        $this->bought('2026-06-10', 3000, $this->mask, qty: '300', price: '1.050');

        $this->bought('2026-05-10', 3000, $this->glove, qty: '200', price: '2.000');
        $this->bought('2026-06-10', 3000, $this->glove, qty: '200', price: '1.700');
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
        $user = $this->userWithEverything([$this->alpha->id]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->alpha->id]),
            DateRange::of(self::PERIOD_START, self::PERIOD_END),
            'KWD',
        );

        return app(SupplierPriceIncrease::class)->detect($context, $user);
    }

    /** One confirmed purchase order holding one line. */
    private function bought(
        string $date,
        int $partnerOdooId,
        Product $product,
        string $qty,
        string $price,
        ?UnitOfMeasure $uom = null,
        ?int $companyId = null,
    ): PurchaseOrderItem {
        static $n = 0;
        $n++;

        $uom ??= $this->box;
        $net = (string) bcmul($qty, $price, 3);
        $when = CarbonImmutable::parse($date.' 09:00:00');

        $order = PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $companyId ?? $this->alpha->id,
            'name' => 'PO/'.(7000 + $n),
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Supplier '.$partnerOdooId,
            'state' => 'purchase',
            'date_order' => $when,
            'date_planned' => $when->addDays(14),
            'receipt_status' => null,
            'invoice_status' => 'no',
            'amount_untaxed' => $net,
            'amount_tax' => '0.000',
            'amount_total' => $net,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => $net,
            'amount_total_company' => $net,
            'rate_to_company' => '1.000000000000',
            'synced_at' => now(),
        ]);

        return PurchaseOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8000 + $n,
            'purchase_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId ?? $this->alpha->id,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => null,
            'name' => $product->name,
            'product_qty' => $qty,
            'qty_received' => $qty,
            'qty_invoiced' => '0',
            'price_unit' => $price,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'currency_code' => 'KWD',
            'uom_id' => $uom->id,
            'uom_odoo_id' => $uom->odoo_id,
            'order_date' => $when,
            'date_planned' => $when->addDays(14),
            'synced_at' => now(),
        ]);
    }

    /** The same, on a line Odoo carries as free text with no product behind it. */
    private function boughtWithoutAProduct(
        string $date,
        int $partnerOdooId,
        string $qty,
        string $price,
    ): void {
        $line = $this->bought($date, $partnerOdooId, $this->syringe, qty: $qty, price: $price);

        // By id through the query builder, not through the model: `PurchaseOrderItem` is
        // company-scoped and a test is not a resolved request, so an Eloquent read here finds
        // nothing and an edit made through it silently does nothing at all.
        DB::table('purchase_order_items')
            ->where('id', $line->id)
            ->update(['product_id' => null, 'product_odoo_id' => null, 'name' => 'Delivery charge']);
    }

    private function unit(int $odooId, string $name): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => 1,
            'category_name' => 'Unit',
            'factor' => '1',
            'factor_inv' => '1',
            'rounding' => '0.010000',
            'uom_type' => 'reference',
            'reference_name' => $name,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->alpha->id,
            'name' => $name,
            'uom_id' => $this->box->id,
            'uom_odoo_id' => $this->box->odoo_id,
            'uom_name' => $this->box->name,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function partner(int $odooId, string $name): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->alpha->id,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => false,
            'is_supplier' => true,
            'active' => true,
        ]);
    }
}

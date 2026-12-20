<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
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
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §16: purchasing costs and supplier performance, over a ledger small enough to add by hand.
 *
 * Both were in the mirror and neither was readable. `purchase_orders` and `purchase_order_items`
 * have synced since V2 — the Suppliers screen reads them directly — and the analytics engine had
 * no purchase fact source at all, so a business that buys stock could ask every question about
 * selling it and none about acquiring it. §16 lists "supplier performance" and "purchasing costs"
 * among what the trading profile must answer; these are those.
 *
 * Four purchase orders in June 2026, in KWD so nothing is converted and any discrepancy belongs to
 * the engine:
 *
 *   PO1   3 Jun  Gulf Medical (3000)      20 boxes @ 4.000   net  80.000  tax 4.000  received 20
 *   PO1   3 Jun  Gulf Medical (3000)      10 boxes @ 2.500   net  25.000  tax 1.250  received  5
 *   PO2  11 Jun  Gulf Medical branch (3001) 6 boxes @ 5.000  net  30.000  tax 1.500  received  0
 *   PO3  18 Jun  Delta Pharma (4000)       4 cartons @ 9.000 net  36.000  tax 1.800  received  4
 *   PO4  25 Jun  Delta Pharma (4000)      — a request for quotation, state `draft`
 *
 *   Purchasing cost, net        80 + 25 + 30 + 36   = 171.000   (PO4 excluded: nobody agreed to it)
 *   Purchasing cost, gross      84 + 26.25 + 31.5 + 37.8 = 179.550
 *   Ordered quantity            20 + 10 + 6         =  36 boxes, and 4 cartons — two categories
 *   Received quantity           20 +  5 + 0         =  25 boxes, and 4 cartons
 *   Purchase orders confirmed                       =   3
 *   Distinct suppliers                              =   2  (the branch is not a third supplier)
 */
final class PurchasingQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private UnitOfMeasure $box;

    private UnitOfMeasure $carton;

    private Product $syringe;

    private Product $glove;

    private Product $dressing;

    private int $brandMedline;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->box = $this->unit(1, 'Boxes', 1, 'Unit', '1', '1', 'reference');
        $this->carton = $this->unit(9, 'Cartons', 4, 'Carton', '1', '1', 'reference');

        $this->brandMedline = $brand = ProductBrand::query()->create(['name' => 'Medline', 'name_ar' => 'ميدلاين', 'slug' => 'medline', 'is_active' => true, 'sort_order' => 1])->id;
        $other = ProductBrand::query()->create(['name' => 'Delta', 'name_ar' => 'دلتا', 'slug' => 'delta', 'is_active' => true, 'sort_order' => 2])->id;

        $this->syringe = $this->product(901, 'Syringe 5ml', $brand, $this->box);
        $this->glove = $this->product(902, 'Examination gloves', $brand, $this->box);
        $this->dressing = $this->product(903, 'Dressing carton', $other, $this->carton);

        // The supplier, and one of its own branches, which Odoo keys to the same commercial parent.
        $this->partner(3000, 'Gulf Medical', isCompany: true);
        $this->partner(3001, 'Gulf Medical Warehouse', commercialParent: 3000);
        $this->partner(4000, 'Delta Pharma', isCompany: true);

        $po1 = $this->order('PO/2026/0001', 3000, '2026-06-03', '105.000');
        $po2 = $this->order('PO/2026/0002', 3001, '2026-06-11', '30.000');
        $po3 = $this->order('PO/2026/0003', 4000, '2026-06-18', '36.000');
        $po4 = $this->order('PO/2026/0004', 4000, '2026-06-25', '50.000', state: 'draft');

        $this->line($po1, $this->syringe, qty: '20', received: '20', price: '4.000', net: '80.000', tax: '4.000', uom: $this->box);
        $this->line($po1, $this->glove, qty: '10', received: '5', price: '2.500', net: '25.000', tax: '1.250', uom: $this->box);
        $this->line($po2, $this->syringe, qty: '6', received: '0', price: '5.000', net: '30.000', tax: '1.500', uom: $this->box);
        $this->line($po3, $this->dressing, qty: '4', received: '4', price: '9.000', net: '36.000', tax: '1.800', uom: $this->carton);
        $this->line($po4, $this->syringe, qty: '12', received: '0', price: '4.000', net: '48.000', tax: '2.400', uom: $this->box);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The figures ────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_purchasing_figures_are_the_ones_added_up_by_hand(): void
    {
        $result = $this->ask(['purchase_cost', 'purchase_cost_incl_tax', 'purchase_line_count', 'purchase_order_count', 'purchase_total', 'supplier_count']);

        self::assertSame('171.000', $this->money($result->totals['purchase_cost']));
        self::assertSame('179.550', $this->money($result->totals['purchase_cost_incl_tax']));
        self::assertSame(4, $result->totals['purchase_line_count']->value);
        self::assertSame(3, $result->totals['purchase_order_count']->value);
        self::assertSame('171.000', $this->money($result->totals['purchase_total']));
        self::assertSame(2, $result->totals['supplier_count']->value);
    }

    /**
     * A request for quotation commits the business to nothing, so it is not a cost.
     */
    #[Test]
    public function an_unconfirmed_request_for_quotation_is_not_a_purchasing_cost(): void
    {
        $before = $this->money($this->ask(['purchase_cost'])->totals['purchase_cost']);

        PurchaseOrder::query()->where('name', 'PO/2026/0004')->update(['state' => 'purchase']);

        $after = $this->money($this->ask(['purchase_cost'])->totals['purchase_cost']);

        self::assertSame('171.000', $before);
        self::assertSame('219.000', $after, 'confirming the quotation adds its 48.000, and nothing else changes');
    }

    #[Test]
    public function a_line_removed_from_odoo_stops_counting(): void
    {
        PurchaseOrderItem::withoutGlobalScopes()->whereRaw('price_subtotal = 30')->update(['removed_at' => CarbonImmutable::now()]);

        self::assertSame('141.000', $this->money($this->ask(['purchase_cost'])->totals['purchase_cost']));
    }

    #[Test]
    public function the_header_total_and_the_sum_of_its_lines_agree(): void
    {
        // Two sources, two queries, one answer: `purchase_total` reads the order, `purchase_cost`
        // adds its lines. They are kept separate on purpose and must still reconcile.
        $result = $this->ask(['purchase_cost', 'purchase_total']);

        self::assertSame(
            $this->money($result->totals['purchase_total']),
            $this->money($result->totals['purchase_cost']),
        );
    }

    // ── Supplier performance ───────────────────────────────────────────────────────────

    #[Test]
    public function received_and_awaited_quantities_reconcile_with_what_was_ordered(): void
    {
        // Boxes only, so the figures are a single unit category and may be totalled.
        $result = $this->ask(
            ['purchase_qty_ordered', 'purchase_qty_received', 'purchase_qty_outstanding'],
            filters: ['brand' => [$this->brandMedline]],
        );

        self::assertSame('36', $this->quantity($result->totals['purchase_qty_ordered']));
        self::assertSame('25', $this->quantity($result->totals['purchase_qty_received']));
        self::assertSame('11', $this->quantity($result->totals['purchase_qty_outstanding']));
    }

    #[Test]
    public function the_receipt_rate_is_recomputed_from_the_two_quantities_not_averaged(): void
    {
        $result = $this->ask(
            ['purchase_receipt_rate'],
            filters: ['brand' => [$this->brandMedline]],
        );

        // 25 / 36 = 69.44%. The average of the three lines' own rates (100%, 50%, 0%) is 50%,
        // which is the figure a per-line average would print and is not the answer.
        self::assertSame('69.44', (string) $result->totals['purchase_receipt_rate']->value);
    }

    #[Test]
    public function supplier_performance_is_cut_by_supplier(): void
    {
        $result = $this->ask(['purchase_cost', 'purchase_qty_ordered', 'purchase_qty_received'], dimensions: ['supplier']);

        $gulf = $this->rowByLabel($result, 'supplier', 'Gulf Medical');
        $delta = $this->rowByLabel($result, 'supplier', 'Delta Pharma');

        self::assertSame('135.000', $this->money($gulf->metrics['purchase_cost']));
        self::assertSame('36.000', $this->money($delta->metrics['purchase_cost']));
        self::assertCount(2, $result->rows, 'the branch is part of its parent, not a third supplier');
    }

    /**
     * A supplier billing through its own branch is one supplier.
     *
     * Keyed on the contact instead, Gulf Medical would appear twice — once with 105.000 and once
     * with 30.000 — and would rank below Delta Pharma on both halves while out-spending it.
     */
    #[Test]
    public function a_suppliers_branch_is_not_counted_as_a_separate_supplier(): void
    {
        $labels = array_map(
            static fn (ResultRow $row): string => (string) $row->labels['supplier'],
            $this->ask(['purchase_cost'], dimensions: ['supplier'])->rows,
        );

        self::assertNotContains('Gulf Medical Warehouse', $labels);
        self::assertContains('Gulf Medical', $labels);
    }

    // ── Units of measure ───────────────────────────────────────────────────────────────

    #[Test]
    public function quantities_in_two_unit_categories_are_not_added_into_one_number(): void
    {
        $ordered = $this->ask(['purchase_qty_ordered'])->totals['purchase_qty_ordered'];

        // 36 boxes and 4 cartons are not 40 of anything. §16 asks for compatible units to be
        // preserved, and `UnitBasis` is what refuses the incompatible ones.
        self::assertFalse($ordered->isAvailable());
        self::assertSame('units_do_not_convert', $ordered->reason);
    }

    #[Test]
    public function a_single_unit_category_totals_and_names_its_unit(): void
    {
        $ordered = $this->ask(
            ['purchase_qty_ordered'],
            filters: ['brand' => [$this->brandMedline]],
        )->totals['purchase_qty_ordered'];

        self::assertTrue($ordered->isAvailable());
        self::assertSame('36', $this->quantity($ordered));
        self::assertSame(['Boxes'], $ordered->meta['units'] ?? null);
    }

    // ── Who may see what ───────────────────────────────────────────────────────────────

    /**
     * The unit price agreed with a supplier is the one figure here with its own permission.
     *
     * `purchases.view_supplier_pricing` exists in the catalogue for exactly this and nothing in
     * the analytics engine had ever used it.
     */
    #[Test]
    public function the_average_purchase_price_needs_the_supplier_pricing_permission(): void
    {
        self::assertSame(
            Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
            MetricRegistry::get('average_purchase_price')->permission,
        );

        $buyer = $this->userWith([Permissions::PURCHASES_VIEW], [$this->companyId]);
        $permitted = array_keys(MetricRegistry::permitted($buyer));

        self::assertContains('purchase_cost', $permitted);
        self::assertNotContains('average_purchase_price', $permitted);

        $pricer = $this->userWith([Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING], [$this->companyId]);
        self::assertContains('average_purchase_price', array_keys(MetricRegistry::permitted($pricer)));
    }

    #[Test]
    public function a_user_without_the_purchasing_permission_sees_no_purchasing_metric(): void
    {
        $seller = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        foreach (MetricRegistry::permitted($seller) as $id => $metric) {
            self::assertNotSame('purchasing', $metric->group, "{$id} should not be permitted without purchases.view");
        }
    }

    // ── Isolation ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function another_companys_purchases_are_not_in_this_companys_figures(): void
    {
        $other = $this->order('PO/2026/0099', 4000, '2026-06-20', '500.000', companyId: $this->otherCompanyId);
        $this->line($other, $this->dressing, qty: '50', received: '50', price: '10.000', net: '500.000', tax: '0.000', uom: $this->carton, companyId: $this->otherCompanyId);

        self::assertSame('171.000', $this->money($this->ask(['purchase_cost'])->totals['purchase_cost']));
    }

    // ── The engine's own contract ──────────────────────────────────────────────────────

    #[Test]
    public function the_purchase_sources_know_which_sync_steps_fill_them(): void
    {
        self::assertSame(['purchase_orders', 'purchase_order_lines'], FactSource::syncSteps(FactSource::PURCHASE_LINES));
        self::assertSame(['purchase_orders'], FactSource::syncSteps(FactSource::PURCHASE_ORDERS));

        foreach ([FactSource::PURCHASE_LINES, FactSource::PURCHASE_ORDERS] as $source) {
            self::assertNotSame('', FactSource::describe($source)['en']);
            self::assertNotSame('', FactSource::describe($source)['ar']);
            self::assertSame('order_date', FactSource::dateBasis($source));
            self::assertFalse(FactSource::isSnapshot($source));
        }
    }

    #[Test]
    public function the_supplier_dimension_belongs_to_the_purchase_sources_and_nowhere_else(): void
    {
        self::assertContains('supplier', DimensionRegistry::forSource(FactSource::PURCHASE_LINES));
        self::assertContains('supplier', DimensionRegistry::forSource(FactSource::PURCHASE_ORDERS));

        foreach ([FactSource::SALES_LINES, FactSource::INVOICES, FactSource::PAYMENTS, FactSource::INVENTORY] as $source) {
            self::assertNotContains('supplier', DimensionRegistry::forSource($source), $source);
        }
    }

    /** No metric spans a purchase and a sale: §16's costs are not netted against revenue. */
    #[Test]
    public function no_metric_mixes_a_purchase_source_with_a_sales_source(): void
    {
        $purchase = [FactSource::PURCHASE_LINES, FactSource::PURCHASE_ORDERS];

        foreach (MetricRegistry::all() as $id => $metric) {
            foreach (array_filter([$metric->ratio, $metric->difference]) as $parts) {
                foreach ($parts as $key => $part) {
                    if ($key === 'scale' || ! MetricRegistry::has((string) $part)) {
                        continue;
                    }

                    self::assertSame(
                        in_array($metric->source, $purchase, true),
                        in_array(MetricRegistry::get((string) $part)->source, $purchase, true),
                        "{$id} is built from a metric on the other side of the trade",
                    );
                }
            }
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     * @param  array<string, list<int|string>>  $filters
     */
    private function ask(array $metrics, array $dimensions = [], array $filters = []): QueryResult
    {
        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'filters' => $filters,
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $this->range());

        return $this->engine->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $this->range(),
                'KWD',
            ),
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function money(Metric $metric): string
    {
        self::assertNotNull($metric->money(), 'Expected a money figure, got '.$metric->state.'.');

        return $metric->money()->toResponseString();
    }

    private function quantity(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a quantity, got '.$metric->state.' ('.($metric->reason ?? '').').');

        return rtrim(rtrim((string) $metric->value, '0'), '.');
    }

    private function rowByLabel(QueryResult $result, string $dimension, string $label): ResultRow
    {
        foreach ($result->rows as $row) {
            if (($row->labels[$dimension] ?? null) === $label) {
                return $row;
            }
        }

        self::fail("No row labelled '{$label}' for dimension '{$dimension}'.");
    }

    private function unit(int $odooId, string $name, int $categoryOdooId, string $categoryName, string $factor, string $factorInv, string $type): UnitOfMeasure
    {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $categoryOdooId,
            'category_name' => $categoryName,
            'factor' => $factor,
            'factor_inv' => $factorInv,
            'rounding' => '0.010000',
            'uom_type' => $type,
            // What the post-sync pass fills in; set here because this test exercises the engine.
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

    private function partner(int $odooId, string $name, bool $isCompany = false, ?int $commercialParent = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $isCompany,
            'commercial_partner_odoo_id' => $commercialParent,
            'is_customer' => false,
            'is_supplier' => true,
            'active' => true,
        ]);
    }

    private function order(
        string $number,
        int $partnerOdooId,
        string $date,
        string $amount,
        string $state = 'purchase',
        ?int $companyId = null,
    ): PurchaseOrder {
        return PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Supplier '.$partnerOdooId,
            'state' => $state,
            'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
            'date_planned' => CarbonImmutable::parse($date.' 09:00:00')->addDays(14),
            'receipt_status' => null,
            'invoice_status' => 'no',
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => $amount,
            'amount_total_company' => $amount,
            'rate_to_company' => '1.000000000000',
            'synced_at' => now(),
        ]);
    }

    private function line(
        PurchaseOrder $order,
        Product $product,
        string $qty,
        string $received,
        string $price,
        string $net,
        string $tax,
        UnitOfMeasure $uom,
        ?int $companyId = null,
    ): PurchaseOrderItem {
        return PurchaseOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($order->name.$product->odoo_id),
            'purchase_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
            'product_qty' => $qty,
            'qty_received' => $received,
            'qty_invoiced' => '0',
            'price_unit' => $price,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => $tax,
            'price_total' => bcadd($net, $tax, 6),
            'currency_code' => 'KWD',
            'uom_id' => $uom->id,
            'uom_odoo_id' => $uom->odoo_id,
            'order_date' => $order->date_order,
            'date_planned' => $order->date_planned,
            'synced_at' => now(),
        ]);
    }
}

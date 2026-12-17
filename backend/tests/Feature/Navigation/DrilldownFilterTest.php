<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Domain\Navigation\DrilldownRegistry;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whether a drilldown actually lands where it promised.
 *
 * `DrilldownRegistryTest` checks the registry against the router: the target exists, the route
 * exists, the permission matches. None of that says the filters work, and the filters are where
 * this went wrong before anyone looked.
 *
 * A customer page is keyed on the **commercial partner** — the routes file says so, and
 * `PartnerIdentity` is the whole machinery for it — because a hospital ordering to three wards is
 * one customer with one page. But before this work the orders list and the invoices list took no
 * counterparty filter at all, and the three lists that did take one each meant something different
 * by it: `payments` and `deliveries` took a local `partner_id`, `purchase-orders` took the
 * contact's Odoo id. Pointing a customer page at any of them with the id that page is keyed on
 * would have returned the group's head record and silently dropped every document addressed to a
 * branch — which on a delivery list is most of them. The figure would say eleven orders and the
 * drilldown would show two, and nothing would say why.
 *
 * So the fixture is a group with a branch, and the question asked of every target is the same one:
 * does the group's page show the branch's documents?
 *
 *   Gulf Medical Supplies   3000   the group, a company record
 *     └─ Jahra Ward         3001   a delivery address under it
 *   Rival Medical           4000   somebody else entirely
 *
 * And on the buying side, where `purchase.order` and `stock.picking` carry no commercial column at
 * all and the identity has to be resolved through the partner mirror:
 *
 *   Mediline Distribution   5000   the group
 *     └─ Shuwaikh depot     5001   where the orders are actually placed
 *   Other Supplier          6000
 */
final class DrilldownFilterTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = 3000;

    private const BRANCH = 3001;

    private const RIVAL = 4000;

    private const SUPPLIER = 5000;

    private const SUPPLIER_BRANCH = 5001;

    private const OTHER_SUPPLIER = 6000;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private Product $syringe;

    private Product $glove;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->partner(self::GROUP, 'Gulf Medical Supplies', null, isCompany: true);
        $this->partner(self::BRANCH, 'Gulf Medical Supplies, Jahra Ward', self::GROUP);
        $this->partner(self::RIVAL, 'Rival Medical', null, isCompany: true);
        $this->partner(self::SUPPLIER, 'Mediline Distribution', null, isCompany: true, supplier: true);
        $this->partner(self::SUPPLIER_BRANCH, 'Mediline, Shuwaikh depot', self::SUPPLIER, supplier: true);
        $this->partner(self::OTHER_SUPPLIER, 'Other Supplier', null, isCompany: true, supplier: true);

        $this->order('SO-HEAD', self::GROUP, self::GROUP);
        $this->order('SO-BRANCH', self::BRANCH, self::GROUP);
        $this->order('SO-RIVAL', self::RIVAL, self::RIVAL);

        $this->invoice('INV-HEAD', self::GROUP, self::GROUP);
        $this->invoice('INV-BRANCH', self::BRANCH, self::GROUP);
        $this->invoice('INV-RIVAL', self::RIVAL, self::RIVAL);

        $this->payment('PAY-HEAD', self::GROUP);
        $this->payment('PAY-BRANCH', self::BRANCH);
        $this->payment('PAY-RIVAL', self::RIVAL);

        $this->purchaseOrder('PO-HEAD', self::SUPPLIER);
        $this->purchaseOrder('PO-BRANCH', self::SUPPLIER_BRANCH);
        $this->purchaseOrder('PO-OTHER', self::OTHER_SUPPLIER);

        $this->shipment('WH/OUT/HEAD', self::GROUP);
        $this->shipment('WH/OUT/BRANCH', self::BRANCH);
        $this->shipment('WH/OUT/RIVAL', self::RIVAL);

        $this->syringe = $this->product(901, 'Syringe 5ml');
        $this->glove = $this->product(902, 'Examination gloves');

        // SO-HEAD carries the syringe twice, deliberately: a document with two lines of one
        // product is still one document, and an EXISTS says so where a join would not.
        $this->orderLine('SO-HEAD', $this->syringe);
        $this->orderLine('SO-HEAD', $this->syringe);
        $this->orderLine('SO-BRANCH', $this->glove);
        $this->orderLine('SO-RIVAL', $this->syringe);

        $this->invoiceLine('INV-HEAD', $this->syringe);
        $this->invoiceLine('INV-BRANCH', $this->glove);

        $this->purchaseLine('PO-HEAD', $this->syringe);
        $this->purchaseLine('PO-BRANCH', $this->glove);

        $this->user = $this->userWithEverything([$this->companyId]);
    }

    // ── Opening a product's own documents ───────────────────────────────────────────────

    #[Test]
    public function a_products_orders_are_the_documents_that_contain_it(): void
    {
        $names = $this->names('/api/v1/orders?product_id='.$this->syringe->id, 'number');

        sort($names);
        self::assertSame(['SO-HEAD', 'SO-RIVAL'], $names, 'the glove order is not a syringe order');
    }

    /** Two lines of one product is one document, not two rows. */
    #[Test]
    public function a_document_carrying_a_product_twice_is_listed_once(): void
    {
        $names = $this->names('/api/v1/orders?product_id='.$this->syringe->id.'&commercial_partner_odoo_id='.self::GROUP, 'number');

        self::assertSame(['SO-HEAD'], $names);
    }

    #[Test]
    public function a_products_invoices_and_purchases_are_the_documents_that_contain_it(): void
    {
        self::assertSame(['INV-HEAD'], $this->names('/api/v1/invoices?product_id='.$this->syringe->id, 'number'));
        self::assertSame(['PO-HEAD'], $this->names('/api/v1/purchase-orders?product_id='.$this->syringe->id, 'number'));
    }

    /** A line taken off a document stops putting that document in the product's list. */
    #[Test]
    public function a_removed_line_no_longer_names_its_document(): void
    {
        SalesOrderItem::query()->withoutGlobalScopes()
            ->where('product_id', $this->syringe->id)
            ->update(['removed_at' => now()]);

        self::assertSame([], $this->names('/api/v1/orders?product_id='.$this->syringe->id, 'number'));
    }

    #[Test]
    public function a_product_nobody_sold_returns_an_empty_list_and_not_everything(): void
    {
        $dressing = $this->product(903, 'Dressing pack');

        self::assertSame([], $this->names('/api/v1/orders?product_id='.$dressing->id, 'number'));
    }

    // ── The tables that carry their own commercial column ───────────────────────────────

    #[Test]
    public function a_customers_orders_include_the_ones_addressed_to_its_branch(): void
    {
        $names = $this->names('/api/v1/orders?commercial_partner_odoo_id='.self::GROUP, 'number');

        sort($names);
        self::assertSame(['SO-BRANCH', 'SO-HEAD'], $names);
    }

    #[Test]
    public function a_customers_invoices_include_the_ones_addressed_to_its_branch(): void
    {
        $names = $this->names('/api/v1/invoices?commercial_partner_odoo_id='.self::GROUP, 'number');

        sort($names);
        self::assertSame(['INV-BRANCH', 'INV-HEAD'], $names);
    }

    // ── The tables with no commercial column, resolved through the partner mirror ────────

    #[Test]
    public function a_customers_payments_include_the_ones_recorded_against_its_branch(): void
    {
        $names = $this->names('/api/v1/payments?commercial_partner_odoo_id='.self::GROUP, 'number');

        sort($names);
        self::assertSame(['PAY-BRANCH', 'PAY-HEAD'], $names);
    }

    #[Test]
    public function a_suppliers_purchase_orders_include_the_ones_placed_with_its_depot(): void
    {
        $names = $this->names('/api/v1/purchase-orders?commercial_partner_odoo_id='.self::SUPPLIER, 'number');

        sort($names);
        self::assertSame(['PO-BRANCH', 'PO-HEAD'], $names);
    }

    #[Test]
    public function a_customers_transfers_include_the_ones_addressed_to_its_branch(): void
    {
        $names = $this->names('/api/v1/deliveries?commercial_partner_odoo_id='.self::GROUP.'&kind=outgoing', 'number');

        sort($names);
        self::assertSame(['WH/OUT/BRANCH', 'WH/OUT/HEAD'], $names);
    }

    // ── What the filter must not do ─────────────────────────────────────────────────────

    #[Test]
    public function the_filter_never_reaches_another_counterparty(): void
    {
        foreach ([
            '/api/v1/orders?commercial_partner_odoo_id='.self::GROUP => 'SO-RIVAL',
            '/api/v1/invoices?commercial_partner_odoo_id='.self::GROUP => 'INV-RIVAL',
            '/api/v1/payments?commercial_partner_odoo_id='.self::GROUP => 'PAY-RIVAL',
            '/api/v1/purchase-orders?commercial_partner_odoo_id='.self::SUPPLIER => 'PO-OTHER',
        ] as $url => $absent) {
            $body = $this->actingAs($this->user)->getJson($url)->assertOk()->json();

            self::assertStringNotContainsString($absent, json_encode($body, JSON_THROW_ON_ERROR), $url);
        }
    }

    /**
     * The branch contact's own id still answers for the branch alone.
     *
     * The new filter is an addition and not a replacement: `partner_odoo_id` on purchase orders and
     * `partner_id` on payments and transfers answer "this contact", which is a real question a
     * contact page asks. Changing their meaning would have moved every existing caller's answer.
     */
    #[Test]
    public function the_contact_level_filters_still_mean_the_contact(): void
    {
        $names = $this->names('/api/v1/purchase-orders?partner_odoo_id='.self::SUPPLIER_BRANCH, 'number');

        self::assertSame(['PO-BRANCH'], $names);
    }

    #[Test]
    public function a_counterparty_with_nothing_of_its_own_returns_an_empty_list_and_not_everything(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/v1/orders?commercial_partner_odoo_id=999999')->assertOk();

        self::assertSame([], $response->json('data'));
    }

    // ── Every filter the registry declares ──────────────────────────────────────────────

    /**
     * The registry names a query parameter per dimension per target. A name that no endpoint
     * accepts is worse than no name: the client sends it, the request is rejected, and the figure
     * that offered the link looks broken. Nothing static can check this — the parameter lives in a
     * validation array — so it is checked by asking.
     */
    #[Test]
    public function every_filter_the_registry_declares_is_accepted_by_the_endpoint_it_names(): void
    {
        $values = [
            'company_id' => (string) $this->companyId,
            'commercial_partner_odoo_id' => (string) self::GROUP,
            'salesperson_odoo_id' => '1',
            'brand_id' => '1',
            'product_id' => (string) $this->syringe->id,
            'warehouse_id' => '1',
            // The journal-line list takes the account's local id. Any integer will do: this test
            // asks whether the parameter is accepted, not what it returns.
            'accounting_account_id' => '1',
        ];

        $checked = 0;

        foreach (DrilldownRegistry::all() as $id => $target) {
            foreach ($target->filters as $dimension => $parameter) {
                self::assertArrayHasKey($parameter, $values, "no probe value for `{$parameter}`");

                $url = route($target->route, [$parameter => $values[$parameter]], absolute: false);

                $this->actingAs($this->user)
                    ->getJson($url)
                    ->assertOk("target `{$id}` maps `{$dimension}` to `{$parameter}`, which {$target->route} rejects");

                $checked++;
            }
        }

        self::assertGreaterThan(15, $checked, 'the registry declares almost no filters');
    }

    /** A period carries over only where the list has one to carry. */
    #[Test]
    public function the_ranged_targets_accept_a_period_and_the_snapshot_does_not(): void
    {
        foreach (DrilldownRegistry::all() as $id => $target) {
            $url = route($target->route, ['from' => '2026-06-01', 'to' => '2026-06-30'], absolute: false);

            $response = $this->actingAs($this->user)->getJson($url);

            if ($target->ranged) {
                $response->assertOk("target `{$id}` says it takes a period and {$target->route} refuses one");
            } else {
                // Stock is the only one. It does not have to *refuse* a period — an ignored
                // parameter is not an error — but it must not be declared as taking one, because a
                // balance filtered by last month would answer a different question from the figure
                // that was clicked.
                self::assertSame('stock', $id, 'a second target claims to have no period');
            }
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /** @return list<string> */
    private function names(string $url, string $field): array
    {
        $rows = $this->actingAs($this->user)->getJson($url)->assertOk()->json('data');

        return array_values(array_map(static fn (array $row): string => (string) $row[$field], $rows));
    }

    private function partner(int $odooId, string $name, ?int $parent, bool $isCompany = false, bool $supplier = false): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'commercial_partner_odoo_id' => $parent,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $isCompany,
            'is_customer' => ! $supplier,
            'is_supplier' => $supplier,
            'active' => true,
        ]);
    }

    private function order(string $name, int $partner, int $commercial): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => $partner,
            'commercial_partner_odoo_id' => $commercial,
            'partner_name' => 'Partner '.$partner,
            'date_order' => CarbonImmutable::parse('2026-06-10 09:00:00'),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '1000',
            'amount_tax' => '0',
            'amount_total' => '1000',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => '1000',
            'amount_total_company' => '1000',
            'synced_at' => now(),
        ]);
    }

    private function invoice(string $name, int $partner, int $commercial): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => $partner,
            'commercial_partner_odoo_id' => $commercial,
            'partner_name' => 'Partner '.$partner,
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'invoice_date_due' => '2026-07-10',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000',
            'amount_tax' => '0',
            'amount_total' => '1000',
            'amount_residual' => '1000',
            'amount_untaxed_signed' => '1000',
            'amount_total_signed' => '1000',
            'amount_residual_signed' => '1000',
            'synced_at' => now(),
        ]);
    }

    private function payment(string $name, int $partner): void
    {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => $partner,
            'partner_name' => 'Partner '.$partner,
            'state' => 'paid',
            'date' => '2026-06-12',
            'amount' => '500',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'move_odoo_id' => crc32($name) + 1,
            'is_internal_transfer' => false,
            'is_reconciled' => false,
            'synced_at' => now(),
        ]);
    }

    private function purchaseOrder(string $name, int $partner): void
    {
        PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => $partner,
            'partner_name' => 'Supplier '.$partner,
            'state' => 'purchase',
            'date_order' => CarbonImmutable::parse('2026-06-08 09:00:00'),
            'date_planned' => CarbonImmutable::parse('2026-06-22 09:00:00'),
            'receipt_status' => null,
            'invoice_status' => 'no',
            'amount_untaxed' => '2000',
            'amount_tax' => '0.000',
            'amount_total' => '2000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => '2000',
            'amount_total_company' => '2000',
            'rate_to_company' => '1.000000000000',
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'list_price' => '20.000',
            'standard_price' => '10.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function orderLine(string $orderName, Product $product): void
    {
        static $odooId = 70000;

        // Without a request there is no authenticated user, and the company scope fails closed.
        $order = SalesOrder::query()->withoutGlobalScopes()->where('name', $orderName)->firstOrFail();

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '0',
            'qty_invoiced' => '0',
            'price_unit' => '20.000',
            'discount' => '0',
            'price_subtotal' => '20.000',
            'price_total' => '20.000',
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function invoiceLine(string $invoiceName, Product $product): void
    {
        static $odooId = 71000;

        $invoice = Invoice::query()->withoutGlobalScopes()->where('name', $invoiceName)->firstOrFail();

        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'sign' => 1,
            'quantity' => '1',
            'price_unit' => '20.000',
            'discount' => '0',
            'price_subtotal' => '20.000',
            'price_total' => '20.000',
            'currency_code' => 'KWD',
            'invoice_date' => $invoice->invoice_date,
            'synced_at' => now(),
        ]);
    }

    private function purchaseLine(string $orderName, Product $product): void
    {
        static $odooId = 72000;

        $order = PurchaseOrder::query()->withoutGlobalScopes()->where('name', $orderName)->firstOrFail();

        PurchaseOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'purchase_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_qty' => '1',
            'qty_received' => '0',
            'qty_invoiced' => '0',
            'price_unit' => '10.000',
            'discount' => '0',
            'price_subtotal' => '10.000',
            'price_total' => '10.000',
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function shipment(string $name, int $partner): void
    {
        Shipment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => $partner,
            'partner_name' => 'Partner '.$partner,
            'picking_type_code' => 'outgoing',
            'state' => 'done',
            'scheduled_date' => CarbonImmutable::parse('2026-06-14 09:00:00'),
            'date_done' => CarbonImmutable::parse('2026-06-14 11:00:00'),
            'synced_at' => now(),
        ]);
    }
}

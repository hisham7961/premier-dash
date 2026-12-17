<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Domain\Access\Permissions;
use App\Domain\Business\RelatedDocuments;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Shipment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The documents beside a document.
 *
 * V3 §22 wants an order's page to show its shipments, §23 wants an invoice's page to show its
 * credit notes, and both qualify the link: §22 forbids inventing an order-to-payment relationship
 * "based only on a matching customer or amount", §23 admits related documents "where verified". So
 * the only links here are the ones Odoo itself recorded by id — `sale_order_odoo_id`,
 * `purchase_order_odoo_id`, `reversed_entry_odoo_id` — and these tests are mostly about the two
 * ways such a walk goes wrong.
 *
 * The first is the collision. Odoo numbers each database from one, so two connected accounts hold
 * the same ids for different documents; `CrossConnectionLinkTest` exists because four walks
 * resolved on the id alone. Each lookup here is given the same id in both accounts, so a missing
 * connection predicate fails rather than passes by luck.
 *
 * The second is the silent empty list. "There are no shipments" and "you may not see shipments"
 * are different answers, and a page that returns the first when it means the second tells the
 * reader their order was never delivered.
 */
final class RelatedDocumentsTest extends TestCase
{
    use RefreshDatabase;

    /** One id, held by both accounts, behind different documents. */
    private const SHARED_ORDER_ID = 4242;

    private const SHARED_INVOICE_ID = 8484;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaCompany = $alphaFirst;
        $this->betaCompany = $betaFirst;
    }

    // ── An order's shipments ────────────────────────────────────────────────────────────

    #[Test]
    public function an_orders_page_lists_the_transfers_raised_from_it(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'SO/ALPHA/0001');

        $this->transfer($this->alpha, $this->alphaCompany, 'WH/OUT/0001', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-14');
        $this->transfer($this->alpha, $this->alphaCompany, 'WH/OUT/0002', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-12');

        // Another order's transfer, in the same company. Nothing links it to this order.
        $this->transfer($this->alpha, $this->alphaCompany, 'WH/OUT/0003', 'sale_order_odoo_id', 9191, '2026-06-13');

        $shipments = $this->read('/api/v1/orders/'.$order->id)['shipments'];

        self::assertSame('ok', $shipments['state']);
        // Ordered by the date they were promised for, not by primary key.
        self::assertSame(['WH/OUT/0002', 'WH/OUT/0001'], array_column($shipments['documents'], 'number'));
        self::assertSame('outgoing', $shipments['documents'][0]['kind']);
    }

    #[Test]
    public function an_order_with_no_transfers_says_so_rather_than_nothing(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, 777, 'SO/ALPHA/0002');

        $shipments = $this->read('/api/v1/orders/'.$order->id)['shipments'];

        self::assertSame('ok', $shipments['state']);
        self::assertSame([], $shipments['documents']);
    }

    /**
     * The collision. Both accounts numbered an order 4242; Beta's has a transfer against it.
     */
    #[Test]
    public function an_order_does_not_claim_the_other_accounts_transfer_with_the_same_order_id(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'SO/ALPHA/0003');

        $this->salesOrder($this->beta, $this->betaCompany, self::SHARED_ORDER_ID, 'SO/BETA/0003');
        $this->transfer($this->beta, $this->betaCompany, 'WH/BETA/0001', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-14');

        $body = $this->readAcrossBoth('/api/v1/orders/'.$order->id);

        self::assertSame([], $body['data']['shipments']['documents'], "the order claimed another account's transfer");
        self::assertStringNotContainsString(
            'WH/BETA/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** And the same walk still works inside one account, with the id held by both. */
    #[Test]
    public function an_order_still_finds_its_own_accounts_transfer_when_both_hold_the_id(): void
    {
        // Beta's row is created first, so a query ordered by primary key would return it.
        $this->transfer($this->beta, $this->betaCompany, 'WH/BETA/0002', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-14');

        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'SO/ALPHA/0004');
        $this->transfer($this->alpha, $this->alphaCompany, 'WH/ALPHA/0002', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-14');

        $body = $this->readAcrossBoth('/api/v1/orders/'.$order->id);

        self::assertSame(['WH/ALPHA/0002'], array_column($body['data']['shipments']['documents'], 'number'));
    }

    /**
     * An order's shipments are inventory information. A reader without it gets a reason.
     */
    #[Test]
    public function a_reader_without_inventory_permission_is_told_so_not_shown_an_empty_list(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'SO/ALPHA/0005');
        $this->transfer($this->alpha, $this->alphaCompany, 'WH/OUT/0009', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-14');

        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alphaCompany->id]);

        $shipments = $this->actingAs($user)
            ->getJson('/api/v1/orders/'.$order->id)
            ->assertOk()
            ->json('data.shipments');

        self::assertSame('not_permitted', $shipments['state']);
        self::assertSame([], $shipments['documents']);
        self::assertNotNull($shipments['reason']);
        self::assertNotNull($shipments['reason_ar'], 'the refusal has to be sayable in Arabic too');
    }

    // ── A purchase order's receipts ─────────────────────────────────────────────────────

    #[Test]
    public function a_purchase_orders_page_lists_the_receipts_raised_against_it(): void
    {
        $order = $this->purchaseOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'PO/ALPHA/0001');

        $this->transfer($this->alpha, $this->alphaCompany, 'WH/IN/0001', 'purchase_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-20', 'incoming');

        // The same id on the sales side must not answer the purchase question.
        $this->transfer($this->alpha, $this->alphaCompany, 'WH/OUT/0010', 'sale_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-19');

        $receipts = $this->read('/api/v1/purchase-orders/'.$order->id)['receipts'];

        self::assertSame('ok', $receipts['state']);
        self::assertSame(['WH/IN/0001'], array_column($receipts['documents'], 'number'));
        self::assertSame('incoming', $receipts['documents'][0]['kind']);
    }

    #[Test]
    public function a_purchase_order_does_not_claim_the_other_accounts_receipt(): void
    {
        $order = $this->purchaseOrder($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'PO/ALPHA/0002');

        $this->purchaseOrder($this->beta, $this->betaCompany, self::SHARED_ORDER_ID, 'PO/BETA/0002');
        $this->transfer($this->beta, $this->betaCompany, 'WH/BETA/IN/0001', 'purchase_order_odoo_id', self::SHARED_ORDER_ID, '2026-06-20', 'incoming');

        $body = $this->readAcrossBoth('/api/v1/purchase-orders/'.$order->id);

        self::assertSame([], $body['data']['receipts']['documents']);
    }

    // ── An invoice's credit notes ───────────────────────────────────────────────────────

    #[Test]
    public function an_invoices_page_lists_the_credit_notes_raised_against_it(): void
    {
        $invoice = $this->invoice($this->alpha, $this->alphaCompany, self::SHARED_INVOICE_ID, 'INV/ALPHA/0001');

        $this->invoice($this->alpha, $this->alphaCompany, 8485, 'RINV/ALPHA/0001', 'out_refund', self::SHARED_INVOICE_ID, '2026-06-20');
        $this->invoice($this->alpha, $this->alphaCompany, 8486, 'RINV/ALPHA/0002', 'out_refund', self::SHARED_INVOICE_ID, '2026-06-18');

        // An unrelated credit note, against a different invoice.
        $this->invoice($this->alpha, $this->alphaCompany, 8487, 'RINV/ALPHA/0003', 'out_refund', 9999, '2026-06-19');

        $reversals = $this->read('/api/v1/invoices/'.$invoice->id)['reversals'];

        self::assertSame('ok', $reversals['state']);
        self::assertNull($reversals['reverses'], 'an invoice reverses nothing');
        self::assertSame(['RINV/ALPHA/0002', 'RINV/ALPHA/0001'], array_column($reversals['reversed_by'], 'number'));
        self::assertSame(0, $reversals['withheld']);
    }

    /** The other end of the same column: the credit note names what it reverses. */
    #[Test]
    public function a_credit_notes_page_names_the_invoice_it_reverses(): void
    {
        $this->invoice($this->alpha, $this->alphaCompany, self::SHARED_INVOICE_ID, 'INV/ALPHA/0002');
        $note = $this->invoice($this->alpha, $this->alphaCompany, 8490, 'RINV/ALPHA/0004', 'out_refund', self::SHARED_INVOICE_ID, '2026-06-20');

        $reversals = $this->read('/api/v1/invoices/'.$note->id)['reversals'];

        self::assertSame('INV/ALPHA/0002', $reversals['reverses']['number']);
        self::assertSame('ok', $reversals['reverses']['state']);
        self::assertSame([], $reversals['reversed_by']);
    }

    /**
     * Odoo says this reverses something the mirror has not reached. A credit note that reverses
     * nothing would be a lie; the honest answer names the gap.
     */
    #[Test]
    public function a_credit_note_whose_original_is_not_mirrored_says_that_rather_than_nothing(): void
    {
        $note = $this->invoice($this->alpha, $this->alphaCompany, 8491, 'RINV/ALPHA/0005', 'out_refund', 123456, '2026-06-20');

        $reversals = $this->read('/api/v1/invoices/'.$note->id)['reversals'];

        self::assertSame('unavailable', $reversals['reverses']['state']);
        self::assertNull($reversals['reverses']['number']);
        self::assertNotNull($reversals['reverses']['detail_ar']);
    }

    #[Test]
    public function an_invoice_does_not_claim_the_other_accounts_credit_note(): void
    {
        $invoice = $this->invoice($this->alpha, $this->alphaCompany, self::SHARED_INVOICE_ID, 'INV/ALPHA/0003');

        $this->invoice($this->beta, $this->betaCompany, self::SHARED_INVOICE_ID, 'INV/BETA/0003');
        $this->invoice($this->beta, $this->betaCompany, 8495, 'RINV/BETA/0001', 'out_refund', self::SHARED_INVOICE_ID, '2026-06-20');

        $body = $this->readAcrossBoth('/api/v1/invoices/'.$invoice->id);

        self::assertSame([], $body['data']['reversals']['reversed_by']);
        self::assertStringNotContainsString(
            'RINV/BETA/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    #[Test]
    public function a_credit_note_does_not_reverse_the_other_accounts_invoice_with_the_same_id(): void
    {
        $this->invoice($this->beta, $this->betaCompany, self::SHARED_INVOICE_ID, 'INV/BETA/0004');
        $note = $this->invoice($this->alpha, $this->alphaCompany, 8496, 'RINV/ALPHA/0006', 'out_refund', self::SHARED_INVOICE_ID, '2026-06-20');

        $body = $this->readAcrossBoth('/api/v1/invoices/'.$note->id);

        self::assertSame('unavailable', $body['data']['reversals']['reverses']['state']);
        self::assertStringNotContainsString(
            'INV/BETA/0004',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * The payables guard, called directly.
     *
     * A supplier bill's own page already 404s without the payables permission, so this guard is
     * reached only when something else calls the resolver. It is tested here because it exists:
     * a related-document walk that is safe only because of where it happens to be called from is
     * one refactor away from not being safe.
     */
    #[Test]
    public function a_supplier_bills_related_documents_need_the_payables_permission(): void
    {
        $bill = $this->invoice($this->alpha, $this->alphaCompany, 8500, 'BILL/ALPHA/0001', 'in_invoice');

        $reader = $this->userWith([Permissions::FINANCE_VIEW], [$this->alphaCompany->id]);
        $payables = $this->userWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES], [$this->alphaCompany->id]);

        $this->actingAs($reader);
        $refused = RelatedDocuments::reversalsOf($bill, $reader);
        self::assertSame('not_permitted', $refused['state']);

        $this->actingAs($payables);
        self::assertSame('ok', RelatedDocuments::reversalsOf($bill, $payables)['state']);
    }

    /** And a reader with no finance permission at all is refused before any query runs. */
    #[Test]
    public function related_documents_need_permission_to_view_invoices(): void
    {
        $invoice = $this->invoice($this->alpha, $this->alphaCompany, 8501, 'INV/ALPHA/0007');
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alphaCompany->id]);

        $this->actingAs($user);
        $refused = RelatedDocuments::reversalsOf($invoice, $user);

        self::assertSame('not_permitted', $refused['state']);
        self::assertNull($refused['reverses']);
        self::assertSame([], $refused['reversed_by']);
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────────

    private function read(string $url): array
    {
        $user = $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::PURCHASES_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->alphaCompany->id]);

        return $this->actingAs($user)->getJson($url)->assertOk()->json('data');
    }

    private function readAcrossBoth(string $url): array
    {
        $user = $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::PURCHASES_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->alphaCompany->id, $this->betaCompany->id]);

        return $this->actingAs($user)->getJson($this->acrossCompanies($url))->assertOk()->json();
    }

    private function salesOrder(OdooConnection $connection, Company $company, int $odooId, string $name): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'partner_name' => 'A Customer',
            'date_order' => CarbonImmutable::parse('2026-06-10 09:00:00'),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => '100',
            'amount_total_company' => '100',
            'synced_at' => now(),
        ]);
    }

    private function purchaseOrder(OdooConnection $connection, Company $company, int $odooId, string $name): PurchaseOrder
    {
        return PurchaseOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => 5000,
            'partner_name' => 'A Supplier',
            'date_order' => CarbonImmutable::parse('2026-06-10 09:00:00'),
            'state' => 'purchase',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'synced_at' => now(),
        ]);
    }

    private function transfer(
        OdooConnection $connection,
        Company $company,
        string $name,
        string $column,
        int $orderOdooId,
        string $scheduled,
        string $kind = 'outgoing',
    ): Shipment {
        return Shipment::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($connection->id.$name),
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => 3000,
            'partner_name' => 'A Counterparty',
            'picking_type_code' => $kind,
            'state' => 'done',
            $column => $orderOdooId,
            'scheduled_date' => CarbonImmutable::parse($scheduled.' 09:00:00'),
            'date_done' => CarbonImmutable::parse($scheduled.' 11:00:00'),
            'synced_at' => now(),
        ]);
    }

    private function invoice(
        OdooConnection $connection,
        Company $company,
        int $odooId,
        string $name,
        string $moveType = 'out_invoice',
        ?int $reverses = null,
        string $date = '2026-06-10',
    ): Invoice {
        return Invoice::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'A Counterparty',
            'invoice_date' => $date,
            'date' => $date,
            'invoice_date_due' => '2026-07-10',
            'reversed_entry_odoo_id' => $reverses,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'amount_residual' => '100',
            'amount_untaxed_signed' => '100',
            'amount_total_signed' => '100',
            'amount_residual_signed' => '100',
            'synced_at' => now(),
        ]);
    }
}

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
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one link Odoo did not record as an id.
 *
 * `account.move.invoice_origin` holds the source document's *name*, and several names separated by
 * commas when one invoice covers more than one order. §23 admits related documents "where
 * verified", and this is the weaker evidence, so the tests here are the three ways a name match
 * goes wrong where an id match could not.
 *
 * **Substrings.** `SO0012` is a substring of `SO00120`. A `LIKE '%SO0012%'` would return both, and
 * an order book numbered past nine thousand is where a business starts noticing.
 *
 * **Per-company sequences.** Odoo numbers documents per company, so `INV/2026/0001` exists once in
 * every company of one account. The id walks in this class need no company predicate — an id is
 * unique within an account — and a name match cannot do without one.
 *
 * **Names that resolve to nothing.** An invoice naming an order the mirror has not reached is a
 * data-quality fact. Returning fewer documents than the invoice claims, silently, is not an answer.
 */
final class OriginLinkTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaFirst;

    private Company $alphaSecond;

    private Company $betaFirst;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$alpha, $alphaFirst, $alphaSecond, $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaFirst = $alphaFirst;
        $this->alphaSecond = $alphaSecond;
        $this->betaFirst = $betaFirst;
    }

    // ── An order's invoices ─────────────────────────────────────────────────────────────

    #[Test]
    public function an_order_lists_the_invoices_raised_from_it(): void
    {
        $order = $this->salesOrder(10, 'SO0012');

        $this->invoice(100, 'INV/0001', origin: 'SO0012', date: '2026-06-15');
        $this->invoice(101, 'INV/0002', origin: 'SO0012', date: '2026-06-12');

        $invoices = $this->readOrder($order)['invoices'];

        self::assertSame('ok', $invoices['state']);
        self::assertSame(['INV/0002', 'INV/0001'], array_column($invoices['documents'], 'number'));
        self::assertSame(RelatedDocuments::ORIGIN_BASIS, $invoices['basis'], 'the weaker evidence has to say so');
    }

    /** One invoice covering three orders names all three, comma-separated. */
    #[Test]
    public function an_invoice_covering_several_orders_is_found_from_each_of_them(): void
    {
        $first = $this->salesOrder(20, 'SO0020');
        $second = $this->salesOrder(21, 'SO0021');

        $this->invoice(200, 'INV/0010', origin: 'SO0020, SO0021, SO0022');

        self::assertSame(['INV/0010'], array_column($this->readOrder($first)['invoices']['documents'], 'number'));
        self::assertSame(['INV/0010'], array_column($this->readOrder($second)['invoices']['documents'], 'number'));
    }

    /**
     * The substring trap. `SO0012` must not answer for `SO00120`, in either direction.
     */
    #[Test]
    public function a_longer_order_number_is_not_matched_by_a_shorter_one(): void
    {
        $short = $this->salesOrder(30, 'SO0012');
        $long = $this->salesOrder(31, 'SO00120');

        $this->invoice(300, 'INV/0020', origin: 'SO00120');

        self::assertSame([], $this->readOrder($short)['invoices']['documents'], 'SO0012 claimed SO00120’s invoice');
        self::assertSame(['INV/0020'], array_column($this->readOrder($long)['invoices']['documents'], 'number'));
    }

    /** And the same inside a comma-separated list, where a naive match has more to grab. */
    #[Test]
    public function a_substring_inside_a_list_of_origins_is_not_matched(): void
    {
        $order = $this->salesOrder(40, 'SO0040');

        $this->invoice(400, 'INV/0030', origin: 'SO00400, SO00401');

        self::assertSame([], $this->readOrder($order)['invoices']['documents']);
    }

    /**
     * Odoo numbers per company, so this name exists in both of Alpha's companies. The reader may
     * see both; the order's invoices are still only its own company's.
     */
    #[Test]
    public function an_order_does_not_claim_the_sibling_companys_invoice_of_the_same_name(): void
    {
        $order = $this->salesOrder(50, 'SO0050');

        $this->invoice(500, 'INV/OTHER/0001', origin: 'SO0050', company: $this->alphaSecond);

        $body = $this->readOrderAcross($order);

        self::assertSame([], $body['data']['invoices']['documents'], "the order claimed a sibling company's invoice");
        self::assertStringNotContainsString(
            'INV/OTHER/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** And the same name in another Odoo account entirely. */
    #[Test]
    public function an_order_does_not_claim_the_other_accounts_invoice_of_the_same_name(): void
    {
        $order = $this->salesOrder(60, 'SO0060');

        $this->invoice(600, 'INV/BETA/0001', origin: 'SO0060', connection: $this->beta, company: $this->betaFirst);

        $body = $this->readOrderAcross($order);

        self::assertSame([], $body['data']['invoices']['documents']);
        self::assertStringNotContainsString(
            'INV/BETA/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** A supplier bill naming the order is not one of a sales order's invoices. */
    #[Test]
    public function a_sales_orders_invoices_exclude_supplier_bills(): void
    {
        $order = $this->salesOrder(70, 'SO0070');

        $this->invoice(700, 'BILL/0001', origin: 'SO0070', moveType: 'in_invoice');

        self::assertSame([], $this->readOrder($order)['invoices']['documents']);
    }

    #[Test]
    public function an_orders_invoices_need_permission_to_view_invoices(): void
    {
        $order = $this->salesOrder(80, 'SO0080');
        $this->invoice(800, 'INV/0040', origin: 'SO0080');

        $user = $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
        ], [$this->alphaFirst->id]);

        $invoices = $this->actingAs($user)
            ->getJson('/api/v1/orders/'.$order->id)
            ->assertOk()
            ->json('data.invoices');

        self::assertSame('not_permitted', $invoices['state']);
        self::assertSame([], $invoices['documents']);
        self::assertNotNull($invoices['reason_ar']);
    }

    // ── A purchase order's bills ────────────────────────────────────────────────────────

    #[Test]
    public function a_purchase_order_lists_the_bills_raised_against_it(): void
    {
        $order = $this->purchaseOrder(90, 'PO0090');

        $this->invoice(900, 'BILL/0010', origin: 'PO0090', moveType: 'in_invoice');
        // A customer invoice naming the same order is not a bill.
        $this->invoice(901, 'INV/0050', origin: 'PO0090');

        $bills = $this->readPurchaseOrder($order)['bills'];

        self::assertSame('ok', $bills['state']);
        self::assertSame(['BILL/0010'], array_column($bills['documents'], 'number'));
    }

    #[Test]
    public function a_purchase_orders_bills_need_permission_to_view_payables(): void
    {
        $order = $this->purchaseOrder(95, 'PO0095');
        $this->invoice(950, 'BILL/0015', origin: 'PO0095', moveType: 'in_invoice');

        $user = $this->userWith([Permissions::PURCHASES_VIEW], [$this->alphaFirst->id]);

        $bills = $this->actingAs($user)
            ->getJson('/api/v1/purchase-orders/'.$order->id)
            ->assertOk()
            ->json('data.bills');

        self::assertSame('not_permitted', $bills['state']);
    }

    // ── An invoice's source documents ───────────────────────────────────────────────────

    #[Test]
    public function an_invoice_names_the_order_it_came_from(): void
    {
        $order = $this->salesOrder(110, 'SO0110');
        $invoice = $this->invoice(1100, 'INV/0060', origin: 'SO0110');

        $sources = $this->readInvoice($invoice)['source_documents'];

        self::assertSame('ok', $sources['state']);
        self::assertSame('sales_order', $sources['documents'][0]['kind']);
        self::assertSame('SO0110', $sources['documents'][0]['number']);
        self::assertSame($order->id, $sources['documents'][0]['id']);
        self::assertSame('ok', $sources['documents'][0]['state']);
    }

    /** Several names, resolved one by one, in the order Odoo wrote them. */
    #[Test]
    public function an_invoice_naming_three_orders_resolves_each_one(): void
    {
        $this->salesOrder(120, 'SO0120');
        $this->salesOrder(121, 'SO0121');
        $invoice = $this->invoice(1200, 'INV/0070', origin: 'SO0120, SO0121, SO0122');

        $documents = $this->readInvoice($invoice)['source_documents']['documents'];

        self::assertSame(['SO0120', 'SO0121', 'SO0122'], array_column($documents, 'number'));
        self::assertSame(['ok', 'ok', 'unresolved'], array_column($documents, 'state'));
        self::assertNull($documents[2]['id']);
        self::assertNotNull($documents[2]['detail_ar'], 'the unresolved name needs a sayable reason');
    }

    #[Test]
    public function an_invoice_with_no_origin_reports_no_source_documents(): void
    {
        $invoice = $this->invoice(130, 'INV/0080');

        $sources = $this->readInvoice($invoice)['source_documents'];

        self::assertSame('ok', $sources['state']);
        self::assertSame([], $sources['documents']);
    }

    /** A bill resolves against purchase orders, not sales orders of the same name. */
    #[Test]
    public function a_bill_resolves_its_origin_against_purchase_orders(): void
    {
        $purchase = $this->purchaseOrder(140, 'REF0140');
        $this->salesOrder(141, 'REF0140');

        $bill = $this->invoice(1400, 'BILL/0020', origin: 'REF0140', moveType: 'in_invoice');

        $documents = $this->readInvoice($bill)['source_documents']['documents'];

        self::assertSame('purchase_order', $documents[0]['kind']);
        self::assertSame($purchase->id, $documents[0]['id']);
    }

    /** The sibling company's order of the same name does not answer. */
    #[Test]
    public function an_invoice_does_not_resolve_to_the_sibling_companys_order(): void
    {
        $this->salesOrder(150, 'SO0150', company: $this->alphaSecond);
        $invoice = $this->invoice(1500, 'INV/0090', origin: 'SO0150');

        $body = $this->readInvoiceAcross($invoice);
        $documents = $body['data']['source_documents']['documents'];

        self::assertSame('unresolved', $documents[0]['state'], "the invoice resolved a sibling company's order");
        self::assertNull($documents[0]['id']);
    }

    /**
     * The same for a bill: Alpha's second company has the purchase order of this name, and the
     * bill is in the first. The purchase branch resolves separately from the sales one, so it
     * needs its own fixture — without this, dropping the company predicate on that branch alone
     * changed nothing any test could see.
     */
    #[Test]
    public function a_bill_does_not_resolve_to_the_sibling_companys_purchase_order(): void
    {
        $this->purchaseOrder(155, 'PO0155', company: $this->alphaSecond);
        $bill = $this->invoice(1550, 'BILL/0025', origin: 'PO0155', moveType: 'in_invoice');

        $body = $this->readInvoiceAcross($bill);
        $documents = $body['data']['source_documents']['documents'];

        self::assertSame('unresolved', $documents[0]['state'], "the bill resolved a sibling company's purchase order");
        self::assertNull($documents[0]['id']);
    }

    /** Nor the other account's. */
    #[Test]
    public function an_invoice_does_not_resolve_to_the_other_accounts_order(): void
    {
        $this->salesOrder(160, 'SO0160', connection: $this->beta, company: $this->betaFirst);
        $invoice = $this->invoice(1600, 'INV/0100', origin: 'SO0160');

        $documents = $this->readInvoiceAcross($invoice)['data']['source_documents']['documents'];

        self::assertSame('unresolved', $documents[0]['state']);
    }

    #[Test]
    public function an_invoices_source_documents_need_permission_to_view_sales(): void
    {
        $this->salesOrder(170, 'SO0170');
        $invoice = $this->invoice(1700, 'INV/0110', origin: 'SO0170');

        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->alphaFirst->id]);

        $sources = $this->actingAs($user)
            ->getJson('/api/v1/invoices/'.$invoice->id)
            ->assertOk()
            ->json('data.source_documents');

        self::assertSame('not_permitted', $sources['state']);
        self::assertSame([], $sources['documents']);
    }

    #[Test]
    public function a_bills_source_documents_need_permission_to_view_purchases(): void
    {
        $this->purchaseOrder(180, 'PO0180');
        $bill = $this->invoice(1800, 'BILL/0030', origin: 'PO0180', moveType: 'in_invoice');

        $user = $this->userWith([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->alphaFirst->id]);

        $sources = $this->actingAs($user)
            ->getJson('/api/v1/invoices/'.$bill->id)
            ->assertOk()
            ->json('data.source_documents');

        self::assertSame('not_permitted', $sources['state']);
    }

    /** Whitespace around a name is Odoo's formatting, not part of the name. */
    #[Test]
    public function origin_names_are_trimmed_before_matching(): void
    {
        $order = $this->salesOrder(190, 'SO0190');
        $invoice = $this->invoice(1900, 'INV/0120', origin: '  SO0190 ,  SO0191  ');

        self::assertSame($order->id, $this->readInvoice($invoice)['source_documents']['documents'][0]['id']);
        self::assertSame(['INV/0120'], array_column($this->readOrder($order)['invoices']['documents'], 'number'));
    }

    /**
     * A document number is Odoo data, and `_` and `%` are `LIKE` wildcards.
     *
     * These two pin the answer, not the escaping: reverting `addcslashes` leaves them green, and
     * that is correct rather than a gap. The prefilter only narrows — an unescaped pattern matches
     * a superset, since `_` matches any character including itself — and the whole-token test
     * rejects the extras, so no escaping bug can change what is returned, only how much work the
     * exact test is handed. What these do check is that a name carrying a wildcard resolves to its
     * own invoice and not its neighbour's, which is the thing a reader would see.
     */
    #[Test]
    public function a_document_number_containing_a_like_wildcard_matches_only_itself(): void
    {
        $underscore = $this->salesOrder(200, 'SO_0200');
        $literal = $this->salesOrder(201, 'SOx0200');

        $this->invoice(2000, 'INV/0130', origin: 'SO_0200');
        $this->invoice(2001, 'INV/0131', origin: 'SOx0200');

        self::assertSame(['INV/0130'], array_column($this->readOrder($underscore)['invoices']['documents'], 'number'));
        self::assertSame(['INV/0131'], array_column($this->readOrder($literal)['invoices']['documents'], 'number'));
    }

    /** And a percent sign, which would otherwise match anything at all. */
    #[Test]
    public function a_document_number_containing_a_percent_sign_matches_only_itself(): void
    {
        $order = $this->salesOrder(210, 'SO%0210');

        $this->invoice(2100, 'INV/0140', origin: 'SO%0210');
        $this->invoice(2101, 'INV/0141', origin: 'SO-UNRELATED-0210');

        self::assertSame(['INV/0140'], array_column($this->readOrder($order)['invoices']['documents'], 'number'));
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────────

    private function everything(array $companies): User
    {
        return $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::PURCHASES_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
        ], $companies);
    }

    private function readOrder(SalesOrder $order): array
    {
        return $this->actingAs($this->everything([$this->alphaFirst->id]))
            ->getJson('/api/v1/orders/'.$order->id)->assertOk()->json('data');
    }

    private function readPurchaseOrder(PurchaseOrder $order): array
    {
        return $this->actingAs($this->everything([$this->alphaFirst->id]))
            ->getJson('/api/v1/purchase-orders/'.$order->id)->assertOk()->json('data');
    }

    private function readInvoice(Invoice $invoice): array
    {
        return $this->actingAs($this->everything([$this->alphaFirst->id]))
            ->getJson('/api/v1/invoices/'.$invoice->id)->assertOk()->json('data');
    }

    /** Every company the caller may see, across both accounts — the reader §9 exists for. */
    private function across(string $url): array
    {
        $user = $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::PURCHASES_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->alphaFirst->id, $this->alphaSecond->id, $this->betaFirst->id]);

        return $this->actingAs($user)->getJson($this->acrossCompanies($url))->assertOk()->json();
    }

    private function readOrderAcross(SalesOrder $order): array
    {
        return $this->across('/api/v1/orders/'.$order->id);
    }

    private function readInvoiceAcross(Invoice $invoice): array
    {
        return $this->across('/api/v1/invoices/'.$invoice->id);
    }

    private function salesOrder(
        int $odooId,
        string $name,
        ?OdooConnection $connection = null,
        ?Company $company = null,
    ): SalesOrder {
        return SalesOrder::query()->create([
            'odoo_connection_id' => ($connection ?? $this->alpha)->id,
            'odoo_id' => $odooId,
            'company_id' => ($company ?? $this->alphaFirst)->id,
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

    private function purchaseOrder(
        int $odooId,
        string $name,
        ?OdooConnection $connection = null,
        ?Company $company = null,
    ): PurchaseOrder {
        return PurchaseOrder::query()->create([
            'odoo_connection_id' => ($connection ?? $this->alpha)->id,
            'odoo_id' => $odooId,
            'company_id' => ($company ?? $this->alphaFirst)->id,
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

    private function invoice(
        int $odooId,
        string $name,
        ?string $origin = null,
        string $moveType = 'out_invoice',
        string $date = '2026-06-15',
        ?OdooConnection $connection = null,
        ?Company $company = null,
    ): Invoice {
        return Invoice::query()->create([
            'odoo_connection_id' => ($connection ?? $this->alpha)->id,
            'odoo_id' => $odooId,
            'company_id' => ($company ?? $this->alphaFirst)->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'A Counterparty',
            'invoice_origin' => $origin,
            'invoice_date' => $date,
            'date' => $date,
            'invoice_date_due' => '2026-07-10',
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

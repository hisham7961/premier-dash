<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The supplier surface, on a ledger small enough to add up by hand.
 *
 * June 2026, everything in KWD so nothing here depends on an exchange rate:
 *
 *   Gulf Medical Supplies      (Odoo partner 3000, a company)
 *     └── Gulf Medical Warehouse (partner 3001, commercial parent 3000)
 *        PO-1  purchase  8,000.000  05 Jun  placed with the company   receipt pending, to invoice
 *        PO-2  purchase  5,000.000  10 Jun  placed via the warehouse  receipt full,    invoiced
 *        PO-3  cancel    9,000.000  12 Jun  CANCELLED
 *        PO-4  draft     7,000.000  14 Jun  NEVER CONFIRMED
 *        BILL-1 in_invoice 8,000.000  residual 3,000.000  05 Jun, due 05 Jul
 *        PAY-1  outbound   2,000.000  20 Jun  PAID TO THE WAREHOUSE CONTACT
 *   Zenith Instruments         (partner 4000, a company)
 *        PO-5  purchase  6,000.000  15 Jun
 *        BILL-2 in_invoice 6,000.000  residual 6,000.000  15 Jun
 *        BILL-3 in_refund  1,000.000  residual 1,000.000  20 Jun  A CREDIT NOTE
 *
 * Hand-calculated, for Gulf: committed 13,000.000 over 2 orders — the cancelled and the
 * never-confirmed order are not commitments. Open payable 3,000.000, billed 8,000.000, paid
 * 2,000.000 (the warehouse's payment is the hospital's payment). Awaiting receipt 8,000.000
 * over 1 order; awaiting bill the same single order.
 *
 * For Zenith: committed 6,000.000, open payable **5,000.000**. Odoo signs a vendor bill
 * negative and a vendor credit note positive, so the honest payable is -(-6,000 + 1,000). A
 * figure that flipped each row's sign on its own would read 7,000.000 — a credit note that
 * *increased* what the company owes. That is the number this file exists to pin.
 */
final class SupplierDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->partner(3000, 'Gulf Medical Supplies', isCompany: true);
        $this->partner(3001, 'Gulf Medical Warehouse', commercialParent: 3000);
        $this->partner(4000, 'Zenith Instruments', isCompany: true);

        $this->order('PO-1', 3000, '8000.000', '2026-06-05', receipt: 'pending', invoiceStatus: 'to invoice');
        $this->order('PO-2', 3001, '5000.000', '2026-06-10', receipt: 'full', invoiceStatus: 'invoiced');
        $this->order('PO-3', 3000, '9000.000', '2026-06-12', state: 'cancel');
        $this->order('PO-4', 3000, '7000.000', '2026-06-14', state: 'draft');
        $this->order('PO-5', 4000, '6000.000', '2026-06-15', receipt: 'full', invoiceStatus: 'invoiced');

        $this->bill('BILL-1', 3000, '8000.000', '3000.000', '2026-06-05');
        $this->bill('BILL-2', 4000, '6000.000', '6000.000', '2026-06-15');
        $this->bill('BILL-3', 4000, '1000.000', '1000.000', '2026-06-20', creditNote: true);

        $this->payment('PAY-1', 3001, '2000.000', '2026-06-20');
    }

    #[Test]
    public function the_list_ranks_by_commitment_and_folds_contacts_into_one_supplier(): void
    {
        $response = $this->actingAs($this->buyer())->getJson($this->url());

        $response->assertOk();

        $rows = $response->json('data');

        self::assertCount(2, $rows, 'The warehouse is the same supplier as the head office.');
        self::assertSame($this->identity(3000), $rows[0]['id']);
        self::assertSame('Gulf Medical Supplies', $rows[0]['name']);
        // 8,000 + 5,000. Not 22,000: the cancelled and draft orders are not commitments.
        self::assertSame('13000.000', $rows[0]['committed']['value']);
        self::assertSame(2, $rows[0]['orders']);
        self::assertSame('3000.000', $rows[0]['open_payable']['value']);
        self::assertSame($this->identity(4000), $rows[1]['id']);
        self::assertSame('6000.000', $rows[1]['committed']['value']);
    }

    #[Test]
    public function a_credit_note_reduces_the_payable_instead_of_adding_to_it(): void
    {
        // 6,000 owed less a 1,000 credit note. Flipping each row's sign on its own would make
        // the credit note read as another 1,000 owed, so this asserts 5,000 and not 7,000.
        $response = $this->actingAs($this->buyer())->getJson($this->url('/'.$this->identity(4000)));

        $response->assertOk();
        self::assertSame('5000.000', $response->json('data.open_payable.value'));
    }

    #[Test]
    public function a_profile_counts_a_payment_made_to_a_branch_contact(): void
    {
        // purchase.order has no commercial partner column and account.payment has none
        // either, so both have to resolve through the partner mirror. A payment addressed to
        // the warehouse is a payment to the supplier.
        $response = $this->actingAs($this->buyer())->getJson($this->url('/'.$this->identity(3000)));

        $response->assertOk();
        self::assertSame('13000.000', $response->json('data.window.committed.value'));
        self::assertSame('8000.000', $response->json('data.window.billed.value'));
        self::assertSame('2000.000', $response->json('data.window.paid.value'));
        self::assertSame('3000.000', $response->json('data.open_payable.value'));
        self::assertSame(['PAY-1'], array_column($response->json('data.recent_payments'), 'reference'));
        self::assertSame(['PO-2', 'PO-1'], array_column($response->json('data.recent_orders'), 'number'));
    }

    #[Test]
    public function what_is_ordered_but_not_yet_received_or_billed_is_reported_separately(): void
    {
        // The two questions an owner opens a supplier page to ask. Both read Odoo's own
        // status fields: PO-1 is pending receipt and still to invoice, PO-2 is settled.
        $response = $this->actingAs($this->buyer())->getJson($this->url('/'.$this->identity(3000)));

        self::assertSame('8000.000', $response->json('data.open_commitments.awaiting_receipt.value'));
        self::assertSame(1, $response->json('data.open_commitments.orders_awaiting_receipt'));
        self::assertSame('8000.000', $response->json('data.open_commitments.awaiting_bill.value'));
        self::assertSame(1, $response->json('data.open_commitments.orders_awaiting_bill'));
    }

    #[Test]
    public function the_aging_of_one_supplier_adds_up_to_its_open_payable(): void
    {
        $response = $this->actingAs($this->buyer())->getJson($this->url('/'.$this->identity(3000)));

        $total = array_sum(array_map(
            static fn (array $bucket): float => (float) ($bucket['value'] ?? 0),
            $response->json('data.aging'),
        ));

        self::assertEqualsWithDelta(3000.0, $total, 0.0005, 'The buckets must account for the whole payable.');
    }

    #[Test]
    public function a_bill_is_aged_by_its_due_date_and_not_by_when_it_was_raised(): void
    {
        // BILL-1 was raised on 5 June and falls due on 5 July. Standing on 20 July it is
        // fifteen days late, so it belongs in the first overdue bucket and nowhere else.
        $this->travelTo(CarbonImmutable::parse('2026-07-20 08:00:00', 'Asia/Kuwait'));

        $aging = $this->actingAs($this->buyer())->getJson($this->url('/'.$this->identity(3000)))->json('data.aging');

        self::assertSame('0.000', $aging['current']['value']);
        self::assertSame('3000.000', $aging['overdue_1_30']['value']);
        self::assertSame('0.000', $aging['overdue_90_plus']['value']);
    }

    #[Test]
    public function a_commitment_that_cannot_be_converted_is_unavailable_and_not_partial(): void
    {
        // The second company trades in AED with no rate on file, so a KWD total for a
        // supplier who ordered there cannot be produced honestly. A partially converted
        // figure — the KWD legs alone, presented as the total — is the failure being
        // prevented: it is a wrong number wearing the costume of a right one.
        $this->partner(5000, 'Delta Instruments', isCompany: true, companyId: $this->otherCompanyId);
        $this->order('PO-6', 5000, '1000.000', '2026-06-18', companyId: $this->otherCompanyId, currency: 'AED');

        $user = $this->userWith(
            [Permissions::PURCHASES_VIEW, Permissions::FINANCE_VIEW_PAYABLES, Permissions::REPORTS_VIEW_COMBINED],
            [$this->companyId, $this->otherCompanyId],
        );

        $row = collect($this->actingAs($user)->getJson($this->acrossCompanies($this->url()))->json('data'))
            ->firstWhere('id', $this->identity(5000));

        self::assertNotNull($row, 'The supplier must still be listed — the figure is what is unavailable.');
        self::assertSame('unavailable', $row['committed']['state']);
        self::assertSame('missing_exchange_rate', $row['committed']['reason']);
    }

    #[Test]
    public function a_supplier_of_another_company_is_not_found_rather_than_forbidden(): void
    {
        // Answering 403 here would confirm the supplier exists in a company the caller cannot
        // see, which turns the status code into a directory of the other company's suppliers.
        $outsider = $this->userWith([Permissions::PURCHASES_VIEW], [$this->otherCompanyId]);

        $this->actingAs($outsider)->getJson($this->url('/'.$this->identity(3000)))->assertNotFound();
        $this->actingAs($outsider)->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function a_payable_is_withheld_without_the_payables_permission(): void
    {
        $limited = $this->userWith([Permissions::PURCHASES_VIEW], [$this->companyId]);

        $list = $this->actingAs($limited)->getJson($this->url());
        $list->assertOk();
        self::assertSame('unavailable', $list->json('data.0.open_payable.state'));
        self::assertSame('not_permitted', $list->json('data.0.open_payable.reason'));
        // What was committed is a purchasing figure, so it is still answered.
        self::assertSame('ok', $list->json('data.0.committed.state'));

        $profile = $this->actingAs($limited)->getJson($this->url('/'.$this->identity(3000)));
        $profile->assertOk();
        self::assertSame('unavailable', $profile->json('data.open_payable.state'));
        self::assertNull($profile->json('data.aging'));
        self::assertSame([], $profile->json('data.recent_bills'));
        self::assertSame([], $profile->json('data.recent_payments'));
        self::assertSame('not_permitted', $profile->json('data.payables_unavailable_reason'));
    }

    #[Test]
    public function the_surface_is_closed_without_the_purchases_permission(): void
    {
        $stranger = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($stranger)->getJson($this->url())->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url('/'.$this->identity(3000)))->assertForbidden();
    }

    #[Test]
    public function the_list_pages_without_repeating_or_losing_a_supplier(): void
    {
        $first = $this->actingAs($this->buyer())->getJson($this->url().'&per_page=1&page=1');
        $second = $this->actingAs($this->buyer())->getJson($this->url().'&per_page=1&page=2');

        self::assertSame(2, $first->json('meta.total'));
        self::assertSame(2, $first->json('meta.last_page'));
        self::assertSame($this->identity(3000), $first->json('data.0.id'));
        self::assertSame($this->identity(4000), $second->json('data.0.id'));
    }

    #[Test]
    public function a_search_matches_a_branch_contact_and_returns_its_parent(): void
    {
        // The warehouse is how a delivery note names it, and the owner types what is in
        // front of them.
        $response = $this->actingAs($this->buyer())->getJson($this->url().'&search=Warehouse');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        self::assertSame($this->identity(3000), $response->json('data.0.id'));
    }

    #[Test]
    public function sorting_by_name_is_answered_in_either_direction(): void
    {
        $ascending = $this->actingAs($this->buyer())->getJson($this->url().'&sort=name&direction=asc');
        $descending = $this->actingAs($this->buyer())->getJson($this->url().'&sort=name&direction=desc');

        self::assertSame(
            ['Gulf Medical Supplies', 'Zenith Instruments'],
            array_column($ascending->json('data'), 'name'),
        );
        self::assertSame(
            ['Zenith Instruments', 'Gulf Medical Supplies'],
            array_column($descending->json('data'), 'name'),
        );
    }

    #[Test]
    public function a_supplier_with_no_orders_in_the_window_is_not_in_the_list(): void
    {
        $response = $this->actingAs($this->buyer())
            ->getJson('/api/v1/suppliers?range=custom&start=2026-07-01&end=2026-07-31');

        $response->assertOk()->assertJsonCount(0, 'data');
        self::assertSame(0, $response->json('meta.total'));
    }

    #[Test]
    public function the_response_says_a_commitment_is_not_an_expense(): void
    {
        // The one note that stops the whole surface being misread. An owner who takes
        // "committed" for spend thinks the month cost roughly twice what it did.
        $response = $this->actingAs($this->buyer())->getJson($this->url());

        self::assertStringContainsString('not money spent', (string) $response->json('meta.committed_note'));
    }

    #[Test]
    public function the_query_the_phone_builds_is_read_whole(): void
    {
        // The phone sends the shared filter sheet's whole state to the analytics endpoints:
        // the preset by name, the companies, the reporting currency and the tax basis. All
        // four have to be read here, or the directory quietly answers in a currency or over a
        // period the reader did not choose.
        $response = $this->actingAs($this->buyer())->getJson(
            '/api/v1/suppliers?page=1&per_page=25&sort=committed&direction=desc'
            .'&range=custom&start=2026-06-01&end=2026-06-30'
            .'&currency=KWD&tax_basis=excluding_tax&companies[]='.$this->companyId,
        );

        $response->assertOk();
        $response->assertJsonPath('meta.sort', 'committed');
        $response->assertJsonPath('meta.currency', 'KWD');
        $response->assertJsonPath('meta.company_scope', [$this->companyId]);
        $response->assertJsonPath('meta.range.start', '2026-06-01');
        $response->assertJsonPath('meta.range.end', '2026-06-30');
    }

    /**
     * A counterparty identity as the API now spells it: `<connectionId>:<odooId>`.
     *
     * The id was the bare Odoo commercial-partner id until the identity became a pair. These
     * assertions passed on that bare id and could not have failed on a merge, because the merged
     * row carried the same id as the correct one — which is how a total cross-account collision
     * survived two audits with this file green. Naming the account is what makes them able to
     * tell the two apart.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function url(string $suffix = ''): string
    {
        return '/api/v1/suppliers'.$suffix.'?range=custom&start=2026-06-01&end=2026-06-30';
    }

    private function buyer(): User
    {
        return $this->userWith(
            [Permissions::PURCHASES_VIEW, Permissions::FINANCE_VIEW_PAYABLES],
            [$this->companyId],
        );
    }

    private function partner(int $odooId, string $name, bool $isCompany = false, ?int $commercialParent = null, ?int $companyId = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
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
        string $amount,
        string $date,
        string $state = 'purchase',
        ?string $receipt = null,
        string $invoiceStatus = 'no',
        ?int $companyId = null,
        string $currency = 'KWD',
    ): void {
        PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Supplier '.$partnerOdooId,
            'state' => $state,
            'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
            'date_planned' => CarbonImmutable::parse($date.' 09:00:00')->addDays(14),
            'receipt_status' => $receipt,
            'invoice_status' => $invoiceStatus,
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed_company' => $amount,
            'amount_total_company' => $amount,
            'rate_to_company' => '1.000000000000',
        ]);
    }

    private function bill(string $number, int $partnerOdooId, string $total, string $residual, string $date, bool $creditNote = false): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'move_type' => $creditNote ? 'in_refund' : 'in_invoice',
            'state' => 'posted',
            'payment_state' => $residual === '0.000' ? 'paid' : 'partial',
            'invoice_date' => $date,
            'invoice_date_due' => CarbonImmutable::parse($date)->addDays(30)->toDateString(),
            'date' => $date,
            'amount_untaxed' => $total,
            'amount_tax' => '0.000',
            'amount_total' => $total,
            // Odoo's own signs: a vendor bill is negative, its credit note positive.
            // Both bases are written because the billed tile reads whichever one the tax
            // switch asks for, and these bills carry no tax, so the two are the same figure.
            // Left unwritten, the net column defaults to zero and the tile reads 0.000 on
            // the default (excluding tax) setting, which is how this fixture first failed.
            'amount_untaxed_signed' => $creditNote ? $total : '-'.$total,
            'amount_total_signed' => $creditNote ? $total : '-'.$total,
            'amount_residual' => $residual,
            'amount_residual_signed' => $creditNote ? $residual : '-'.$residual,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }

    private function payment(string $reference, int $partnerOdooId, string $amount, string $date): void
    {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($reference),
            'company_id' => $this->companyId,
            'name' => $reference,
            'payment_type' => 'outbound',
            'partner_type' => 'supplier',
            'partner_odoo_id' => $partnerOdooId,
            'state' => 'paid',
            'date' => $date,
            'amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'is_internal_transfer' => false,
        ]);
    }
}

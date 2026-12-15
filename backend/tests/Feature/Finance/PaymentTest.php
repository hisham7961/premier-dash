<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\Permissions;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The payments endpoints.
 *
 * Three things are guarded. A list headed "payments" must not include the business moving
 * its own money between its own accounts, because the next thing anyone does with such a
 * list is add up the column — that was FIN-02, and this is the list where it would come
 * back. What the business receives and what it pays out are separate disclosures and are
 * permitted separately. And a payment's detail says what it settled, which is walked out of
 * the reconciliation records rather than guessed: when the records are not there it says so
 * instead of reporting that the payment settled nothing.
 */
final class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    /**
     * The rows this test made, by number.
     *
     * Re-reading them would go through the company scope, which fails closed when no user is
     * acting — the right behaviour for the application and the wrong one for a fixture.
     *
     * @var array<string, Payment>
     */
    private array $payments = [];

    /** Keeps every fixture journal item's Odoo id distinct. */
    private int $nextLedgerId = 9000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8100,
            'company_id' => $this->companyId,
            'name' => 'Gulf Medical Supplies',
            'display_name' => 'Gulf Medical Supplies',
            'is_company' => true,
            'is_customer' => true,
            'active' => true,
        ]);

        $this->payments['CUST-IN-1'] = $this->payment('CUST-IN-1', 'inbound', 'customer', '1200.000', '2026-06-10');
        $this->payments['CUST-IN-2'] = $this->payment('CUST-IN-2', 'inbound', 'customer', '800.000', '2026-06-12');
        $this->payments['SUPP-OUT-1'] = $this->payment('SUPP-OUT-1', 'outbound', 'supplier', '450.000', '2026-06-11');
        $this->payments['TRANSFER-1'] = $this->payment('TRANSFER-1', 'inbound', 'customer', '50000.000', '2026-06-13', transfer: true);
        $this->payment('DRAFT-1', 'inbound', 'customer', '999.000', '2026-06-14', state: 'draft');
        $this->payment('OTHER-CO', 'inbound', 'customer', '7000.000', '2026-06-15', companyId: $this->otherCompanyId);
    }

    #[Test]
    public function the_business_moving_its_own_money_is_not_a_payment_from_anybody(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');

        $response->assertOk();
        $numbers = array_column($response->json('data'), 'number');

        $this->assertContains('CUST-IN-1', $numbers);
        $this->assertNotContains('TRANSFER-1', $numbers, 'An internal transfer is in a list headed "payments".');
        $this->assertSame('excluded', $response->json('meta.internal_transfers'));
    }

    #[Test]
    public function the_exclusion_is_named_and_can_be_turned_off(): void
    {
        // Silently dropping rows makes the list disagree with the bank statement with no way
        // to see why. The reader is told, and can ask for them.
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/payments?include_internal_transfers=1');

        $response->assertOk();
        $this->assertContains('TRANSFER-1', array_column($response->json('data'), 'number'));
        $this->assertSame('included', $response->json('meta.internal_transfers'));
        $this->assertStringContainsString('no longer matches collections', (string) $response->json('meta.scope_note'));
    }

    #[Test]
    public function a_payment_odoo_never_classified_is_withheld_and_counted(): void
    {
        /*
         * Odoo 18 removed the field the transfer flag was read from, so against the database
         * this product targets a payment can arrive with nobody having classified it. Leaving
         * it out of a list headed "payments" is the safe direction — it cannot be added into
         * collections — but if the list simply came back shorter, it would disagree with the
         * bank statement for a reason nothing on screen could explain.
         */
        $this->payment('UNCLASSIFIED-1', 'inbound', 'customer', '500.000', '2026-03-05', transfer: null);

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');

        $response->assertOk();
        $this->assertNotContains('UNCLASSIFIED-1', array_column($response->json('data'), 'number'));
        $this->assertSame(1, $response->json('meta.unclassified_transfers'));
    }

    #[Test]
    public function the_unclassified_count_says_how_many_there_are_not_how_many_were_hidden(): void
    {
        // Reporting 0 once the reader has asked to see them would publish an absent
        // measurement as a measurement of none, which is the defect one layer in.
        $this->payment('UNCLASSIFIED-2', 'inbound', 'customer', '500.000', '2026-03-05', transfer: null);

        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/payments?include_internal_transfers=1');

        $response->assertOk();
        $this->assertContains('UNCLASSIFIED-2', array_column($response->json('data'), 'number'));
        $this->assertSame(1, $response->json('meta.unclassified_transfers'));
    }

    #[Test]
    public function an_unclassified_payment_is_published_as_unknown_rather_than_as_no(): void
    {
        $payment = $this->payment('UNCLASSIFIED-3', 'inbound', 'customer', '500.000', '2026-03-05', transfer: null);

        $row = collect($this->actingAs($this->reader())
            ->getJson('/api/v1/payments?include_internal_transfers=1')
            ->json('data'))
            ->firstWhere('number', 'UNCLASSIFIED-3');

        $this->assertIsArray($row);
        $this->assertArrayHasKey('is_internal_transfer', $row);
        $this->assertNull($row['is_internal_transfer'], 'casting the unknown to false re-tells the lie on the wire');

        $detail = $this->actingAs($this->reader())->getJson('/api/v1/payments/'.$payment->id);

        $detail->assertOk();
        $this->assertNull($detail->json('data.is_internal_transfer'));
    }

    #[Test]
    public function a_classified_payment_still_answers_plainly(): void
    {
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/payments?include_internal_transfers=1');

        $rows = collect($response->json('data'));

        $this->assertFalse($rows->firstWhere('number', 'CUST-IN-1')['is_internal_transfer']);
        $this->assertTrue($rows->firstWhere('number', 'TRANSFER-1')['is_internal_transfer']);
        $this->assertSame(0, $response->json('meta.unclassified_transfers'));
    }

    #[Test]
    public function an_intention_to_pay_is_not_a_payment(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');

        $this->assertNotContains('DRAFT-1', array_column($response->json('data'), 'number'));

        $withDrafts = $this->actingAs($this->reader())->getJson('/api/v1/payments?state[]=draft');

        $this->assertSame(['DRAFT-1'], array_column($withDrafts->json('data'), 'number'));
    }

    #[Test]
    public function receivables_permission_does_not_open_what_the_business_pays_out(): void
    {
        $user = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/payments');

        $response->assertOk();
        $this->assertSame(['inbound'], $response->json('meta.payment_types'));
        $this->assertNotContains('SUPP-OUT-1', array_column($response->json('data'), 'number'));

        $this->actingAs($user)->getJson('/api/v1/payments?payment_type=outbound')
            ->assertForbidden()
            ->assertJsonPath('error', 'not_permitted');
    }

    #[Test]
    public function payables_permission_opens_only_what_the_business_pays_out(): void
    {
        $user = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/payments');

        $response->assertOk();
        $this->assertSame(['SUPP-OUT-1'], array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function finance_view_alone_is_not_enough_to_see_any_payment(): void
    {
        // An empty list would read as "there are none", which is a different statement from
        // "you may not see these".
        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/payments')
            ->assertForbidden()
            ->assertJsonPath('error', 'not_permitted');
    }

    #[Test]
    public function another_companys_payments_are_not_in_the_list(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');

        $this->assertNotContains('OTHER-CO', array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function a_payment_of_a_kind_the_caller_may_not_see_is_absent_rather_than_refused(): void
    {
        $user = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        );
        $supplierPayment = $this->payments['SUPP-OUT-1'];

        // 403 here would confirm that a payment with this id exists.
        $this->actingAs($user)->getJson('/api/v1/payments/'.$supplierPayment->id)->assertNotFound();
    }

    #[Test]
    public function a_payments_detail_names_the_invoices_it_settled_and_how_much_of_each(): void
    {
        $payment = $this->payments['CUST-IN-1'];
        $invoice = $this->invoice('INV-0001', '700.000');
        $this->reconcile($payment, $invoice, '700.000');

        $second = $this->invoice('INV-0002', '500.000');
        $this->reconcile($payment, $second, '500.000');

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments/'.$payment->id);

        $response->assertOk();
        $response->assertJsonPath('data.settles_state', 'ok');

        $settles = collect($response->json('data.settles'))->keyBy('number');
        $this->assertCount(2, $settles);
        $this->assertSame('700.000000', $settles['INV-0001']['allocated_company']);
        $this->assertSame('500.000000', $settles['INV-0002']['allocated_company']);
        $this->assertSame($invoice->id, $settles['INV-0001']['invoice_id']);
    }

    #[Test]
    public function two_reconciliations_against_one_invoice_add_rather_than_replace(): void
    {
        $payment = $this->payments['CUST-IN-1'];
        $invoice = $this->invoice('INV-0003', '900.000');

        $this->reconcile($payment, $invoice, '400.000');
        $this->reconcile($payment, $invoice, '500.000');

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments/'.$payment->id);

        $settles = $response->json('data.settles');
        $this->assertCount(2, $settles, 'Two journal items against one invoice are two allocations.');

        // Added as decimals, not floats: this is a test about money not losing its fils.
        $total = BigDecimal::zero();

        foreach ($settles as $allocation) {
            $total = $total->plus(BigDecimal::of((string) $allocation['allocated_company']));
            $this->assertSame($invoice->id, $allocation['invoice_id']);
        }

        $this->assertTrue(
            $total->isEqualTo(BigDecimal::of('900.000')),
            'The allocations add up to '.$total.', not to the payment.',
        );
    }

    #[Test]
    public function a_payment_that_settled_nothing_says_so_and_one_whose_records_are_missing_says_something_else(): void
    {
        // Unreconciled, with its own journal items present: a verified zero.
        $onAccount = $this->payments['CUST-IN-2'];
        $this->ledgerLine($onAccount->move_odoo_id, 9500);

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments/'.$onAccount->id);
        $response->assertJsonPath('data.settles_state', 'ok');
        $this->assertSame([], $response->json('data.settles'));

        // Odoo says reconciled and the mirror holds no reconciliation: a gap, not a zero.
        $claimed = $this->payments['SUPP-OUT-1'];
        $claimed->forceFill(['is_reconciled' => true])->save();
        $this->ledgerLine($claimed->move_odoo_id, 9600);

        $payables = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES],
            [$this->companyId],
        );
        $gap = $this->actingAs($payables)->getJson('/api/v1/payments/'.$claimed->id);

        $gap->assertJsonPath('data.settles_state', 'unavailable');
        $this->assertStringContainsString('not in the mirror', (string) $gap->json('data.settles_reason'));
        $this->assertNotNull($gap->json('data.settles_reason_ar'));
    }

    #[Test]
    public function a_payment_with_no_journal_entry_at_all_says_that_rather_than_nothing(): void
    {
        $payment = $this->payments['CUST-IN-1'];
        $payment->forceFill(['move_odoo_id' => null])->save();

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments/'.$payment->id);

        $response->assertJsonPath('data.settles_state', 'unavailable');
        $this->assertStringContainsString('no journal entry', (string) $response->json('data.settles_reason'));
    }

    #[Test]
    public function an_amount_is_served_in_the_currency_it_was_paid_in_and_says_so(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');

        $row = collect($response->json('data'))->firstWhere('number', 'CUST-IN-1');

        $this->assertSame('KWD', $row['currency']);
        $this->assertSame('KWD', $row['company_currency']);
        $this->assertArrayHasKey('amount', $row);
        $this->assertStringContainsString('cannot be added', (string) $response->json('meta.amounts_note'));
    }

    #[Test]
    public function no_converted_amount_is_published_because_nothing_writes_one(): void
    {
        /*
         * `payments.amount_company` and `payments.rate_to_company` are nullable mirror
         * columns, and neither PaymentMapper nor the demo generator writes either of them.
         * An earlier draft of this endpoint published `(string) $payment->amount_company`,
         * which casts null to an empty string — a figure a reader would take for zero. This
         * test fails if a converted amount reappears without something filling it in.
         */
        $this->assertNull(
            Payment::query()->whereNotNull('amount_company')->first(),
            'something now writes amount_company: publish it, and delete this test',
        );

        $response = $this->actingAs($this->reader())->getJson('/api/v1/payments');
        $row = collect($response->json('data'))->firstWhere('number', 'CUST-IN-1');

        $this->assertArrayNotHasKey('amount_company', $row);
        $this->assertArrayNotHasKey('rate_to_company', $row);
    }

    private function reader(): User
    {
        return $this->userWith([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->companyId]);
    }

    private function payment(
        string $name,
        string $type,
        string $partnerType,
        string $amount,
        string $date,
        ?bool $transfer = false,
        string $state = 'posted',
        ?int $companyId = null,
    ): Payment {
        return Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $name,
            'payment_type' => $type,
            'partner_type' => $partnerType,
            'partner_odoo_id' => 8100,
            'partner_name' => 'Gulf Medical Supplies',
            'state' => $state,
            'date' => $date,
            'amount' => $amount,
            'currency_code' => 'KWD',
            // No amount_company and no rate_to_company: PaymentMapper writes neither, so a
            // fixture that fills them would be testing a row shape production never sees.
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'move_odoo_id' => crc32($name) + 1,
            'is_internal_transfer' => $transfer,
            'is_reconciled' => false,
        ]);
    }

    private function invoice(string $number, string $total): Invoice
    {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'paid',
            'partner_odoo_id' => 8100,
            'partner_name' => 'Gulf Medical Supplies',
            'invoice_date' => '2026-06-01',
            'date' => '2026-06-01',
            'invoice_date_due' => '2026-07-01',
            'currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0.000',
            'amount_total' => $total,
            'amount_residual' => '0.000',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1.000000000000',
        ]);
    }

    /** One journal item on a move, returned by its Odoo id. */
    private function ledgerLine(?int $moveOdooId, int $odooId, ?int $invoiceId = null): int
    {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'move_odoo_id' => $moveOdooId,
            'invoice_id' => $invoiceId,
            'move_name' => 'JE-'.$odooId,
            'move_type' => $invoiceId === null ? 'entry' : 'out_invoice',
            'move_state' => 'posted',
            'date' => '2026-06-10',
            'debit' => '0.000',
            'credit' => '0.000',
            'balance' => '0.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'reconciled' => true,
        ]);

        return $odooId;
    }

    /** Links a payment to an invoice the way Odoo does: two journal items and a partial reconcile. */
    private function reconcile(Payment $payment, Invoice $invoice, string $amount): void
    {
        $paymentLine = $this->ledgerLine($payment->move_odoo_id, ++$this->nextLedgerId);
        $invoiceLine = $this->ledgerLine(crc32($invoice->name), ++$this->nextLedgerId, $invoice->id);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 300_000 + $paymentLine,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => $invoiceLine,
            'credit_move_line_odoo_id' => $paymentLine,
            'amount' => $amount,
            'currency_code' => 'KWD',
            'max_date' => '2026-06-10',
        ]);
    }
}

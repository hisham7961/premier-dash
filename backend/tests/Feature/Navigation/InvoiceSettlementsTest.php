<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Domain\Access\Permissions;
use App\Domain\Business\RelatedDocuments;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What settled an invoice.
 *
 * §23 asks an invoice's page for its "actual reconciliations" and "related payments"; §24 asks that
 * one invoice settled by three payments work as readily as one payment settling three. The forward
 * direction — a payment's own allocations — has existed since V2 in `PaymentAllocations`. This is
 * the same four hops backwards, and the tests here are about the three things the walk must keep
 * straight.
 *
 * The amount is the reconciliation's, not the payment's. A customer who pays one cheque against
 * four invoices has one payment of 4,000 and four settlements of 1,000; reading the payment's own
 * amount onto each row would quadruple the collection.
 *
 * Not every counterpart is a payment. An invoice cancelled by a credit note reconciles against
 * another document's journal item and no cash moves at all, so counting it as a payment would
 * overstate what was collected.
 *
 * And an empty answer has three meanings — nothing settled it, the mirror has not reached the
 * entries, or Odoo says it is settled and the mirror disagrees. §58 forbids treating missing data
 * as zero, and here the zero and the gap look identical from outside.
 */
final class InvoiceSettlementsTest extends TestCase
{
    use RefreshDatabase;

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

    #[Test]
    public function an_invoice_names_the_payment_that_settled_it(): void
    {
        $invoice = $this->invoice(100, 'INV/0001', payment_state: 'paid');
        $payment = $this->payment('PAY/0001', moveOdooId: 200);
        $this->reconcile($invoice, 200, '100.000');

        $settlements = $this->read($invoice)['settlements'];

        self::assertSame('ok', $settlements['state']);
        self::assertCount(1, $settlements['settlements']);
        self::assertSame('payment', $settlements['settlements'][0]['kind']);
        self::assertSame('PAY/0001', $settlements['settlements'][0]['number']);
        self::assertSame($payment->id, $settlements['settlements'][0]['payment_id']);
        // Six decimals, matching what `PaymentAllocations` has returned since V2: the same
        // figure read from the other end has to be spelled the same way, or a client comparing
        // the two would see a mismatch where there is none.
        self::assertSame('100.000000', $settlements['settlements'][0]['allocated_company']);
        self::assertSame('KWD', $settlements['settlements'][0]['company_currency']);
        self::assertSame('inbound', $settlements['settlements'][0]['direction']);
    }

    /**
     * §24: multiple payments applied to one invoice. Each row carries its own reconciled amount,
     * and the three add to the invoice rather than each reading the invoice's total.
     */
    #[Test]
    public function an_invoice_settled_by_three_payments_reports_each_ones_own_share(): void
    {
        $invoice = $this->invoice(110, 'INV/0002', payment_state: 'paid');

        $this->payment('PAY/0010', moveOdooId: 210, amount: '40.000');
        $this->payment('PAY/0011', moveOdooId: 211, amount: '35.000');
        $this->payment('PAY/0012', moveOdooId: 212, amount: '25.000');

        $this->reconcile($invoice, 210, '40.000');
        $this->reconcile($invoice, 211, '35.000');
        $this->reconcile($invoice, 212, '25.000');

        $rows = $this->read($invoice)['settlements']['settlements'];

        self::assertCount(3, $rows);
        self::assertSame(['PAY/0010', 'PAY/0011', 'PAY/0012'], array_column($rows, 'number'));

        $total = array_reduce(
            $rows,
            static fn (BigDecimal $carry, array $row): BigDecimal => $carry->plus($row['allocated_company']),
            BigDecimal::zero(),
        );

        self::assertSame('100.000', (string) $total->toScale(3));
    }

    /** Two reconciliations against the same payment item add rather than overwrite. */
    #[Test]
    public function two_reconciliations_against_one_item_add_up(): void
    {
        $invoice = $this->invoice(120, 'INV/0003', payment_state: 'partial');
        $this->payment('PAY/0020', moveOdooId: 220);

        $this->reconcile($invoice, 220, '30.000');
        $this->reconcile($invoice, 220, '20.000', reuseCounterpartLine: true);

        $rows = $this->read($invoice)['settlements']['settlements'];

        self::assertCount(1, $rows);
        self::assertSame('50.000000', $rows[0]['allocated_company']);
    }

    /**
     * A credit note settles an invoice without any cash moving. Calling it a payment would
     * overstate collections, so the row says what it is.
     */
    #[Test]
    public function a_credit_note_that_settles_an_invoice_is_not_reported_as_a_payment(): void
    {
        $invoice = $this->invoice(130, 'INV/0004', payment_state: 'reversed');
        $note = $this->invoice(230, 'RINV/0004', moveType: 'out_refund');

        $this->reconcile($invoice, (int) $note->odoo_id, '100.000');

        $rows = $this->read($invoice)['settlements']['settlements'];

        self::assertCount(1, $rows);
        self::assertSame('document', $rows[0]['kind']);
        self::assertSame('RINV/0004', $rows[0]['number']);
        self::assertNull($rows[0]['payment_id'], 'a credit note is not a payment');
        self::assertSame($note->id, $rows[0]['invoice_id']);
        self::assertSame('out_refund', $rows[0]['move_type']);
    }

    // ── The three empty answers ─────────────────────────────────────────────────────────

    #[Test]
    public function an_unpaid_invoice_reports_no_settlements_and_says_so_plainly(): void
    {
        $invoice = $this->invoice(140, 'INV/0005', payment_state: 'not_paid');
        $this->ledgerLine((int) $invoice->odoo_id, 1400, debit: '100', credit: '0');

        $settlements = $this->read($invoice)['settlements'];

        self::assertSame('ok', $settlements['state']);
        self::assertSame([], $settlements['settlements']);
    }

    /** No journal items at all: the walk cannot start, which is not the same as nothing paid it. */
    #[Test]
    public function an_invoice_with_no_journal_items_says_they_are_not_synchronised(): void
    {
        $invoice = $this->invoice(150, 'INV/0006', payment_state: 'paid');

        $settlements = $this->read($invoice)['settlements'];

        self::assertSame('unavailable', $settlements['state']);
        self::assertSame([], $settlements['settlements']);
        self::assertNotNull($settlements['reason_ar']);
    }

    /**
     * Odoo says settled; the mirror holds no reconciliation. Reporting that as "settled nothing"
     * would be the fabricated zero §58 forbids.
     */
    #[Test]
    public function an_invoice_odoo_calls_paid_with_no_reconciliation_reports_the_gap(): void
    {
        $invoice = $this->invoice(160, 'INV/0007', payment_state: 'paid');
        $this->ledgerLine((int) $invoice->odoo_id, 1600, debit: '100', credit: '0');

        $settlements = $this->read($invoice)['settlements'];

        self::assertSame('unavailable', $settlements['state']);
        self::assertStringContainsString('not in the mirror', (string) $settlements['reason']);
    }

    /** And `reversed` counts as settled, because a credit note reconciles against the invoice. */
    #[Test]
    public function a_reversed_invoice_with_no_reconciliation_also_reports_the_gap(): void
    {
        $invoice = $this->invoice(170, 'INV/0008', payment_state: 'reversed');
        $this->ledgerLine((int) $invoice->odoo_id, 1700, debit: '100', credit: '0');

        self::assertSame('unavailable', $this->read($invoice)['settlements']['state']);
    }

    /** A reconciliation naming an item the mirror lacks keeps its amount rather than dropping it. */
    #[Test]
    public function a_reconciliation_to_a_missing_item_keeps_its_amount(): void
    {
        $invoice = $this->invoice(180, 'INV/0009', payment_state: 'paid');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 1800, debit: '100', credit: '0');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 18001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 999999,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $rows = $this->read($invoice)['settlements']['settlements'];

        self::assertCount(1, $rows);
        self::assertSame('unavailable', $rows[0]['kind']);
        self::assertSame('100.000000', $rows[0]['allocated_company'], 'the amount must survive the missing item');
        self::assertNotNull($rows[0]['detail_ar']);
    }

    // ── Isolation ───────────────────────────────────────────────────────────────────────

    /**
     * Both accounts numbered a journal entry 200, and Beta's is a payment. Alpha's invoice must
     * not report it.
     */
    #[Test]
    public function an_invoice_does_not_report_the_other_accounts_payment_with_the_same_move_id(): void
    {
        $invoice = $this->invoice(190, 'INV/0010', payment_state: 'paid');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 1900, debit: '100', credit: '0');

        // Beta holds a payment on move 1901 and the counterpart item the reconciliation names.
        $this->payment('PAY/BETA/0001', moveOdooId: 1901, connection: $this->beta, company: $this->betaCompany);
        $this->ledgerLine(1901, 19010, debit: '0', credit: '100', connection: $this->beta, company: $this->betaCompany);

        // Alpha's own reconciliation points at item 19010 — an id only Beta holds.
        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 19001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 19010,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);
        $rows = $body['data']['settlements']['settlements'];

        self::assertCount(1, $rows);
        self::assertSame('unavailable', $rows[0]['kind'], "the invoice resolved another account's journal item");
        self::assertStringNotContainsString(
            'PAY/BETA/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * The counterpart item exists in both accounts, each belonging to a different payment. The
     * walk must take its own account's.
     */
    #[Test]
    public function an_invoice_takes_its_own_accounts_payment_when_both_hold_the_item_id(): void
    {
        // Beta's rows are created first, so a query ordered by primary key would return them.
        $this->payment('PAY/BETA/0002', moveOdooId: 2001, connection: $this->beta, company: $this->betaCompany);
        $this->ledgerLine(2001, 20010, debit: '0', credit: '100', connection: $this->beta, company: $this->betaCompany);

        $invoice = $this->invoice(200, 'INV/0011', payment_state: 'paid');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 2000, debit: '100', credit: '0');

        $this->payment('PAY/ALPHA/0002', moveOdooId: 2001);
        $this->ledgerLine(2001, 20010, debit: '0', credit: '100');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 20001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 20010,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);

        self::assertSame(['PAY/ALPHA/0002'], array_column($body['data']['settlements']['settlements'], 'number'));
    }

    /** A reconciliation Beta recorded against the same item ids must not reach Alpha's invoice. */
    #[Test]
    public function an_invoice_does_not_pick_up_the_other_accounts_reconciliation(): void
    {
        $invoice = $this->invoice(210, 'INV/0012', payment_state: 'paid');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 2100, debit: '100', credit: '0');

        // Beta's reconciliation names the very same item ids, in its own account.
        $this->payment('PAY/BETA/0003', moveOdooId: 2101, connection: $this->beta, company: $this->betaCompany);
        $this->ledgerLine(2101, 21010, debit: '0', credit: '100', connection: $this->beta, company: $this->betaCompany);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->beta->id,
            'odoo_id' => 21001,
            'company_id' => $this->betaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 21010,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);

        self::assertSame('unavailable', $body['data']['settlements']['state'], 'Beta’s reconciliation answered Alpha’s invoice');
        self::assertStringNotContainsString(
            'PAY/BETA/0003',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * The invoice's own journal items must come from its own account too.
     *
     * The first fixture for this could not fail: Beta held a line with Alpha's invoice's move id,
     * but no reconciliation named it, so the walk stopped at the next hop and reported the same
     * `unavailable` either way. The leak needs the hop after it to succeed to be visible, so Alpha
     * holds a reconciliation naming item 22010 — an id Alpha may legitimately use, since Odoo
     * numbers every database from one — against a payment of its own. Drop the predicate and
     * Alpha's invoice, which has no journal items at all in its own account, reports that payment.
     */
    #[Test]
    public function an_invoice_does_not_borrow_the_other_accounts_journal_items(): void
    {
        $invoice = $this->invoice(220, 'INV/0013', payment_state: 'paid');

        // Beta numbered a journal entry with Alpha's invoice's move id, and has an item for it.
        $this->ledgerLine(220, 22010, debit: '100', credit: '0', connection: $this->beta, company: $this->betaCompany);

        // Alpha's own payment, and its own reconciliation naming Beta's item id as one side.
        $this->payment('PAY/ALPHA/0013', moveOdooId: 2201);
        $this->ledgerLine(2201, 22011, debit: '0', credit: '100');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 22012,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => 22010,
            'credit_move_line_odoo_id' => 22011,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);

        self::assertSame(
            'unavailable',
            $body['data']['settlements']['state'],
            "the invoice walked another account's journal items",
        );
        self::assertStringNotContainsString(
            'PAY/ALPHA/0013',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'an invoice with no journal items of its own reported a settlement',
        );
    }

    /**
     * The last hop: the payment behind the counterpart item.
     *
     * Reaching it needs every hop before it to succeed, which the first isolation fixture here did
     * not arrange — its reconciliation named an item only Beta held, so the walk stopped one hop
     * earlier and the payment lookup never ran. Here Alpha holds the counterpart item itself, and
     * only Beta holds a payment for the entry that item belongs to. Drop the predicate and Alpha's
     * invoice reports a payment from another business.
     */
    #[Test]
    public function an_invoice_does_not_name_the_other_accounts_payment_behind_its_own_item(): void
    {
        $invoice = $this->invoice(250, 'INV/0015', payment_state: 'paid');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 2500, debit: '100', credit: '0');

        // Alpha's own counterpart item, belonging to journal entry 2501 — for which Alpha has no
        // payment and Beta does.
        $this->ledgerLine(2501, 25010, debit: '0', credit: '100');
        $this->payment('PAY/BETA/0015', moveOdooId: 2501, connection: $this->beta, company: $this->betaCompany);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 25001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 25010,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);
        $rows = $body['data']['settlements']['settlements'];

        self::assertCount(1, $rows);
        // The item is Alpha's and real; what is missing is any payment of Alpha's behind it.
        self::assertSame('ledger_only', $rows[0]['kind'], "the invoice named another account's payment");
        self::assertNull($rows[0]['payment_id']);
        self::assertStringNotContainsString(
            'PAY/BETA/0015',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * The same last hop for the document side.
     *
     * A counterpart item whose entry is a credit note is resolved by looking the document up by
     * Odoo id, and credit notes collide across accounts exactly as everything else does. Alpha
     * holds the item; only Beta holds a document for the entry it belongs to.
     */
    #[Test]
    public function an_invoice_does_not_name_the_other_accounts_credit_note_behind_its_own_item(): void
    {
        $invoice = $this->invoice(260, 'INV/0016', payment_state: 'reversed');
        $ours = $this->ledgerLine((int) $invoice->odoo_id, 2600, debit: '100', credit: '0');

        // Alpha's own counterpart item, belonging to entry 2601. Alpha holds no document for it.
        $this->ledgerLine(2601, 26010, debit: '0', credit: '100');

        Invoice::query()->create([
            'odoo_connection_id' => $this->beta->id,
            'odoo_id' => 2601,
            'company_id' => $this->betaCompany->id,
            'name' => 'RINV/BETA/0016',
            'move_type' => 'out_refund',
            'state' => 'posted',
            'payment_state' => 'paid',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'A Customer',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'invoice_date_due' => '2026-07-10',
            'currency_code' => 'SAR',
            'company_currency_code' => 'SAR',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'amount_residual' => '0',
            'amount_untaxed_signed' => '100',
            'amount_total_signed' => '100',
            'amount_residual_signed' => '0',
            'synced_at' => now(),
        ]);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 26001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => 26010,
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $body = $this->readAcrossBoth($invoice);
        $rows = $body['data']['settlements']['settlements'];

        self::assertCount(1, $rows);
        self::assertSame('ledger_only', $rows[0]['kind'], "the invoice named another account's credit note");
        self::assertNull($rows[0]['invoice_id']);
        self::assertStringNotContainsString(
            'RINV/BETA/0016',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    // ── Permission ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_supplier_bills_settlements_need_the_payables_permission(): void
    {
        $bill = $this->invoice(230, 'BILL/0001', moveType: 'in_invoice', payment_state: 'paid');

        $reader = $this->userWith([Permissions::FINANCE_VIEW], [$this->alphaCompany->id]);
        $this->actingAs($reader);

        $refused = RelatedDocuments::settlementsOf($bill, $reader);

        self::assertSame('not_permitted', $refused['state']);
        self::assertSame([], $refused['settlements']);
        self::assertNotNull($refused['reason_ar']);
    }

    #[Test]
    public function settlements_need_permission_to_view_invoices(): void
    {
        $invoice = $this->invoice(240, 'INV/0014');
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alphaCompany->id]);
        $this->actingAs($user);

        self::assertSame('not_permitted', RelatedDocuments::settlementsOf($invoice, $user)['state']);
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────────

    private function read(Invoice $invoice): array
    {
        $user = $this->userWith([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->alphaCompany->id]);

        return $this->actingAs($user)->getJson('/api/v1/invoices/'.$invoice->id)->assertOk()->json('data');
    }

    private function readAcrossBoth(Invoice $invoice): array
    {
        $user = $this->userWith([
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->alphaCompany->id, $this->betaCompany->id]);

        return $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/invoices/'.$invoice->id))
            ->assertOk()
            ->json();
    }

    /**
     * An invoice settled by the journal entry `$counterpartMove`: the invoice's own item, the
     * counterpart item, and the reconciliation between them.
     */
    private function reconcile(
        Invoice $invoice,
        int $counterpartMove,
        string $amount,
        bool $reuseCounterpartLine = false,
    ): void {
        $ourLineId = (int) $invoice->odoo_id * 100 + 1;

        $ours = AccountingEntryLine::query()
            ->withoutGlobalScopes()
            ->where('odoo_connection_id', $this->alpha->id)
            ->where('odoo_id', $ourLineId)
            ->first()
            ?? $this->ledgerLine((int) $invoice->odoo_id, $ourLineId, debit: '100', credit: '0');

        $counterpartLineId = $counterpartMove * 100 + 2;

        if (! $reuseCounterpartLine) {
            $this->ledgerLine($counterpartMove, $counterpartLineId, debit: '0', credit: $amount);
        }

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => $counterpartMove * 100 + 3 + AccountingReconciliation::query()->withoutGlobalScopes()->count(),
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => $ours->odoo_id,
            'credit_move_line_odoo_id' => $counterpartLineId,
            'amount' => $amount,
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);
    }

    private function ledgerLine(
        int $moveOdooId,
        int $odooId,
        string $debit,
        string $credit,
        ?OdooConnection $connection = null,
        ?Company $company = null,
    ): AccountingEntryLine {
        return AccountingEntryLine::query()->create([
            'odoo_connection_id' => ($connection ?? $this->alpha)->id,
            'odoo_id' => $odooId,
            'company_id' => ($company ?? $this->alphaCompany)->id,
            'move_odoo_id' => $moveOdooId,
            'move_name' => 'JE/'.$moveOdooId,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_type' => 'asset_receivable',
            'internal_group' => 'asset',
            'journal_type' => 'bank',
            'date' => '2026-06-12',
            'name' => 'Settlement',
            'debit' => $debit,
            'credit' => $credit,
            'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => true,
            'synced_at' => now(),
        ]);
    }

    private function payment(
        string $name,
        int $moveOdooId,
        string $amount = '100.000',
        ?OdooConnection $connection = null,
        ?Company $company = null,
    ): Payment {
        return Payment::query()->create([
            'odoo_connection_id' => ($connection ?? $this->alpha)->id,
            'odoo_id' => crc32(($connection ?? $this->alpha)->id.$name),
            'company_id' => ($company ?? $this->alphaCompany)->id,
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => 3000,
            'partner_name' => 'A Customer',
            'state' => 'paid',
            'date' => '2026-06-12',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'move_odoo_id' => $moveOdooId,
            'is_internal_transfer' => false,
            'is_reconciled' => true,
            'synced_at' => now(),
        ]);
    }

    private function invoice(
        int $odooId,
        string $name,
        string $moveType = 'out_invoice',
        string $payment_state = 'not_paid',
    ): Invoice {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => $odooId,
            'company_id' => $this->alphaCompany->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => $payment_state,
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'A Customer',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'invoice_date_due' => '2026-07-10',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'amount_residual' => '0',
            'amount_untaxed_signed' => '100',
            'amount_total_signed' => '100',
            'amount_residual_signed' => '0',
            'synced_at' => now(),
        ]);
    }
}

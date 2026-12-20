<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Payment;
use App\Models\SalesOrder;
use App\Models\Shipment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Documents resolved by Odoo id, across two connected Odoo accounts.
 *
 * V3 §4 says never to merge records on overlapping Odoo ids, and §58 repeats it. The reason is
 * arithmetic rather than principle: Odoo numbers each database from one, so two connected accounts
 * hold colliding ids for everything as a matter of course. That is why every mirrored table carries
 * a composite unique on `(odoo_connection_id, odoo_id)` and not a unique on the id.
 *
 * Four places resolved a link on the id alone, and the company scope did not catch them, because a
 * reader holding `reports.view_combined` may legitimately see companies from several accounts —
 * which is the whole of V3 §9. A transfer's page named the order whose id matched, whichever
 * account it came from, and offered a link to it; a payment's page walked reconciliations by
 * journal-item id and could report another business's invoices as settled by it.
 *
 * Both fixtures here are the collision itself: the same Odoo id, held by both accounts, with
 * different documents behind it. Nothing proves isolation unless the ids actually clash.
 */
final class CrossConnectionLinkTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED_ORDER_ID = 7777;

    private const SHARED_MOVE_ID = 9999;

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

    // ── A transfer's order ──────────────────────────────────────────────────────────────

    /**
     * The transfer names an order id its own account has never held. The other account holds it.
     */
    #[Test]
    public function a_transfer_does_not_name_the_other_accounts_order_with_the_same_id(): void
    {
        $this->order($this->beta, $this->betaCompany, self::SHARED_ORDER_ID, 'SO/BETA/0001');
        $shipment = $this->shipment($this->alpha, $this->alphaCompany, 'WH/ALPHA/0001', self::SHARED_ORDER_ID);

        $body = $this->readAcrossBoth('/api/v1/deliveries/'.$shipment->id);

        self::assertNull($body['data']['order'], 'the transfer picked up an order from the other Odoo account');
        self::assertStringNotContainsString('SO/BETA/0001', json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** With both accounts holding the id, the transfer resolves to its own account's order. */
    #[Test]
    public function a_transfer_names_its_own_accounts_order_when_both_hold_the_id(): void
    {
        // Beta's row is created first, so a query ordered by primary key would return it.
        $this->order($this->beta, $this->betaCompany, self::SHARED_ORDER_ID, 'SO/BETA/0002');
        $this->order($this->alpha, $this->alphaCompany, self::SHARED_ORDER_ID, 'SO/ALPHA/0002');

        $shipment = $this->shipment($this->alpha, $this->alphaCompany, 'WH/ALPHA/0002', self::SHARED_ORDER_ID);

        $body = $this->readAcrossBoth('/api/v1/deliveries/'.$shipment->id);

        self::assertSame('SO/ALPHA/0002', $body['data']['order']['number']);
    }

    // ── A payment's allocations ─────────────────────────────────────────────────────────

    /**
     * The worse of the two. A payment's page lists the invoices it settled, walked through
     * journal items and reconciliations — three hops, every one of them by Odoo id.
     */
    #[Test]
    public function a_payment_does_not_report_the_other_accounts_invoice_as_settled(): void
    {
        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 'INV/BETA/0001');
        $this->settledInvoice($this->beta, $this->betaCompany, $betaInvoice, moveId: self::SHARED_MOVE_ID);

        $payment = $this->payment($this->alpha, $this->alphaCompany, 'PAY/ALPHA/0001', self::SHARED_MOVE_ID);

        $body = $this->readAcrossBoth('/api/v1/payments/'.$payment->id);

        self::assertStringNotContainsString(
            'INV/BETA/0001',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            "the payment reported another business's invoice as settled by it",
        );

        // Alpha has no journal items of its own for this move, so the honest answer is that what
        // it settled cannot be read — not an empty list, which would read as "settled nothing".
        self::assertSame('unavailable', $body['data']['settles_state']);
    }

    /** And the same walk still works inside one account. */
    #[Test]
    public function a_payment_still_reports_its_own_accounts_invoice(): void
    {
        $alphaInvoice = $this->invoice($this->alpha, $this->alphaCompany, 'INV/ALPHA/0001');
        $this->settledInvoice($this->alpha, $this->alphaCompany, $alphaInvoice, moveId: self::SHARED_MOVE_ID);

        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 'INV/BETA/0002');
        $this->settledInvoice($this->beta, $this->betaCompany, $betaInvoice, moveId: self::SHARED_MOVE_ID);

        $payment = $this->payment($this->alpha, $this->alphaCompany, 'PAY/ALPHA/0002', self::SHARED_MOVE_ID);

        $body = $this->readAcrossBoth('/api/v1/payments/'.$payment->id);
        $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertSame('ok', $body['data']['settles_state']);
        self::assertSame(['INV/ALPHA/0001'], array_column($body['data']['settles'], 'number'));
        self::assertStringNotContainsString('INV/BETA/0002', $encoded);
    }

    /**
     * The subtler half of the same walk: which journal items count as *ours*.
     *
     * The first hop gathers the payment's own journal items by `move_odoo_id`. Unfiltered, it also
     * gathers the other account's items for the colliding move id — and those ids then go into the
     * reconciliation lookup as if they were ours. Any reconciliation in our own account that
     * happens to touch an id of that number is then read as a settlement of this payment, and its
     * other side is reported as an invoice this payment paid. The invoice is our own, so no row
     * crosses the boundary; what crosses is the claim, and a claim that a customer's bill was
     * settled is as damaging as the wrong number.
     *
     * So: Alpha's payment has item 500. Beta happens to number one of its items for the same move
     * 600. Alpha also has an item 600, on an entirely different entry, reconciled against the item
     * behind another of Alpha's invoices.
     *
     * And the hop after it, which collides the same way: Beta holds a reconciliation of its own
     * against item 500 — a near-certainty, since both accounts number items from one. Read without
     * narrowing to our account, Alpha's payment finds Beta's reconciliation and reports a
     * settlement carrying Beta's amount. Both hops are pinned by the one empty list below, because
     * either one failing puts a row in it.
     */
    #[Test]
    public function a_payment_does_not_claim_a_settlement_from_an_id_the_other_account_numbered(): void
    {
        $this->entryLine($this->alpha, $this->alphaCompany, moveOdooId: self::SHARED_MOVE_ID, odooId: 500, invoice: null, debit: '100', credit: '0');
        $this->entryLine($this->beta, $this->betaCompany, moveOdooId: self::SHARED_MOVE_ID, odooId: 600, invoice: null, debit: '100', credit: '0');

        $unrelated = $this->invoice($this->alpha, $this->alphaCompany, 'INV/ALPHA/0003');
        $this->entryLine($this->alpha, $this->alphaCompany, moveOdooId: 8888, odooId: 600, invoice: null, debit: '70', credit: '0');
        $this->entryLine($this->alpha, $this->alphaCompany, moveOdooId: 8888, odooId: 601, invoice: $unrelated, debit: '0', credit: '70');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->alpha->id,
            'odoo_id' => 60001,
            'company_id' => $this->alphaCompany->id,
            'debit_move_line_odoo_id' => 600,
            'credit_move_line_odoo_id' => 601,
            'amount' => '70',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        $betaInvoice = $this->invoice($this->beta, $this->betaCompany, 'INV/BETA/0003');
        $betaLine = $this->entryLine($this->beta, $this->betaCompany, moveOdooId: (int) $betaInvoice->odoo_id, odooId: 700, invoice: $betaInvoice, debit: '0', credit: '42');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->beta->id,
            'odoo_id' => 70001,
            'company_id' => $this->betaCompany->id,
            'debit_move_line_odoo_id' => 500,
            'credit_move_line_odoo_id' => $betaLine->odoo_id,
            'amount' => '42',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);

        // Not reconciled, so the honest answer is a clean empty list rather than "cannot be read".
        $payment = $this->payment($this->alpha, $this->alphaCompany, 'PAY/ALPHA/0003', self::SHARED_MOVE_ID);
        $payment->forceFill(['is_reconciled' => false])->save();

        $body = $this->readAcrossBoth('/api/v1/payments/'.$payment->id);

        self::assertSame('ok', $body['data']['settles_state']);
        self::assertSame([], $body['data']['settles'], 'this payment settled nothing and said otherwise');
        $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertStringNotContainsString('INV/ALPHA/0003', $encoded);
        self::assertStringNotContainsString('INV/BETA/0003', $encoded);
        self::assertStringNotContainsString('42.000', $encoded, "Beta's amount reached Alpha's payment");
    }

    // ── Days to pay ────────────────────────────────────────────────────────────────────

    /**
     * How long a customer took to pay, measured against this account's own settlement.
     *
     * `PaymentBehaviour` walks from the invoice to its receivable journal item, from that item to
     * the reconciliations touching it, and from each reconciliation to the item on the other side.
     * The invoices were scoped by company; the two hops past them were scoped by nothing. Since
     * `accounting_reconciliations` and `accounting_entry_lines` are each unique on
     * `(odoo_connection_id, odoo_id)`, two connected accounts number their journal items from one
     * and collide by construction — so another account's reconciliation settled this account's
     * invoice, and `MAX(r.max_date)` took the foreign date.
     *
     * The foreign settlement is the *later* of the two on purpose. `MAX` is what reads it, so a
     * foreign date earlier than the real one would be discarded by the aggregate and the fixture
     * would pass over the bug it was built for.
     *
     * Three invoices, because `MIN_INVOICES` is three and the measure withholds `average_days`
     * below it — a fixture of one would assert against null whichever way the join ran. All three
     * fall due on the 10th and were really settled on the 12th: two days. Beta settles an item it
     * numbered 500 on the 30th, which is the number Alpha gave its first receivable. Reading
     * Beta's reconciliation turns two days into eight.
     */
    #[Test]
    public function days_to_pay_is_not_measured_from_the_other_accounts_settlement(): void
    {
        $lines = [['INV/ALPHA/0010', 500, 501], ['INV/ALPHA/0011', 510, 511], ['INV/ALPHA/0012', 520, 521]];

        foreach ($lines as $i => [$name, $receivableId, $paymentId]) {
            $invoice = $this->invoice($this->alpha, $this->alphaCompany, $name);
            $invoice->forceFill(['invoice_date_due' => '2026-06-10', 'amount_residual' => '0'])->save();

            $this->entryLine(
                $this->alpha, $this->alphaCompany,
                moveOdooId: (int) $invoice->odoo_id, odooId: $receivableId, invoice: $invoice, debit: '0', credit: '100',
            );
            $this->entryLine(
                $this->alpha, $this->alphaCompany,
                moveOdooId: 4400 + $i, odooId: $paymentId, invoice: null, debit: '100', credit: '0',
            );

            AccountingReconciliation::query()->create([
                'odoo_connection_id' => $this->alpha->id,
                'odoo_id' => 9100 + $i,
                'company_id' => $this->alphaCompany->id,
                'debit_move_line_odoo_id' => $paymentId,
                'credit_move_line_odoo_id' => $receivableId,
                'amount' => '100',
                'currency_code' => 'KWD',
                'max_date' => '2026-06-12',
                'synced_at' => now(),
            ]);
        }

        // Beta's own reconciliation, against the item it numbered 500 — the number Alpha gave the
        // receivable of INV/ALPHA/0010. Eighteen days later, so an unscoped MAX() prefers it.
        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->beta->id,
            'odoo_id' => 9200,
            'company_id' => $this->betaCompany->id,
            'debit_move_line_odoo_id' => 500,
            'credit_move_line_odoo_id' => 501,
            'amount' => '100',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-30',
            'synced_at' => now(),
        ]);

        $user = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->alphaCompany->id],
        );

        $behaviour = app(PaymentBehaviour::class)->delayByCompany(MetricContext::from(
            $this->contextFor($user),
            DateRange::of('2026-06-01', '2026-06-30', 'custom'),
            'KWD',
        ));

        self::assertArrayHasKey($this->alphaCompany->id, $behaviour);

        $alpha = $behaviour[$this->alphaCompany->id];

        self::assertSame(3, $alpha['invoices'], 'the connection predicate dropped a settlement of this account');
        self::assertTrue($alpha['sufficient']);
        self::assertEqualsWithDelta(
            2.0,
            (float) $alpha['average_days'],
            0.05,
            "days to pay was measured from the other account's settlement date",
        );
        self::assertSame(2, $alpha['median_days']);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * Read a detail page as somebody who may see companies from both accounts — which is the only
     * reader for whom any of this is reachable, and the reader V3 §9 exists to serve.
     *
     * Every `json_encode` here passes `JSON_UNESCAPED_SLASHES`, because the document numbers in
     * these fixtures contain slashes and the default escapes them: a check for `SO/BETA/0001`
     * against the default encoding can never match, and would pass whatever the endpoint returned.
     *
     * @return array<string, mixed>
     */
    private function readAcrossBoth(string $url): array
    {
        $user = $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::PURCHASES_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->alphaCompany->id, $this->betaCompany->id]);

        return $this->actingAs($user)->getJson($this->acrossCompanies($url))->assertOk()->json();
    }

    private function order(OdooConnection $connection, Company $company, int $odooId, string $name): SalesOrder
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

    private function shipment(OdooConnection $connection, Company $company, string $name, int $orderOdooId): Shipment
    {
        return Shipment::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => 3000,
            'partner_name' => 'A Customer',
            'picking_type_code' => 'outgoing',
            'state' => 'done',
            'sale_order_odoo_id' => $orderOdooId,
            'scheduled_date' => CarbonImmutable::parse('2026-06-14 09:00:00'),
            'date_done' => CarbonImmutable::parse('2026-06-14 11:00:00'),
            'synced_at' => now(),
        ]);
    }

    private function invoice(OdooConnection $connection, Company $company, string $name): Invoice
    {
        return Invoice::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'paid',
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

    /**
     * An invoice settled by a payment whose journal entry carries `$moveId`: the payment's own
     * journal item, the invoice's receivable item, and the reconciliation between them.
     */
    private function settledInvoice(OdooConnection $connection, Company $company, Invoice $invoice, int $moveId): void
    {
        $paymentLine = $this->entryLine($connection, $company, $moveId, odooId: $moveId * 10 + 1, invoice: null, debit: '100', credit: '0');
        $invoiceLine = $this->entryLine($connection, $company, (int) $invoice->odoo_id, odooId: $moveId * 10 + 2, invoice: $invoice, debit: '0', credit: '100');

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $moveId * 10 + 3,
            'company_id' => $company->id,
            'debit_move_line_odoo_id' => $paymentLine->odoo_id,
            'credit_move_line_odoo_id' => $invoiceLine->odoo_id,
            'amount' => '100',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-12',
            'synced_at' => now(),
        ]);
    }

    private function entryLine(
        OdooConnection $connection,
        Company $company,
        int $moveOdooId,
        int $odooId,
        ?Invoice $invoice,
        string $debit,
        string $credit,
    ): AccountingEntryLine {
        return AccountingEntryLine::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'move_odoo_id' => $moveOdooId,
            'invoice_id' => $invoice?->id,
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

    private function payment(OdooConnection $connection, Company $company, string $name, int $moveOdooId): Payment
    {
        return Payment::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => 3000,
            'partner_name' => 'A Customer',
            'state' => 'paid',
            'date' => '2026-06-12',
            'amount' => '100',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'move_odoo_id' => $moveOdooId,
            'is_internal_transfer' => false,
            'is_reconciled' => true,
            'synced_at' => now(),
        ]);
    }
}

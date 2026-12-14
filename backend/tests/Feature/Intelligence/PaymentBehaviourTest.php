<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Days to pay, on a ledger small enough to add up by hand.
 *
 * Gulf Hospital (identity 9001), all in KWD so no rate is involved:
 *
 *   INV-1  due 2026-03-10  settled 2026-03-05 by bank   →  −5 days (early)
 *   INV-2  due 2026-04-10  settled 2026-04-20 by bank   →  +10 days
 *   INV-3  due 2026-05-10  settled 2026-05-25 by cash   →  +15 days
 *   INV-4  due 2026-06-10  still open, 500 outstanding  →  not measured
 *   INV-5  no due date, settled by bank                 →  not measured
 *   INV-6  due 2026-02-10  closed by a CREDIT NOTE      →  not measured
 *   INV-7  due 2026-01-10  closed, no reconciliation in the mirror → not measured
 *
 * Expected: 3 measured, average (−5 + 10 + 15) / 3 = 6.7, median 10, best −5, worst 15,
 * one on time and two late. Unmeasured: 1 open, 1 undated, 1 settled without a payment,
 * 1 missing from the mirror.
 *
 * City Clinic (identity 9002) has two settled invoices, which is below the minimum, so it
 * carries measurements without averages and is excluded from the ranking.
 */
final class PaymentBehaviourTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private PaymentBehaviour $behaviour;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $this->behaviour = app(PaymentBehaviour::class);

        $this->partner(9001, 'Gulf Hospital');
        $this->partner(9002, 'City Clinic');

        $this->settled(1, 9001, '2026-03-01', '2026-03-10', '2026-03-05', 'bank');
        $this->settled(2, 9001, '2026-04-01', '2026-04-10', '2026-04-20', 'bank');
        $this->settled(3, 9001, '2026-05-01', '2026-05-10', '2026-05-25', 'cash');
        $this->open(4, 9001, '2026-06-01', '2026-06-10', '500');
        $this->settled(5, 9001, '2026-03-01', null, '2026-03-20', 'bank');
        $this->settled(6, 9001, '2026-02-01', '2026-02-10', '2026-02-28', 'sale');
        $this->unreconciled(7, 9001, '2026-01-01', '2026-01-10');

        $this->settled(11, 9002, '2026-03-01', '2026-03-10', '2026-03-12', 'bank');
        $this->settled(12, 9002, '2026-04-01', '2026-04-10', '2026-04-14', 'bank');
    }

    #[Test]
    public function the_delay_is_measured_from_the_due_date_to_the_settling_reconciliation(): void
    {
        $result = $this->behaviour->forCustomer($this->context, 9001);

        self::assertSame('ok', $result['state']);
        self::assertSame(3, $result['invoices_measured']);
        self::assertTrue($result['sufficient']);
        self::assertSame('6.7', $result['average_days']);
        self::assertSame('10.0', $result['median_days']);
        self::assertSame(-5, $result['best_days']);
        self::assertSame(15, $result['worst_days']);
        self::assertSame(1, $result['on_time']);
        self::assertSame(2, $result['late']);
    }

    #[Test]
    public function an_open_invoice_is_not_counted_as_paid_late(): void
    {
        $result = $this->behaviour->forCustomer($this->context, 9001);

        self::assertSame(1, $result['unmeasured']['still_open']);
        // The open invoice is due 2026-06-10 and would be the worst delay of the set if the
        // engine dated it from today. It does not appear in the measurements at all.
        self::assertSame(15, $result['worst_days']);
    }

    #[Test]
    public function an_invoice_with_no_due_date_produces_no_delay(): void
    {
        self::assertSame(1, $this->behaviour->forCustomer($this->context, 9001)['unmeasured']['no_due_date']);
    }

    #[Test]
    public function an_invoice_closed_by_a_credit_note_is_counted_apart_from_the_ones_that_were_paid(): void
    {
        $result = $this->behaviour->forCustomer($this->context, 9001);

        self::assertSame(1, $result['unmeasured']['settled_without_payment']);
        self::assertSame(3, $result['invoices_measured']);
    }

    #[Test]
    public function a_closed_invoice_with_no_reconciliation_in_the_mirror_is_reported_as_a_gap(): void
    {
        self::assertSame(1, $this->behaviour->forCustomer($this->context, 9001)['unmeasured']['no_reconciliation_in_mirror']);
    }

    #[Test]
    public function too_few_invoices_carry_measurements_but_no_average(): void
    {
        $result = $this->behaviour->forCustomer($this->context, 9002);

        self::assertSame(2, $result['invoices_measured']);
        self::assertFalse($result['sufficient']);
        self::assertNull($result['average_days']);
        self::assertNull($result['median_days']);
        // The individual delays are still honest facts and are still reported.
        self::assertSame(2, $result['best_days']);
        self::assertSame(4, $result['worst_days']);
    }

    #[Test]
    public function the_ranking_shows_the_slowest_payers_and_counts_who_it_left_out(): void
    {
        $ranking = $this->behaviour->ranking($this->context, 20);

        self::assertSame('ok', $ranking['state']);
        self::assertCount(1, $ranking['rows']);
        self::assertSame(9001, $ranking['rows'][0]['id']);
        self::assertSame('Gulf Hospital', $ranking['rows'][0]['name']);
        self::assertSame('6.7', $ranking['rows'][0]['average_days']);
        self::assertSame(1, $ranking['excluded_too_few']);
        self::assertSame(3, $ranking['minimum_invoices']);
    }

    #[Test]
    public function every_answer_carries_the_caveat_that_this_is_not_a_credit_assessment(): void
    {
        foreach ([$this->behaviour->forCustomer($this->context, 9001), $this->behaviour->ranking($this->context)] as $answer) {
            self::assertStringContainsString('not a credit assessment', $answer['caveat']);
            self::assertStringContainsString('تقييمًا ائتمانيًا', $answer['caveat_ar']);
        }
    }

    #[Test]
    public function a_reader_without_the_receivables_permission_is_told_so_rather_than_shown_zero(): void
    {
        $user = $this->userWith(['sales.view_customers'], [$this->companyId]);
        $this->actingAs($user);

        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );

        $result = $this->behaviour->forCustomer($context, 9001);

        self::assertSame('unavailable', $result['state']);
        self::assertSame('not_permitted', $result['reason']);
        self::assertSame(0, $result['invoices_measured']);
    }

    private function partner(int $odooId, string $name): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'is_company' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
        ]);
    }

    /** An invoice closed by one reconciliation whose other side sits in the named journal. */
    private function settled(int $n, int $identity, string $issued, ?string $due, string $settledOn, string $journal): void
    {
        $invoice = $this->invoice($n, $identity, $issued, $due, '0');
        $this->receivableLine($n, $invoice->id, $issued, $due);
        $this->counterpartLine($n, $settledOn, $journal);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => 600000 + $n,
            'credit_move_line_odoo_id' => 610000 + $n,
            'amount' => '1000',
            'currency_code' => 'KWD',
            'max_date' => $settledOn,
        ]);
    }

    private function open(int $n, int $identity, string $issued, string $due, string $residual): void
    {
        $invoice = $this->invoice($n, $identity, $issued, $due, $residual);
        $this->receivableLine($n, $invoice->id, $issued, $due);
    }

    private function unreconciled(int $n, int $identity, string $issued, string $due): void
    {
        $invoice = $this->invoice($n, $identity, $issued, $due, '0');
        $this->receivableLine($n, $invoice->id, $issued, $due);
    }

    private function invoice(int $n, int $identity, string $issued, ?string $due, string $residual): Invoice
    {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5000 + $n,
            'company_id' => $this->companyId,
            'name' => 'INV-'.$n,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => $residual === '0' ? 'paid' : 'partial',
            'partner_odoo_id' => $identity,
            'commercial_partner_odoo_id' => $identity,
            'invoice_date' => $issued,
            'date' => $issued,
            'invoice_date_due' => $due,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000',
            'amount_tax' => '0',
            'amount_total' => '1000',
            'amount_residual' => $residual,
            'amount_untaxed_signed' => '1000',
            'amount_total_signed' => '1000',
            'amount_residual_signed' => $residual,
        ]);
    }

    private function receivableLine(int $n, int $invoiceId, string $date, ?string $due): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 400000 + $n,
            'company_id' => $this->companyId,
            'name' => 'INV-'.$n,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'out_invoice',
            'amount_total_signed' => '1000',
            'currency_code' => 'KWD',
        ]);

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 600000 + $n,
            'company_id' => $this->companyId,
            'move_odoo_id' => $entry->odoo_id,
            'accounting_entry_id' => $entry->id,
            'invoice_id' => $invoiceId,
            'move_name' => 'INV-'.$n,
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_type' => 'asset_receivable',
            'internal_group' => 'asset',
            'journal_type' => 'sale',
            'date' => $date,
            'date_maturity' => $due,
            'name' => 'receivable',
            'debit' => '1000',
            'credit' => '0',
            'balance' => '1000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => true,
        ]);
    }

    private function counterpartLine(int $n, string $date, string $journal): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 410000 + $n,
            'company_id' => $this->companyId,
            'name' => ($journal === 'sale' ? 'RINV-' : 'PAY-').$n,
            'date' => $date,
            'state' => 'posted',
            'move_type' => $journal === 'sale' ? 'out_refund' : 'entry',
            'amount_total_signed' => '-1000',
            'currency_code' => 'KWD',
        ]);

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 610000 + $n,
            'company_id' => $this->companyId,
            'move_odoo_id' => $entry->odoo_id,
            'accounting_entry_id' => $entry->id,
            'move_name' => $entry->name,
            'move_type' => $entry->move_type,
            'move_state' => 'posted',
            'account_type' => 'asset_receivable',
            'internal_group' => 'asset',
            'journal_type' => $journal,
            'date' => $date,
            'name' => 'settlement',
            'debit' => '0',
            'credit' => '1000',
            'balance' => '-1000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => true,
        ]);
    }
}

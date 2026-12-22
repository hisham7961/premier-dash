<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Sync\PostSyncPasses;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * A cancelled move must leave the ledger in the same state as its header.
 *
 * `accounting_entry_lines.move_state` is a denormalised copy of the move's state, written once
 * by `AccountingEntryLineMapper` from Odoo's `parent_state`. Odoo does not touch a line when the
 * move is cancelled or reset to draft — the state lives on the header — so the copy on the line
 * went on saying `posted`, and no post-sync pass repaired it, while the sibling copy on
 * `invoice_items` was repaired on every cycle.
 *
 * The owner-visible consequence is two headline numbers on one screen disagreeing by the
 * cancelled amount: receivables, its ageing bucket and ledger revenue all include the voided
 * document while net invoiced sales excludes it. Receivables is the figure money gets chased
 * against.
 *
 * Any cancellation or reset-to-draft in Odoo reaches this; there is no contrived scope.
 */
final class LedgerStateRepairTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    private User $user;

    private FinanceMetrics $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->company] = $this->seedCompanies();

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
        $this->finance = app(FinanceMetrics::class);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 09:00:00'));
    }

    #[Test]
    public function a_cancelled_move_leaves_the_ledger_in_the_same_state_as_its_header(): void
    {
        $this->postAnInvoiceWithItsLedgerLines();

        // Everything agrees while the document is posted.
        self::assertSame('1000.000', $this->receivables());
        self::assertSame('1000.000', $this->ageingTotal());
        self::assertSame('1000.000', $this->ledgerRevenue());
        self::assertSame('1000.000', $this->netInvoicedSales());

        // Cancelled in Odoo. The next sync re-reads the header; Odoo never rewrote the lines,
        // so their `move_state` and `parent_state` copies still read `posted`.
        Invoice::query()->withoutGlobalScopes()->where('odoo_id', 9000)->update(['state' => 'cancel']);
        DB::table('accounting_entries')->where('odoo_id', 9000)->update(['state' => 'cancel']);

        self::assertSame(
            'posted',
            DB::table('accounting_entry_lines')->where('odoo_id', 900001)->value('move_state'),
            'the fixture must start from the state the mapper leaves behind',
        );

        (new PostSyncPasses($this->connection))->refreshDenormalisedDates();

        self::assertSame(
            'cancel',
            DB::table('accounting_entry_lines')->where('odoo_id', 900001)->value('move_state'),
        );

        self::assertSame('0.000', $this->receivables());
        self::assertSame('0.000', $this->ageingTotal());
        self::assertSame('0.000', $this->ledgerRevenue());
        self::assertSame('0.000', $this->netInvoicedSales());
    }

    #[Test]
    public function a_journal_entry_mirrored_outside_invoices_is_repaired_too(): void
    {
        // The ledger's own header table. Both mirrors of `account.move` are disjoint — invoices
        // carries the customer and supplier documents, `accounting_entries` everything else —
        // so a repair reading only one of them leaves half the ledger behind.
        $this->journalEntry();

        self::assertSame('500.000', $this->ledgerRevenue());

        DB::table('accounting_entries')->where('odoo_id', 9100)->update(['state' => 'cancel']);
        (new PostSyncPasses($this->connection))->refreshDenormalisedDates();

        self::assertSame(
            'cancel',
            DB::table('accounting_entry_lines')->where('odoo_id', 910001)->value('move_state'),
        );
        self::assertSame('0.000', $this->ledgerRevenue());
    }

    #[Test]
    public function the_repair_reads_the_syncing_accounts_own_header(): void
    {
        // Chair root cause R2's rule: both predicates carry `odoo_connection_id`. Beta holds a
        // cancelled move 9000 of its own; Alpha's posted move 9000 must be untouched by a
        // repair run for Beta, and vice versa.
        $this->postAnInvoiceWithItsLedgerLines();

        $beta = OdooConnection::query()->create([
            'name' => 'Beta', 'base_url' => 'https://beta.odoo.example', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $betaCompany = Company::query()->create([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 1, 'name' => 'Beta Company',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 1,
        ]);

        DB::table('invoices')->insert([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 9000, 'company_id' => $betaCompany->id,
            'move_type' => 'out_invoice', 'state' => 'cancel', 'invoice_date' => '2026-06-01',
            'date' => '2026-06-01', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'name' => 'BETA/INV/9000', 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        (new PostSyncPasses($beta))->refreshDenormalisedDates();

        self::assertSame(
            'posted',
            DB::table('accounting_entry_lines')->where('odoo_id', 900001)->value('move_state'),
            'a repair run for one account rewrote another account\'s ledger',
        );
        self::assertSame('1000.000', $this->receivables());
    }

    #[Test]
    public function a_line_follows_its_account_when_the_account_is_given_another_type(): void
    {
        $this->journalEntry();
        DB::table('accounting_accounts')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 40, 'company_id' => $this->company->id,
            'code' => '2400', 'name' => 'Deferred income', 'account_type' => 'liability_current',
            'internal_group' => 'liability', 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
        // The line was read while the account was still an income account.
        DB::table('accounting_entry_lines')->where('odoo_id', 910001)->update(['account_odoo_id' => 40]);
        self::assertSame('500.000', $this->ledgerRevenue());

        self::assertSame(1, (new PostSyncPasses($this->connection))->refreshDenormalisedDates());

        $line = DB::table('accounting_entry_lines')->where('odoo_id', 910001)->first();
        self::assertSame(['2400', 'liability_current', 'liability'], [$line->account_code, $line->account_type, $line->internal_group]);
        self::assertSame('0.000', $this->ledgerRevenue());
        // Nothing is left to repair, so the next cycle writes nothing.
        self::assertSame(0, (new PostSyncPasses($this->connection))->refreshDenormalisedDates());
    }

    // ── Fixture ──────────────────────────────────────────────────────────────────────

    private function postAnInvoiceWithItsLedgerLines(): void
    {
        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 9000,
            'company_id' => $this->company->id,
            'name' => 'INV/9000',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'invoice_date' => '2026-06-01',
            'date' => '2026-06-01',
            'invoice_date_due' => '2026-06-30',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000',
            'amount_tax' => '0',
            'amount_total' => '1000',
            'amount_untaxed_signed' => '1000',
            'amount_total_signed' => '1000',
            'amount_residual' => '1000',
            'amount_residual_signed' => '1000',
            'synced_at' => now(),
        ]);

        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 900101,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => 9000,
            'company_id' => $this->company->id,
            'name' => 'Widget',
            'quantity' => '1',
            'price_unit' => '1000',
            'price_subtotal' => '1000',
            'price_total' => '1000',
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => '2026-06-01',
            'sign' => 1,
            'synced_at' => now(),
        ]);

        // The move's own ledger lines. `accounting_entries` does not mirror a customer
        // document — `invoices` does — so these lines resolve their header there.
        $this->ledgerLine(900001, 9000, 'out_invoice', '1100', 'asset_receivable', 'asset', '1000', '0');
        $this->ledgerLine(900002, 9000, 'out_invoice', '4000', 'income', 'income', '0', '1000');
    }

    private function journalEntry(): void
    {
        DB::table('accounting_entries')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 9100,
            'company_id' => $this->company->id,
            'name' => 'JE/9100',
            'date' => '2026-06-02',
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        $this->ledgerLine(910001, 9100, 'entry', '4000', 'income', 'income', '0', '500');
        $this->ledgerLine(910002, 9100, 'entry', '1100', 'asset_receivable', 'asset', '500', '0');
    }

    private function ledgerLine(
        int $odooId,
        int $moveOdooId,
        string $moveType,
        string $code,
        string $accountType,
        string $group,
        string $debit,
        string $credit,
    ): void {
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'move_odoo_id' => $moveOdooId,
            'move_name' => 'MOVE/'.$moveOdooId,
            'move_type' => $moveType,
            'move_state' => 'posted',
            'account_code' => $code,
            'account_type' => $accountType,
            'internal_group' => $group,
            'journal_type' => $moveType === 'entry' ? 'general' : 'sale',
            'date' => $moveOdooId === 9100 ? '2026-06-02' : '2026-06-01',
            'date_maturity' => $moveOdooId === 9100 ? '2026-06-02' : '2026-06-30',
            'name' => $code,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => Ledger::balance($debit, $credit),
            'amount_currency' => Ledger::balance($debit, $credit),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
    }

    // ── Figures ──────────────────────────────────────────────────────────────────────

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    private function receivables(): string
    {
        return (string) $this->finance
            ->receivablesAsOf($this->context(), CarbonImmutable::parse('2026-06-30'))
            ->money()?->toResponseString();
    }

    private function ageingTotal(): string
    {
        $ageing = $this->finance->receivablesAgeing($this->context(), CarbonImmutable::parse('2026-06-30'));

        return (string) $ageing['total']->money()?->toResponseString();
    }

    private function ledgerRevenue(): string
    {
        return (string) $this->finance->ledgerRevenue($this->context())->money()?->toResponseString();
    }

    private function netInvoicedSales(): string
    {
        return (string) $this->finance->netInvoicedSales($this->context())->money()?->toResponseString();
    }
}

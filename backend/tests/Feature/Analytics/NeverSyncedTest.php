<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * An absence is not a zero, and the two must never print the same.
 *
 * There are exactly two reasons a finance figure can come out empty, and the owner has to be
 * able to tell them apart from the screen alone:
 *
 *   - Nothing was posted in the period. That is a measurement. A business that invoiced
 *     nothing in a week invoiced nothing, and 0.000 KWD is the truthful answer.
 *   - The mirror has never been read from Odoo. That is not a measurement at all, and 0.000
 *     next to a currency code is an invented claim: no cash, nothing owed, nothing owing.
 *
 * The synchronisation checkpoint is the only thing that separates them, which is why it, and
 * not the row count alone, decides.
 */
final class NeverSyncedTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private FinanceMetrics $finance;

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

        $this->finance = app(FinanceMetrics::class);
    }

    // ─── An empty mirror with no checkpoint ───────────────────────────────────────────────

    #[Test]
    public function every_ledger_figure_says_never_synced_rather_than_zero(): void
    {
        self::assertSame(0, AccountingEntryLine::withoutGlobalScopes()->count());
        self::assertSame(0, SyncCheckpoint::query()->count());

        foreach ([
            'ledger_revenue' => $this->finance->ledgerRevenue($this->context),
            'cost_of_sales' => $this->finance->costOfSales($this->context),
            'operating_expenses' => $this->finance->operatingExpenses($this->context),
            'collections' => $this->finance->collections($this->context),
            'receivables' => $this->finance->receivablesAsOf($this->context),
            'payables' => $this->finance->payablesAsOf($this->context),
            'cash_position' => $this->finance->cashPosition($this->context),
        ] as $name => $metric) {
            self::assertFalse($metric->isAvailable(), "{$name} reported a figure over an empty mirror");
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $name);
            self::assertNull($metric->jsonSerialize()['value'], $name);
        }
    }

    #[Test]
    public function the_reason_is_carried_in_both_languages(): void
    {
        $payload = $this->finance->cashPosition($this->context)->jsonSerialize();

        self::assertSame('never_synced', $payload['reason']);
        self::assertSame('This data has not been synchronised from Odoo yet.', $payload['detail']);
        self::assertSame('لم تتم مزامنة هذه البيانات من أودو بعد.', $payload['detail_ar']);
    }

    #[Test]
    public function the_invoice_figures_answer_for_their_own_mirror(): void
    {
        self::assertSame(0, Invoice::withoutGlobalScopes()->count());

        foreach ([
            'net_invoiced_sales' => $this->finance->netInvoicedSales($this->context),
            'credit_notes' => $this->finance->creditNotes($this->context),
        ] as $name => $metric) {
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $name);
        }
    }

    #[Test]
    public function no_ageing_bucket_and_no_total_is_drawn_as_a_zero(): void
    {
        $ageing = $this->finance->receivablesAgeing($this->context);

        self::assertSame(
            ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus', 'total'],
            array_keys($ageing),
        );

        foreach ($ageing as $key => $metric) {
            self::assertFalse($metric->isAvailable(), "the {$key} bucket reported a figure");
            self::assertSame(Unavailable::NEVER_SYNCED, $metric->reason, $key);
        }
    }

    #[Test]
    public function profit_does_not_claim_a_cost_basis_it_never_looked_for(): void
    {
        // With nothing read at all, "no product cost is recorded" would be a statement about
        // the chart of accounts. Nobody has read the chart of accounts.
        $cost = $this->finance->costOfSales($this->context);

        self::assertSame(Unavailable::NEVER_SYNCED, $cost->reason);
        self::assertNotSame(Unavailable::NO_COST_BASIS, $cost->reason);

        // And the figures built on it inherit the honest reason rather than inventing one.
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->grossProfit($this->context)->reason);
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->netProfit($this->context)->reason);
        self::assertSame(Unavailable::NEVER_SYNCED, $this->finance->grossMarginPercent($this->context)->reason);
    }

    // ─── A real, verified zero ────────────────────────────────────────────────────────────

    #[Test]
    public function a_synchronised_ledger_with_nothing_posted_is_a_real_zero(): void
    {
        $this->checkpoint('ledger_lines', 'account.move.line');
        $this->checkpoint('invoices', 'account.move');

        self::assertSame(0, AccountingEntryLine::withoutGlobalScopes()->count());

        $cash = $this->finance->cashPosition($this->context);
        $receivables = $this->finance->receivablesAsOf($this->context);
        $revenue = $this->finance->ledgerRevenue($this->context);
        $invoiced = $this->finance->netInvoicedSales($this->context);

        foreach (['cash' => $cash, 'receivables' => $receivables, 'revenue' => $revenue, 'invoiced' => $invoiced] as $name => $metric) {
            self::assertSame('ok', $metric->state, "{$name} withheld a zero it had actually measured");
            self::assertSame('0.000', $metric->money()?->toResponseString(), $name);
        }

        // The ageing table is a measured zero too, not six absences.
        $ageing = $this->finance->receivablesAgeing($this->context);

        self::assertSame('ok', $ageing['total']->state);
        self::assertSame('0.000', $ageing['total']->money()?->toResponseString());
    }

    #[Test]
    public function rows_in_the_mirror_are_proof_enough_without_a_checkpoint(): void
    {
        // A checkpoint can be pruned, or a mirror restored from a dump. Rows that are plainly
        // there did not arrive by themselves, so the figure over them is real.
        $this->ledgerLine('asset_receivable', '400', '0');

        $receivables = $this->finance->receivablesAsOf($this->context);

        self::assertSame('ok', $receivables->state);
        self::assertSame('400.000', $receivables->money()?->toResponseString());
    }

    #[Test]
    public function a_checkpoint_that_has_never_succeeded_is_not_a_synchronisation(): void
    {
        // The row exists because the step has been attempted. It has never finished, so there
        // is still nothing behind the figure.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'last_success_at' => null,
            'last_attempt_at' => CarbonImmutable::now(),
            'consecutive_failures' => 1,
        ]);

        self::assertSame(
            Unavailable::NEVER_SYNCED,
            $this->finance->cashPosition($this->context)->reason,
        );
    }

    #[Test]
    public function a_company_out_of_scope_does_not_vouch_for_this_one(): void
    {
        // Checkpoints that carry a company answer only for that company. One that carries
        // none is connection-wide and answers for all of them, which is how the sync writes
        // nearly every step.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move.line',
            'step_key' => 'ledger_lines',
            'company_id' => $this->otherCompanyId(),
            'last_success_at' => CarbonImmutable::now()->subMinutes(5),
        ]);

        self::assertSame(
            Unavailable::NEVER_SYNCED,
            $this->finance->cashPosition($this->context)->reason,
        );

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'account.move',
            'step_key' => 'ledger_lines',
            'company_id' => $this->companyId,
            'last_success_at' => CarbonImmutable::now()->subMinutes(5),
        ]);

        self::assertSame('ok', app(FinanceMetrics::class)->cashPosition($this->context)->state);
    }

    // ─── The envelope one layer up ────────────────────────────────────────────────────────

    #[Test]
    public function a_step_with_no_checkpoint_row_is_not_reported_as_fresh(): void
    {
        // One dataset is current. Every other step the platform syncs has never run, and the
        // old code asked the question only of the row that existed, so the whole response
        // called itself fresh.
        $this->checkpoint('ledger_lines', 'account.move.line');

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::NEVER_SYNCED, $freshness->state);
        self::assertContains('invoices', $freshness->neverSyncedModels);
        self::assertNotContains('ledger_lines', $freshness->neverSyncedModels);
        self::assertSame([], $freshness->staleModels);
        self::assertContains('invoices', $freshness->jsonSerialize()['never_synced_models']);
    }

    #[Test]
    public function a_step_whose_odoo_model_is_absent_is_not_counted_against_freshness(): void
    {
        // An uninstalled module is a feature that is off, not a figure that is missing. The
        // runner records a skipped job for it and writes no checkpoint.
        foreach (['invoices', 'ledger_lines'] as $key) {
            $this->checkpoint($key, 'account.move');
        }

        $outstanding = Freshness::overall($this->connection(), app(OdooProvider::class))->neverSyncedModels;

        self::assertContains('lots', $outstanding);

        foreach ($outstanding as $key) {
            SyncJob::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'model' => 'stock.lot',
                'step_key' => $key,
                'mode' => 'incremental',
                'status' => 'skipped',
                'batch_id' => (string) Str::uuid(),
            ]);
        }

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame([], $freshness->neverSyncedModels);
        self::assertSame(Freshness::FRESH, $freshness->state);
    }

    #[Test]
    public function nothing_at_all_reads_as_never_synced_not_as_an_empty_list(): void
    {
        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::NEVER_SYNCED, $freshness->state);
        self::assertContains('ledger_lines', $freshness->neverSyncedModels);
        self::assertNull($freshness->dataAsOf);
    }

    #[Test]
    public function has_ever_synced_answers_for_the_step_it_is_asked_about(): void
    {
        $this->checkpoint('invoices', 'account.move');

        self::assertTrue(Freshness::hasEverSynced(['invoices'], [$this->companyId]));
        self::assertFalse(Freshness::hasEverSynced(['ledger_lines'], [$this->companyId]));
        self::assertFalse(Freshness::hasEverSynced([], [$this->companyId]));
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    private function connection(): OdooConnection
    {
        return OdooConnection::query()->findOrFail($this->connectionId);
    }

    private function otherCompanyId(): int
    {
        return (int) Company::query()
            ->where('id', '!=', $this->companyId)
            ->firstOrFail()->id;
    }

    private function checkpoint(string $stepKey, string $model): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => $model,
            'step_key' => $stepKey,
            'last_success_at' => CarbonImmutable::now()->subMinutes(2),
            'last_attempt_at' => CarbonImmutable::now()->subMinutes(2),
            'consecutive_failures' => 0,
        ]);
    }

    private function ledgerLine(string $accountType, string $debit, string $credit): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7001,
            'company_id' => $this->companyId,
            'name' => 'JE-7001',
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 700101,
            'company_id' => $this->companyId,
            'move_odoo_id' => 7001,
            'accounting_entry_id' => $entry->id,
            'move_name' => $entry->name,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_code' => 'AR',
            'account_type' => $accountType,
            'internal_group' => 'asset',
            'journal_type' => 'general',
            'date' => $date->toDateString(),
            'name' => 'a receivable',
            'debit' => $debit,
            'credit' => $credit,
            'balance' => Ledger::balance($debit, $credit),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => $debit,
            'reconciled' => false,
        ]);
    }
}

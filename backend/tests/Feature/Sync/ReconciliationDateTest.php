<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\SyncRunner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * A settlement Odoo gave no date for is not dated today.
 *
 * `account.partial.reconcile.max_date` is a stored computed field — `max(debit_move_id.date,
 * credit_move_id.date)` — and it is `optional` in the registry so that an instance which does
 * not serve it does not stop the step. The mapper substituted `now()` when it was absent, with
 * nothing recording the substitution, on the one field the residual-as-of arithmetic depends
 * on: `receivablesAsOf('2026-03-31')` reads a settlement dated today as not yet having
 * happened, so every historical receivables figure and every ageing report overstates what was
 * outstanding by the whole of every settlement.
 *
 * Conditional rather than default — a standard Odoo 19 Enterprise instance serves the field —
 * but on an instance that lacks it, every historical figure is wrong and nothing says so.
 */
final class ReconciliationDateTest extends TestCase
{
    use RefreshDatabase;

    private function ledgerLine(int $connectionId, int $companyId, int $odooId, string $date, string $debit, string $credit): void
    {
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'move_odoo_id' => 8000 + $odooId,
            'move_name' => 'MOVE/'.$odooId,
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_code' => '1100',
            'account_type' => 'asset_receivable',
            'internal_group' => 'asset',
            'journal_type' => 'sale',
            'date' => $date,
            'date_maturity' => $date,
            'name' => 'line '.$odooId,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => Ledger::balance($debit, $credit),
            'amount_currency' => Ledger::balance($debit, $credit),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);
    }

    #[Test]
    public function a_settlement_whose_date_odoo_did_not_give_is_not_dated_today(): void
    {
        [$connection, $company] = $this->seedCompanies();

        // The two lines it joins, dated in March.
        $this->ledgerLine($connection->id, $company->id, 11, '2026-03-10', '1000', '0');
        $this->ledgerLine($connection->id, $company->id, 12, '2026-03-12', '0', '1000');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        // An instance that does not serve `max_date`: the key is simply absent.
        $job = (new SyncRunner($connection, new RecordingProvider(pages: [[[
            'id' => 5001,
            'company_id' => [1, 'First Company'],
            'debit_move_id' => [11, 'MOVE/11'],
            'credit_move_id' => [12, 'MOVE/12'],
            'amount' => 1000,
            'credit_currency_id' => [1, 'KWD'],
            'write_date' => '2026-03-12 10:00:00',
        ]]])))->run('reconciliations', 'incremental');

        self::assertSame('succeeded', $job->status);

        $stored = DB::table('accounting_reconciliations')
            ->where('odoo_connection_id', $connection->id)
            ->where('odoo_id', 5001)
            ->value('max_date');

        self::assertSame(
            '2026-03-12',
            substr((string) $stored, 0, 10),
            'the settlement was dated today instead of taking the later of its two lines',
        );
        self::assertNotSame('2026-12-13', substr((string) $stored, 0, 10));
    }

    #[Test]
    public function odoos_own_max_date_still_wins_where_it_is_served(): void
    {
        // The arm the fix must not take away: where Odoo answers, Odoo is right.
        [$connection, $company] = $this->seedCompanies();

        $this->ledgerLine($connection->id, $company->id, 11, '2026-03-10', '1000', '0');
        $this->ledgerLine($connection->id, $company->id, 12, '2026-03-12', '0', '1000');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        (new SyncRunner($connection, new RecordingProvider(pages: [[[
            'id' => 5002,
            'company_id' => [1, 'First Company'],
            'debit_move_id' => [11, 'MOVE/11'],
            'credit_move_id' => [12, 'MOVE/12'],
            'max_date' => '2026-04-01',
            'amount' => 1000,
            'credit_currency_id' => [1, 'KWD'],
            'write_date' => '2026-04-01 10:00:00',
        ]]])))->run('reconciliations', 'incremental');

        self::assertSame(
            '2026-04-01',
            substr((string) DB::table('accounting_reconciliations')
                ->where('odoo_connection_id', $connection->id)->where('odoo_id', 5002)->value('max_date'), 0, 10),
        );
    }

    #[Test]
    public function a_settlement_with_no_date_and_no_mirrored_lines_is_declined_not_invented(): void
    {
        // Nothing to infer from. Declining is reported in records_skipped and the next pass
        // writes it once the ledger has landed; dating it today would be a figure nobody chose.
        [$connection] = $this->seedCompanies();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $job = (new SyncRunner($connection, new RecordingProvider(pages: [[[
            'id' => 5003,
            'company_id' => [1, 'First Company'],
            'debit_move_id' => [91, 'MOVE/91'],
            'credit_move_id' => [92, 'MOVE/92'],
            'amount' => 1000,
            'credit_currency_id' => [1, 'KWD'],
            'write_date' => '2026-03-12 10:00:00',
        ]]])))->run('reconciliations', 'incremental');

        self::assertSame(1, (int) $job->records_skipped);
        self::assertSame([5003], (array) $job->skipped_sample);
        self::assertSame(0, DB::table('accounting_reconciliations')->count());
        // A decline, not a mapping failure: nothing is written to sync_errors.
        self::assertSame(0, DB::table('sync_errors')->count());
    }
}

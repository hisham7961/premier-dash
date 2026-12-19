<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * Ageing, on a ledger small enough to add up by hand.
 *
 * As at 2026-06-30, in KWD, the company's own currency, so nothing here depends on a rate:
 *
 *   INV-A   6,000.000  due 2026-07-15  — not yet due            → current
 *   INV-B   3,000.000  due 2026-06-10  — 20 days overdue        → 1–30
 *   INV-C  10,000.000  due 2026-03-01  — 121 days overdue, BUT
 *   PAY-C -10,000.000  dated 2026-06-25, reconciled against INV-C
 *
 * Expected: current 6,000 / 1–30 3,000 / 31–60 0 / 61–90 0 / 90+ 0, total 9,000.
 *
 * What the code used to produce: current 6,000 / 1–30 −7,000 / 90+ 10,000. It summed
 * `debit - credit` per bucket, so INV-C was filed under how overdue INV-C was and PAY-C
 * under how overdue PAY-C was. The two errors cancelled in the total, which is why the
 * total looked right while every bucket was wrong and one was negative.
 *
 * A receipt that has NOT been matched to an invoice still shows that way, and should: it is
 * a real credit balance on the account. The last test here pins that case down, so the two
 * are never confused again.
 */
final class ReceivablesAgeingTest extends TestCase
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

        $this->buildLedger();
    }

    #[Test]
    public function a_settled_invoice_leaves_no_trace_in_any_bucket(): void
    {
        $ageing = $this->ageing();

        self::assertSame('6000.000', $ageing['current']);
        self::assertSame('3000.000', $ageing['overdue_1_30']);
        self::assertSame('0.000', $ageing['overdue_31_60']);
        self::assertSame('0.000', $ageing['overdue_61_90']);
        self::assertSame('0.000', $ageing['overdue_90_plus']);
        self::assertSame('9000.000', $ageing['total']);
    }

    #[Test]
    public function no_bucket_is_negative_when_every_credit_line_is_reconciled(): void
    {
        foreach ($this->ageing() as $key => $value) {
            self::assertStringStartsNotWith(
                '-',
                $value,
                sprintf('%s is negative, which can only mean a payment was aged as if it were a debt.', $key),
            );
        }
    }

    #[Test]
    public function the_headline_receivable_and_the_buckets_tell_the_same_story(): void
    {
        // They read the same residual over the same lines, so they must agree. They used to
        // be computed two different ways, which is how one of them could be wrong unnoticed.
        self::assertSame(
            $this->finance->receivablesAsOf($this->context)->money()->toResponseString(),
            $this->ageing()['total'],
        );
    }

    #[Test]
    public function a_payment_made_after_the_as_of_date_does_not_settle_anything_yet(): void
    {
        // The reconciliation exists, but it became effective in July. Asked about 30 June,
        // the answer has to be the 30 June answer: the cash had arrived, so the customer
        // owed 9,000 — but it had not yet been applied to INV-C, so INV-C is still open at
        // its full 10,000 and the receipt sits on the account as an unapplied credit, in the
        // bucket of its own date. That is what an aged-receivable report is supposed to show
        // for a receipt nobody has matched yet, and it is why `total` is the figure to trust
        // when a credit is outstanding.
        AccountingReconciliation::query()->where('odoo_id', 7001)
            ->update(['max_date' => '2026-07-05']);

        $ageing = $this->ageing();

        self::assertSame('10000.000', $ageing['overdue_90_plus']);
        self::assertSame('-7000.000', $ageing['overdue_1_30']);
        self::assertSame('9000.000', $ageing['total']);
    }

    #[Test]
    public function the_export_lists_the_same_open_lines_as_the_dashboard(): void
    {
        $report = app(ReportFile::class)->build(
            ReportCatalogue::get('receivables_ageing'),
            ['to' => '2026-06-30'],
            $this->userWithEverything([$this->companyId]),
        );

        $rows = iterator_to_array($report['rows'], preserve_keys: false);
        // By column name, not by position: the file's columns are declared, and a test that
        // counts across them breaks on a column added to the middle rather than on a figure
        // going wrong.
        $at = static fn (string $column): int => (int) array_search($column, $report['columns'], true);
        $documents = array_column($rows, $at('document'));
        $balances = array_map(static fn (array $row): string => (string) $row[$at('balance')], $rows);

        // JE-6003 is the settled invoice and JE-6004 its payment. Both used to appear here,
        // one at +10,000 and one at -10,000, so a reader of the export saw a debt that had
        // been paid four days before the date they asked about.
        // Ordered by due date, so the overdue one comes first.
        self::assertSame(['JE-6002', 'JE-6001'], $documents);
        // Three decimals, not the mirror's six: the file now renders each figure at its own
        // currency's precision, exactly as the table does.
        self::assertSame(['3000.000', '6000.000'], $balances);

        // Counted from the as-of date, not from whenever the report happens to be run:
        // INV-B fell due on 10 June and the question is about 30 June.
        self::assertSame(20, (int) $rows[0][$at('days_overdue')]);
        self::assertSame(0, (int) $rows[1][$at('days_overdue')]);
    }

    /**
     * The export is ordered by the date it prints in the Due column.
     *
     * A line posted to a receivable account without a maturity date — a manual journal entry, or
     * a document with no payment term — is displayed with its accounting date, because that is
     * the only date it has. It used to be *sorted* on the bare `date_maturity`, which is NULL,
     * and a NULL sorts last in an ascending order in Postgres. So the oldest unpaid item on the
     * page, 211 days overdue, appeared at the bottom of a list an accountant reads from the top
     * for the oldest unpaid items. No figure was wrong; the order was.
     */
    #[Test]
    public function the_export_orders_by_the_due_date_it_displays(): void
    {
        // A third open line, older than either of the fixture's, with no maturity date at all.
        $this->entry(6005, '2025-12-01', [
            [1, 'income', '0', '4000', null],
            [2, 'asset_receivable', '4000', '0', null],
        ]);

        $report = app(ReportFile::class)->build(
            ReportCatalogue::get('receivables_ageing'),
            ['to' => '2026-06-30'],
            $this->userWithEverything([$this->companyId]),
        );

        $rows = iterator_to_array($report['rows'], preserve_keys: false);
        $at = static fn (string $column): int => (int) array_search($column, $report['columns'], true);

        // 2025-12-01 (no maturity, so its own date), then 2026-06-10, then 2026-07-15 —
        // oldest first, which is what the column says the list is ordered by.
        self::assertSame(
            ['2025-12-01', '2026-06-10', '2026-07-15'],
            array_map(static fn (array $row): string => (string) $row[$at('due_date')], $rows),
        );
        self::assertSame(
            ['JE-6005', 'JE-6002', 'JE-6001'],
            array_column($rows, $at('document')),
        );

        // And the days overdue are counted from the date that was sorted on, so the first row
        // really is the most overdue.
        self::assertSame(211, (int) $rows[0][$at('days_overdue')]);
    }

    #[Test]
    public function a_reconciliation_odoo_has_removed_stops_settling_the_invoice(): void
    {
        // Odoo un-reconciles: the payment is reversed, or the matching was undone by hand.
        // Premier mirrors that by marking the row removed rather than deleting it, so that
        // the next sync can tell "gone" from "never arrived".
        AccountingReconciliation::query()
            ->where('odoo_id', 7001)
            ->update(['removed_at' => CarbonImmutable::parse('2026-06-28')]);

        $ageing = $this->ageing();

        // INV-C is open again, and it is 121 days overdue as at 30 June.
        self::assertSame('10000.000', $ageing['overdue_90_plus'], 'A removed reconciliation still settled INV-C.');

        // PAY-C is now an unapplied credit, and the ageing shows it the way it shows any
        // other unmatched receipt: against its own date, five days past 25 June. So the
        // 1-30 bucket carries INV-B's 3,000 less PAY-C's 10,000.
        self::assertSame('-7000.000', $ageing['overdue_1_30']);
        self::assertSame('6000.000', $ageing['current']);
        self::assertSame('9000.000', $ageing['total']);
    }

    #[Test]
    public function removing_a_reconciliation_moves_the_debt_between_buckets_without_changing_the_total(): void
    {
        $before = $this->ageing();

        AccountingReconciliation::query()
            ->where('odoo_id', 7001)
            ->update(['removed_at' => CarbonImmutable::parse('2026-06-28')]);

        $after = $this->ageing();

        // The total does not move, and it should not: un-reconciling changes which line the
        // money sits against, not how much is owed. The headline agrees with both, because
        // it nets debits against credits over the account and never consults the
        // reconciliation table at all.
        self::assertSame('9000.000', $before['total']);
        self::assertSame('9000.000', $after['total']);
        self::assertSame(
            '9000.000',
            $this->finance->receivablesAsOf($this->context, CarbonImmutable::parse('2026-06-30'))
                ->money()->toResponseString(),
        );

        // What moves is the shape, and the shape is the whole purpose of an ageing report.
        // Before: INV-C reads as settled and nothing is overdue past 90 days. After: the
        // 10,000 is visible as 121 days overdue, and the reversed receipt shows as the
        // unapplied credit it now is. A collections team reading the first version would
        // never chase INV-C.
        self::assertSame('0.000', $before['overdue_90_plus']);
        self::assertSame('10000.000', $after['overdue_90_plus']);
        self::assertSame('3000.000', $before['overdue_1_30']);
        self::assertSame('-7000.000', $after['overdue_1_30']);
    }

    /** @return array<string, string> */
    private function ageing(): array
    {
        $out = [];

        foreach ($this->finance->receivablesAgeing($this->context, CarbonImmutable::parse('2026-06-30')) as $key => $metric) {
            self::assertTrue($metric->isAvailable(), "{$key} came back unavailable.");
            $out[$key] = $metric->money()->toResponseString();
        }

        return $out;
    }

    private function buildLedger(): void
    {
        $this->entry(6001, '2026-06-01', [
            [1, 'income', '0', '6000', null],
            [2, 'asset_receivable', '6000', '0', '2026-07-15'],
        ]);

        $this->entry(6002, '2026-05-21', [
            [1, 'income', '0', '3000', null],
            [2, 'asset_receivable', '3000', '0', '2026-06-10'],
        ]);

        $this->entry(6003, '2026-02-01', [
            [1, 'income', '0', '10000', null],
            [2, 'asset_receivable', '10000', '0', '2026-03-01'],
        ]);

        $this->entry(6004, '2026-06-25', [
            [1, 'asset_cash', '10000', '0', null],
            [2, 'asset_receivable', '0', '10000', '2026-06-25'],
        ]);

        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7001,
            'company_id' => $this->companyId,
            'debit_move_line_odoo_id' => 600302,   // INV-C's receivable debit
            'credit_move_line_odoo_id' => 600402,  // PAY-C's receivable credit
            'amount' => '10000',
            'currency_code' => 'KWD',
            'max_date' => '2026-06-25',
        ]);
    }

    /**
     * @param  list<array{0:int, 1:string, 2:string, 3:string, 4:?string}>  $lines
     */
    private function entry(int $moveOdooId, string $date, array $lines): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $moveOdooId,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$moveOdooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as [$index, $accountType, $debit, $credit, $maturity]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                // Line ids are derived from the move id so the reconciliation above can name
                // them in the fixture rather than after the fact.
                'odoo_id' => $moveOdooId * 100 + $index,
                'company_id' => $this->companyId,
                'move_odoo_id' => $moveOdooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income' : 'asset',
                'journal_type' => $accountType === 'asset_cash' ? 'bank' : 'sale',
                'date' => $date,
                'date_maturity' => $maturity,
                'name' => $accountType,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }
}

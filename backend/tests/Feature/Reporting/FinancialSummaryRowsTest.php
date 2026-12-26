<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Domain\Reporting\ReportFile;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * What a row of `financial_summary` says about itself.
 *
 * This report lists every figure the finance screen computes, which is the point of it, and it
 * pours all of them into one money column: amounts, percentages, the five receivables-ageing
 * buckets and their own subtotal, and each comparison figure beside its previous period. Two
 * things were wrong with how it did that.
 *
 * **The row names were the payload's key path.** `RecordSource::financialSummary()` built each
 * label from `$prefix.' / '.$key`, and `ReportColumn::text` defaults `localised: false`, so an
 * Arabic-reading owner opening this one report of fifty-four got `revenue /
 * net_invoiced_sales` for every row while every column header beside it was in both languages.
 * The names already existed, bilingual, in `KpiDefinitions` — the same names the dashboard
 * cards carry.
 *
 * **Nothing said which rows add up.** `working_capital / receivables_ageing / total` is the sum
 * of five rows above it, and `comparison / <figure> / current` is the same number as that
 * figure's own row, from the same call with the same context. A reader totalling the value
 * column counted the whole ageing twice and every compared figure twice. The separate
 * `currency` column distinguishes a percentage from an amount and says nothing about either of
 * those.
 *
 * The ledger below is the one `ReceivablesAgeingTest` adds up by hand, so the subtotal this
 * asserts is independently computed rather than read back out of the same row.
 */
final class FinancialSummaryRowsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->buildLedger();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        $reader = $this->userWithEverything([$this->companyId]);
        Sanctum::actingAs($reader);

        $response = $this->getJson(
            '/api/v1/reports/financial_summary?per_page=200&from=2026-06-01&to=2026-06-30&currency=KWD',
        )->assertOk();

        /** @var list<array<string, mixed>> $rows */
        $rows = (array) $response->json('data.rows');

        self::assertNotEmpty($rows, 'the report produced no rows, so these cases assert nothing');

        return $rows;
    }

    #[Test]
    public function every_row_is_named_in_both_languages(): void
    {
        foreach ($this->rows() as $row) {
            self::assertArrayHasKey('figure_ar', $row, 'a row with no Arabic name: '.json_encode($row));
            self::assertNotNull($row['figure_ar']);
            self::assertNotSame('', $row['figure_ar']);

            // And the name is a name, not the payload's key path. `revenue /
            // net_invoiced_sales` is what every row used to carry, in both columns.
            self::assertStringNotContainsString(' / ', (string) $row['figure']);
            self::assertStringNotContainsString('_', (string) $row['figure']);
            self::assertStringNotContainsString('_', (string) $row['figure_ar']);
        }
    }

    #[Test]
    public function the_state_of_a_row_and_why_it_has_no_value_are_said_in_the_language_of_the_file(): void
    {
        $rows = $this->rows();
        $words = StatusLabels::sets()[StatusLabels::FIGURE_STATE];
        self::assertSame([], array_diff(array_column($rows, 'state'), array_keys($words)));
        self::assertSame('تقدير', $words['estimated']['ar']);

        $silent = array_values(array_filter($rows, static fn (array $row): bool => $row['reason'] !== null));
        self::assertNotSame([], $silent);
        $columns = array_values(array_filter(ReportCatalogue::get('financial_summary')->columns, static fn (ReportColumn $one): bool => $one->id === 'reason'));

        foreach ($silent as $row) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', ReportFile::line($row, $columns, true)[0], $row['figure']);
        }
    }

    #[Test]
    public function the_name_is_the_one_the_dashboard_card_carries(): void
    {
        // The report and the screen have to say the same thing about the same number. Taking
        // the name from `KpiDefinitions` is what guarantees it; a local label table would
        // drift the way the captured KPI fixture did.
        $names = array_column($this->rows(), 'figure');

        self::assertContains('Revenue — Net invoiced sales', $names);
        self::assertContains('Profitability — Gross margin (books)', $names);
        self::assertContains('Working capital — Receivables ageing, total', $names);
    }

    #[Test]
    public function a_row_that_must_not_be_added_to_the_others_says_so(): void
    {
        $byName = [];

        foreach ($this->rows() as $row) {
            $byName[(string) $row['figure']] = $row;
        }

        $total = $byName['Working capital — Receivables ageing, total'];

        self::assertStringContainsString('Subtotal', (string) $total['basis']);
        self::assertNotNull($total['basis_ar']);

        $repeat = $byName['Against the previous period — Net invoiced sales, this period'];

        self::assertStringContainsString('Repeats', (string) $repeat['basis']);
        self::assertNotNull($repeat['basis_ar']);

        // And a row that IS additive is not marked as anything else.
        self::assertSame('Amount', $byName['Revenue — Net invoiced sales']['basis']);
    }

    #[Test]
    public function the_ageing_subtotal_is_the_sum_of_the_buckets_marked_as_amounts(): void
    {
        // Independently computed: the ledger is `ReceivablesAgeingTest`'s, where
        // 6,000 not yet due + 3,000 overdue 1–30 + three empty buckets = 9,000, and the
        // tenth-thousand invoice is settled by a reconciled receipt and contributes nothing.
        $buckets = BigDecimal::zero();
        $total = null;

        foreach ($this->rows() as $row) {
            $figure = (string) $row['figure'];

            if (! str_starts_with($figure, 'Working capital — Receivables ageing')) {
                continue;
            }

            if (str_contains((string) $row['basis'], 'Subtotal')) {
                $total = $row['value'];

                continue;
            }

            self::assertSame('Amount', $row['basis'], $figure.' is a bucket and is not marked as an amount');
            $buckets = $buckets->plus(BigDecimal::of((string) $row['value']));
        }

        self::assertNotNull($total, 'the ageing has no subtotal row');
        self::assertSame('9000.000', (string) $total);
        self::assertTrue(
            $buckets->isEqualTo(BigDecimal::of((string) $total)),
            'the buckets sum to '.$buckets.' and the subtotal says '.$total,
        );
    }

    #[Test]
    public function a_money_cell_with_no_currency_is_one_that_is_not_money(): void
    {
        // The hazard the `currency` column does guard, pinned so it stays guarded: a
        // percentage arrives in the money column with a null currency, and an amount must
        // never do the same.
        foreach ($this->rows() as $row) {
            if ($row['value'] === null || $row['state'] === 'unavailable') {
                continue;
            }

            if ($row['currency'] !== null) {
                continue;
            }

            self::assertMatchesRegularExpression(
                '/Percentage|points/i',
                (string) $row['basis'],
                (string) $row['figure'].' carries an amount with no currency and is not marked as a ratio',
            );
        }
    }

    /** The ledger of `ReceivablesAgeingTest`, as at 2026-06-30, in the company's own currency. */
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

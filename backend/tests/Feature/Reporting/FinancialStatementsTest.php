<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\LiquidityJournals;
use App\Domain\Reporting\Statements\ProfitAndLoss;
use App\Domain\Reporting\Statements\Statement;
use App\Domain\Support\ArtifactClass;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * The financial statements, drawn from one small set of books whose every figure was worked out by
 * hand below.
 *
 * What matters about a statement is that it ties: debits to credits, assets to claims, opening plus
 * movement to closing, the net result to the figure the dashboard gives. And that where it cannot
 * be drawn it says so instead of printing the part it has.
 */
final class FinancialStatementsTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private const NOVEMBER = ['2026-11-01', '2026-11-30'];

    private Company $company;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');

        // October, carried in.
        $this->journalEntry($this->company, '2026-10-01', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->journalEntry($this->company, '2026-10-15', [['6000', '200', '0'], ['1010', '0', '200']], 'bank');
        $this->journalEntry($this->company, '2026-10-20', [['1200', '1000', '0'], ['2100', '0', '1000']], 'purchase');

        // November.
        $this->document($this->company, '2026-11-03', '1000.000', '50.000');
        $this->journalEntry($this->company, '2026-11-10', [['1010', '600', '0'], ['1100', '0', '600']], 'bank');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
        $this->journalEntry($this->company, '2026-11-14', [['2100', '115', '0'], ['1010', '0', '115']], 'bank');
        $this->journalEntry($this->company, '2026-11-16', [['1500', '400', '0'], ['1010', '0', '400']], 'bank');
        $this->journalEntry($this->company, '2026-11-18', [['1010', '2000', '0'], ['2500', '0', '2000']], 'bank');
        $this->journalEntry($this->company, '2026-11-20', [['5000', '350', '0'], ['1200', '0', '350']]);
        $this->journalEntry($this->company, '2026-11-22', [['1020', '100', '0'], ['1010', '0', '100']], 'bank');
        $this->journalEntry($this->company, '2026-11-28', [['6900', '25', '0'], ['1500', '0', '25']]);

        // Neither is part of any statement of November: one is a draft, the other is December's.
        $this->journalEntry($this->company, '2026-11-25', [['6000', '7777', '0'], ['1010', '0', '7777']], 'bank', state: 'draft');
        $this->journalEntry($this->company, '2026-12-01', [['6000', '8888', '0'], ['1010', '0', '8888']], 'bank');
    }

    // ── What ties ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_trial_balance_adds_up_and_carries_each_account_in_and_out(): void
    {
        $statement = $this->draw(FinancialStatements::TRIAL_BALANCE);

        self::assertAmounts($statement, $this->accountKey('1010', 'asset_cash'), ['opening' => '8800', 'debit' => '2600', 'credit' => '615', 'closing' => '10785']);
        self::assertAmounts($statement, $this->accountKey('2100', 'liability_payable'), ['opening' => '-1000', 'debit' => '115', 'credit' => '315', 'closing' => '-1200']);
        self::assertAmounts($statement, 'total', ['opening' => '0', 'debit' => '4955', 'credit' => '4955', 'closing' => '0']);
        self::assertNull($statement->line('difference'), 'books that balance were reported as out of balance');
        self::assertSame('KWD', $statement->currency);
    }

    #[Test]
    public function books_that_do_not_balance_say_by_how_much_on_every_statement(): void
    {
        DB::table('accounting_entry_lines')->where('account_code', '6900')->update(['debit' => '30', 'balance' => '30']);

        $trial = $this->draw(FinancialStatements::TRIAL_BALANCE);
        self::assertAmounts($trial, 'difference', ['debit' => '5', 'closing' => '5']);
        self::assertNotSame('', (string) $trial->line('difference')?->noteAr);

        // Not a plug: the two sides stay as they are and the gap stands between them.
        $sheet = $this->draw(FinancialStatements::BALANCE_SHEET);
        self::assertAmounts($sheet, 'difference', ['amount' => '5']);
        self::assertAmounts($sheet, 'total:assets', ['amount' => '12375']);
        self::assertAmounts($sheet, 'total:liabilities_and_equity', ['amount' => '12370']);
    }

    #[Test]
    public function a_balance_sheet_balances_and_puts_undistributed_profit_in_equity(): void
    {
        $statement = $this->draw(FinancialStatements::BALANCE_SHEET);

        self::assertAmounts($statement, 'total:assets', ['amount' => '12375']);
        self::assertAmounts($statement, 'total:liabilities', ['amount' => '3250']);
        self::assertAmounts($statement, 'result_before', ['amount' => '-200']);
        self::assertAmounts($statement, 'result_of_period', ['amount' => '325']);
        self::assertAmounts($statement, 'total:equity', ['amount' => '9125']);
        self::assertAmounts($statement, 'total:liabilities_and_equity', ['amount' => '12375']);
        self::assertNull($statement->line('difference'));
        self::assertNull($statement->line('unclassified'));
    }

    #[Test]
    public function an_account_odoo_does_not_classify_is_listed_with_the_reason_and_not_guessed_at(): void
    {
        DB::table('accounting_entry_lines')->where('account_code', '1200')->update(['account_type' => null, 'internal_group' => null]);

        $statement = $this->draw(FinancialStatements::BALANCE_SHEET);
        $line = $statement->line($this->accountKey('1200', ''));

        self::assertNotNull($line, 'the account left the statement');
        self::assertSame('650', (string) $line->amount('amount')?->strippedOfTrailingZeros());
        self::assertStringContainsString('no type', (string) $line->note);
        self::assertStringContainsString('نوع', (string) $line->noteAr);
        self::assertAmounts($statement, 'total:assets', ['amount' => '11725']);
        self::assertAmounts($statement, 'total:unclassified', ['amount' => '650']);
        self::assertNull($statement->line('difference'), 'an account with no type is not an entry that does not balance');
    }

    #[Test]
    public function profit_and_loss_ends_on_the_figure_the_finance_screen_gives(): void
    {
        $statement = $this->draw(FinancialStatements::PROFIT_AND_LOSS);

        self::assertAmounts($statement, 'revenue', ['amount' => '1000']);
        self::assertAmounts($statement, 'cost_of_sales', ['amount' => '350']);
        self::assertAmounts($statement, 'gross_profit', ['amount' => '650']);
        self::assertAmounts($statement, 'operating_expenses', ['amount' => '325', 'prior' => '200']);
        self::assertAmounts($statement, 'net_profit', ['amount' => '325']);

        $context = MetricContext::from(
            $this->contextFor(auth()->user(), [$this->company->id]), DateRange::of(...self::NOVEMBER), 'KWD',
        );
        self::assertSame(
            (string) app(FinanceMetrics::class)->netProfit($context)->money()?->amount,
            (string) $statement->amount('net_profit'),
        );
    }

    #[Test]
    public function a_total_that_cannot_be_stated_is_empty_with_its_reason_and_never_zero(): void
    {
        // October sold nothing and posted no cost of sales, so it has no gross profit. It spent 200 on
        // expenses, and that is its result, the one its balance sheet carries.
        $statement = $this->draw(FinancialStatements::PROFIT_AND_LOSS, ['2026-10-01', '2026-10-31']);
        $gross = $statement->line('gross_profit');

        self::assertNull($gross?->amount('amount'));
        self::assertNotSame('', (string) $gross?->note);
        self::assertNotSame('', (string) $gross?->noteAr);
        self::assertTrue($statement->line('net_profit')?->amount('amount')?->isEqualTo('-200'));

        // And beside November, where the figure of the month before is the one that is missing.
        $beside = $this->draw(FinancialStatements::PROFIT_AND_LOSS)->line('gross_profit');
        self::assertNotNull($beside?->amount('amount'));
        self::assertNull($beside?->amount('prior'));
        self::assertStringContainsString('Period before', (string) $beside?->note);

        // Which days it is compared with is said about the whole. It is neither a heading nor a
        // line that ought to have had a figure.
        $rows = collect($this->draw(FinancialStatements::PROFIT_AND_LOSS)->rows())->keyBy(static fn (array $row): string => mb_substr($row['id'], mb_strrpos($row['id'], ':') + 1));
        self::assertSame(['memo', null], [$rows['compared_with']['level'], $rows['compared_with']['currency']]);
        self::assertSame(['total', 'KWD'], [$rows['net_profit']['level'], $rows['net_profit']['currency']]);
    }

    #[Test]
    public function whole_months_are_compared_with_whole_months(): void
    {
        $before = static fn (string $from, string $to): array => [
            ProfitAndLoss::comparable(DateRange::of($from, $to))->startDate(),
            ProfitAndLoss::comparable(DateRange::of($from, $to))->endDate(),
        ];

        self::assertSame(['2026-10-01', '2026-10-31'], $before('2026-11-01', '2026-11-30'));
        self::assertSame(['2026-04-01', '2026-06-30'], $before('2026-07-01', '2026-09-30'));
        self::assertSame(['2025-01-01', '2025-12-31'], $before('2026-01-01', '2026-12-31'));
        self::assertSame(['2026-11-01', '2026-11-09'], $before('2026-11-10', '2026-11-18'));
    }

    #[Test]
    public function cash_starts_and_ends_on_what_the_ledger_holds(): void
    {
        $statement = $this->draw(FinancialStatements::CASH_FLOW);

        self::assertAmounts($statement, 'opening', ['amount' => '8800']);
        self::assertAmounts($statement, 'total:operating', ['amount' => '485']);
        self::assertAmounts($statement, 'total:investing', ['amount' => '-400']);
        self::assertAmounts($statement, 'total:financing', ['amount' => '2000']);
        self::assertAmounts($statement, 'net', ['amount' => '2085']);
        self::assertAmounts($statement, 'closing', ['amount' => '10885']);
        self::assertNull($statement->line('unexplained'), 'moving money to the cash box was read as a movement');
        self::assertStringContainsString('not a bank statement', (string) $statement->line('closing')?->note);
    }

    /**
     * What happened, and not what is expected to. Money somebody owes is the forecast's business.
     */
    #[Test]
    public function the_cash_statement_takes_nothing_from_the_forecast(): void
    {
        $this->app->bind(CashFlowEngine::class, static fn () => throw new LogicException('The forecast was asked.'));
        $before = $this->draw(FinancialStatements::CASH_FLOW)->rows();

        $this->document($this->company, '2026-11-29', '50000.000');

        self::assertSame($before, $this->draw(FinancialStatements::CASH_FLOW)->rows());
    }

    #[Test]
    public function the_general_ledger_carries_its_balance_across_pages_and_from_before_the_period(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->company->id]));

        $first = $this->ledgerPage(['account' => '1010', 'per_page' => 2, 'page' => 1]);
        $second = $this->ledgerPage(['account' => '1010', 'per_page' => 2, 'page' => 2]);

        self::assertSame(5, $first->json('meta.total'));
        self::assertSame(['9400.000', '9285.000'], array_column($first->json('data.rows'), 'balance'));
        self::assertSame(['8885.000', '10885.000'], array_column($second->json('data.rows'), 'balance'));

        // One journal of an account: its lines, still with the account's own balance.
        $receivables = $this->ledgerPage(['account' => '1100', 'journal' => 'bank']);
        self::assertSame(['450.000'], array_column($receivables->json('data.rows'), 'balance'));

        // A line that came from a document names it, so it can be opened.
        $sale = $this->ledgerPage(['account' => '1100', 'journal' => 'sale']);
        self::assertSame('ledger-lines', $sale->json('meta.drilldown'));
        self::assertSame(
            ['type' => 'invoice', 'id' => Invoice::query()->where('move_type', 'out_invoice')->value('id')],
            $sale->json('data.rows.0.source'),
        );
    }

    // ── What is not said ──────────────────────────────────────────────────────────────

    #[Test]
    public function two_companies_are_two_statements_and_nothing_adds_them(): void
    {
        $this->openBook($this->other);
        $this->journalEntry($this->other, '2026-11-04', [['1010', '70', '0'], ['3000', '0', '70']], 'bank');

        Sanctum::actingAs($this->userWithEverything([$this->company->id, $this->other->id]));
        $rows = collect($this->getJson($this->acrossCompanies('/api/v1/reports/trial_balance?range=custom&start=2026-11-01&end=2026-11-30&per_page=200'))
            ->assertOk()->json('data.rows'));

        $totals = $rows->where('line', 'Total')->values();
        self::assertSame(['KWD', 'AED'], $totals->pluck('currency')->all());
        self::assertSame(['4955.000', '70.00'], $totals->pluck('debit')->all());

        // And a reader of one company is told nothing of the other.
        Sanctum::actingAs($this->userWithEverything([$this->other->id]));
        $own = collect($this->getJson('/api/v1/reports/trial_balance?range=custom&start=2026-11-01&end=2026-11-30&per_page=200')->assertOk()->json('data.rows'));
        self::assertSame(['AED'], $own->pluck('currency')->filter()->unique()->values()->all());
    }

    #[Test]
    public function books_read_back_to_a_date_do_not_give_a_balance_they_cannot_know(): void
    {
        $this->booksRead($this->company, '2026-12-09 22:00:00', heldFrom: '2026-10-10');

        foreach ([FinancialStatements::TRIAL_BALANCE, FinancialStatements::BALANCE_SHEET, FinancialStatements::CASH_FLOW] as $kind) {
            $statement = $this->draw($kind);
            self::assertFalse($statement->isDrawn(), $kind);
            self::assertSame([], $statement->lines, $kind);
            self::assertStringContainsString('10 October 2026', (string) $statement->withheldBecause['en'], $kind);
            self::assertStringContainsString('10 أكتوبر 2026', (string) $statement->withheldBecause['ar'], $kind);
        }

        // What happened in November is all there, so what it earned can be said; October's is not.
        $november = $this->draw(FinancialStatements::PROFIT_AND_LOSS);
        self::assertTrue($november->isDrawn());
        self::assertAmounts($november, 'net_profit', ['amount' => '325']);
        self::assertNull($november->amount('operating_expenses', 'prior'));
        self::assertStringContainsString('10 October 2026', (string) $november->line('compared_with')?->note);

        self::assertFalse($this->draw(FinancialStatements::PROFIT_AND_LOSS, ['2026-10-01', '2026-10-31'])->isDrawn());

        Sanctum::actingAs(auth()->user());
        self::assertSame([null], $this->ledgerPage(['account' => '1020'])->json('data.rows.*.balance'));
    }

    #[Test]
    public function books_never_read_are_not_books_with_nothing_in_them(): void
    {
        // Another Odoo account, connected and not read yet.
        $never = $this->draw(FinancialStatements::TRIAL_BALANCE, company: $this->seedTwoConnections()[4]);

        self::assertFalse($never->isDrawn());
        self::assertStringContainsString('never been read', (string) $never->withheldBecause['en']);
        self::assertNull($never->rows()[0]['closing']);
    }

    #[Test]
    #[DataProvider('segments')]
    public function a_statement_that_shows_every_account_needs_every_part_of_the_ledger(string $missing): void
    {
        $all = [
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
            // And what the accounts of tax, stock and the owners cost, which each rest on a permission of their own.
            Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, ...Permissions::overJournals(),
        ];
        $url = '/api/v1/reports/%s?range=custom&start=2026-11-01&end=2026-11-30';

        Sanctum::actingAs($this->userWith($all, [$this->company->id]));
        $this->getJson(sprintf($url, 'trial_balance'))->assertOk();

        Sanctum::actingAs($this->userWith(array_values(array_diff($all, [$missing])), [$this->company->id]));

        foreach (['trial_balance', 'general_ledger', 'balance_sheet', 'cash_flow_statement'] as $report) {
            $this->getJson(sprintf($url, $report))->assertNotFound();
            $this->postJson('/api/v1/exports', ['report' => $report, 'format' => 'csv'])->assertForbidden();
        }

        $resultOnly = in_array($missing, [Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES], true);
        $answer = $this->getJson(sprintf($url, 'profit_and_loss'));
        $resultOnly ? $answer->assertOk() : $answer->assertNotFound();
    }

    /** @return array<string, array{0: string}> */
    public static function segments(): array
    {
        return [
            'expenses' => [Permissions::FINANCE_VIEW_EXPENSES],
            'payroll' => [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES],
            'income' => [Permissions::FINANCE_VIEW_PROFIT],
            'receivables' => [Permissions::FINANCE_VIEW_RECEIVABLES],
            'payables' => [Permissions::FINANCE_VIEW_PAYABLES],
            'bank' => [Permissions::FINANCE_VIEW_BANK_BALANCES],
        ];
    }

    #[Test]
    public function every_statement_names_what_class_of_document_it_is(): void
    {
        foreach ([...FinancialStatements::ALL, 'general_ledger'] as $id) {
            self::assertSame(ArtifactClass::ACCOUNTING_STATEMENT, ReportCatalogue::get($id)->artifactClass, $id);
        }

        self::assertSame(ArtifactClass::MANAGEMENT_REPORT, ReportCatalogue::get('receivables_ageing')->artifactClass);
    }

    #[Test]
    public function every_row_of_a_statement_has_a_name_of_its_own(): void
    {
        foreach (FinancialStatements::ALL as $kind) {
            $ids = array_column($this->draw($kind)->rows(), 'id');
            self::assertSame($ids, array_values(array_unique($ids)), $kind);
        }
    }

    // ── Bank and cash, journal by journal ─────────────────────────────────────────────

    #[Test]
    public function each_bank_journal_states_the_ledgers_balance_and_the_banks_statement_stands_apart_from_it(): void
    {
        // The receipt settled 600 of the invoice in December, so on the last day of November it
        // had been matched to nothing.
        $this->draw(FinancialStatements::CASH_FLOW);
        $receipt = AccountingEntryLine::query()->where('account_code', '1100')->where('credit', '>', 0)->firstOrFail();
        $invoice = AccountingEntryLine::query()->where('account_code', '1100')->where('debit', '>', 0)->firstOrFail();
        AccountingReconciliation::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 1, 'company_id' => $this->company->id,
            'debit_move_line_odoo_id' => $invoice->odoo_id, 'credit_move_line_odoo_id' => $receipt->odoo_id,
            'amount' => '600', 'max_date' => '2026-12-02', 'synced_at' => now(),
        ]);

        $view = app(LiquidityJournals::class)->of($this->company, ...self::NOVEMBER);
        $bank = collect($view['journals'])->firstWhere('type', 'bank');

        self::assertSame('ok', $view['state']);
        self::assertStringContainsString('not bank statement balances', $view['what_this_is']['en']);
        self::assertSame('10885.000', $bank['recorded_balance']->decimal());
        // 600 received and 115 paid, neither matched to its document by then.
        self::assertSame('-485.000', $bank['not_matched_yet']->decimal());
        // Nobody read a statement from Odoo here, which is said once and in words, and never as a nought.
        self::assertSame(['unavailable', []], [$view['statements']['state'], $view['statements']['rows']]);
        self::assertStringContainsString('كشوف', $view['statements']['reason_ar']);

        $december = app(LiquidityJournals::class)->of($this->company, '2026-12-01', '2026-12-31');
        self::assertSame('115.000', collect($december['journals'])->firstWhere('type', 'bank')['not_matched_yet']->decimal());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @param  array{0: string, 1: string}  $span */
    private function draw(string $kind, array $span = self::NOVEMBER, ?Company $company = null): Statement
    {
        $company ??= $this->company;
        $reader = auth()->user();

        if (! $reader instanceof User) {
            $reader = $this->userWithEverything([$this->company->id, $company->id]);
            $this->actingAs($reader);
        }

        $this->contextFor($reader, [$company->id]);

        return app(FinancialStatements::class)->of($kind, $company, ...$span);
    }

    private function accountKey(string $code, string $type): string
    {
        return 'account:'.$this->accountOdooId($this->company, $code).':'.$type;
    }

    /** @param  array<string, mixed>  $options */
    private function ledgerPage(array $options): TestResponse
    {
        return $this->getJson('/api/v1/reports/general_ledger?'.http_build_query([
            'range' => 'custom', 'start' => self::NOVEMBER[0], 'end' => self::NOVEMBER[1], ...$options,
        ]))->assertOk();
    }

    /** @param  array<string, string>  $expected  by column */
    private static function assertAmounts(Statement $statement, string $key, array $expected): void
    {
        self::assertNull($statement->withheldBecause, (string) ($statement->withheldBecause['en'] ?? ''));
        self::assertNotNull($statement->line($key), "the statement has no line '{$key}'");

        foreach ($expected as $column => $amount) {
            $stated = $statement->amount($key, $column);
            self::assertNotNull($stated, "{$key} states no {$column}");
            self::assertTrue(BigDecimal::of($amount)->isEqualTo($stated), "{$key} {$column}: expected {$amount}, stated {$stated}");
        }
    }
}

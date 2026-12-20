<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §18's operating expenses, and the thing about them that was actually missing.
 *
 * The figure was never missing. `KpiDefinitions::operating_expenses` has been on the finance
 * response since V2, computed by `FinanceMetrics::operatingExpenses()` from posted journal lines
 * on expense accounts with cost of revenue excluded. An earlier draft of
 * `docs/v3/SERVICE_AND_COMMERCE.md` called it "the largest buildable gap left in §18", which was
 * wrong, and the error is worth naming because it is the error this whole audit existed to avoid:
 * building a second version of something the application already does.
 *
 * What the dashboard cannot do is cut the figure. The ledger engine groups by nothing, so an owner
 * could see that 3,950 dinars went out and never see that 2,500 of it was salaries. This source
 * exists for that and for nothing else, which is why its arithmetic is a plain sum: every decision
 * in it is copied, clause for clause, from the query the dashboard already runs.
 *
 * That copying is the risk, so the first test here is the one the registry's own comment names as
 * the condition of its exemption from `MetricBasisLabelTest`: both engines, same lines, same
 * answer. The rest pin the decisions the copy had to make.
 *
 * June 2026, First Company, everything in dinars so nothing is converted:
 *
 *   6100 Rent          1,200.000 debit
 *   6200 Utilities       300.000 debit, 50.000 credit (a rebate)   =   250.000
 *   6300 Salaries      2,500.000 debit
 *                                                                  ───────────
 *   Operating expenses                                                3,950.000   over 4 postings
 *
 * And, present in the books and deliberately outside the figure:
 *
 *   5000 Cost of goods sold   4,000.000   an expense account, already subtracted as cost of sales
 *   4000 Product sales       10,000.000   income, not an expense at all
 *   6100 Rent                   900.000   a draft entry, posted to nobody
 *   6100 Rent                   700.000   dated 30 May, outside the period
 *   6100 Rent                 5,000.000   Second Company's rent
 */
final class ExpenseBreakdownQueryTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = '3950.000';

    private int $connectionId;

    private int $companyId;

    private int $secondCompanyId;

    private AccountingAccount $rent;

    private AccountingAccount $utilities;

    private AccountingAccount $salaries;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;

        $this->rent = $this->account(7100, '6100', 'Rent', 'expense');
        $this->utilities = $this->account(7200, '6200', 'Utilities', 'expense');
        $this->salaries = $this->account(7300, '6300', 'Salaries', 'expense');
        $cogs = $this->account(7000, '5000', 'Cost of goods sold', 'expense_direct_cost');
        $sales = $this->account(6000, '4000', 'Product sales', 'income');

        $this->entry(9001, '2026-06-05', $this->rent, debit: '1200.000');
        $this->entry(9002, '2026-06-10', $this->utilities, debit: '300.000');
        $this->entry(9003, '2026-06-10', $this->utilities, credit: '50.000');
        $this->entry(9004, '2026-06-15', $this->salaries, debit: '2500.000');

        $this->entry(9005, '2026-06-20', $cogs, debit: '4000.000');
        $this->entry(9006, '2026-06-25', $sales, credit: '10000.000');
        $this->entry(9007, '2026-06-28', $this->rent, debit: '900.000', state: 'draft');
        $this->entry(9008, '2026-05-30', $this->rent, debit: '700.000');

        $secondRent = $this->account(7101, '6100', 'Rent', 'expense', $this->secondCompanyId);
        $this->entry(9009, '2026-06-18', $secondRent, debit: '5000.000', companyId: $this->secondCompanyId);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The condition of the shared label ──────────────────────────────────────────────

    /**
     * The test `MetricRegistry`'s own comment names, and `MetricBasisLabelTest` defers to.
     *
     * Two engines publishing one money id under one label is normally a defect here: an owner
     * reading two numbers under one word has nothing to go on. The exemption granted to
     * `operating_expenses` rests entirely on this assertion, because the honest answer to a figure
     * that genuinely is the same figure is not a second wording but a test that it stays the same.
     */
    #[Test]
    public function both_engines_answer_the_same_total_for_the_same_lines(): void
    {
        $books = app(FinanceMetrics::class)->operatingExpenses($this->context());
        $explorer = $this->ask(['operating_expenses'])->totals['operating_expenses'];

        self::assertTrue($books->isAvailable(), 'the dashboard figure');
        self::assertTrue($explorer->isAvailable(), 'the explorer figure');

        self::assertSame(self::TOTAL, $books->money()?->toResponseString());
        self::assertSame(
            $books->money()?->toResponseString(),
            $explorer->money()?->toResponseString(),
            'the dashboard and the explorer disagree about operating expenses',
        );
    }

    /** The agreement is not a coincidence of one month: it holds when the books change under it. */
    #[Test]
    public function the_two_engines_stay_together_when_a_posting_is_added(): void
    {
        $this->entry(9100, '2026-06-22', $this->salaries, debit: '175.500');

        $books = app(FinanceMetrics::class)->operatingExpenses($this->context());

        self::assertSame('4125.500', $books->money()?->toResponseString());
        self::assertSame(
            $books->money()?->toResponseString(),
            $this->ask(['operating_expenses'])->totals['operating_expenses']->money()?->toResponseString(),
        );
    }

    // ── The figure ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_total_and_the_number_of_postings_are_the_ones_worked_out_by_hand(): void
    {
        $result = $this->ask(['operating_expenses', 'expense_entry_count']);

        self::assertSame(self::TOTAL, $result->totals['operating_expenses']->money()?->toResponseString());
        self::assertSame('4', $this->plain($result->totals['expense_entry_count']));
    }

    /**
     * The whole point of the source, in one assertion.
     *
     * The dashboard says 3,950. This says what it went on, and the rows add up to the figure
     * beside them — which is the requirement a breakdown lives or dies by.
     */
    #[Test]
    public function the_expenses_read_by_account(): void
    {
        $result = $this->ask(['operating_expenses'], ['account']);

        // Sorted by code here, not as the engine returned them: it orders rows by the figure, so
        // salaries come first on screen, which is right and is not what this test is about.
        self::assertSame([
            '6100 Rent' => '1200.000',
            '6200 Utilities' => '250.000',
            '6300 Salaries' => '2500.000',
        ], $this->byAccount($result, sorted: true));

        $sum = BigDecimal::zero();

        foreach ($result->rows as $row) {
            $sum = $sum->plus($row->metrics['operating_expenses']->money()?->toResponseString() ?? '0');
        }

        self::assertSame(self::TOTAL, $sum->toScale(3)->__toString(), 'the breakdown does not add up to the total');
    }

    /** A credit on an expense account is a rebate, and it comes off rather than adding on. */
    #[Test]
    public function a_credit_note_against_an_expense_reduces_it(): void
    {
        $rows = $this->byAccount($this->ask(['operating_expenses'], ['account']));

        self::assertSame('250.000', $rows['6200 Utilities'], '300 debited, 50 credited back');
    }

    // ── What the source leaves out, and why ────────────────────────────────────────────

    /**
     * Cost of goods sold is an expense account by Odoo's own classification, and it is not an
     * operating expense: net profit on the dashboard is revenue less cost of sales less operating
     * expenses, so counting it here would subtract the same 4,000 twice.
     */
    #[Test]
    public function cost_of_revenue_is_absent_entirely_rather_than_present_at_nought(): void
    {
        $rows = $this->byAccount($this->ask(['operating_expenses'], ['account']));

        self::assertArrayNotHasKey('5000 Cost of goods sold', $rows);
        self::assertCount(3, $rows, 'a row reading nought would be true and useless');
    }

    #[Test]
    public function income_is_not_in_this_source_at_all(): void
    {
        $rows = $this->byAccount($this->ask(['operating_expenses'], ['account']));

        self::assertArrayNotHasKey('4000 Product sales', $rows);
    }

    /** A draft move has charged nobody anything. */
    #[Test]
    public function a_draft_entry_is_not_an_expense(): void
    {
        self::assertSame('1200.000', $this->byAccount($this->ask(['operating_expenses'], ['account']))['6100 Rent']);

        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', 9007)
            ->update(['move_state' => 'posted']);

        self::assertSame(
            '2100.000',
            $this->byAccount($this->ask(['operating_expenses'], ['account']))['6100 Rent'],
            'posting the draft brings its 900 in',
        );
    }

    #[Test]
    public function the_figure_is_measured_on_the_accounting_date(): void
    {
        self::assertSame('accounting_date', FactSource::dateBasis(FactSource::OPERATING_EXPENSE_LINES));

        // 30 May is outside June and inside the month before it.
        $may = $this->ask(['operating_expenses'], [], DateRange::of('2026-05-01', '2026-05-31'));

        self::assertSame('700.000', $may->totals['operating_expenses']->money()?->toResponseString());
    }

    #[Test]
    public function a_removed_line_is_not_an_expense(): void
    {
        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', 9004)
            ->update(['removed_at' => now()]);

        self::assertSame(
            '1450.000',
            $this->ask(['operating_expenses'])->totals['operating_expenses']->money()?->toResponseString(),
            'the salaries posting left the mirror',
        );
    }

    // ── Isolation ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function another_companys_rent_is_not_in_the_figure(): void
    {
        self::assertSame(self::TOTAL, $this->ask(['operating_expenses'])->totals['operating_expenses']->money()?->toResponseString());

        $rows = $this->byAccount($this->ask(['operating_expenses'], ['account']));
        self::assertSame('1200.000', $rows['6100 Rent'], "Second Company's 5,000 is not in this reader's rent");
    }

    /**
     * Two companies keep two charts of accounts, and the dimension is keyed so they stay apart.
     *
     * Both companies here have an account coded 6100 and both call it Rent. Keying the dimension
     * on the code would have added two unrelated accounts into one row — fine where a group shares
     * one chart, silently wrong where it does not. The key is the mirror's own row id, so the two
     * stay two.
     */
    #[Test]
    public function one_account_code_in_two_companies_is_two_rows(): void
    {
        $third = Company::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 3,
            'name' => 'Third Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 3,
        ]);

        $theirRent = $this->account(7102, '6100', 'Rent', 'expense', $third->id);
        $this->entry(9200, '2026-06-12', $theirRent, debit: '400.000', companyId: $third->id);

        $both = $this->userWithEverything([$this->companyId, $third->id]);
        $this->actingAs($both);
        $this->user = $both;

        $result = $this->ask(['operating_expenses'], ['account'], companyIds: [$this->companyId, $third->id]);

        $keys = array_map(static fn ($row) => (int) $row->keys['account'], $result->rows);

        self::assertContains($this->rent->id, $keys);
        self::assertContains($theirRent->id, $keys);
        self::assertSame('4350.000', $result->totals['operating_expenses']->money()?->toResponseString());
    }

    /** Where the mirror never reached the account itself, the line's own code still names it. */
    #[Test]
    public function an_account_the_mirror_has_not_reached_is_named_by_its_code(): void
    {
        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', 9001)
            ->update(['accounting_account_id' => null]);

        $rows = $this->byAccount($this->ask(['operating_expenses'], ['account']));

        self::assertArrayNotHasKey('6100 Rent', $rows);
        self::assertSame('1200.000', $rows['6100'], 'the denormalised code is coarser than a name and still true');
    }

    // ── Permissions ────────────────────────────────────────────────────────────────────

    /**
     * The permission existed before this figure did. Its own catalogue entry reads "Operating
     * expense totals and breakdown", and until now there was no breakdown and nothing in
     * `MetricRegistry` read it at all.
     */
    #[Test]
    public function a_reader_without_the_expenses_permission_is_not_offered_the_figure(): void
    {
        $reader = $this->userWith([Permissions::FINANCE_VIEW, Permissions::SALES_VIEW], [$this->companyId]);

        $offered = array_keys(MetricRegistry::permitted($reader));

        self::assertContains('invoiced_revenue', $offered, 'a finance reader still sees finance');
        self::assertNotContains('operating_expenses', $offered);
        self::assertNotContains('expense_entry_count', $offered);

        $this->expectException(InvalidAnalyticsQuery::class);

        AnalyticsQuery::fromArray(
            ['metrics' => ['operating_expenses'], 'dimensions' => [], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING],
            $reader,
            DateRange::of('2026-06-01', '2026-06-30'),
        );
    }

    #[Test]
    public function a_reader_holding_the_expenses_permission_is_offered_it(): void
    {
        $reader = $this->userWith([Permissions::FINANCE_VIEW_EXPENSES], [$this->companyId]);

        self::assertContains('operating_expenses', array_keys(MetricRegistry::permitted($reader)));
    }

    // ── The registry ───────────────────────────────────────────────────────────────────

    /**
     * An account is a ledger thing, so the dimension is offered on the ledger's two sources and
     * nowhere else.
     *
     * It was one source when this test was written. V3 §37 added `income_lines` beside it — the same
     * expression over the same column, because the revenue breakdown asks the same question of the
     * other side of the books — and an order line or a payment has no account to be grouped by.
     */
    #[Test]
    public function the_account_dimension_is_offered_on_the_two_ledger_sources_and_no_other(): void
    {
        $ledger = [FactSource::OPERATING_EXPENSE_LINES, FactSource::INCOME_LINES];

        foreach (FactSource::all() as $source) {
            $offered = in_array('account', DimensionRegistry::forSource($source), true);

            self::assertSame(
                in_array($source, $ledger, true),
                $offered,
                "the account dimension on {$source}",
            );
        }
    }

    /** Debit and credit are in the company's own currency, not the one a bill arrived in. */
    #[Test]
    public function the_figure_is_read_in_the_companys_own_currency(): void
    {
        self::assertSame('f.company_currency_code', FactSource::currencyColumn(FactSource::OPERATING_EXPENSE_LINES));

        AccountingEntryLine::query()->withoutGlobalScopes()->update(['currency_code' => 'AED']);

        self::assertSame(
            self::TOTAL,
            $this->ask(['operating_expenses'])->totals['operating_expenses']->money()?->toResponseString(),
            'a bill raised in dirhams is still posted to the books in dinars',
        );
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     * @param  list<int>|null  $companyIds
     */
    private function ask(array $metrics, array $dimensions = [], ?DateRange $range = null, ?array $companyIds = null): QueryResult
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run($query, $this->context($range, $companyIds));
    }

    /** @param  list<int>|null  $companyIds */
    private function context(?DateRange $range = null, ?array $companyIds = null): MetricContext
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, $companyIds ?? [$this->companyId]),
            $range,
            'KWD',
        );
    }

    /** @return array<string, string> label => figure, so a row's own wording is asserted too. */
    private function byAccount(QueryResult $result, bool $sorted = false): array
    {
        $rows = [];

        foreach ($result->rows as $row) {
            $rows[(string) $row->labels['account']] = $row->metrics['operating_expenses']->money()?->toResponseString() ?? 'unavailable';
        }

        if ($sorted) {
            ksort($rows);
        }

        return $rows;
    }

    private function plain(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.' ('.($metric->reason ?? '').').');

        return (string) $metric->value;
    }

    private function account(int $odooId, string $code, string $name, string $type, ?int $companyId = null): AccountingAccount
    {
        return AccountingAccount::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'internal_group' => str_starts_with($type, 'income') ? 'income' : 'expense',
            'reconcile' => false,
            'deprecated' => false,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }

    private function entry(
        int $odooId,
        string $date,
        AccountingAccount $account,
        string $debit = '0',
        string $credit = '0',
        string $state = 'posted',
        ?int $companyId = null,
    ): void {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId,
            'move_odoo_id' => $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => $state,
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => $account->internal_group,
            'journal_type' => 'general',
            'date' => $date,
            'name' => $account->name,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }
}

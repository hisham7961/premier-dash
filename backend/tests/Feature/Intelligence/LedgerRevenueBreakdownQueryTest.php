<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\RevenueCategory;
use App\Domain\Business\RevenueClassification;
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
 * V3 §37's revenue categories, and the figure they are measured against.
 *
 * The income twin of {@see ExpenseBreakdownQueryTest}, and it exists for the same reason read one
 * milestone later. `KpiDefinitions::ledger_revenue` has been on the finance response since V2,
 * computed by `FinanceMetrics::ledgerRevenue()` as credits less debits on posted income lines — the
 * figure that ties to the trial balance. What the dashboard cannot do is cut it: the ledger engine
 * groups by nothing, so an owner could see that 32,000 dinars came in and never see what it came in
 * from.
 *
 * §37 is what turned that into a gap rather than a shortcoming. It asks for budgets by revenue
 * category; a budget is a plan beside a measured actual; and with no source over income lines there
 * was nothing to measure, so the scope shipped declared and refused by name. This source and
 * `revenue_account_categories` are what removed the refusal.
 *
 * The first test here is the condition of the registry's exemption from `MetricBasisLabelTest`:
 * both engines, same lines, same answer. The rest pin the decisions the copy had to make.
 *
 * June 2026, First Company, everything in dinars so nothing is converted:
 *
 *   4000 Product sales      20,000.000 credit, 500.000 debit (a credit note)  =  19,500.000
 *   4100 Service revenue     8,000.000 credit
 *   4200 Delivery charges    1,500.000 credit                                    unclassified
 *   4900 Interest earned     3,000.000 credit                     income_other, discoverable
 *                                                                              ───────────
 *   Revenue in the ledger                                                        32,000.000   over 5 postings
 *
 * And, present in the books and deliberately outside the figure:
 *
 *   6100 Rent                1,200.000   an expense, not revenue at all
 *   4000 Product sales       4,000.000   a draft entry, earned from nobody
 *   4000 Product sales         900.000   dated 30 May, outside the period
 *   4000 Product sales      25,000.000   Second Company's revenue
 */
final class LedgerRevenueBreakdownQueryTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = '32000.000';

    private int $connectionId;

    private int $companyId;

    private int $secondCompanyId;

    private AccountingAccount $productSales;

    private AccountingAccount $serviceRevenue;

    private AccountingAccount $delivery;

    private AccountingAccount $interest;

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

        $this->productSales = $this->account(6000, '4000', 'Product sales', 'income');
        $this->serviceRevenue = $this->account(6100, '4100', 'Service revenue', 'income');
        $this->delivery = $this->account(6200, '4200', 'Delivery charges', 'income');
        $this->interest = $this->account(6900, '4900', 'Interest earned', 'income_other');
        $rent = $this->account(7100, '6100', 'Rent', 'expense');

        $this->classify($this->productSales, RevenueCategory::PRODUCT_SALES);
        $this->classify($this->serviceRevenue, RevenueCategory::SERVICE_REVENUE);
        // 4200 is deliberately left unclassified, and 4900 is left for `discover()` to find.

        $this->entry(8001, '2026-06-05', $this->productSales, credit: '20000.000');
        $this->entry(8002, '2026-06-08', $this->productSales, debit: '500.000');
        $this->entry(8003, '2026-06-12', $this->serviceRevenue, credit: '8000.000');
        $this->entry(8004, '2026-06-15', $this->delivery, credit: '1500.000');
        $this->entry(8005, '2026-06-20', $this->interest, credit: '3000.000');

        $this->entry(8006, '2026-06-25', $rent, debit: '1200.000');
        $this->entry(8007, '2026-06-28', $this->productSales, credit: '4000.000', state: 'draft');
        $this->entry(8008, '2026-05-30', $this->productSales, credit: '900.000');

        $theirSales = $this->account(6001, '4000', 'Product sales', 'income', $this->secondCompanyId);
        $this->entry(8009, '2026-06-18', $theirSales, credit: '25000.000', companyId: $this->secondCompanyId);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The condition of the shared label ──────────────────────────────────────────────

    /**
     * The test `MetricRegistry`'s own comment names, and `MetricBasisLabelTest` defers to.
     *
     * Two engines publishing one money id under one label is normally a defect: an owner reading
     * two numbers under one word has nothing to go on. The exemption granted to `ledger_revenue`
     * rests entirely on this assertion, because the honest answer to a figure that genuinely is the
     * same figure is not a second wording but a test that it stays the same.
     */
    #[Test]
    public function both_engines_answer_the_same_total_for_the_same_lines(): void
    {
        $books = app(FinanceMetrics::class)->ledgerRevenue($this->context());
        $explorer = $this->ask(['ledger_revenue'])->totals['ledger_revenue'];

        self::assertTrue($books->isAvailable(), 'the dashboard figure');
        self::assertTrue($explorer->isAvailable(), 'the explorer figure');

        self::assertSame(self::TOTAL, $books->money()?->toResponseString());
        self::assertSame(
            $books->money()?->toResponseString(),
            $explorer->money()?->toResponseString(),
            'the dashboard and the explorer disagree about revenue in the ledger',
        );
    }

    /** The agreement is not a coincidence of one month: it holds when the books change under it. */
    #[Test]
    public function the_two_engines_stay_together_when_a_posting_is_added(): void
    {
        $this->entry(8100, '2026-06-22', $this->serviceRevenue, credit: '250.750');

        $books = app(FinanceMetrics::class)->ledgerRevenue($this->context());

        self::assertSame('32250.750', $books->money()?->toResponseString());
        self::assertSame(
            $books->money()?->toResponseString(),
            $this->ask(['ledger_revenue'])->totals['ledger_revenue']->money()?->toResponseString(),
        );
    }

    // ── The breakdown ──────────────────────────────────────────────────────────────────

    /**
     * The whole point of the source, in one assertion.
     *
     * The dashboard says 32,000. This says where it came from, and the rows add up to the figure
     * beside them — the requirement a breakdown lives or dies by.
     */
    #[Test]
    public function the_revenue_reads_by_category_and_adds_up_to_the_total(): void
    {
        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        // Three rows, not four: 4900 Interest earned is `income_other` and nobody has run
        // `discover()` yet, so its 3,000 sits with the delivery charges under `other`. That is the
        // honest answer - unclassified is unclassified, whatever Odoo could have told us - and
        // `other_income_is_discovered_from_odoos_own_account_type` is where it moves.
        self::assertSame([
            RevenueCategory::OTHER => '4500.000',
            RevenueCategory::PRODUCT_SALES => '19500.000',
            RevenueCategory::SERVICE_REVENUE => '8000.000',
        ], $rows, 'the three rows, sorted by key rather than as the engine ordered them');

        self::assertSame(self::TOTAL, $this->sum($rows), 'the breakdown does not add up to the total');
    }

    /**
     * An income account nobody has classified is `other`, not absent.
     *
     * The same `coalesce` the expense dimension uses, and for the same reason: leaving the row out
     * would make the breakdown silently short of the total beside it, and this screen exists partly
     * to find the accounts nobody has classified.
     */
    #[Test]
    public function an_unclassified_income_account_is_reported_as_unclassified_rather_than_dropped(): void
    {
        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        self::assertSame(
            '4500.000',
            $rows[RevenueCategory::OTHER],
            '4200 Delivery charges and 4900 Interest earned, neither classified by anybody yet',
        );
    }

    /** Classifying the account moves the money, and nothing else about the figure changes. */
    #[Test]
    public function classifying_an_account_moves_its_revenue_without_changing_the_total(): void
    {
        RevenueClassification::assign(
            Company::query()->findOrFail($this->companyId),
            $this->delivery,
            RevenueCategory::SHIPPING_AND_HANDLING,
        );

        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        self::assertSame('1500.000', $rows[RevenueCategory::SHIPPING_AND_HANDLING]);
        self::assertSame('3000.000', $rows[RevenueCategory::OTHER], 'only the interest is left unclassified');
        self::assertSame(self::TOTAL, $this->sum($rows), 'a classification is not an amount');
    }

    /** Odoo types other income itself, so that one category needs no administrator. */
    #[Test]
    public function other_income_is_discovered_from_odoos_own_account_type(): void
    {
        $result = RevenueClassification::discover(Company::query()->findOrFail($this->companyId));

        self::assertSame(1, $result['added'], 'only 4900 Interest earned carries `income_other`');

        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        self::assertSame('3000.000', $rows[RevenueCategory::OTHER_INCOME]);
    }

    #[Test]
    public function the_revenue_reads_by_account(): void
    {
        $rows = $this->by('account', $this->ask(['ledger_revenue'], ['account']), sorted: true);

        self::assertSame([
            '4000 Product sales' => '19500.000',
            '4100 Service revenue' => '8000.000',
            '4200 Delivery charges' => '1500.000',
            '4900 Interest earned' => '3000.000',
        ], $rows);
    }

    /** A credit note against revenue is a reduction, and it comes off rather than adding on. */
    #[Test]
    public function a_credit_note_against_revenue_reduces_it(): void
    {
        $rows = $this->by('account', $this->ask(['ledger_revenue'], ['account']));

        self::assertSame('19500.000', $rows['4000 Product sales'], '20,000 credited, 500 debited back');
    }

    // ── What the source leaves out, and why ────────────────────────────────────────────

    #[Test]
    public function expenses_are_not_in_this_source_at_all(): void
    {
        $rows = $this->by('account', $this->ask(['ledger_revenue'], ['account']));

        self::assertArrayNotHasKey('6100 Rent', $rows);
        self::assertCount(4, $rows, 'a row reading nought would be true and useless');
    }

    /**
     * Other income is a category here and not an exclusion, which is a deliberate difference from
     * the expense source's treatment of cost of revenue.
     *
     * Cost of revenue is taken off elsewhere in the dashboard's own profit arithmetic, so leaving it
     * in the expense figure would subtract it twice. Nothing subtracts other income anywhere, so
     * excluding it here would put this source 3,000 dinars below the figure it is meant to equal —
     * for no reason an owner could discover.
     */
    #[Test]
    public function other_income_is_inside_the_figure_and_named_rather_than_excluded_from_it(): void
    {
        self::assertSame(self::TOTAL, $this->ask(['ledger_revenue'])->totals['ledger_revenue']->money()?->toResponseString());

        RevenueClassification::discover(Company::query()->findOrFail($this->companyId));

        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        self::assertSame('3000.000', $rows[RevenueCategory::OTHER_INCOME], 'available as a row, not imposed as an absence');
        self::assertSame(self::TOTAL, $this->sum($rows), 'and still inside the total');
    }

    /** A draft move has earned nobody anything. */
    #[Test]
    public function a_draft_entry_is_not_revenue(): void
    {
        self::assertSame('19500.000', $this->by('account', $this->ask(['ledger_revenue'], ['account']))['4000 Product sales']);

        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', 8007)
            ->update(['move_state' => 'posted']);

        self::assertSame(
            '23500.000',
            $this->by('account', $this->ask(['ledger_revenue'], ['account']))['4000 Product sales'],
            'posting the draft brings its 4,000 in',
        );
    }

    #[Test]
    public function the_figure_is_measured_on_the_accounting_date(): void
    {
        self::assertSame('accounting_date', FactSource::dateBasis(FactSource::INCOME_LINES));

        // 30 May is outside June and inside the month before it.
        $may = $this->ask(['ledger_revenue'], [], DateRange::of('2026-05-01', '2026-05-31'));

        self::assertSame('900.000', $may->totals['ledger_revenue']->money()?->toResponseString());
    }

    #[Test]
    public function a_removed_line_is_not_revenue(): void
    {
        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', 8003)
            ->update(['removed_at' => now()]);

        self::assertSame(
            '24000.000',
            $this->ask(['ledger_revenue'])->totals['ledger_revenue']->money()?->toResponseString(),
            'the service revenue posting left the mirror',
        );
    }

    // ── Isolation ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function another_companys_revenue_is_not_in_the_figure(): void
    {
        self::assertSame(self::TOTAL, $this->ask(['ledger_revenue'])->totals['ledger_revenue']->money()?->toResponseString());

        $rows = $this->by('account', $this->ask(['ledger_revenue'], ['account']));
        self::assertSame('19500.000', $rows['4000 Product sales'], "Second Company's 25,000 is not in this reader's revenue");
    }

    /**
     * Two companies keep two charts, and the classification is keyed so one cannot answer for the
     * other.
     *
     * Both companies here code product sales 4000 and both call it that. Second Company's account
     * is classified as commission — a thing its owner may well have decided — and First Company's
     * revenue must not move because of it.
     */
    #[Test]
    public function one_companys_classification_does_not_reach_anothers_identical_account(): void
    {
        $theirs = AccountingAccount::query()->withoutGlobalScopes()
            ->where('company_id', $this->secondCompanyId)
            ->where('code', '4000')
            ->firstOrFail();

        RevenueClassification::assign(
            Company::query()->findOrFail($this->secondCompanyId),
            $theirs,
            RevenueCategory::COMMISSION,
        );

        $rows = $this->by('revenue_category', $this->ask(['ledger_revenue'], ['revenue_category']));

        self::assertArrayNotHasKey(RevenueCategory::COMMISSION, $rows);
        self::assertSame('19500.000', $rows[RevenueCategory::PRODUCT_SALES]);
    }

    /** An account belonging to another company cannot be classified as this one's. */
    #[Test]
    public function classifying_another_companys_account_is_refused(): void
    {
        $theirs = AccountingAccount::query()->withoutGlobalScopes()
            ->where('company_id', $this->secondCompanyId)
            ->where('code', '4000')
            ->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('That account belongs to another company.');

        RevenueClassification::assign(
            Company::query()->findOrFail($this->companyId),
            $theirs,
            RevenueCategory::PRODUCT_SALES,
        );
    }

    // ── Permissions ────────────────────────────────────────────────────────────────────

    /**
     * Revenue in the ledger is a `finance.view` figure, which is what the dashboard's own entry has
     * always been behind. No revenue category is a disclosure boundary of its own — §27 names
     * payroll and nothing on the income side — so there is nothing narrower to check here, and
     * saying so is better than implying the opposite by silence.
     */
    #[Test]
    public function the_figure_is_offered_to_a_finance_reader_and_withheld_from_everyone_else(): void
    {
        $finance = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);
        self::assertContains('ledger_revenue', array_keys(MetricRegistry::permitted($finance)));

        $salesOnly = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);
        self::assertNotContains('ledger_revenue', array_keys(MetricRegistry::permitted($salesOnly)));

        $this->expectException(InvalidAnalyticsQuery::class);

        AnalyticsQuery::fromArray(
            ['metrics' => ['ledger_revenue'], 'dimensions' => [], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING],
            $salesOnly,
            DateRange::of('2026-06-01', '2026-06-30'),
        );
    }

    // ── The registry ───────────────────────────────────────────────────────────────────

    #[Test]
    public function the_revenue_category_dimension_is_offered_on_this_source_and_no_other(): void
    {
        foreach (FactSource::all() as $source) {
            self::assertSame(
                $source === FactSource::INCOME_LINES,
                in_array('revenue_category', DimensionRegistry::forSource($source), true),
                "the revenue category dimension on {$source}",
            );
        }
    }

    /** Credit and debit are in the company's own currency, not the one an invoice was raised in. */
    #[Test]
    public function the_figure_is_read_in_the_companys_own_currency(): void
    {
        self::assertSame('f.company_currency_code', FactSource::currencyColumn(FactSource::INCOME_LINES));

        AccountingEntryLine::query()->withoutGlobalScopes()->update(['currency_code' => 'AED']);

        self::assertSame(
            self::TOTAL,
            $this->ask(['ledger_revenue'])->totals['ledger_revenue']->money()?->toResponseString(),
            'an invoice raised in dirhams is still posted to the books in dinars',
        );
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = [], ?DateRange $range = null): QueryResult
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run($query, $this->context($range));
    }

    private function context(?DateRange $range = null): MetricContext
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            $range,
            'KWD',
        );
    }

    /** @return array<string, string> */
    private function by(string $dimension, QueryResult $result, bool $sorted = false): array
    {
        $rows = [];

        foreach ($result->rows as $row) {
            $key = $dimension === 'account' ? (string) $row->labels[$dimension] : (string) $row->keys[$dimension];
            $rows[$key] = $row->metrics['ledger_revenue']->money()?->toResponseString() ?? 'unavailable';
        }

        if ($sorted || $dimension === 'revenue_category') {
            ksort($rows);
        }

        return $rows;
    }

    /** @param  array<string, string>  $rows */
    private function sum(array $rows): string
    {
        $sum = BigDecimal::zero();

        foreach ($rows as $figure) {
            $sum = $sum->plus($figure);
        }

        return $sum->toScale(3)->__toString();
    }

    private function classify(AccountingAccount $account, string $category): void
    {
        RevenueClassification::assign(
            Company::query()->findOrFail((int) $account->company_id),
            $account,
            $category,
        );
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
            'move_name' => 'INV/'.$odooId,
            'move_type' => 'out_invoice',
            'move_state' => $state,
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => $account->internal_group,
            'journal_type' => 'sale',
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

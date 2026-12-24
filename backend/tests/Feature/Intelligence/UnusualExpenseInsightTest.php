<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Insights\Detectors\UnusualExpense;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\AccountingAccount;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * Which period of spending an owner is shown, and which periods are not findings at all.
 *
 * Posting helpers come from {@see BuildsABudgetLedger} — its accounts and its posted journal lines,
 * not its nine-month fixture, because the two questions need different shapes of history. Every
 * figure is in dinars so nothing is converted.
 *
 * Three failures are pinned here and each of them puts a wrong card in front of the owner.
 *
 * The first is the month the range cuts in half. A seventeen-day June sitting in a series of whole
 * months is seventeen days, not a cheap June, and left in the series it is both the finding and the
 * reason the other months' baseline moved. Two tests here run the same ledger over two ranges that
 * differ by thirteen days and get opposite answers, which is the whole of the argument.
 *
 * The second is depreciation. Operating expenses including the depreciation charge make a detector
 * that reports the month the accountant posted the annual schedule — a true sentence about an
 * accounting entry and not about a business. The figure read here has it taken out, and a fixture
 * that posts one proves the detector is reading that figure and not its neighbour.
 *
 * The third is the trough, which is the careful one. A period whose costs came in far under the
 * usual is as likely to be a period whose bills are not all entered as a period that was cheap, and
 * the detector may say which it is in neither direction: §39 forbids inventing a cause. So it is
 * reported, it is notable rather than urgent, and its action is to go and look at the books.
 */
final class UnusualExpenseInsightTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private Company $alpha;

    private AccountingAccount $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;
        $this->alpha = $first;

        $this->rent = $this->budgetAccount(7100, '6100', 'Rent', 'expense');
    }

    // ------------------------------------------------------- the cost spike

    #[Test]
    public function a_month_whose_costs_jumped_is_the_card_the_owner_is_shown(): void
    {
        // Eighteen whole months at 4,000.000, except October 2025 at 20,000.000.
        $this->monthlyCosts(['2025-10' => '20000.000']);

        $insights = $this->detect('2025-01-01', '2026-06-30');

        self::assertCount(1, $insights);
        $insight = $insights[0];

        // Seventeen identical months make the median deviation zero, so the spread is measured
        // as a mean of the deviations instead — 16,000.000 ÷ 18 — and the score is
        // 0.7979 × 16,000 ÷ 888.888889. The other seventeen months sit exactly on the median,
        // and a gap of nothing is below the materiality floor of 1% of it.
        self::assertSame('2025-10', $insight->figures['bucket']);
        self::assertSame('20,000.000 KWD', $insight->figures['observed']);
        self::assertSame('4,000.000 KWD', $insight->figures['expected']);
        self::assertSame(Anomaly::HIGH, $insight->figures['direction']);
        self::assertSame(1, $insight->figures['found']);
        self::assertSame(Insight::URGENT, $insight->severity);
        self::assertSame(Insight::UP, $insight->direction);
        self::assertSame('2025-10-01 00:00:00', $insight->subject);
        self::assertStringContainsString(
            'Unusually high operating costs in 2025-10',
            $insight->title['en'],
        );
        // Money a person reads, not a 6-dp decimal, and separated: this is a card, not a payload.
        self::assertStringContainsString('20,000.000 KWD', $insight->body['en']);
        // The spike's action sends the reader to the lines, and says out loud that unusual is
        // not the same as wrong — a licence renewal is both unusual and correct.
        self::assertStringContainsString('ledger lines', $insight->action['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $insight->action['ar']);
    }

    #[Test]
    public function the_card_says_what_the_figure_cannot_tell_the_reader(): void
    {
        $this->monthlyCosts(['2025-10' => '20000.000']);

        $insight = $this->detect('2025-01-01', '2026-06-30')[0];

        // §39 asks for the data quality limitations on the finding itself. The two that matter
        // most here are both about the accounting date: this is what was booked in the period,
        // and a bill entered next week can still land inside a period already scanned.
        $said = implode(' ', array_column($insight->limitations, 'en'));
        self::assertStringContainsString('accounting date', $said);
        self::assertStringContainsString('entered after the fact', $said);
        self::assertStringContainsString('Depreciation is excluded', $said);
        self::assertStringContainsString('has not classified', $said);

        foreach ($insight->limitations as $limitation) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $limitation['ar']);
        }

        // And the report the card links to is one the platform can actually open.
        self::assertTrue(ReportCatalogue::has($insight->report['id']));
    }

    // -------------------------------------------- the month the range halves

    #[Test]
    public function a_month_the_range_cuts_short_is_left_out_rather_than_read_as_a_cheap_one(): void
    {
        // Seventeen whole months at 4,000.000 and a June that is only half over, so only
        // 500.000 of it has been posted. Read as a whole month it is the cheapest June in the
        // ledger by a factor of eight; read as what it is, it is seventeen days.
        $this->monthlyCosts(['2026-06' => '500.000']);

        self::assertSame([], $this->detect('2025-01-01', '2026-06-15'));
    }

    #[Test]
    public function the_same_month_is_a_finding_once_the_range_covers_all_of_it(): void
    {
        // The other half of the same question, and the reason the guard above is a trim and not
        // a silence. Identical ledger, thirteen more days of range: June is now a whole month
        // in which 500.000 was spent against a usual 4,000.000, and that is a real finding —
        // either a cheap month or a month whose bills nobody entered, and the card says so
        // rather than choosing between them.
        $this->monthlyCosts(['2026-06' => '500.000']);

        $insights = $this->detect('2025-01-01', '2026-06-30');

        self::assertCount(1, $insights);
        $insight = $insights[0];

        self::assertSame('2026-06', $insight->figures['bucket']);
        self::assertSame('500.000 KWD', $insight->figures['observed']);
        self::assertSame('4,000.000 KWD', $insight->figures['expected']);
        self::assertSame(Anomaly::LOW, $insight->figures['direction']);
        // Notable, not urgent: money that was not spent is not money that was spent, and the
        // first thing to do about it is to check the books rather than to act.
        self::assertSame(Insight::NOTABLE, $insight->severity);
        self::assertSame(Insight::DOWN, $insight->direction);
        self::assertStringContainsString('bills are all entered', $insight->action['en']);
        self::assertStringContainsString('not all entered yet', $insight->body['en']);
    }

    #[Test]
    public function the_method_says_the_part_period_was_left_out(): void
    {
        $this->monthlyCosts(['2025-10' => '20000.000']);

        $method = $this->detect('2025-01-01', '2026-06-30')[0]->method;

        // A reader deciding whether to believe the baseline is entitled to know what was in it.
        self::assertStringContainsString('covers only in part is left out', $method['en']);
        self::assertStringContainsString('accounting date', $method['en']);
        self::assertStringContainsString('excluding depreciation', $method['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $method['ar']);
    }

    // ------------------------------------------------------- depreciation

    #[Test]
    public function expenses_of_a_kind_not_known_are_named_beside_the_costs_and_are_not_among_them(): void
    {
        $this->monthlyCosts(['2025-10' => '20000.000']);
        $this->expense(95001, '2025-11-10', $this->budgetAccount(7101, '6900', 'Sundries', 'expense'), '500.000');
        DB::table('accounting_entry_lines')->where('odoo_id', 95001)->update(['account_type' => null]);

        $insights = $this->detect('2025-01-01', '2026-06-30');

        self::assertCount(1, $insights);
        self::assertSame('4,000.000 KWD', $insights[0]->figures['expected']);
        self::assertStringContainsString('Another 500.000 KWD of expenses in these dates is of a kind nobody has said', (string) json_encode($insights[0], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_depreciation_charge_is_not_what_makes_a_period_unusual(): void
    {
        // Eighteen flat months of rent, and one annual depreciation schedule posted in October
        // at four times a month's rent. Operating expenses including depreciation would make
        // October the finding; this detector reads the figure with the charge taken out, so
        // October is an ordinary month and there is nothing to report.
        $this->monthlyCosts();

        $depreciation = $this->budgetAccount(7900, '6900', 'Depreciation', 'expense_depreciation');
        $this->expense(99001, '2025-10-10', $depreciation, '16000.000');

        self::assertSame([], $this->detect('2025-01-01', '2026-06-30'));
    }

    // ------------------------------------------------- not enough, and whose

    #[Test]
    public function too_few_months_with_costs_posted_is_said_rather_than_reported_as_nothing(): void
    {
        // Seven months of spending under a floor of eight. "Nothing unusual happened" would be
        // a claim about a series that was never examined, so the detector says which it is.
        foreach (range(1, 7) as $month) {
            $this->expense(98000 + $month, sprintf('2025-%02d-10', $month), $this->rent, '4000.000');
        }

        $found = $this->detector('2025-01-01', '2026-06-30');

        self::assertInstanceOf(Unavailable::class, $found);
        self::assertSame(Unavailable::TOO_LITTLE_HISTORY, $found->reason);
        // The noun is the detector's, not the scan's: eight *months with costs posted*, which is
        // a different count from eight months in the range.
        self::assertStringContainsString('costs posted', $found->said['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $found->said['ar']);
        self::assertSame(8, $found->needs);
    }

    #[Test]
    public function another_companys_spending_is_not_in_this_companys_series(): void
    {
        // First Company's months are flat, so nothing of its own is unusual. Second Company has
        // one enormous October. A series that leaked across the boundary would report it, and
        // would report it as First Company's.
        $this->monthlyCosts();

        $theirs = $this->budgetAccount(7102, '6100', 'Rent', 'expense', $this->secondCompanyId);
        $this->expense(97001, '2025-10-10', $theirs, '90000.000', $this->secondCompanyId);

        self::assertSame([], $this->detect('2025-01-01', '2026-06-30'));
    }

    #[Test]
    public function the_detector_is_behind_the_expense_permission(): void
    {
        // The gate itself is `InsightEngine`'s, and this is the declaration it reads. Named here
        // because the figure is the one §27 calls a sensitive financial metric: a reader allowed
        // to see sales is not thereby allowed to see what the business pays its staff.
        self::assertSame(Permissions::FINANCE_VIEW_EXPENSES, app(UnusualExpense::class)->permission());
        self::assertSame('unusual_expense', app(UnusualExpense::class)->key());
    }

    // -------------------------------------------------------------- fixtures

    /**
     * Eighteen whole months of rent at 4,000.000, with any month named here overridden.
     *
     * January 2025 to June 2026, which is 546 days — over the 370 that make `granularity()`
     * choose months rather than weeks, and eighteen buckets against a floor of eight.
     *
     * @param  array<string, string>  $overrides  'YYYY-MM' => the month's posting
     */
    private function monthlyCosts(array $overrides = []): void
    {
        $odooId = 90000;

        foreach (['2025', '2026'] as $year) {
            foreach (range(1, 12) as $month) {
                $key = sprintf('%s-%02d', $year, $month);

                if ($key > '2026-06') {
                    break;
                }

                $this->expense($odooId++, $key.'-10', $this->rent, $overrides[$key] ?? '4000.000');
            }
        }
    }

    /** @return list<Insight> */
    private function detect(string $start, string $end): array
    {
        $found = $this->detector($start, $end);

        self::assertIsArray($found, 'The detector reported unavailable: '.json_encode($found));

        return $found;
    }

    private function detector(string $start, string $end): array|Unavailable
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->alpha->id]),
            DateRange::of($start, $end),
            'KWD',
        );

        return app(UnusualExpense::class)->detect($context, $user);
    }
}

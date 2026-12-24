<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BudgetDetector;
use App\Models\Budget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * What the year of a budget comes to, and how sure what is left of it is.
 *
 * Operating expenses of the fixture are 40,900 up to 17 September, the 260th day of 365.
 */
final class BudgetYearTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();
        $this->user = $this->userWithEverything([$this->companyId, $this->secondCompanyId]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function the_year_of_a_budget_is_the_same_whichever_month_is_looked_at(): void
    {
        foreach (range(1, 12) as $month) {
            $this->budget($month);
        }

        $whole = $this->group('2026-01-01', '2026-12-31');
        $month = $this->group('2026-09-01', '2026-09-30');

        self::assertCount(12, $whole['periods']);
        self::assertCount(1, $month['periods'], 'the range goes on choosing which periods are listed');
        self::assertSame($whole['year'], $month['year']);

        // 12 x 5,000. 40,900 / 60,000 = 68.17 %. 40,900 x 365 / 260 = 57,417.308, which is 2,582.692 below.
        self::assertSame(
            [12, '60000.000', '68.17', '19100.000', '57417.308', '-2582.692'],
            [
                $month['year']['periods_budgeted'], $month['year']['budget']['value'], $month['year']['consumption_percent']['value'],
                $month['year']['remaining']['value'], $month['year']['forecast']['value'], $month['year']['forecast_variance']['value'],
            ],
        );
    }

    #[Test]
    public function the_year_of_one_budget_takes_in_no_other_companys_and_no_other_years(): void
    {
        $this->budget(8);
        $this->budget(9);
        $this->budget(9, companyId: $this->secondCompanyId);
        $this->budget(9, year: 2025);

        $year = $this->group('2026-09-01', '2026-09-30')['year'];

        self::assertSame([2, '10000.000'], [$year['periods_budgeted'], $year['budget']['value']]);
    }

    #[Test]
    public function what_is_left_of_a_budget_is_no_surer_than_what_was_spent(): void
    {
        $this->budget(9);
        $this->septemberRentIsOfUnknownKind();

        $group = $this->group('2026-09-01', '2026-09-30');
        $states = static fn (array $figures, string ...$keys): array => array_map(static fn (string $key): string => $figures[$key]['state'], $keys);

        // The 1,000 of a kind not known stand beside what was used of the budget, and make it an estimate.
        self::assertSame('3900.000', $group['periods'][0]['actual']['value']);
        self::assertSame(array_fill(0, 5, 'estimated'), $states($group['periods'][0], 'actual', 'variance', 'variance_percent', 'remaining', 'consumption_percent'));
        self::assertSame(array_fill(0, 5, 'estimated'), $states($group['year'], 'actual_to_date', 'remaining', 'consumption_percent', 'forecast', 'forecast_variance'));
        self::assertSame('ok', $group['periods'][0]['budget']['state'], 'the plan is a record of this platform');
        self::assertStringContainsString('what kind of expense', $group['periods'][0]['remaining']['basis']);
    }

    #[Test]
    public function the_report_prints_an_estimated_variance_with_what_it_rests_on(): void
    {
        $this->budget(9);
        $this->septemberRentIsOfUnknownKind();

        $row = $this->getJson("/api/v1/reports/budget_variance?range=custom&start=2026-09-01&end=2026-09-30&companies[]={$this->companyId}")
            ->assertOk()->json('data.rows.0');

        // 3,900 of 5,000 are known to be running costs, and 1,000 more were spent on something.
        self::assertSame(['3900.000', '-1100.000'], [$row['actual'], $row['variance']], json_encode($row));
        self::assertStringContainsString('what kind of expense', (string) $row['reservation']);
        self::assertStringContainsString('ما نوع المصروف', (string) $row['reservation_ar']);
    }

    #[Test]
    public function an_alert_on_an_estimate_says_that_it_is_one(): void
    {
        $this->budget(9, amount: '3900.000');
        $detect = fn (): Candidate => [...(new BudgetDetector(app(BudgetProgress::class)))->detect(new DetectionWindow(
            CarbonImmutable::parse('2026-09-17 08:50', 'UTC'),
            CarbonImmutable::parse('2026-09-17 09:00', 'UTC'),
            isFirstRun: false,
        ))][0];

        self::assertStringNotContainsString('estimate', (string) $detect()->body);

        $this->septemberRentIsOfUnknownKind();

        self::assertStringContainsString('What was spent is an estimate.', (string) $detect()->body);
        self::assertStringContainsString('وما أُنفق تقدير.', (string) $detect()->bodyAr);
    }

    /** @return array<string, mixed> */
    private function group(string $from, string $to): array
    {
        return $this->getJson("/api/v1/budgets?range=custom&start={$from}&end={$to}&companies[]={$this->companyId}")->assertOk()->json('data.0');
    }

    private function septemberRentIsOfUnknownKind(): void
    {
        DB::table('accounting_entry_lines')->where('account_code', '6100')->where('date', '2026-09-10')->update(['account_type' => null]);
    }

    private function budget(int $month, int $year = 2026, ?int $companyId = null, string $amount = '5000.000'): void
    {
        $start = CarbonImmutable::create($year, $month, 1);
        $companyId ??= $this->companyId;

        Budget::query()->create([
            'company_id' => $companyId, 'measure' => 'operating_expenses', 'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $companyId, 'member_label' => 'First company', 'period_type' => 'month',
            'period_start' => $start->toDateString(), 'period_end' => $start->endOfMonth()->toDateString(),
            'amount' => $amount, 'currency_code' => 'KWD', 'alert_at_percent' => 100,
        ]);
    }
}

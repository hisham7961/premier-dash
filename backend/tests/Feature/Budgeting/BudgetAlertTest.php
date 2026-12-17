<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Access\Permissions;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BudgetDetector;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Budget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * V3 §37's *"overspending alerts"*, and what they refuse to say.
 *
 * The detector runs outside any request, so it has to resolve each reader's own scope itself. These
 * tests therefore run with no authenticated user at all: a detector that leaned on a scope somebody
 * else was supposed to open would quietly find nothing here, and a detector that dropped the scope
 * altogether would hand one owner another company's plan.
 *
 * The fixture is {@see BuildsABudgetLedger}, frozen on 17 September 2026. September's marketing
 * spend of 900 against a 1,000 budget is 90% consumed with 17 of 30 days gone, which is the state
 * the alert exists for.
 */
final class BudgetAlertTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private BudgetDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();

        $this->detector = new BudgetDetector(app(BudgetProgress::class));
    }

    #[Test]
    public function a_budget_past_its_warning_share_raises_one_alert_naming_the_figure_and_the_days_left(): void
    {
        $this->watcher();
        $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '1000.000', alertAt: 80);

        $candidates = $this->detect();

        self::assertCount(1, $candidates);

        $alert = $candidates[0];

        self::assertSame(NotificationTypes::BUDGET_OVERSPENT, $alert->type);
        self::assertSame('info', $alert->severity);
        self::assertSame('Budget nearly spent', $alert->title);
        self::assertStringContainsString('90% of the operating expenses budget', (string) $alert->body);
        self::assertStringContainsString('with 13 of 30 days of the period left', (string) $alert->body);
        self::assertStringContainsString('90%', (string) $alert->bodyAr);
        self::assertSame('/budgets', $alert->deepLink);

        // The data carried with it is enough to read the figure without opening the screen, and
        // says plainly that half of it is a plan.
        self::assertSame('90.00', $alert->data['consumption_percent']);
        self::assertSame('1000.000000', $alert->data['budget']);
        self::assertSame('900.000000', $alert->data['actual']);
        self::assertSame(80, $alert->data['alert_at_percent']);
        self::assertTrue($alert->data['the_budget_is_not_an_accounting_figure']);
    }

    #[Test]
    public function a_budget_that_is_spent_is_a_warning_and_says_so(): void
    {
        $this->watcher();
        $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '900.000');

        $alert = $this->detect()[0];

        self::assertSame('warning', $alert->severity);
        self::assertSame('Budget spent', $alert->title);
        self::assertStringContainsString('100% of the operating expenses budget', (string) $alert->body);
    }

    #[Test]
    public function a_budget_inside_its_own_tolerance_raises_nothing(): void
    {
        $this->watcher();

        // 900 of 1,000 is 90%, and this owner asked to be told at 95.
        $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '1000.000', alertAt: 95);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function a_revenue_budget_behind_its_plan_raises_nothing_here(): void
    {
        $this->watcher();

        // September invoiced 11,000 of a 40,000 budget. The screen calls that at risk; §37 asks
        // for overspending alerts and names no other, so nothing is announced.
        Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => 'invoiced_total',
            'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $this->companyId,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'amount' => '40000.000',
            'currency_code' => 'KWD',
            'alert_at_percent' => 100,
        ]);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function a_finished_month_is_never_announced_however_far_over_it_went(): void
    {
        $this->watcher();

        // July's marketing was 500 against a budget of 100 — five times over, and settled. An
        // alert about it in September is an archive entry, not news.
        Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::EXPENSE_CATEGORY,
            'member_key' => ExpenseCategory::SELLING_AND_MARKETING,
            'period_type' => 'month',
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-31',
            'amount' => '100.000',
            'currency_code' => 'KWD',
            'alert_at_percent' => 100,
        ]);

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function the_alert_goes_only_to_the_people_who_may_read_that_figure(): void
    {
        $watcher = $this->watcher();
        $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '900.000');

        // Everything a budget screen needs except the expense figures themselves.
        $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]);

        // And somebody with the figures but no business watching budgets.
        $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $candidates = $this->detect();

        self::assertCount(1, $candidates);
        self::assertSame((int) $watcher->id, $candidates[0]->onlyForUserId);
    }

    #[Test]
    public function a_payroll_budget_is_announced_only_to_a_reader_who_may_see_payroll(): void
    {
        $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        // September's salaries are 3,000 against a budget of 2,000: fifty per cent over.
        $this->budget(ExpenseCategory::PAYROLL, '2000.000');

        self::assertSame([], $this->detect(), 'the expense permission alone does not open the salaries');

        $payroll = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
        ], [$this->companyId]);

        $candidates = $this->detect();

        self::assertCount(1, $candidates);
        self::assertSame((int) $payroll->id, $candidates[0]->onlyForUserId);
        self::assertSame('150.00', $candidates[0]->data['consumption_percent']);
    }

    #[Test]
    public function a_reader_who_cannot_see_the_company_is_not_told_about_its_budget(): void
    {
        // The budget belongs to Second Company; this reader can see only the First.
        Budget::query()->create([
            'company_id' => $this->secondCompanyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $this->secondCompanyId,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'amount' => '1000.000',
            'currency_code' => 'KWD',
            'alert_at_percent' => 100,
        ]);

        $this->watcher([$this->companyId]);

        self::assertSame([], $this->detect());

        // The same budget, to somebody who can see that company: 8,000 of rent against 1,000.
        $this->watcher([$this->secondCompanyId]);

        $candidates = $this->detect();

        self::assertCount(1, $candidates);
        self::assertSame($this->secondCompanyId, $candidates[0]->companyId);
    }

    #[Test]
    public function a_deactivated_account_is_not_told_anything(): void
    {
        $watcher = $this->watcher();
        $watcher->forceFill(['is_active' => false])->save();

        $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '900.000');

        self::assertSame([], $this->detect());
    }

    #[Test]
    public function the_dedupe_key_distinguishes_a_warning_from_an_overrun(): void
    {
        $this->watcher();
        $budget = $this->budget(ExpenseCategory::SELLING_AND_MARKETING, '1000.000', alertAt: 80);

        $nearly = $this->detect()[0];

        // The same budget, now spent. A different key, so the second alert is not swallowed as a
        // repeat of the first — "nearly spent" and "spent" are two things worth saying.
        $budget->forceFill(['amount' => '800.000'])->save();

        $spent = $this->detect()[0];

        self::assertNotSame($nearly->dedupeKey, $spent->dedupeKey);
        self::assertStringContainsString('budget_at_risk:', $nearly->dedupeKey);
        self::assertStringContainsString('budget_over:', $spent->dedupeKey);
    }

    // ------------------------------------------------------------------------------ helpers

    /** @return list<Candidate> */
    private function detect(): array
    {
        return iterator_to_array(
            $this->detector->detect(new DetectionWindow(
                CarbonImmutable::parse('2026-09-17 08:50', 'UTC'),
                CarbonImmutable::parse('2026-09-17 09:00', 'UTC'),
                isFirstRun: false,
            )),
            false,
        );
    }

    /** @param list<int>|null $companies */
    private function watcher(?array $companies = null): User
    {
        return $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], $companies ?? [$this->companyId]);
    }

    private function budget(string $category, string $amount, int $alertAt = 100): Budget
    {
        return Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::EXPENSE_CATEGORY,
            'member_key' => $category,
            'member_label' => $category,
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'alert_at_percent' => $alertAt,
        ]);
    }
}

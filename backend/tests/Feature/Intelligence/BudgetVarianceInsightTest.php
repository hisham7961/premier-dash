<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Business\ExpenseCategory;
use App\Models\Budget;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * V3 §39's *"budget variance"*, on §37's own fixture.
 *
 * Nine months of one small company, frozen on 17 September 2026 - see {@see BuildsABudgetLedger}.
 * Marketing spends 500 a month from January to August and 900 in September; rent is 1,000 a month
 * and salaries 3,000; the company invoices 20,000 a month and 11,000 in September.
 *
 * What is checked here is not the arithmetic, which §37 proves in `BudgetProgressTest` against the
 * same figures. It is that this detector reports what that engine said - the same percentages, the
 * same refusals - and that it keeps quiet about everything an owner does not need to be stopped for.
 */
final class BudgetVarianceInsightTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    /** September, the month still running in this fixture. */
    private const URL = '/api/v1/insights?start=2026-09-01&end=2026-09-30';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();

        // So the freshness detector does not crowd the list with a finding of its own.
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => $this->companyId, 'step_key' => 'account.move'],
            ['model' => 'account.move', 'last_success_at' => now()->modify('-10 minutes')],
        );
    }

    private function budget(
        string $measure,
        string $scope,
        string $member,
        int $month,
        string $amount,
        int $alertAt = 100,
    ): Budget {
        $start = sprintf('2026-%02d-01', $month);

        return Budget::query()->create([
            'company_id' => $this->companyId,
            'measure' => $measure,
            'scope' => $scope,
            'member_key' => $member,
            'member_label' => $member,
            'period_type' => 'month',
            'period_start' => $start,
            'period_end' => CarbonImmutable::parse($start)->endOfMonth()->toDateString(),
            'amount' => $amount,
            'currency_code' => 'KWD',
            'alert_at_percent' => $alertAt,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function findings(?string $url = null): array
    {
        $data = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson($url ?? self::URL)
            ->assertOk()
            ->json('data');

        return array_values(array_filter(
            $data,
            static fn (array $row): bool => $row['kind'] === 'budget_variance',
        ));
    }

    // ------------------------------------------------------------------------------- silence

    #[Test]
    public function a_business_with_no_budgets_is_told_nothing_rather_than_asked_to_set_one(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson(self::URL)
            ->assertOk();

        $this->assertSame([], $this->findings());
        // Not an `unavailable` either: an owner who has set no budget has not failed a check, and
        // "not enough data" about a plan they chose not to make would be an invented requirement.
        $this->assertArrayNotHasKey('budget_variance', (array) $response->json('meta.unavailable'));
        $this->assertContains('budget_variance', $response->json('meta.ran'));
    }

    #[Test]
    public function a_budget_inside_its_plan_is_left_to_the_screen(): void
    {
        // 900 of marketing against 2,000 is 45% with 57% of the month gone: under its plan and
        // under its own alert share. The screen shows it; an insight list does not.
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '2000.000');

        $this->assertSame([], $this->findings());
    }

    // ------------------------------------------------------------------------------- overspend

    #[Test]
    public function a_spending_budget_that_has_been_passed_is_urgent_and_carries_its_arithmetic(): void
    {
        // 900 spent against a plan of 600: 150%.
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '600.000');

        $found = $this->findings();

        $this->assertCount(1, $found);
        $this->assertSame('urgent', $found[0]['severity']);
        $this->assertSame('up', $found[0]['direction']);
        $this->assertSame('150.0%', $found[0]['figures']['consumption_percent']);
        $this->assertSame('600.000 KWD', $found[0]['figures']['budget']);
        $this->assertSame('900.000 KWD', $found[0]['figures']['actual']);
        $this->assertSame('300.000 KWD', $found[0]['figures']['variance']);
        $this->assertSame('-300.000 KWD', $found[0]['figures']['remaining']);
        $this->assertStringContainsString('Spent 900.000 KWD of 600.000 KWD', $found[0]['body']);
        $this->assertSame('/budgets', $found[0]['where']['route'], 'it opens the page of the budgets');
    }

    #[Test]
    public function the_finding_is_filed_against_the_budget_period_and_not_the_window(): void
    {
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::RENT, 8, '800.000');

        // Asked over a fortnight that merely overlaps August. A monthly budget seen through a
        // fortnight is still a fact about the month, so that is the period the card carries - and
        // the period a dismissal is filed against.
        $found = $this->findings('/api/v1/insights?start=2026-08-10&end=2026-08-24');

        $this->assertCount(1, $found);
        $this->assertSame(['start' => '2026-08-01', 'end' => '2026-08-31'], $found[0]['period']);
        // The subject is what the budget is about, so one crossed budget's dismissal says nothing
        // about another's. Not the row's id: editing the budget would unfile the decision.
        $this->assertSame('operating_expenses/expense_category/rent', $found[0]['subject']);
    }

    #[Test]
    public function a_spending_budget_that_has_reached_its_own_warning_share_is_notable(): void
    {
        // 900 of 1,000 is 90%, and this owner asked to be warned at 80.
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '1000.000', alertAt: 80);

        $found = $this->findings();

        $this->assertCount(1, $found);
        $this->assertSame('notable', $found[0]['severity']);
        $this->assertSame('90.0%', $found[0]['figures']['consumption_percent']);
        // The pace limitation belongs to a finding about pace and not to one about a plan already
        // spent, so it is appended rather than written once for both.
        $this->assertStringContainsString('straight line', implode(' ', $found[0]['limitations']));
    }

    // -------------------------------------------------------------------------------- earning

    #[Test]
    public function a_revenue_budget_behind_its_pace_is_reported_as_achievement(): void
    {
        // 11,000 invoiced against 25,000 by the 17th of 30 days: an even pace wanted 14,166, so
        // this is 22% behind it - past the ten points §37 calls at risk.
        $this->budget('invoiced_total', BudgetScope::COMPANY, (string) $this->companyId, 9, '25000.000');

        $found = $this->findings();

        $this->assertCount(1, $found);
        $this->assertSame('notable', $found[0]['severity']);
        $this->assertSame('down', $found[0]['direction']);
        $this->assertSame('44.0%', $found[0]['figures']['achievement_percent']);
        $this->assertArrayNotHasKey('consumption_percent', $found[0]['figures']);
        $this->assertStringContainsString('Earned 11,000.000 KWD of 25,000.000 KWD', $found[0]['body']);
    }

    // ------------------------------------------------------------------------ shape and limits

    #[Test]
    public function the_card_carries_the_eight_things_section_39_asks_for(): void
    {
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '600.000');

        $found = $this->findings()[0];

        $this->assertSame([['id' => $this->companyId, 'name' => 'First Company']], $found['companies']);
        $this->assertSame([['id' => $this->connectionId, 'name' => 'Test']], $found['connections']);
        $this->assertSame(['start' => '2026-09-01', 'end' => '2026-09-30'], $found['period']);
        $this->assertNotEmpty($found['figures']);
        $this->assertNotNull($found['method']);
        $this->assertNotNull($found['action']);
        // A budget is local. There is no Odoo report of one, and linking a report that holds
        // something else would be worse than linking none.
        $this->assertNull($found['report']);
        $this->assertStringContainsString(
            'management plan',
            implode(' ', $found['limitations']),
        );
    }

    #[Test]
    public function at_most_five_crossed_budgets_are_published_worst_first(): void
    {
        // Eight finished months of marketing at 500 against a plan of 100 each: 500% every month.
        // One subject, eight crossed periods, and a card for each would be an archive.
        foreach (range(1, 8) as $month) {
            $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, $month, '100.000');
        }

        $found = $this->findings('/api/v1/insights?start=2026-01-01&end=2026-09-30');

        $this->assertCount(5, $found);
        // The count is of what was found and not of what was shown, so a screen can say so.
        $this->assertSame(8, $found[0]['figures']['budgets_found']);
        $this->assertStringContainsString('8 budget periods crossed', $found[0]['method']);
    }

    #[Test]
    public function a_budget_on_a_figure_this_reader_may_not_see_is_absent_rather_than_withheld(): void
    {
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '600.000');

        // Targets and the dashboard, and nothing that opens an expense figure. §37 narrows the
        // query by readable measure before it runs, so the budget is not there to be withheld -
        // a withheld row still says a budget exists, and what it is about.
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::TARGETS_VIEW,
        ], [$this->companyId]);

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertStringNotContainsString('budget_variance', json_encode($response->json('data')));
        $this->assertSame(
            'not_permitted',
            $response->json('meta.unavailable.budget_variance.reason'),
        );
    }

    #[Test]
    public function the_check_is_named_rather_than_run_for_a_reader_without_targets(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertContains('budget_variance', $response->json('meta.withheld'));
    }

    #[Test]
    public function another_companys_budget_is_not_read_for_this_one(): void
    {
        Budget::query()->create([
            'company_id' => $this->secondCompanyId,
            'measure' => 'operating_expenses',
            'scope' => BudgetScope::COMPANY,
            'member_key' => (string) $this->secondCompanyId,
            'member_label' => 'Second Company',
            'period_type' => 'month',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'amount' => '1.000',
            'currency_code' => 'KWD',
            'alert_at_percent' => 100,
        ]);

        // A plan of one dinar against a real cost, which would be 'over' many times — for a reader
        // of the other company. The scope is structural and the row is not read at all.
        $this->assertSame([], $this->findings());
    }

    #[Test]
    public function the_reply_is_in_the_readers_language(): void
    {
        $this->budget('operating_expenses', BudgetScope::EXPENSE_CATEGORY, ExpenseCategory::SELLING_AND_MARKETING, 9, '600.000');

        $found = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->withHeader('X-Locale', 'ar')
            ->getJson(self::URL)
            ->assertOk()
            ->json('data');

        $card = collect($found)->firstWhere('kind', 'budget_variance');

        $this->assertNotNull($card);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $card['title']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $card['body']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $card['action']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $card['limitations'][0]);
    }
}

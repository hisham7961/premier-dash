<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\CashFlow\LegalPayment;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Company;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * A budget for legal and compliance costs: a plan, what the books say was spent, and what is still owed.
 *
 * The same small company on 17 September 2026, with two bills of lawyers in its books.
 */
final class LegalCostBudgetTest extends TestCase
{
    use BuildsABudgetLedger, LinksALegalEntity, RefreshDatabase;

    private LegalEntity $entity;

    private User $owner;

    private AccountingAccount $lawyers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();

        $this->lawyers = $this->budgetAccount(7500, '6500', 'Lawyers', 'expense');
        $this->expense(91001, '2026-03-05', $this->lawyers, '300.000');
        $this->expense(91002, '2026-09-10', $this->lawyers, '150.000');

        $this->entity = $this->legalEntity(Company::query()->withoutGlobalScopes()->find($this->companyId));
        $this->owner = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->owner);
    }

    #[Test]
    public function what_was_spent_is_what_the_books_say_and_what_is_owed_stands_apart_from_it(): void
    {
        $this->classify($this->lawyers, ExpenseCategory::LEGAL_AND_COMPLIANCE);
        // On the legal register and not in the books: it is no part of what was spent.
        $this->cost('70.000', LegalCostVocabulary::INCURRED, '2026-09-01');
        $this->cost('40.000', LegalCostVocabulary::COMMITTED, '2026-11-01');
        $this->cost('5.000', LegalCostVocabulary::COMMITTED, '2026-12-31');
        $this->cost('900.000', LegalCostVocabulary::COMMITTED, '2027-01-15');
        $this->cost('60.000', LegalCostVocabulary::COMMITTED, '2026-08-01');

        $this->setBudget('1200.000')->assertCreated();
        $answer = $this->budget()->assertOk()->json('data');
        [$books] = $answer['books'];
        [$budget] = $books['budgets'];

        self::assertTrue($books['has_accounts']);
        self::assertSame(
            ['1200.000', '450.000', '37.50', '750.000'],
            array_column([$budget['year']['budget'], $books['spent'], $budget['year']['consumption_percent'], $budget['year']['remaining']], 'value'),
        );
        // One amount for the year, so a month with two bills in it is not a month gone over.
        self::assertSame([['on_track', '450.000']], array_map(static fn (array $period): array => [$period['status'], $period['actual']['value']], $budget['periods']));
        self::assertSame(['budget', '1200.000', 'KWD', 80], [$budget['set']['via'], $budget['set']['amount'], $budget['set']['currency'], $budget['set']['alert_at_percent']]);

        self::assertSame(['estimated', '45.000', 2], [$answer['expected']['amount']['state'], $answer['expected']['amount']['value'], $answer['expected']['count']]);
        self::assertSame([[LegalPayment::PAYMENT_NOT_RECORDED, 1]], self::leftOut($answer));

        // The year after holds what falls due in it, and nothing of this one.
        self::assertSame('900.000', $this->budget(2027)->assertOk()->json('data.expected.amount.value'));
        self::assertNull($this->budget(2025)->assertOk()->json('data.expected'));
    }

    #[Test]
    public function without_an_account_given_to_the_kind_what_was_spent_is_unknown_and_not_nought(): void
    {
        $this->setBudget('1200.000')->assertCreated();
        [$books] = $this->budget()->assertOk()->json('data.books');

        self::assertFalse($books['has_accounts']);
        self::assertSame([null, Unavailable::ACCOUNTS_NOT_CLASSIFIED], [$books['spent']['value'], $books['spent']['reason']]);
        self::assertSame('1200.000', $books['budgets'][0]['year']['budget']['value']);
        self::assertNull($books['budgets'][0]['year']['remaining']['value']);

        // And the page of all budgets says the same of it, month by month where it is planned by month.
        $this->postJson('/api/v1/budgets/plans', $this->about() + ['name' => 'By month', 'fiscal_year' => 2026, 'cadence' => 'monthly', 'amount' => '100.000'])->assertCreated();
        $listed = $this->getJson('/api/v1/budgets?range=custom&start=2026-09-01&end=2026-09-30&period_type=month&companies='.$this->companyId)->assertOk()->json('data.0');
        self::assertSame(
            [null, Unavailable::ACCOUNTS_NOT_CLASSIFIED, 'unknown', null],
            [$listed['periods'][0]['actual']['value'], $listed['periods'][0]['actual']['reason'], $listed['periods'][0]['status'], $listed['periods'][0]['favourable']],
        );
        self::assertSame(ExpenseCategory::catalogue()[ExpenseCategory::LEGAL_AND_COMPLIANCE]['label_ar'], $listed['subject']['member_label_ar']);
    }

    #[Test]
    public function an_account_two_companies_share_counts_for_each_with_what_it_booked_itself(): void
    {
        $this->classify($this->lawyers, ExpenseCategory::LEGAL_AND_COMPLIANCE);
        // Kept once, under the first company, and booked on by the second as well.
        Company::query()->withoutGlobalScopes()->whereKey($this->secondCompanyId)->update(['currency_code' => 'KWD']);
        $this->expense(91003, '2026-05-01', $this->lawyers, '25.000', $this->secondCompanyId);
        $other = $this->legalEntity(Company::query()->withoutGlobalScopes()->find($this->secondCompanyId));

        [$books] = $this->actingAs($this->userWithEverything([$this->secondCompanyId]))
            ->getJson('/api/v1/legal/entities/'.$other->id.'/cost-budget?year=2026')->assertOk()->json('data.books');

        self::assertTrue($books['has_accounts']);
        self::assertSame('25.000', $books['spent']['value']);
    }

    #[Test]
    public function what_is_owed_is_told_to_whoever_may_see_legal_amounts_and_to_nobody_else(): void
    {
        $this->cost('40.000', LegalCostVocabulary::COMMITTED, '2026-11-01');
        $reads = [Permissions::LEGAL_VIEW, Permissions::TARGETS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES];

        $expected = $this->actingAs($this->userWith($reads, [$this->companyId]))->getJson($this->address())->assertOk()->json('data.expected');
        self::assertSame([null, Unavailable::NOT_PERMITTED, null, []], [$expected['amount']['value'], $expected['amount']['reason'], $expected['count'], $expected['left_out']]);

        // The budget and what was spent are the budget's and the expenses' to show.
        foreach ([Permissions::TARGETS_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::LEGAL_VIEW] as $without) {
            $this->actingAs($this->userWith(array_values(array_diff($reads, [$without])), [$this->companyId]))
                ->getJson($this->address())->assertForbidden();
        }
    }

    #[Test]
    public function books_a_reader_was_not_given_are_counted_and_not_shown(): void
    {
        $this->linkCompany($this->entity, Company::query()->withoutGlobalScopes()->find($this->secondCompanyId));

        $answer = $this->budget()->assertOk()->json('data');

        self::assertSame([$this->companyId], array_column(array_column($answer['books'], 'company'), 'id'));
        self::assertNotNull($answer['note']);
    }

    #[Test]
    public function another_companys_budget_is_an_address_nobody_has_and_none_can_be_set_for_it(): void
    {
        $stranger = $this->legalEntity(Company::query()->withoutGlobalScopes()->find($this->secondCompanyId));

        $this->getJson('/api/v1/legal/entities/'.$stranger->id.'/cost-budget')->assertNotFound();
        $this->setBudget('10.000', ['company_id' => $this->secondCompanyId, 'companies' => (string) $this->secondCompanyId])->assertUnprocessable();
        self::assertSame(0, Budget::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function setting_it_takes_the_permission_and_leaves_a_trail(): void
    {
        $this->setBudget('1200.000')->assertCreated();
        self::assertSame(1, AuditLog::query()->where('action', 'budget_created')->count());

        $this->actingAs($this->userWith([Permissions::TARGETS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES], [$this->companyId]));
        $this->setBudget('10.000', ['period_start' => '2027-01-01'])->assertForbidden();
    }

    /** @param  array<string, mixed>  $overrides */
    private function setBudget(string $amount, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/budgets', $overrides + $this->about() + ['period_type' => 'year', 'period_start' => '2026-01-01', 'amount' => $amount]);
    }

    /** @return array<string, mixed> what such a budget is set on */
    private function about(): array
    {
        return [
            'companies' => (string) $this->companyId, 'company_id' => $this->companyId,
            'measure' => 'operating_expenses', 'scope' => 'expense_category', 'member_key' => ExpenseCategory::LEGAL_AND_COMPLIANCE,
            'currency_code' => 'KWD', 'alert_at_percent' => 80,
        ];
    }

    private function budget(int $year = 2026): TestResponse
    {
        return $this->getJson($this->address().'?year='.$year);
    }

    private function address(): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/cost-budget';
    }

    private function cost(string $amount, string $state, string $on): void
    {
        LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'category' => LegalCostVocabulary::ADVISOR_FEE, 'state' => $state,
            'amount' => $amount, 'currency' => 'KWD', ($state === LegalCostVocabulary::INCURRED ? 'incurred_on' : 'due_on') => $on,
            'period_start' => $on, 'period_end' => $on,
            'recorded_at' => now(), 'recorded_by' => $this->owner->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return list<array{0: string, 1: int}>
     */
    private static function leftOut(array $answer): array
    {
        return array_map(static fn (array $one): array => [$one['code'], $one['count']], $answer['expected']['left_out']);
    }
}

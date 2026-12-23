<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\LegalPayment;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Models\Company;
use App\Models\LegalCost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\LinksALegalEntity;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What the business agreed to pay for legal work, in the one cash statement.
 *
 * Today is 10 December 2026. There is 370 in the bank and November's documents bring 630 more, so the
 * balance is 1,000 from the first day. What an adviser is owed is written on the legal register with
 * its day, and nothing ties it to a bill in the books.
 */
final class LegalCostsInCashFlowTest extends TestCase
{
    use HoldsReceipts;
    use LinksALegalEntity;
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->journalEntry($this->company, '2026-12-01', [['1010', '370.000', '0'], ['3000', '0', '370.000']], 'bank');
    }

    #[Test]
    public function a_cost_somebody_agreed_to_is_assumed_on_its_day_and_leaves_the_recorded_balance_alone(): void
    {
        $cost = $this->cost('70.000', '2026-12-20');
        $statement = $this->statement();

        self::assertSame(['1000.000', '930.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);
        self::assertSame(['2026-12-20' => '70.000'], self::agreedBy($statement));

        $costs = $statement['inputs']['legal_costs'];
        self::assertSame([Stratum::ASSUMED, 1, '70.000'], [$costs['stratum'], $costs['count'], $costs['in_window']['value']]);
        self::assertSame(
            ['cost:'.$cost->id, LegalPayment::OWED, '2026-12-20', '70.000', '/legal/controls/legal_cost_forecast?entity='.$this->entity->id],
            [$costs['items'][0]['key'], $costs['items'][0]['standing'], $costs['items'][0]['on'], $costs['items'][0]['amount']['value'], $costs['items'][0]['page']],
        );
        self::assertContains('legal_costs_agreed', array_column($statement['warnings'], 'code'));
    }

    /** What was spent has left the bank already, and what falls due after the window is for another statement. */
    #[Test]
    public function a_cost_that_was_spent_or_falls_due_later_is_in_no_column(): void
    {
        $this->cost('55.000', '2026-12-05', LegalCostVocabulary::INCURRED);
        $this->cost('90.000', '2027-03-01');
        $statement = $this->statement();

        self::assertSame(['1000.000', '1000.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);
        self::assertSame([[], []], [self::agreedBy($statement), $statement['inputs']['legal_costs']['items']]);
    }

    /** Nobody recorded whether it was paid, so it is neither taken off nor kept quiet. */
    #[Test]
    public function one_that_fell_due_before_the_statement_begins_is_named_and_in_no_balance(): void
    {
        $this->cost('40.000', '2026-11-15');
        $statement = $this->statement();

        self::assertSame('1000.000', $statement['closing_cash_with_assumptions']['value']);
        self::assertSame([[LegalPayment::PAYMENT_NOT_RECORDED, null]], array_map(
            static fn (array $item): array => [$item['standing'], $item['counted']], $statement['inputs']['legal_costs']['items'],
        ));
        self::assertContains('legal_costs_due_before_the_statement_begins', array_column($statement['warnings'], 'code'));
    }

    /** One company at law that keeps two sets of books, and a statement about one of them. */
    #[Test]
    public function one_of_a_company_whose_books_are_not_all_here_is_named_and_not_counted(): void
    {
        $second = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $this->booksRead($second, '2026-12-09 22:00:00');
        $this->linkCompany($this->entity, $second);
        $this->cost('70.000', '2026-12-20');
        $statement = $this->statement();

        self::assertSame('1000.000', $statement['closing_cash_with_assumptions']['value']);
        self::assertSame(LegalPayment::NOT_ALL_BOOKS_HERE, $statement['inputs']['legal_costs']['items'][0]['standing']);
        self::assertContains('legal_costs_of_other_books', array_column($statement['warnings'], 'code'));
    }

    /** The balance that would have assumed it is not given either: it would be too high by an amount nobody named. */
    #[Test]
    public function a_reader_without_the_permission_on_amounts_is_told_that_a_cost_is_withheld_and_not_which(): void
    {
        $this->cost('70.000', '2026-12-20');
        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW, Permissions::LEGAL_VIEW,
        ], [(int) $this->company->id]);
        $statement = $this->cash($reader)->assertOk()->json('data');
        $costs = $statement['inputs']['legal_costs'];

        self::assertSame(['unavailable', 'unavailable'], [$costs['in_window']['state'], $statement['closing_cash_with_assumptions']['state']]);
        self::assertSame(['A legal cost', 'تكلفة قانونية', '', null], [
            $costs['items'][0]['label'], $costs['items'][0]['label_ar'], $costs['items'][0]['entity'], $costs['items'][0]['page'],
        ]);
        self::assertSame(Unavailable::NOT_PERMITTED, $costs['items'][0]['amount']['reason']);
        self::assertStringNotContainsString('70.000', (string) json_encode($costs));
        // What is on the record is theirs to read, and stays.
        self::assertSame('1000.000', $statement['closing_cash']['value']);
    }

    /** The report of the forecast has a column of its own for it, and says what the page says. */
    #[Test]
    public function the_report_says_what_the_page_says(): void
    {
        $this->cost('70.000', '2026-12-20');
        $rows = collect($this->callAs($this->owner, 'GET', '/api/v1/reports/cash_flow_forecast?range=custom&start=2026-12-10&end=2026-12-10')->assertOk()->json('data.rows'));

        self::assertSame('70.000', $rows->sole(static fn (array $row): bool => (float) $row['legal_costs_agreed'] !== 0.0)['legal_costs_agreed']);
        self::assertSame(['1000.000', '930.000'], [$rows->last()['closing'], $rows->last()['closing_with_assumptions']]);
    }

    private function cost(string $amount, string $on, string $state = LegalCostVocabulary::COMMITTED): LegalCost
    {
        return LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'category' => LegalCostVocabulary::ADVISOR_FEE, 'state' => $state, 'amount' => $amount, 'currency' => 'KWD',
            ($state === LegalCostVocabulary::INCURRED ? 'incurred_on' : 'due_on') => $on, 'period_start' => '2026-11-01', 'period_end' => '2027-03-31',
            'description' => 'Written by a fixture.', 'description_ar' => 'كتبه اختبار.', 'recorded_at' => now(),
        ]);
    }

    private function cash(User $reader): TestResponse
    {
        return $this->callAs($reader, 'GET', '/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => 30, 'grain' => 'day', 'basis' => Stratum::CONFIRMED, 'currency' => 'KWD', 'companies' => [$this->company->id],
        ]));
    }

    /** @return array<string, mixed> */
    private function statement(): array
    {
        return $this->cash($this->owner)->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $statement
     * @return array<string, string> what was agreed, by the day it falls on
     */
    private static function agreedBy(array $statement): array
    {
        $agreed = array_map(static fn (array $bucket): ?string => $bucket['legal_costs_agreed']['value'] ?? null, array_column($statement['buckets'], null, 'bucket'));

        return array_filter($agreed, static fn (?string $value): bool => (float) $value !== 0.0);
    }
}

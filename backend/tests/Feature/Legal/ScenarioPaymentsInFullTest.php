<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * Everything a scenario would take out of the bank is in a balance, or is named with its amount.
 *
 * The ledger is the one {@see ScenarioCashFlowTest} stands on. As at 2026-07-15, thirty days by month:
 *
 *   2026-07-01   closing 38,400.000
 *   2026-08-01   closing 33,400.000
 *
 * A balance that takes off the tax withheld and not the money it was withheld from is too high by
 * nearly all of it, and so is one that leaves out the pay of the people a scenario would hire.
 */
final class ScenarioPaymentsInFullTest extends TestCase
{
    use AsksAScenario, BuildsACashLedger, RefreshDatabase;

    private Jurisdiction $home;

    private Jurisdiction $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCashLedger();
        $this->home = $this->place('KW', 'Home');
        $this->away = $this->place('AE', 'Away');
    }

    #[Test]
    public function profits_paid_out_leave_the_bank_whole_and_not_only_the_tax_on_them(): void
    {
        $this->pack($this->home, 'withholding_tax', [
            'withholding.dividends' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'withholding']],
        ]);
        $author = $this->treasurer();
        $question = ['distribution_amount' => '20000', 'currency' => 'KWD', 'expected_on' => '2026-08-10'];
        $id = $this->saved($author, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->home->id], ...$question], ['shared' => true]);

        // 18,000 to the owners and 2,000 to the authority: 33,400 less 20,000.
        $answer = $this->statement($author, $id);
        self::assertSame(['to_the_owners' => '18000.000', 'withholding' => '2000.000'], $this->countedIn($answer));
        self::assertSame('20000.000', $answer['inputs']['legal_scenario']['expected_out']['value']);
        self::assertSame('13400.000', $answer['closing_cash_with_assumptions']['value']);
        self::assertSame('33400.000', $answer['closing_cash']['value']);

        // Where no rate is approved the two parts are unknown. What leaves the bank is not.
        $unknown = $this->statement($author, $this->saved($author, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->away->id], ...$question]));
        self::assertSame(['to_the_owners' => '20000.000'], $this->countedIn($unknown));
        self::assertSame('13400.000', $unknown['closing_cash_with_assumptions']['value']);

        // And somebody who may not see what is modelled is told neither part, only what was typed.
        $reader = $this->treasurer(without: [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $seen = $this->statement($reader, $id);
        self::assertSame(['to_the_owners' => '20000.000'], $this->countedIn($seen));

        foreach (['18000.000', '2000.000'] as $part) {
            self::assertStringNotContainsString('"'.$part.'"', (string) json_encode($seen['inputs']['legal_scenario']));
        }
    }

    #[Test]
    public function people_who_would_be_hired_are_paid_every_month_from_the_day_their_author_gives(): void
    {
        $this->pack($this->home, 'payroll_and_social', [
            'payroll.employer_social' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employer_salary']],
        ]);
        $author = $this->treasurer();
        $hired = ['jurisdiction_ids' => [$this->home->id], 'currency' => 'KWD', 'salary_bands' => [['headcount' => 1, 'annual_salary' => '12000']]];

        // 1,000 a month from the end of July, and 100 a month on top of it from the tenth of August.
        $answer = $this->statement($author, $this->saved($author, LegalScenarioType::HIRING, [
            ...$hired, 'salaries_paid_from' => '2026-07-31', 'contributions_paid_from' => '2026-08-10',
        ]));
        self::assertSame(['salaries' => '1000.000', 'employer_contributions' => '100.000'], $this->countedIn($answer));
        self::assertSame(['1000.000', '100.000'], array_column(array_column($answer['buckets'], 'supposed_outflow'), 'value'));
        self::assertSame('37400.000', $answer['buckets'][0]['closing_with_assumptions']['value']);
        self::assertSame('32300.000', $answer['closing_cash_with_assumptions']['value']);
        self::assertSame(['month', 'month'], array_column($answer['inputs']['legal_scenario']['items'], 'every'));

        // Over ninety days each is paid as often as it falls due: three times.
        $quarter = $this->statement($author, $this->saved($author, LegalScenarioType::HIRING, [
            ...$hired, 'salaries_paid_from' => '2026-05-31', 'contributions_paid_from' => '2026-08-10',
        ]), 90);
        self::assertSame(['salaries' => '3000.000', 'employer_contributions' => '300.000'], $this->countedIn($quarter));
        self::assertSame([3, 3], array_column($quarter['inputs']['legal_scenario']['items'], 'times'));

        // Without a day they are in no balance, and the statement says so by name and amount.
        $undated = $this->statement($author, $this->saved($author, LegalScenarioType::HIRING, [...$hired, 'expected_on' => '2026-08-01']));
        self::assertSame([], $this->countedIn($undated));
        self::assertSame(2, $undated['inputs']['legal_scenario']['undated']);
        self::assertSame($undated['closing_cash']['value'], $undated['closing_cash_with_assumptions']['value']);
        $said = $this->saidOf($undated, 'a_scenario_payment_has_no_date');
        foreach (['Salaries for a year (12,000.000 KWD)', 'Employer contributions for a year (1,200.000 KWD)', 'too high'] as $words) {
            self::assertStringContainsString($words, $said['en']);
        }
        self::assertStringContainsString('12,000.000 KWD', $said['ar']);
    }

    #[Test]
    public function a_fee_paid_every_year_is_counted_on_its_day_and_only_there(): void
    {
        foreach (['formation_cost' => ['900', '1200'], 'operating_and_renewal_costs' => ['500', '600']] as $dimension => [$low, $high]) {
            ExpansionFact::query()->create([
                'jurisdiction_id' => $this->home->id, 'dimension' => $dimension,
                'statement' => 'What it costs.', 'statement_ar' => 'ما يكلّفه ذلك.',
                'amount_low' => $low, 'amount_high' => $high, 'currency' => 'KWD', 'as_of' => '2026-04-01',
                'provenance' => 'observed', 'needs_expert_verification' => true, 'recorded_at' => now(),
            ]);
        }

        $author = $this->treasurer();
        $formed = ['jurisdiction_ids' => [$this->home->id], 'entity_form' => 'company', 'expected_on' => '2026-07-20'];

        // A year after it was first paid it falls due again, inside this statement.
        $answer = $this->statement($author, $this->saved($author, LegalScenarioType::NEW_ENTITY, [...$formed, 'yearly_costs_from' => '2025-08-01']));
        self::assertSame(['cost:formation_cost' => '1200.000', 'cost:operating_and_renewal_costs' => '600.000'], $this->countedIn($answer));
        self::assertSame('31600.000', $answer['closing_cash_with_assumptions']['value']);

        $undated = $this->statement($author, $this->saved($author, LegalScenarioType::NEW_ENTITY, $formed));
        self::assertSame(['cost:formation_cost' => '1200.000'], $this->countedIn($undated));
        self::assertStringContainsString('up to 600.000 KWD', $this->saidOf($undated, 'a_scenario_payment_has_no_date')['en']);
    }

    #[Test]
    public function what_two_places_would_cost_is_not_paid_twice_and_the_goods_of_an_import_are_named(): void
    {
        foreach ([$this->home, $this->away] as $place) {
            $this->pack($place, 'customs_and_trade', [
                'customs.duty' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value']],
                'customs.import_tax' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'customs_value_plus_duty']],
            ]);
        }

        $author = $this->treasurer();
        $goods = ['customs_value' => '10000', 'currency' => 'KWD', 'classification_code' => '0000.00', 'expected_on' => '2026-08-10'];

        $two = $this->statement($author, $this->saved($author, LegalScenarioType::IMPORT, ['jurisdiction_ids' => [$this->home->id, $this->away->id], ...$goods]));
        self::assertSame([], $this->countedIn($two));
        self::assertSame(4, $two['inputs']['legal_scenario']['undated']);
        self::assertStringContainsString('several places', $two['inputs']['legal_scenario']['items'][0]['why_undated']);

        // One place: the duty and the tax are counted, and what the goods cost is not left unsaid.
        $one = $this->statement($author, $this->saved($author, LegalScenarioType::IMPORT, ['jurisdiction_ids' => [$this->home->id], ...$goods]));
        self::assertSame(['duty' => '500.000', 'import_tax' => '1050.000'], $this->countedIn($one));
        [$left] = $one['inputs']['legal_scenario']['left_out'];
        self::assertSame(['goods', '10000.000'], [$left['key'], $left['amount']['value']]);
        self::assertStringContainsString('10,000.000 KWD', $this->saidOf($one, 'a_scenario_leaves_something_out')['en']);
    }

    /**
     * What of a scenario a statement counts, by payment.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, string|null>
     */
    private function countedIn(array $answer): array
    {
        $items = array_filter($answer['inputs']['legal_scenario']['items'], static fn (array $item): bool => $item['placement'] === 'in_window');

        return array_combine(array_column($items, 'key'), array_column(array_column($items, 'counted'), 'value'));
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function saidOf(array $answer, string $code): array
    {
        $said = array_column($answer['warnings'], null, 'code');
        self::assertArrayHasKey($code, $said);

        return $said[$code];
    }

    private function treasurer(array $without = []): User
    {
        return $this->userWith(array_values(array_diff([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_SIMULATIONS,
            Permissions::PURCHASES_VIEW,
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::REPORTS_VIEW_COMBINED,
        ], $without)), [$this->companyId]);
    }

    /** @return array<string, mixed> */
    private function statement(User $reader, int $scenario, int $days = 30): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => $days, 'grain' => 'month', 'basis' => Stratum::CONFIRMED, 'legal_scenario' => $scenario,
        ]))->assertOk()->json('data');
    }
}

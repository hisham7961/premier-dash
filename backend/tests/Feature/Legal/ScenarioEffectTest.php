<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\TestCase;

/**
 * What a scenario does to sales, to profit and to what is left, for the company and for the group.
 *
 * Every figure can be worked out on paper. The year behind the question holds
 *
 *   First Entity, Home    100,000 sold - 60,000 - 25,000 = 15,000 profit
 *   Second Entity, Away    40,000 sold - 10,000 -  5,000 = 25,000 profit
 *
 * and both places charge nothing on the first 10,000 of a profit; above it Home charges 9.25% and
 * Away 20%. So First pays 462.500 and Second pays 3,000.000.
 */
final class ScenarioEffectTest extends TestCase
{
    use AsksAScenario, BuildsAProfitAndLoss, RefreshDatabase;

    private const ALL = '?companies=all';

    private const A_YEAR = ['range' => 'custom', 'start' => '2025-06-15', 'end' => '2026-06-14'];

    private Jurisdiction $home;

    private Jurisdiction $away;

    private LegalEntity $first;

    private LegalEntity $second;

    private int $secondCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 09:00:00');
        $this->seedProfitAndLoss();
        $this->secondCompany = (int) DB::table('companies')->where('odoo_id', 2)->value('id');
        DB::table('companies')->where('id', $this->secondCompany)->update(['currency_code' => 'KWD']);
        $this->journal(8101, '2026-05-10', [
            ['Sales of goods', 'income', '0', '40000.000'],
            ['Cost of goods sold', 'expense_direct_cost', '10000.000', '0'],
        ], $this->secondCompany);
        $this->journal(8102, '2026-05-11', [['Administrative expenses', 'expense', '5000.000', '0']], $this->secondCompany);

        $this->home = $this->place('KW', 'Home');
        $this->away = $this->place('AE', 'Away');
        $this->first = $this->entityIn('First Entity', $this->home, $this->companyId, 'KWD');
        $this->second = $this->entityIn('Second Entity', $this->away, $this->secondCompany, 'KWD');
    }

    #[Test]
    public function sales_that_move_are_taxed_on_both_sides_by_the_rules_of_each(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $answer = $this->answered($planner = $this->everyone(), LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL);

        // A quarter leaves First: 75,000 - 45,000 - 25,000 = 5,000, and nothing is charged on that.
        $from = $this->part($answer, 'from');
        self::assertSame(['15000.000', '5000.000', '-10000.000'], $this->amounts($from, 'profit'));
        self::assertSame(['462.500', '0.000', '-462.500'], $this->amounts($from, 'tax'));

        // Nobody has approved what Away charges. The answer says so and gives no tax, for either.
        $to = $this->part($answer, 'to');
        self::assertSame(['25000.000', '35000.000', '10000.000'], $this->amounts($to, 'profit'));
        self::assertSame([null, null, null], $this->amounts($to, 'tax'));
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $this->line($to, 'tax')['change']['reason']);
        self::assertNull($answer['tax']['liability']['value']);
        self::assertSame(['0.000', '0.000', null, null], $this->changes($this->part($answer, 'group')));

        // 65,000 - 25,000 - 5,000 = 35,000, of which 25,000 at 20% where 15,000 was charged before.
        $this->taxOnProfit($this->away, '20');
        $answer = $this->answered($planner, LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL);
        self::assertSame(['3000.000', '5000.000', '2000.000'], $this->amounts($this->part($answer, 'to'), 'tax'));
        self::assertSame(['0.000', '0.000', '1537.500', '-1537.500'], $this->changes($this->part($answer, 'group')));
        self::assertSame('1537.500', $answer['tax']['liability']['value']);

        // What it adds to the tax is money that leaves, so it is among the payments.
        $flows = array_column($answer['outflows'], null, 'key');
        self::assertSame(['1537.500', null], [$flows['tax_on_profit']['amount']['value'], $flows['tax_on_profit']['on']]);
    }

    #[Test]
    public function a_company_nobody_has_formed_is_given_a_profit_only_where_nothing_it_needs_is_missing(): void
    {
        $this->taxOnProfit($this->away, '20');
        $planner = $this->everyone();
        $asked = ['jurisdiction_ids' => [$this->away->id], 'entity_form' => 'company', 'supposed_turnover' => '50000', 'running_costs' => '20000', 'currency' => 'KWD'];

        $unsaid = $this->answered($planner, LegalScenarioType::NEW_ENTITY, $asked, [], self::ALL);
        $planned = $this->part($unsaid, 'planned');
        self::assertSame('50000.000', $this->line($planned, 'sales')['after']['value']);
        self::assertNull($this->line($planned, 'profit')['after']['value'], 'a profit that is silent about two costs');
        self::assertSame(['formation_cost', 'yearly_fees'], array_column($unsaid['effect']['unknown'], 'field'));

        // 50,000 - 20,000 - 1,000 - 3,000 = 26,000, and 16,000 of it at 20%. The year after has no 3,000.
        $said = $this->answered($planner, LegalScenarioType::NEW_ENTITY, [...$asked, 'formation_cost' => '3000', 'yearly_fees' => '1000'], [], self::ALL);
        $planned = $this->part($said, 'planned');
        self::assertSame(
            ['50000.000', '26000.000', '3200.000', '22800.000'],
            array_map(fn (string $line): ?string => $this->line($planned, $line)['after']['value'], ['sales', 'profit', 'tax', 'left']),
        );
        self::assertSame(['29000.000', '25200.000'], [$planned['later']['profit']['value'], $planned['later']['left']['value']]);
        self::assertSame(['50000.000', '26000.000', '3200.000', '22800.000'], $this->changes($this->part($said, 'group')));
        self::assertSame([], $said['effect']['unknown']);
    }

    #[Test]
    public function an_activity_names_what_its_licence_and_the_renewal_cost_or_says_that_nobody_has(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $planner = $this->everyone();
        $about = ['legal_entity_id' => $this->first->id];
        $asked = ['jurisdiction_ids' => [$this->home->id], 'activity_codes' => ['food'], 'added_sales' => '20000', 'running_costs' => '5000', 'currency' => 'KWD'];

        $unsaid = $this->answered($planner, LegalScenarioType::NEW_ACTIVITY, $asked, $about, self::ALL);
        self::assertSame(['licence_fee' => null, 'licence_renewal' => null], array_column(array_map(
            static fn (array $item): array => [$item['dimension'], $item['amount']['value']], $unsaid['costs']['items'],
        ), 1, 0));
        self::assertSame(['licence_fee', 'licence_renewal'], array_column($unsaid['effect']['unknown'], 'field'));
        self::assertNull($this->line($this->part($unsaid, 'company'), 'profit')['change']['value']);

        // 20,000 - 5,000 - 300 - 150 = 14,550 more. 29,550 pays 1,808.375 where 15,000 paid 462.500.
        $said = $this->answered($planner, LegalScenarioType::NEW_ACTIVITY, [...$asked, 'licence_fee' => '300', 'licence_renewal' => '150'], $about, self::ALL);
        self::assertSame(['20000.000', '14550.000', '1345.875', '13204.125'], $this->changes($this->part($said, 'company')));
    }

    #[Test]
    public function the_group_is_shown_only_to_who_may_see_companies_as_one_figure_and_the_books_to_who_may_see_them(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $this->taxOnProfit($this->away, '20');
        $asked = ['jurisdiction_ids' => [$this->home->id], 'supposed_turnover' => '150000', 'running_costs' => '120000', 'currency' => 'KWD'];
        $about = ['legal_entity_id' => $this->first->id];
        $companies = [$this->companyId, $this->secondCompany];

        // 30,000 of profit where there was 15,000.
        $all = $this->answered($this->everyone(), LegalScenarioType::THRESHOLD_CROSSING, $asked, $about, self::ALL);
        self::assertSame(['140000.000', '190000.000', '50000.000'], $this->amounts($this->part($all, 'group'), 'sales'));

        // Somebody who may not see companies together looks at one, and is told of that one.
        $one = '?company_id='.$this->companyId;
        $apart = $this->planner($companies, [Permissions::REPORTS_VIEW_COMBINED]);
        $alone = $this->answered($apart, LegalScenarioType::THRESHOLD_CROSSING, $asked, $about, $one);
        self::assertSame(['company'], array_column($alone['effect']['parts'], 'whose'));
        self::assertSame(['100000.000', '150000.000', '50000.000'], $this->amounts($this->part($alone, 'company'), 'sales'));

        // A company that would be formed joins the one in view, so there it is a figure of two.
        $planned = $this->answered($apart, LegalScenarioType::NEW_ENTITY, ['jurisdiction_ids' => [$this->away->id], 'entity_form' => 'company', 'supposed_turnover' => '50000', 'currency' => 'KWD'], [], $one);
        $group = $this->part($planned, 'group');
        self::assertSame([Unavailable::NOT_PERMITTED, []], [$group['why']['reason'], $group['lines']]);

        $closed = $this->answered(
            $this->planner($companies, [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES]),
            LegalScenarioType::THRESHOLD_CROSSING, $asked, $about, self::ALL,
        );
        self::assertSame(Unavailable::NOT_PERMITTED, $this->part($closed, 'company')['why']['reason']);

        foreach (['100000', '140000', '15000.000'] as $figure) {
            self::assertStringNotContainsString($figure, (string) json_encode($closed));
        }
    }

    #[Test]
    public function two_currencies_are_added_only_on_a_rate_somebody_stated(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $this->pack($this->away, 'corporate_tax', ['corporate_tax.all' => [RuleOutcome::RATE, ['rate' => '20', 'unit' => 'percent', 'basis' => 'taxable_profit']]]);
        DB::table('companies')->where('id', $this->secondCompany)->update(['currency_code' => 'AED']);
        DB::table('accounting_entries')->where('company_id', $this->secondCompany)->update(['currency_code' => 'AED']);
        DB::table('accounting_entry_lines')->where('company_id', $this->secondCompany)->update(['currency_code' => 'AED', 'company_currency_code' => 'AED']);
        $this->second->forceFill(['functional_currency' => 'AED'])->saveQuietly();
        $planner = $this->everyone();

        $none = $this->answered($planner, LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL);
        self::assertSame(['rate_between_the_two'], array_column($none['effect']['unknown'], 'field'));
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line($this->part($none, 'to'), 'sales')['change']['reason']);
        self::assertSame([null, null, null, null], $this->changes($this->part($none, 'group')));

        // Typed: 25,000 of sales and 15,000 of cost at 12 are 300,000 and 180,000 in the other's money.
        $typed = $this->answered($planner, LegalScenarioType::RELOCATION, [...$this->move(), 'rate_between_the_two' => '12'], self::A_YEAR, self::ALL);
        $to = $this->part($typed, 'to');
        self::assertSame(['40000.00', '340000.00', '300000.00'], $this->amounts($to, 'sales'));
        self::assertSame('120000.00', $this->line($to, 'profit')['change']['value']);
        self::assertSame(['typed', null], [$to['rates'][0]['source'], $to['rates'][0]['published_on']]);

        // Kept in Odoo: 12.5 on the last day of the figures, shown with the day it was published.
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId, 'company_id' => $this->companyId, 'currency_code' => 'AED', 'base_currency_code' => 'KWD',
            'rate_date' => '2026-06-01', 'rate' => '12.5', 'inverse_rate' => '0.08', 'synced_at' => now(),
        ]);
        $kept = $this->part($this->answered($planner, LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL), 'to');
        self::assertSame('312500.00', $this->line($kept, 'sales')['change']['value']);
        self::assertSame(['on_file', '2026-06-01'], [$kept['rates'][0]['source'], $kept['rates'][0]['published_on']]);
    }

    #[Test]
    public function scenarios_beside_each_other_compare_profit_and_what_is_left_and_rank_nothing(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $this->taxOnProfit($this->away, '20');
        $planner = $this->everyone();
        $ids = [
            $this->saved($planner, LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL),
            $this->saved($planner, LegalScenarioType::NEW_ENTITY, [
                'jurisdiction_ids' => [$this->away->id], 'entity_form' => 'company', 'supposed_turnover' => '50000', 'running_costs' => '20000',
                'formation_cost' => '3000', 'yearly_fees' => '1000', 'currency' => 'KWD',
            ], [], self::ALL),
        ];

        $answer = $this->actingAs($planner)->getJson('/api/v1/legal/simulations/comparison'.self::ALL.'&'.http_build_query(['ids' => $ids]))->assertOk();
        $rows = array_column($answer->json('data.rows'), null, 'key');
        $cells = static fn (string $row): array => array_map(static fn (array $cell): ?string => $cell['value'], $rows[$row]['cells']);

        self::assertSame(['0.000', '26000.000'], $cells('profit_together'));
        self::assertSame(['-1537.500', '22800.000'], $cells('left_together'));
        self::assertSame([null, '26000.000'], $cells('profit'), 'a move is about two companies, and each has its own profit');
        self::assertDoesNotMatchRegularExpression('/"(rank|score|best|winner|recommended)/', (string) $answer->getContent());
    }

    #[Test]
    public function a_run_is_worked_out_again_from_what_it_kept_and_an_older_one_is_not_called_different(): void
    {
        $this->taxOnProfit($this->home, '9.25');
        $this->taxOnProfit($this->away, '20');
        $planner = $this->everyone();
        $id = $this->saved($planner, LegalScenarioType::RELOCATION, $this->move(), self::A_YEAR, self::ALL);
        $first = $this->outcomeOf($planner, $id, self::ALL)->assertOk();
        $run = (int) $first->json('meta.run.id');
        $again = fn () => $this->actingAs($planner)->getJson('/api/v1/legal/simulations/'.$id.'/runs/'.$run.self::ALL)->assertOk();

        // The books move on, and what was answered then is still answered from what was read then.
        $this->travelTo('2026-08-20 09:00:00');
        $this->journal(8201, '2026-05-12', [['Sales of goods', 'income', '0', '7000.000']]);
        self::assertTrue($again()->json('meta.reproduced_exactly'));
        self::assertSame($first->json('data.effect'), $again()->json('data.effect'));

        // One kept before an answer said this much has nothing to be compared with, word for word.
        DB::table('what_if_scenario_runs')->where('id', $run)->update(['rules' => DB::raw("rules::jsonb - 'answered_as'")]);
        self::assertNull($again()->json('meta.reproduced_exactly'));
    }

    // ------------------------------------------------------------------ helpers

    private function everyone(): User
    {
        return $this->planner([$this->companyId, $this->secondCompany]);
    }

    private function taxOnProfit(Jurisdiction $place, string $rate): void
    {
        $this->pack($place, 'corporate_tax', [
            'corporate_tax.first' => [RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'basis' => 'taxable_profit:0-10000:KWD']],
            'corporate_tax.above' => [RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD']],
        ]);
    }

    /** @return array<string, mixed> */
    private function move(): array
    {
        return [
            'jurisdiction_ids' => [$this->home->id, $this->away->id],
            'from_legal_entity_id' => $this->first->id,
            'to_legal_entity_id' => $this->second->id,
            'moved_share_percent' => '25',
        ];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function part(array $answer, string $whose): array
    {
        $parts = array_column($answer['effect']['parts'], null, 'whose');
        self::assertArrayHasKey($whose, $parts);

        return $parts[$whose];
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function line(array $part, string $key): array
    {
        return array_column($part['lines'], null, 'key')[$key];
    }

    /**
     * @param  array<string, mixed>  $part
     * @return list<string|null> before, after and what changes
     */
    private function amounts(array $part, string $key): array
    {
        return array_map(static fn (string $at): ?string => $part['lines'] === [] ? null : (array_column($part['lines'], null, 'key')[$key][$at]['value'] ?? null), ['before', 'after', 'change']);
    }

    /**
     * @param  array<string, mixed>  $part
     * @return list<string|null> what changes in sales, profit, tax and what is left
     */
    private function changes(array $part): array
    {
        return array_map(fn (string $key): ?string => $this->line($part, $key)['change']['value'] ?? null, ['sales', 'profit', 'tax', 'left']);
    }
}

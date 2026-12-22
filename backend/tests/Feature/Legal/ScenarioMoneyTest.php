<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\Scopes\LegalScenarioScope;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\Support\BuildsASale;
use Tests\TestCase;

/**
 * Scenarios that start from the books: whose they are, what the law takes from them, and the limits
 * they reach.
 *
 * The first company's year is the one every what-if test uses, 100,000 of sales, 60,000 of cost and
 * 25,000 of expenses, which leaves 15,000. The second sells 40,000 at a cost of 10,000 with 5,000 of
 * expenses, which leaves 25,000. Every expectation is arithmetic over those two.
 */
final class ScenarioMoneyTest extends TestCase
{
    use AsksAScenario, BuildsAProfitAndLoss, BuildsASale, RefreshDatabase;

    private const YEAR = ['range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-12-31'];

    private Jurisdiction $home;

    private LegalEntity $entity;

    private LegalEntity $other;

    private int $secondId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedProfitAndLoss();

        $this->home = $this->place('KW', 'Home');
        $this->secondId = (int) Company::query()->where('odoo_id', 2)->value('id');
        Company::query()->whereKey($this->secondId)->update(['currency_code' => 'KWD']);

        $this->journal(8101, '2026-05-10', [
            ['Sales of goods', 'income', '0', '40000.000'],
            ['Cost of goods sold', 'expense_direct_cost', '10000.000', '0'],
        ], $this->secondId);
        $this->journal(8102, '2026-05-11', [['Administrative expenses', 'expense', '5000.000', '0']], $this->secondId);

        $this->entity = $this->entityIn('First Entity', $this->home, $this->companyId, 'KWD');
        $this->other = $this->entityIn('Second Entity', $this->home, $this->secondId, 'KWD');

        // Turnover as the law measures it is read from the invoices, not from the journal.
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '100000.000', date: '2026-05-10');
        $this->aSale($this->connectionId, $this->secondId, 'out_invoice', '40000.000', date: '2026-05-10');
    }

    // ───────────────────────────────── the tax on more sales ──────────────────────────────────

    #[Test]
    public function more_sales_are_taxed_band_by_band_to_the_last_decimal(): void
    {
        $bands = $this->profitTax();
        $planner = $this->planner([$this->companyId]);

        $answer = $this->growth($planner, '12.3457');
        $figures = $answer['financial'];

        // The six figures are the what-if engine's own, and none of them is after tax.
        self::assertSame('112345.700', $figures['scenario']['revenue']['value']);
        self::assertSame('67407.420', $figures['scenario']['cost_of_sales']['value']);
        self::assertSame('19938.280', $figures['scenario']['net_profit']['value']);
        self::assertSame('15000.000', $figures['baseline']['net_profit']['value']);

        // Nothing on the first 10,000. Then 9.25% of 5,000 before, and of 9,938.28 after:
        // 462.50 and 919.2909.
        $tax = $figures['statutory_tax'];
        self::assertSame('462.500', $tax['baseline']['value']);
        self::assertSame('919.291', $tax['scenario']['value']);
        self::assertSame('456.791', $tax['change']['value'], '919.2909 less 462.50 is 456.7909');
        self::assertSame('19018.989', $tax['net_profit_after_tax']['scenario']['value'], '19,938.28 less 919.2909');
        self::assertSame(Metric::ESTIMATED, $tax['scenario']['state']);

        // Each band names the rule version it came from, and their amounts add up to the total.
        self::assertSame(
            [(int) $bands['corporate_tax.first_band']->id, (int) $bands['corporate_tax.above']->id],
            array_column($tax['trace'], 'rule_version_id'),
        );
        self::assertSame(0, bccomp('919.2909', array_reduce(
            array_column($tax['trace'], 'amount'),
            static fn (string $sum, string $part): string => bcadd($sum, $part, 6),
            '0',
        ), 6));

        // The same figure at the top of the answer, and the same six in the finance simulator.
        self::assertSame('919.291', $answer['tax']['liability']['value']);
        $finance = $this->actingAs($planner)->getJson('/api/v1/analytics/what-if?'.http_build_query([...self::YEAR, 'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '12.3457']]]));
        $finance->assertOk();
        self::assertSame($finance->json('data.scenario.net_profit.value'), $figures['scenario']['net_profit']['value']);
        self::assertArrayNotHasKey('statutory_tax', $finance->json('data'), 'the finance simulator was given a tax nobody asked it for');
    }

    #[Test]
    public function the_baseline_is_the_finance_screens_own(): void
    {
        $this->profitTax();
        $planner = $this->planner([$this->companyId]);
        $answer = $this->growth($planner, '10');

        $context = MetricContext::from($this->contextFor($planner, [$this->companyId]), DateRange::of('2026-01-01', '2026-12-31'));
        $finance = app(FinanceMetrics::class);

        self::assertSame($finance->ledgerRevenue($context)->jsonSerialize()['value'], $answer['financial']['baseline']['revenue']['value']);
        self::assertSame($finance->netProfit($context)->jsonSerialize()['value'], $answer['financial']['baseline']['net_profit']['value']);
    }

    #[Test]
    public function a_part_of_the_profit_no_rule_speaks_for_leaves_no_tax_figure(): void
    {
        // Only the band above 10,000 has an approved rate. What the first 10,000 is charged is not
        // nought; it is not written down.
        $this->pack($this->home, 'corporate_tax', [
            'corporate_tax.above' => [RuleOutcome::RATE, ['rate' => '9.25', 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD']],
        ]);

        $tax = $this->growth($this->planner([$this->companyId]), '10')['financial']['statutory_tax'];

        self::assertNull($tax['scenario']['value']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $tax['scenario']['reason']);
        self::assertNull($tax['net_profit_after_tax']['scenario']['value'], 'a profit after an unknown tax is unknown');
    }

    #[Test]
    public function a_yearly_band_is_not_set_against_a_month_and_no_rule_at_all_is_unknown(): void
    {
        $planner = $this->planner([$this->companyId]);

        $without = $this->growth($planner, '10')['financial']['statutory_tax']['scenario'];
        self::assertNull($without['value']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $without['reason']);

        $this->profitTax();
        $month = $this->growth($planner, '10', ['range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31'])['financial']['statutory_tax']['scenario'];
        self::assertNull($month['value']);
        self::assertStringContainsString('Choose a whole year', $month['detail']);
    }

    // ────────────────────────────── the limits more sales reach ───────────────────────────────

    #[Test]
    public function a_limit_is_tested_on_the_entitys_own_turnover_over_its_own_window(): void
    {
        $limit = $this->limit('130000');
        $planner = $this->planner([$this->companyId]);

        $line = $this->lineOf($this->growth($planner, '30')['legal_impact'], $limit);

        // 100,000 as it stands and 130,000 as supposed, which is the limit exactly.
        self::assertSame('100000.000', $line['measured']['value']);
        self::assertSame(0, bccomp('130000', (string) $line['supposed_figure'], 3));
        self::assertTrue($line['crossed']);

        $below = $this->lineOf($this->growth($planner, '29.99')['legal_impact'], $limit);
        self::assertFalse($below['crossed']);
        self::assertSame('10.000', $below['headroom']['value']);
    }

    #[Test]
    public function books_that_tax_no_sale_are_not_read_as_room_below_a_limit_on_taxable_ones(): void
    {
        $limit = $this->limitOnTaxableSales('105000');
        $planner = $this->planner([$this->companyId]);
        $counted = 'No sale in these books carries a tax, so all of them are counted as taxable.';

        // 100,000 sold and no tax on any of it. The taxed sales add up to nought, which is what the
        // books of every business that has not registered yet would say.
        $answer = $this->growth($planner, '10');
        $line = $this->lineOf($answer['legal_impact'], $limit);
        self::assertSame('110000.000', $line['supposed']['value']);
        self::assertTrue($line['crossed']);
        self::assertSame('yes', $line['applies']);
        self::assertNull($line['measured']['value'], 'nought is not what this business has sold');
        self::assertStringContainsString('is not known', $line['measured']['detail']);
        self::assertContains($counted, array_column($answer['taken_as'], 'en'));
        self::assertSame(['sold'], array_column($answer['assumed_answers'], 'input'));

        // Its author knows better, and the limit is held against what they say.
        $said = $this->answered($planner, LegalScenarioType::SALES_GROWTH, [
            'jurisdiction_ids' => [$this->home->id], 'answers' => ['sold' => '90000'],
        ], [...self::YEAR, 'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']], 'legal_entity_id' => $this->entity->id]);
        $line = $this->lineOf($said['legal_impact'], $limit);
        self::assertSame('90000.000', $line['supposed']['value']);
        self::assertTrue($line['is_answered']);
        self::assertFalse($line['crossed']);
        self::assertSame('15000.000', $line['headroom']['value']);
        self::assertSame([], $said['assumed_answers']);

        // Once one sale carries a tax the books do answer, and only the taxed ones count.
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '4000.000', tax: '200.000', date: '2026-05-10');
        $taxed = $this->growth($planner, '10');
        $line = $this->lineOf($taxed['legal_impact'], $limit);
        self::assertSame('4000.000', $line['measured']['value']);
        self::assertSame('4400.000', $line['supposed']['value']);
        self::assertFalse($line['crossed']);
        self::assertNotContains($counted, array_column($taxed['taken_as'], 'en'));
        self::assertSame([], $taxed['assumed_answers']);
    }

    #[Test]
    public function untaxed_sales_that_cannot_be_added_up_leave_the_limit_unknown(): void
    {
        $limit = $this->limitOnTaxableSales('105000');
        $this->aSale($this->connectionId, $this->companyId, 'out_invoice', '5000.000', date: '2026-05-10', currency: 'USD');

        $answer = $this->growth($this->planner([$this->companyId]), '10');
        $line = $this->lineOf($answer['legal_impact'], $limit);
        self::assertNull($line['crossed'], 'no rate was recorded for that sale, and nought is not what was sold');
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $line['unavailable']['reason']);
        self::assertStringContainsString('USD', $line['unavailable']['detail_ar']);
        self::assertDoesNotMatchRegularExpression('/Missing|between/', $line['unavailable']['detail_ar'], 'the reason was handed on in one language');
        self::assertNull($line['supposed']);
        self::assertSame('unknown', $line['applies']);
        self::assertSame([], $answer['taken_as'], 'nothing was counted, so nothing is said to have been');
    }

    #[Test]
    public function a_business_that_sold_nothing_is_below_its_limit(): void
    {
        $limit = $this->limitOnTaxableSales('105000');
        DB::table('invoices')->where('company_id', $this->companyId)->update(['state' => 'draft']);
        DB::table('invoice_items')->where('company_id', $this->companyId)->update(['move_state' => 'draft']);

        $line = $this->lineOf($this->growth($this->planner([$this->companyId]), '10')['legal_impact'], $limit);
        self::assertSame('0.000', $line['measured']['value']);
        self::assertFalse($line['crossed']);
    }

    #[Test]
    public function untaxed_sales_that_move_are_counted_on_both_sides(): void
    {
        $limit = $this->limitOnTaxableSales('60000');
        $answer = $this->move($this->planner([$this->companyId, $this->secondId]), '30', '?companies=all');

        // 100,000 and 40,000 as they stand; thirty per cent of the first is 30,000.
        self::assertSame('70000.000', $this->lineOf($answer['legal_impact'], $limit, 'from')['supposed']['value']);
        $to = $this->lineOf($answer['legal_impact'], $limit, 'to');
        self::assertSame('70000.000', $to['supposed']['value']);
        self::assertTrue($to['crossed'], 'the receiving company passes a limit it was 20,000 below');
        self::assertContains('No sale in these books carries a tax, so all of them are counted as taxable.', array_column($answer['taken_as'], 'en'));
    }

    #[Test]
    public function a_turnover_typed_in_says_it_was_counted_as_taxable_and_what_would_change_it(): void
    {
        $limit = $this->limitOnTaxableSales('105000');
        $planner = $this->planner([$this->companyId]);
        $ask = fn (array $more = []): array => $this->answered($planner, LegalScenarioType::THRESHOLD_CROSSING, [
            'jurisdiction_ids' => [$this->home->id], 'supposed_turnover' => '110000', 'currency' => 'KWD', ...$more,
        ], ['legal_entity_id' => $this->entity->id]);

        $answer = $ask();
        $line = $this->lineOf($answer['legal_impact'], $limit);
        self::assertTrue($line['crossed']);
        self::assertNull($line['measured']['value']);
        self::assertContains('The turnover supposed is counted as taxable in full.', array_column($answer['taken_as'], 'en'));
        self::assertSame(['sold'], array_column($answer['assumed_answers'], 'input'));

        $said = $ask(['answers' => ['sold' => '104999.999']]);
        $line = $this->lineOf($said['legal_impact'], $limit);
        self::assertFalse($line['crossed']);
        self::assertSame('0.001', $line['headroom']['value']);
        self::assertSame([], $said['taken_as']);
        self::assertSame(['sold'], array_column($said['answered'], 'input'));
    }

    #[Test]
    public function an_entitys_figures_are_all_of_its_companies_or_none(): void
    {
        $limit = $this->limit('130000');
        DB::table('legal_entity_companies')->where('company_id', $this->secondId)->update(['legal_entity_id' => $this->entity->id]);

        // Both companies are this entity's, and the reader is looking at one of them. Four fifths
        // of its sales would be a figure with nobody's name on it.
        $narrow = $this->growth($this->planner([$this->companyId]), '30');
        self::assertSame(['revenue'], array_keys($narrow['financial']));
        self::assertNull($narrow['financial']['revenue']['value']);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $narrow['financial']['revenue']['reason']);

        $whole = $this->growth($this->planner([$this->companyId, $this->secondId]), '30', query: '?companies=all');
        self::assertSame('182000.000', $whole['financial']['scenario']['revenue']['value'], '140,000 and thirty per cent');
        self::assertTrue($this->lineOf($whole['legal_impact'], $limit)['crossed']);
    }

    #[Test]
    public function a_scenario_naming_no_entity_does_not_read_a_month_as_a_year(): void
    {
        $limit = $this->limit('2000000');
        $planner = $this->planner([$this->companyId]);

        $line = $this->lineOf($this->growth($planner, '10', ['range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31'], entity: null)['legal_impact'], $limit);
        self::assertFalse($this->actingAs($planner)->getJson('/api/v1/legal/simulations')->assertOk()->json('data.0.is_about_a_prospect'), 'the companies in view exist');

        self::assertNull($line['crossed']);
        self::assertNull($line['headroom']);
        self::assertSame('unknown', $line['applies']);
        self::assertStringContainsString('less than the period this limit is measured over', $line['note']);

        // Over the limit in one month is over it in the year that holds the month.
        $over = $this->supersedeApprovedRule($limit, [
            'amount' => '105000', 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => 'turnover',
        ], effectiveFrom: '2026-06-01', packEffectiveFrom: '2026-01-01');
        self::assertTrue($this->lineOf($this->growth($planner, '10', ['range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31'], entity: null)['legal_impact'], $over)['crossed']);
    }

    // ─────────────────────────── what a reader without a key is given ─────────────────────────

    #[Test]
    public function a_reader_without_finance_gets_the_rules_and_no_figure_from_the_books(): void
    {
        $limit = $this->limit('130000');
        $this->profitTax();

        $clerk = $this->planner([$this->companyId], without: [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES]);
        $answer = $this->growth($clerk, '30');

        self::assertSame(Unavailable::NOT_PERMITTED, $answer['financial']['revenue']['reason']);
        $line = $this->lineOf($answer['legal_impact'], $limit);
        self::assertSame('130000', $line['limit'], 'the law is public');
        self::assertNull($line['crossed'], 'which side of the limit is a statement about the sales');
        self::assertSame(Unavailable::NOT_PERMITTED, $line['measured']['reason']);

        foreach (['100000', '15000.000', '27000'] as $figure) {
            self::assertStringNotContainsString($figure, (string) json_encode($answer), $figure.' reached a reader who may not see it');
        }

        // And nothing of it was kept with their run.
        $kept = (string) DB::table('what_if_scenario_runs')->where('user_id', $clerk->id)->value('readings');
        self::assertStringNotContainsString('100000', $kept);
        self::assertStringNotContainsString('figure|', $kept);
    }

    #[Test]
    public function a_figure_the_finance_simulator_would_not_work_out_is_not_worked_out_here(): void
    {
        $limit = $this->limit('130000');
        $answer = $this->growth($this->planner([$this->companyId], without: [Permissions::FINANCE_VIEW_SIMULATIONS]), '30');

        self::assertNull($answer['financial']['revenue']['value']);
        self::assertSame(Permissions::FINANCE_VIEW_SIMULATIONS, $answer['financial']['revenue']['meta']['permission']);

        // What was sold is theirs to see. What it would become is not.
        $line = $this->lineOf($answer['legal_impact'], $limit);
        self::assertSame('100000.000', $line['measured']['value']);
        self::assertNull($line['crossed']);
        self::assertStringNotContainsString('130000.000', (string) json_encode($answer));
    }

    #[Test]
    public function revenue_without_profit_withholds_the_tax_that_would_give_the_profit_away(): void
    {
        $this->profitTax();
        $answer = $this->growth($this->planner([$this->companyId], without: [Permissions::FINANCE_VIEW_PROFIT]), '30');

        self::assertSame('130000.000', $answer['financial']['scenario']['revenue']['value']);
        self::assertNull($answer['financial']['statutory_tax']['scenario']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $answer['financial']['statutory_tax']['scenario']['reason']);
        self::assertSame([], $answer['financial']['statutory_tax']['trace']);
    }

    // ─────────────────────────────── sales moved between two ──────────────────────────────────

    #[Test]
    public function moving_sales_shows_both_companies_before_and_after(): void
    {
        $limits = $this->pack($this->home, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '60000', 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => 'turnover']],
            'vat.large' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '90000', 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => 'turnover']],
        ]);

        $planner = $this->planner([$this->companyId, $this->secondId]);
        $answer = $this->move($planner, '25', '?companies=all');

        [$from, $to] = [$answer['financial']['from'], $answer['financial']['to']];
        self::assertSame(['75000.000', '45000.000', '5000.000'], [
            $from['scenario']['revenue']['value'], $from['scenario']['cost_of_sales']['value'], $from['scenario']['net_profit']['value'],
        ]);
        self::assertSame(['65000.000', '25000.000', '35000.000'], [
            $to['scenario']['revenue']['value'], $to['scenario']['cost_of_sales']['value'], $to['scenario']['net_profit']['value'],
        ]);

        // What leaves one arrives at the other: together they earn what they earned before.
        self::assertSame(0, bccomp(
            bcadd($from['baseline']['net_profit']['value'], $to['baseline']['net_profit']['value'], 3),
            bcadd($from['scenario']['net_profit']['value'], $to['scenario']['net_profit']['value'], 3),
            3,
        ));

        [$left, $right] = $answer['comparisons'];

        // 100,000 falls to 75,000 and out of the larger limit; 40,000 rises to 65,000 and into the
        // smaller one.
        self::assertSame('only_first', array_column($left['rows'], 'effect', 'rule_key')['vat.large']);
        self::assertSame('both', array_column($left['rows'], 'effect', 'rule_key')['vat.registration']);
        self::assertSame('only_second', array_column($right['rows'], 'effect', 'rule_key')['vat.registration']);
        self::assertTrue($this->lineOf($answer['legal_impact'], $limits['vat.registration'], 'to')['crossed']);

        // No rule about dealings inside a group is approved here, and that is said on both sides.
        $inside = array_values(array_filter($answer['legal_impact'], static fn (array $e): bool => ($e['category'] ?? null) === 'intercompany'));
        self::assertSame(['from', 'to'], array_column($inside, 'side'));
        self::assertSame(['unknown', 'unknown'], array_column($inside, 'applies'));
    }

    #[Test]
    public function a_reader_of_one_company_is_shown_nothing_of_the_other(): void
    {
        $limit = $this->limit('60000');

        $author = $this->planner([$this->companyId, $this->secondId]);
        $id = $this->saved($author, LegalScenarioType::RELOCATION, $this->moving('25'), [...self::YEAR, 'shared' => true], '?companies=all');

        // Sharing the question shares neither company, so a reader of one does not find it.
        $reader = $this->planner([$this->secondId]);
        $this->outcomeOf($reader, $id)->assertNotFound();

        // The answer keeps the two apart by itself as well, whoever comes to be shown it.
        WhatIfScenario::addGlobalScope(LegalScenarioScope::class, static fn (): null => null);
        $given = $this->outcomeOf($reader, $id)->assertOk();
        $answer = $given->json('data');

        // Both companies exist, so a move is not about one that nobody has formed.
        self::assertFalse($given->json('meta.scenario.is_about_a_prospect'));

        [$from, $to] = $answer['legs'];
        self::assertFalse($from['reachable']);
        self::assertNull($from['name']);
        self::assertTrue($to['reachable']);

        // Not the other company's sales, nor the quarter of them that would arrive.
        $said = (string) json_encode($answer);

        foreach (['First Entity', '100000', '75000', '25000.000', '65000'] as $theirs) {
            self::assertStringNotContainsString($theirs, $said, $theirs.' reached somebody who may not see the first company');
        }

        // What would arrive is not known to them, so neither is whether their own limit is passed.
        // It is not answered as though nothing would arrive.
        $line = $this->lineOf($answer['legal_impact'], $limit, 'to');
        self::assertSame('40000.000', $line['measured']['value']);
        self::assertNull($line['crossed']);

        self::assertNull($answer['financial']['revenue']['value']);
        self::assertSame('from', $answer['financial']['side']);
    }

    #[Test]
    public function two_odoo_databases_are_never_added_together(): void
    {
        $this->limit('60000');
        $elsewhere = DB::table('odoo_connections')->insertGetId([
            ...(array) DB::table('odoo_connections')->where('id', $this->connectionId)->first(['provider', 'is_active', 'timeout_seconds', 'max_concurrency', 'max_retries', 'page_size', 'circuit_state', 'consecutive_failures', 'health_state']),
            'name' => 'Another database', 'base_url' => 'https://other-tenant.odoo.example', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['companies' => ['id', $this->secondId], 'legal_entity_companies' => ['company_id', $this->secondId], 'invoices' => ['company_id', $this->secondId], 'invoice_items' => ['company_id', $this->secondId], 'accounting_entries' => ['company_id', $this->secondId], 'accounting_entry_lines' => ['company_id', $this->secondId]] as $table => [$column, $value]) {
            DB::table($table)->where($column, $value)->update(['odoo_connection_id' => $elsewhere]);
        }

        $answer = $this->move($this->planner([$this->companyId, $this->secondId]), '25', '?companies=all');

        self::assertSame('75000.000', $answer['financial']['from']['scenario']['revenue']['value']);
        self::assertSame('40000.000', $answer['financial']['to']['baseline']['revenue']['value']);
        self::assertNull($answer['financial']['to']['scenario']['revenue']['value']);
        self::assertStringContainsString('never added together', $answer['financial']['to']['scenario']['revenue']['detail']);
    }

    // ─────────────────────────── how far the answer moves with an input ───────────────────────

    #[Test]
    public function the_tax_has_its_own_line_of_sensitivity_and_an_input_with_no_range_says_why(): void
    {
        $this->profitTax();
        $answer = $this->growth($this->planner([$this->companyId]), '10');

        // Sales held on either side of ten per cent, each with the tax the same bands would charge.
        $volume = collect($answer['financial']['sensitivity'])->firstWhere('lever', 'sales_volume');
        self::assertNotNull($volume);
        $taxes = array_map(static fn (array $point): ?string => $point['statutory_tax']['value'] ?? null, $volume['points']);
        self::assertNotContains(null, $taxes);
        self::assertSame($taxes, collect($taxes)->sort(static fn (string $a, string $b): int => bccomp($a, $b, 3))->values()->all(), 'more sales, less tax');

        $limits = $this->limit('100000');
        $crossing = $this->answered($this->planner([$this->companyId]), LegalScenarioType::THRESHOLD_CROSSING, [
            'jurisdiction_ids' => [$this->home->id], 'supposed_turnover' => '95000', 'currency' => 'KWD',
        ]);
        $turnover = collect($crossing['sensitivity'])->firstWhere('input', 'supposed_turnover');
        $crossed = array_column($turnover['points'], 'limits_crossed', 'change_percent');
        self::assertSame(0, $crossed['0']);
        self::assertSame(1, $crossed['10'], '104,500 passes a limit of 100,000');
        self::assertNotNull($limits);

        // Goods or a service: one thing or the other, so there is no range around it.
        $market = $this->answered($this->planner([$this->companyId]), LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$this->home->id], 'product_kind' => 'goods',
        ]);
        $kind = collect($market['sensitivity'])->firstWhere('input', 'product_kind');
        self::assertSame([], $kind['points']);
        self::assertNotSame('', trim((string) $kind['reason']));
        self::assertNotSame('', trim((string) $kind['reason_ar']));
    }

    /** @return array<string, LegalRuleVersion> */
    private function profitTax(): array
    {
        return $this->pack($this->home, 'corporate_tax', [
            'corporate_tax.first_band' => [RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'basis' => 'taxable_profit:0-10000:KWD']],
            'corporate_tax.above' => [RuleOutcome::RATE, ['rate' => '9.25', 'unit' => 'percent', 'basis' => 'taxable_profit:10000-:KWD']],
        ]);
    }

    private function limit(string $amount): LegalRuleVersion
    {
        return $this->pack($this->home, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => $amount, 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => 'turnover']],
        ])['vat.registration'];
    }

    /** A limit whose rule asks how much of what was sold is taxable. */
    private function limitOnTaxableSales(string $amount): LegalRuleVersion
    {
        return $this->pack($this->home, 'value_added_tax', [
            'vat.registration' => [
                RuleOutcome::REGISTRATION_THRESHOLD,
                ['amount' => $amount, 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year', 'measures' => DerivedFigure::TAXABLE_TURNOVER],
                ['compare' => ['input' => 'sold', 'op' => '>=', 'value' => $amount]],
                ['sold' => ['type' => 'decimal', 'source' => 'derived', 'unit' => 'currency:KWD', 'period' => 'calendar_year', 'derived_key' => DerivedFigure::TAXABLE_TURNOVER]],
            ],
        ])['vat.registration'];
    }

    /** @return array<string, mixed> */
    private function growth(User $planner, string $percent, array $range = self::YEAR, ?string $entity = 'first', string $query = ''): array
    {
        return $this->answered($planner, LegalScenarioType::SALES_GROWTH, ['jurisdiction_ids' => [$this->home->id]], [
            ...$range,
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => $percent]],
            ...($entity === null ? [] : ['legal_entity_id' => $this->entity->id]),
        ], $query);
    }

    /** @return array<string, mixed> */
    private function moving(string $share): array
    {
        return [
            'jurisdiction_ids' => [$this->home->id],
            'from_legal_entity_id' => $this->entity->id,
            'to_legal_entity_id' => $this->other->id,
            'moved_share_percent' => $share,
        ];
    }

    /** @return array<string, mixed> */
    private function move(User $planner, string $share, string $query): array
    {
        return $this->answered($planner, LegalScenarioType::RELOCATION, $this->moving($share), self::YEAR, $query);
    }
}

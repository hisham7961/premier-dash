<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * A scenario laid beside the bills a business already has.
 *
 * The ledger is the one the planning assumptions are tested on. As at 2026-07-15, thirty days by
 * month:
 *
 *   2026-07-01   closing 38,400.000
 *   2026-08-01   closing 33,400.000
 *
 * Importing goods worth 10,000 at 5% duty and 10% import tax on the value with the duty in it is
 * 500 and 1,050. Dated in August it takes 1,550 from the assumed balance of August and nothing from
 * any balance made of records.
 */
final class ScenarioCashFlowTest extends TestCase
{
    use AsksAScenario, BuildsACashLedger, RefreshDatabase;

    private Jurisdiction $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCashLedger();
        $this->home = $this->place('KW', 'Home');
    }

    #[Test]
    public function what_a_scenario_would_have_the_business_pay_is_assumed_and_never_recorded(): void
    {
        $reader = $this->treasurer();
        $plain = $this->statement($reader)->assertOk()->json('data');
        self::assertNull($plain['inputs']['legal_scenario']);
        self::assertSame(['0.000', '0.000'], array_column(array_column($plain['buckets'], 'supposed_outflow'), 'value'));

        $with = $this->statement($reader, $this->import($reader, ['expected_on' => '2026-08-10']))->assertOk()->json('data');

        // The recorded chain is what it was, to the last field.
        foreach (['opening_cash', 'closing_cash', 'minimum_cash', 'shortfalls'] as $recorded) {
            self::assertSame($plain[$recorded], $with[$recorded]);
        }

        self::assertSame(array_column($plain['buckets'], 'outflow'), array_column($with['buckets'], 'outflow'));

        // And the assumed one is less by the duty and the import tax, in the month they fall in.
        self::assertSame(['0.000', '1550.000'], array_column(array_column($with['buckets'], 'supposed_outflow'), 'value'));
        self::assertSame('38400.000', $with['buckets'][0]['closing_with_assumptions']['value']);
        self::assertSame('31850.000', $with['closing_cash_with_assumptions']['value']);
        self::assertSame(Stratum::ASSUMED, $with['stratum']);

        $scenario = $with['inputs']['legal_scenario'];
        self::assertSame(Stratum::ASSUMED, $scenario['stratum']);
        self::assertSame('1550.000', $scenario['expected_out']['value']);
        self::assertSame(['500.000', '1050.000'], array_column(array_column($scenario['items'], 'counted'), 'value'));

        foreach ($scenario['items'] as $item) {
            self::assertSame('estimated', $item['amount']['state']);
            self::assertSame('estimated', $item['counted']['state']);
            self::assertSame('in_window', $item['placement']);
        }
    }

    #[Test]
    public function a_payment_nobody_dated_is_listed_and_put_in_no_month(): void
    {
        $reader = $this->treasurer();
        $answer = $this->statement($reader, $this->import($reader))->assertOk()->json('data');

        self::assertSame(['0.000', '0.000'], array_column(array_column($answer['buckets'], 'supposed_outflow'), 'value'));
        self::assertSame($answer['closing_cash']['value'], $answer['closing_cash_with_assumptions']['value']);

        $scenario = $answer['inputs']['legal_scenario'];
        self::assertSame(2, $scenario['undated']);
        self::assertSame(['undated', 'undated'], array_column($scenario['items'], 'placement'));
        self::assertSame('500.000', $scenario['items'][0]['amount']['value'], 'listed with its amount, and in no balance');
        self::assertNotNull($scenario['items'][0]['why_undated']);
        self::assertNotNull($scenario['items'][0]['why_undated_ar']);
        self::assertContains('a_scenario_payment_has_no_date', array_column($answer['warnings'], 'code'));

        // One dated outside the window is outside, on either side of it.
        foreach (['2026-07-01' => 'before_the_statement_begins', '2027-07-01' => 'beyond_the_horizon'] as $on => $placement) {
            $outside = $this->statement($reader, $this->import($reader, ['expected_on' => $on]))->json('data');
            self::assertSame([$placement, $placement], array_column($outside['inputs']['legal_scenario']['items'], 'placement'));
            self::assertSame('0.000', $outside['inputs']['legal_scenario']['expected_out']['value']);
        }
    }

    #[Test]
    public function an_amount_the_reader_may_not_see_or_nobody_can_value_stops_the_balance(): void
    {
        $author = $this->treasurer();
        $id = $this->import($author, ['expected_on' => '2026-08-10'], ['shared' => true]);

        // A reader who may not see what is modelled: the balance stops where it would have fallen,
        // naming the permission, and no figure of it is anywhere in the answer.
        $reader = $this->treasurer(without: [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $answer = $this->statement($reader, $id)->assertOk();
        self::assertSame('not_permitted', $answer->json('data.buckets.1.supposed_outflow.reason'));
        self::assertNull($answer->json('data.closing_cash_with_assumptions.value'));
        self::assertSame('38400.000', $answer->json('data.buckets.0.closing_with_assumptions.value'));
        self::assertSame('33400.000', $answer->json('data.closing_cash.value'));

        foreach (['500.000', '1050.000', '1550.000', '31850.000'] as $figure) {
            self::assertStringNotContainsString($figure, $answer->getContent());
        }

        // A place with no approved rule. What it would charge is unknown, so the balance after it
        // is unknown, and it is not the balance with nothing to pay.
        $nowhere = $this->place('SA', 'Nowhere');
        $unknown = $this->saved($author, LegalScenarioType::IMPORT, [
            'jurisdiction_ids' => [$nowhere->id], 'customs_value' => '10000', 'currency' => 'KWD', 'classification_code' => '0000.00', 'expected_on' => '2026-08-10',
        ]);
        $answer = $this->statement($author, $unknown)->assertOk()->json('data');
        self::assertNull($answer['closing_cash_with_assumptions']['value']);
        self::assertSame('33400.000', $answer['closing_cash']['value']);
    }

    #[Test]
    public function a_range_is_counted_at_its_top_and_says_so(): void
    {
        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->home->id, 'dimension' => 'formation_cost',
            'statement' => 'What forming a company costs.', 'statement_ar' => 'تكلفة تأسيس شركة.',
            'amount_low' => '900', 'amount_high' => '1200', 'currency' => 'KWD', 'as_of' => '2026-04-01',
            'provenance' => 'observed', 'needs_expert_verification' => true, 'recorded_at' => now(),
        ]);
        $this->law();
        $reader = $this->treasurer();
        $id = $this->saved($reader, LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->home->id], 'entity_form' => 'company', 'expected_on' => '2026-07-20',
        ]);

        $answer = $this->statement($reader, $id)->assertOk()->json('data');
        self::assertSame('1200.000', $answer['buckets'][0]['supposed_outflow']['value']);

        [$item] = $answer['inputs']['legal_scenario']['items'];
        self::assertTrue($item['counted_at_the_top_of_its_range']);
        self::assertSame('900.000', $item['amount']['low']);
        self::assertSame('1200.000', $item['amount']['high']);
    }

    #[Test]
    public function another_currency_is_converted_at_a_rate_there_is_or_not_at_all(): void
    {
        $reader = $this->treasurer();
        $id = $this->import($reader, ['expected_on' => '2026-08-10', 'currency' => 'USD']);

        $answer = $this->statement($reader, $id)->assertOk()->json('data');
        self::assertSame('missing_exchange_rate', $answer['buckets'][1]['supposed_outflow']['reason']);
        self::assertNull($answer['closing_cash_with_assumptions']['value']);
    }

    #[Test]
    public function a_scenario_out_of_reach_or_out_of_date_is_refused_and_not_left_out(): void
    {
        $author = $this->treasurer();
        $rules = $this->law();
        $id = $this->saved($author, LegalScenarioType::IMPORT, [
            'jurisdiction_ids' => [$this->home->id], 'customs_value' => '10000', 'currency' => 'KWD', 'expected_on' => '2026-08-10',
        ]);

        // Somebody else's, unshared.
        $this->statement($this->treasurer(), $id)->assertNotFound();
        $this->statement($this->treasurer(without: [Permissions::LEGAL_VIEW]), $id)->assertNotFound();
        $this->statement($author, 987654)->assertNotFound();

        // One whose rules have changed since it was last answered.
        $this->outcomeOf($author, $id)->assertOk();
        $this->travel(5)->seconds();
        $this->supersedeApprovedRule($rules['customs.duty'], ['rate' => '9', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'], effectiveFrom: '2026-03-01');
        $this->statement($author, $id)->assertStatus(422)->assertJsonPath('problems', ['a_pinned_rule_version_is_no_longer_in_force'])->assertJsonPath('details.0.code', 'a_pinned_rule_version_is_no_longer_in_force');

        // One about an entity whose company is not in this statement is not there, as it is nowhere
        // else in the centre while that company is not selected.
        $elsewhere = $this->entityIn('Second Entity', $this->home, $this->otherCompanyId, 'KWD');
        $both = $this->treasurer(companies: [$this->companyId, $this->otherCompanyId]);
        $about = $this->saved($both, LegalScenarioType::NEW_ACTIVITY, ['jurisdiction_ids' => [$this->home->id], 'activity_codes' => ['trading']], ['legal_entity_id' => $elsewhere->id], '?companies=all');
        $this->statement($both, $about)->assertNotFound();
    }

    /** @return array<string, LegalRuleVersion> */
    private function law(): array
    {
        return $this->pack($this->home, 'customs_and_trade', [
            'customs.duty' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value']],
            'customs.import_tax' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'customs_value_plus_duty']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $legal
     * @param  array<string, mixed>  $more
     */
    private function import(User $author, array $legal = [], array $more = []): int
    {
        if (! LegalRuleVersion::query()->exists()) {
            $this->law();
        }

        return $this->saved($author, LegalScenarioType::IMPORT, [
            'jurisdiction_ids' => [$this->home->id], 'customs_value' => '10000', 'currency' => 'KWD', 'classification_code' => '0000.00', ...$legal,
        ], $more);
    }

    /** Somebody who may see every part of a cash statement, and plan. */
    private function treasurer(array $without = [], ?array $companies = null): User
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
        ], $without)), $companies ?? [$this->companyId]);
    }

    private function statement(User $reader, ?int $scenario = null): TestResponse
    {
        return $this->actingAs($reader)->getJson('/api/v1/analytics/cash-flow?'.http_build_query(array_filter([
            'horizon' => 30, 'grain' => 'month', 'basis' => Stratum::CONFIRMED, 'legal_scenario' => $scenario,
        ])));
    }
}

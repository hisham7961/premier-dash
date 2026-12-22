<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\TestCase;

/**
 * A plan for an emirate answers to the emirate and to the country above it.
 *
 * The obligation engine already reads the law that way for a company that exists. Anything that asks
 * about the same place without one has to be told the same, or a plan for Dubai is told that nothing
 * is asked there while the country's rules are on file. Every rule here is invented.
 */
final class LawOfAPlaceTest extends TestCase
{
    use AsksAScenario, RefreshDatabase;

    private Jurisdiction $country;

    private Jurisdiction $emirate;

    /** @var list<int> */
    private array $companyIds;

    /** @var array<string, LegalRuleVersion> */
    private array $national;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id];

        $this->country = $this->place('AE', 'United Arab Emirates');
        $this->emirate = Jurisdiction::query()->create([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $this->country->id,
            'name' => 'Dubai', 'name_ar' => 'دبي', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->national = $this->pack($this->country, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, [
                'amount' => '150000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER,
            ]],
            'vat.return' => [RuleOutcome::FILING_REQUIREMENT, ['form' => 'V-1', 'frequency' => 'quarter']],
        ]);
    }

    #[Test]
    public function a_plan_for_an_emirate_is_answered_by_its_own_rules_and_the_countrys(): void
    {
        $local = $this->pack($this->emirate, 'company_formation', ['formation.register' => [RuleOutcome::APPLICABILITY, []]]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->emirate->id], 'entity_form' => 'LLC', 'supposed_turnover' => '400000', 'currency' => 'AED',
        ]);

        self::assertSame('yes', $this->lineOf($answer['legal_impact'], $local['formation.register'])['applies']);
        self::assertTrue($this->lineOf($answer['legal_impact'], $this->national['vat.registration'])['crossed']);
        self::assertSame('3 duties would apply', $answer['headline']['statement']);
    }

    #[Test]
    public function one_national_duty_is_counted_once_when_the_country_is_asked_about_too(): void
    {
        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->emirate->id, $this->country->id], 'entity_form' => 'LLC',
        ]);

        $filing = array_column($answer['counts'], null, 'category')['filing'];
        self::assertSame([1, [(int) $this->national['vat.return']->id]], [$filing['would_apply'], $filing['would_apply_rule_version_ids']]);
    }

    #[Test]
    public function a_form_offers_the_codes_the_country_names_and_says_that_the_place_is_covered(): void
    {
        $this->pack($this->country, 'licensing', ['licence.trade' => [
            RuleOutcome::APPLICABILITY, [],
            ['in' => ['input' => 'activity_code', 'values' => ['4649']]],
            ['activity_code' => $this->supplied('string')],
        ]]);
        $planner = $this->planner($this->companyIds);

        $codes = $this->actingAs($planner)->getJson('/api/v1/legal/simulation-vocabulary?as_of=2026-06-15&jurisdiction_ids[]='.$this->emirate->id)->assertOk();
        self::assertSame(['4649'], array_column($codes->json('data.activity_codes'), 'code'));

        $this->country->forceFill(['coverage_status' => 'active'])->save();
        $this->place('OM', 'Oman');

        $places = array_column($this->getJson('/api/v1/legal/expansion-choices')->assertOk()->json('data.places'), null, 'name');
        self::assertSame(['United Arab Emirates', true], [$places['Dubai']['within'], $places['Dubai']['is_covered']]);
        self::assertFalse($places['Oman']['is_covered']);
    }

    #[Test]
    public function a_comparison_quotes_the_countrys_rates_for_a_city_in_it(): void
    {
        $this->pack($this->country, 'corporate_tax', ['corporate_tax.standard' => [RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent']]]);
        $this->country->forceFill(['coverage_status' => 'active'])->save();
        $oman = $this->place('OM', 'Oman');
        Currency::query()->firstOrCreate(['code' => 'AED'], ['name' => 'AED', 'symbol' => 'AED', 'decimal_places' => 2]);

        $planner = $this->planner($this->companyIds);
        $study = $this->actingAs($planner)->postJson('/api/v1/legal/expansion-studies', [
            'title' => 'Where next', 'title_ar' => 'أين نتوسّع', 'reporting_currency' => 'AED',
            'jurisdiction_ids' => [$this->emirate->id, $oman->id],
            'profile' => ['activities' => ['trade'], 'owner_nationalities' => ['KW'], 'intended_ownership_percent' => '100'],
        ])->assertCreated()->json('data');

        self::assertSame([true, false], array_column($study['places'], 'is_covered'));

        $matrix = $this->getJson('/api/v1/legal/expansion-studies/'.$study['id'].'/comparison')->assertOk()->json('data');
        [$dubai, $elsewhere] = $matrix['jurisdictions'];
        self::assertSame([true, true, false, false], [$dubai['contributes'], $dubai['has_rules'], $elsewhere['contributes'], $elsewhere['has_rules']]);

        $rates = [];

        foreach ($matrix['dimensions'] as $row) {
            foreach ($row['dimension'] === 'taxes' ? $row['cells'][$this->emirate->id]['rules']['groups'] : [] as $group) {
                $rates = [...$rates, ...array_column($group['lines'] ?? [], 'rate')];
            }
        }

        self::assertSame(['9'], $rates);
    }

    #[Test]
    public function a_company_in_an_emirate_is_measured_against_the_countrys_limit(): void
    {
        $entity = $this->entityOf('Cedarline Dubai', $this->emirate, $this->companyIds[0], 'AED');

        $position = app(ThresholdPosition::class)->for($entity, CarbonImmutable::parse('2026-06-15'));

        self::assertSame([(int) $this->national['vat.registration']->id], array_column($position['thresholds'], 'rule_version_id'));
        self::assertNull($position['problem']);
    }

    #[Test]
    public function what_a_country_asks_is_not_asked_of_its_neighbour(): void
    {
        $elsewhere = $this->place('OM', 'Oman');

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$elsewhere->id], 'entity_form' => 'LLC',
        ]);

        self::assertSame([], array_values(array_filter(array_column($answer['legal_impact'], 'rule_version_id'))));
        self::assertSame('No approved rule says anything about this', $answer['headline']['statement']);
    }
}

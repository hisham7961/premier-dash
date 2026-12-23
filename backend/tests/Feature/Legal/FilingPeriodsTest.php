<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * For which periods a company files: what an authority gave its registration goes before the rule.
 */
final class FilingPeriodsTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00', 'UTC'));
    }

    #[Test]
    public function a_company_given_quarters_is_asked_by_the_quarter_and_dated_by_the_quarters_end(): void
    {
        $this->monthlyReturn();
        $this->registered(['filing_frequency' => 'quarter', 'filing_periods_from' => '2026-02-01']);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $duty = $this->only();

        self::assertSame(['2026-11-to-2027-01', '2026-11-01', '2027-01-31'], [
            $duty->period_key, $duty->period_start?->toDateString(), $duty->period_end?->toDateString(),
        ]);
        self::assertSame('2027-02-28', $duty->due_on?->toDateString(), 'twenty-eight days after the quarter, not after the month');
        self::assertSame('quarter', $duty->periodGiven()['every'] ?? null);
    }

    #[Test]
    public function quarters_nobody_recorded_the_start_of_are_shown_without_a_date(): void
    {
        $this->monthlyReturn();
        $this->registered(['filing_frequency' => 'quarter']);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $duty = $this->only();

        self::assertSame('2026-Q4', $duty->period_key);
        self::assertNull($duty->due_on);
        self::assertSame(FilingCycles::NO_FIRST_DAY, $duty->applicability_reason['deadline'] ?? null);
    }

    #[Test]
    public function what_was_filed_keeps_its_period_and_what_is_open_gives_way(): void
    {
        $this->monthlyReturn();
        $here = $this->registered();
        $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2026-11-20'));
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(['2026-11', '2026-12'], $this->periods());
        $this->obligations()->where('period_key', '2026-11')->update(['lifecycle_state' => LegalObligation::SUBMITTED]);

        $here->forceFill(['filing_frequency' => 'quarter', 'filing_periods_from' => '2026-10-01'])->save();
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(['2026-11', '2026-12', '2026-Q4'], $this->periods());
        self::assertSame(LegalObligation::SUBMITTED, $this->obligations()->where('period_key', '2026-11')->value('lifecycle_state'));

        $gone = $this->obligations()->where('period_key', '2026-12')->firstOrFail();
        self::assertSame([LegalObligation::CLOSED, ObligationRegistry::OTHER_PERIODS], [$gone->lifecycle_state, $gone->closure_reason]);
    }

    #[Test]
    public function two_registrations_in_places_inside_it_that_disagree_leave_the_rule_as_it_is(): void
    {
        $this->monthlyReturn();
        $another = Jurisdiction::query()->create(['code' => 'AE-ZZ', 'name' => 'Example emirate', 'name_ar' => 'إمارة (مثال)'] + $this->subJurisdiction()->only(['parent_id', 'level', 'country_code', 'coverage_status', 'created_by']));
        $this->registered(['jurisdiction_id' => $this->subJurisdiction()->id, 'filing_frequency' => 'quarter', 'filing_periods_from' => '2026-01-01']);
        $this->registered(['jurisdiction_id' => $another->id, 'number' => 'EXAMPLE-2', 'filing_frequency' => 'year', 'filing_periods_from' => '2026-01-01']);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame('2026-12', $this->only()->period_key);
    }

    #[Test]
    public function a_part_of_the_companys_own_year_is_cut_from_the_year_it_recorded(): void
    {
        self::assertNull(ObligationPeriod::containing('fiscal_quarter', $this->asOf(), $this->entity()));

        $this->fact(LegalFactKey::FISCAL_PERIOD, ['start_month' => 4, 'start_day' => 1]);

        $quarter = ObligationPeriod::containing('fiscal_quarter', $this->asOf(), $this->entity());
        self::assertSame(['FY2026-Q3', '2026-10-01', '2026-12-31'], [$quarter?->key, $quarter?->start?->toDateString(), $quarter?->end?->toDateString()]);

        $half = ObligationPeriod::containing('fiscal_half_year', $this->asOf(), $this->entity());
        self::assertSame(['FY2026-H2', '2026-10-01', '2027-03-31'], [$half?->key, $half?->start?->toDateString(), $half?->end?->toDateString()]);
        self::assertSame('2026-10-01', ObligationPeriod::dayIn('FY2026-H2', $this->entity())?->toDateString());
    }

    /** @return list<LegalRuleVersion> */
    private function monthlyReturn(): array
    {
        $this->jurisdiction()->forceFill(['timezone' => 'Asia/Dubai'])->save();

        // The rule that dates it first: a return names a rule its pack already has.
        return $this->activeFilingRules([
            [
                'expression' => ['always' => true], 'outcome' => ['anchor' => 'period_end', 'offset_days' => 28],
                'ruleOverrides' => ['key' => 'vat.return.due', 'kind' => RuleOutcome::DUE_DATE, 'title' => 'When it is due', 'title_ar' => 'موعد التقديم'],
            ],
            ['expression' => ['always' => true], 'outcome' => ['form' => 'EXAMPLE-1', 'frequency' => 'month', 'dated_by' => 'vat.return.due']],
        ]);
    }

    /** @param  array<string, mixed>  $over */
    private function registered(array $over = []): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create($over + [
            'legal_entity_id' => $this->entity()->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'kind' => 'vat',
            'number' => 'EXAMPLE-1',
            'status' => 'active',
            'provenance' => 'asserted',
            'effective_from' => '2026-01-01',
        ]);
    }

    /** @return list<string> */
    private function periods(): array
    {
        return $this->obligations()->orderBy('period_key')->pluck('period_key')->all();
    }
}

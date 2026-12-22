<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Models\Company;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * When a company's own year runs, worked by hand for the years that are easy to get wrong.
 */
final class FiscalCalendarTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
    }

    #[Test]
    public function a_year_that_opens_in_april_is_cut_into_its_own_quarters_and_months(): void
    {
        $entity = $this->entityWhoseYearOpens(4, 1);

        $this->assertSame(['FY2025', '2025-04-01', '2026-03-31', null], $this->yearOn($entity, '2026-03-31'));
        $this->assertSame(['FY2026', '2026-04-01', '2027-03-31', null], $this->yearOn($entity, '2026-04-01'));

        $this->assertSame(
            [['FY2025-Q1', '2025-04-01', '2025-06-30'], ['FY2025-Q2', '2025-07-01', '2025-09-30'], ['FY2025-Q3', '2025-10-01', '2025-12-31'], ['FY2025-Q4', '2026-01-01', '2026-03-31']],
            $this->periods($entity, '2025-04-01', '2026-03-31', FiscalCalendar::QUARTER),
        );
        $this->assertSame(['FY2025-M11', '2026-02-01', '2026-02-28'], $this->bounds(FiscalCalendar::of($entity)->named('FY2025-M11')));
        $this->assertNull(FiscalCalendar::of($entity)->named('FY2025-Q5'));
    }

    #[Test]
    public function a_first_period_is_as_long_as_the_company_made_it(): void
    {
        // Formed in August and first closed at the end of the next year: seventeen months.
        $entity = $this->entityWhoseYearOpens(1, 1, ['formation_date' => '2025-08-15'], ['first_from' => '2025-08-15', 'first_to' => '2026-12-31'], from: '2025-08-15');

        $first = ['FY2025-to-2026-12-31', '2025-08-15', '2026-12-31', FiscalCalendar::FIRST_PERIOD];
        $this->assertSame($first, $this->yearOn($entity, '2025-08-15'));
        $this->assertSame($first, $this->yearOn($entity, '2026-12-31'));
        $this->assertSame(['FY2027', '2027-01-01', '2027-12-31', null], $this->yearOn($entity, '2027-01-01'));

        // Nothing was owed before there was a company to owe it.
        $this->assertNull(FiscalCalendar::of($entity)->yearOf('2025-08-14'));
    }

    #[Test]
    public function a_company_formed_during_a_year_has_a_short_one_and_the_reason_is_said(): void
    {
        $entity = $this->entityWhoseYearOpens(1, 1, ['formation_date' => '2025-10-20'], from: '2025-10-20');

        $this->assertSame(['FY2025-to-2025-12-31', '2025-10-20', '2025-12-31', FiscalCalendar::FORMED_DURING], $this->yearOn($entity, '2025-11-01'));
        // The one quarter it traded in is still the fourth.
        $this->assertSame([['FY2025-Q4', '2025-10-20', '2025-12-31']], $this->periods($entity, '2025-01-01', '2025-12-31', FiscalCalendar::QUARTER));
        $this->assertSame(['FY2026', '2026-01-01', '2026-12-31', null], $this->yearOn($entity, '2026-06-01'));
    }

    #[Test]
    public function moving_the_year_end_leaves_a_short_year_between_the_two(): void
    {
        $entity = $this->entityWhoseYearOpens(1, 1, from: '2024-01-01', more: ['effective_to' => '2026-06-30']);
        $this->factOn($entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => 7, 'start_day' => 1], '2026-07-01');

        $this->assertSame(
            [
                ['FY2025', '2025-01-01', '2025-12-31'],
                ['FY2026-to-2026-06-30', '2026-01-01', '2026-06-30'],
                ['FY2026', '2026-07-01', '2027-06-30'],
            ],
            $this->periods($entity, '2025-01-01', '2027-06-30', FiscalCalendar::YEAR),
        );
        $this->assertSame(FiscalCalendar::YEAR_END_MOVED, FiscalCalendar::of($entity)->yearOf('2026-03-01')?->because);
        // Both are found by name, though they open in the same calendar year.
        $this->assertSame(['FY2026', '2026-07-01', '2027-06-30'], $this->bounds(FiscalCalendar::of($entity)->named('FY2026')));
        $this->assertSame(['FY2026-to-2026-06-30', '2026-01-01', '2026-06-30'], $this->bounds(FiscalCalendar::of($entity)->named('FY2026-to-2026-06-30')));
    }

    #[Test]
    public function every_day_is_in_exactly_one_period_whatever_the_calendar_has_been_through(): void
    {
        $entity = $this->entityWhoseYearOpens(2, 29, ['formation_date' => '2022-11-05'], from: '2022-11-05', more: ['effective_to' => '2025-09-14']);
        $this->factOn($entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => 9, 'start_day' => 15], '2025-09-15');
        $calendar = FiscalCalendar::of($entity);

        foreach (FiscalCalendar::GRAINS as $grain) {
            $expected = CarbonImmutable::parse('2022-11-05');
            $names = [];

            foreach ($calendar->between('2022-11-05', '2027-09-14', $grain) as $period) {
                $this->assertSame($expected->toDateString(), $period->from->toDateString(), $grain.' leaves a day out or counts one twice at '.$period->name);
                $this->assertTrue($period->to >= $period->from, $period->name);
                $expected = $period->to->addDay();
                $names[] = $period->name;
            }

            $this->assertSame('2027-09-15', $expected->toDateString(), $grain);

            if ($grain === FiscalCalendar::YEAR) {
                $this->assertSame(array_unique($names), $names);
            }
        }
    }

    #[Test]
    public function a_year_recorded_long_after_it_opened_is_still_a_whole_year(): void
    {
        // Somebody typed it in October. The year did not begin in October.
        $entity = $this->entityWhoseYearOpens(1, 1, from: '2026-10-05');

        $this->assertSame(['FY2026', '2026-01-01', '2026-12-31', null], $this->yearOn($entity, '2026-10-05'));
    }

    #[Test]
    public function nobody_having_said_is_no_calendar_and_never_january(): void
    {
        $entity = $this->entityOf($this->company);

        $this->assertNull(FiscalCalendar::of($entity)->yearOf('2026-05-01'));
        $this->assertSame([], FiscalCalendar::of($entity)->between('2025-01-01', '2026-12-31'));

        $answer = $this->actingAs($this->readerOf($this->company))->getJson($this->entityUrl($entity, 'calendar', 'from=2026-01-01&to=2026-12-31'))->assertOk();
        $answer->assertJsonPath('data', [])->assertJsonPath('meta.is_recorded', false);
        $this->assertSame('Nobody has recorded when the financial year opens.', $answer->json('meta.text'));
        $this->assertSame('لم يدوّن أحد متى تبدأ السنة المالية.', $answer->json('meta.text_ar'));
    }

    #[Test]
    public function a_duty_owed_for_a_year_is_owed_for_the_companys_own_year(): void
    {
        $entity = $this->entityWhoseYearOpens(1, 1, from: '2024-01-01', more: ['effective_to' => '2026-06-30']);
        $this->factOn($entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => 7, 'start_day' => 1], '2026-07-01');

        $period = ObligationPeriod::containing('fiscal_year', CarbonImmutable::parse('2026-05-10'), $entity);

        $this->assertSame(['FY2026-to-2026-06-30', '2026-01-01', '2026-06-30'], [$period?->key, $period?->start?->toDateString(), $period?->end?->toDateString()]);
        // It is half of an obligation's identity, in a column of this width.
        $this->assertLessThanOrEqual(32, strlen((string) $period?->key));
    }

    #[Test]
    public function a_named_period_is_answered_over_the_api_with_its_bounds_and_the_reason(): void
    {
        $entity = $this->entityWhoseYearOpens(4, 1, ['formation_date' => '2025-08-01'], ['grain' => 'quarter'], from: '2025-08-01');
        $this->actingAs($this->readerOf($this->company));

        $this->getJson($this->entityUrl($entity, 'calendar', 'name=FY2025-Q2'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.from', '2025-08-01')
            ->assertJsonPath('data.0.to', '2025-09-30')
            ->assertJsonPath('data.0.is_whole', false)
            ->assertJsonPath('data.0.because', 'formed_during_it')
            ->assertJsonPath('meta.reporting_grain', 'quarter');

        $this->getJson($this->entityUrl($entity, 'calendar', 'grain=week'))->assertUnprocessable()->assertJsonPath('problems', ['not_on_the_list:grain']);
        $this->getJson($this->entityUrl($entity, 'calendar', 'from=2026-02-30'))->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $who
     * @param  array<string, mixed>  $also
     * @param  array<string, mixed>  $more
     */
    private function entityWhoseYearOpens(int $month, int $day, array $who = [], array $also = [], string $from = '2020-01-01', array $more = []): LegalEntity
    {
        $entity = $this->entityOf($this->company, $who);
        $this->factOn($entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => $month, 'start_day' => $day] + $also, $from, $more);

        // A calendar is read by a person, under their own reach.
        $this->actingIn($this->readerOf($this->company));

        return $entity;
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string} */
    private function yearOn(LegalEntity $entity, string $day): array
    {
        $year = FiscalCalendar::of($entity)->yearOf($day);

        return [$year?->name, $year?->from->toDateString(), $year?->to->toDateString(), $year?->because];
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function periods(LegalEntity $entity, string $from, string $to, string $grain): array
    {
        return array_map($this->bounds(...), FiscalCalendar::of($entity)->between($from, $to, $grain));
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} */
    private function bounds(mixed $period): array
    {
        return [$period?->name, $period?->from->toDateString(), $period?->to->toDateString()];
    }
}

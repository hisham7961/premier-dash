<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Models\ReportSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Five cadences, and one distinct turn for each day, week, month, quarter and year. */
final class ReportCadenceTest extends TestCase
{
    #[Test]
    public function there_are_five_cadences_and_each_names_its_own_turn(): void
    {
        $this->assertSame(['daily', 'weekly', 'monthly', 'quarterly', 'annual'], ReportSchedule::CADENCES);

        $slot = static fn (string $cadence, string $on): string => (new ReportSchedule(['cadence' => $cadence]))
            ->slotFor(CarbonImmutable::parse($on.' 09:00', 'Asia/Kuwait'));

        $this->assertSame('2027-Q1', $slot('quarterly', '2027-01-01'));
        $this->assertSame('2027-Q1', $slot('quarterly', '2027-03-31'));
        $this->assertSame('2027-Q2', $slot('quarterly', '2027-04-01'));
        $this->assertSame('2027', $slot('annual', '2027-01-05'));
        $this->assertSame('2027', $slot('annual', '2027-12-31'));
        $this->assertSame('2027-03', $slot('monthly', '2027-03-31'));
    }

    #[Test]
    public function a_quarterly_report_is_due_on_four_days_of_a_year_and_an_annual_one_on_one(): void
    {
        $dueOn = static function (string $cadence): array {
            $schedule = new ReportSchedule(['cadence' => $cadence, 'hour' => 7, 'day_of_month' => 5]);
            $days = [];

            for ($day = CarbonImmutable::parse('2027-01-01 08:00', 'Asia/Kuwait'); $day->year === 2027; $day = $day->addDay()) {
                if ($schedule->isDue($day)) {
                    $days[] = $day->toDateString();
                }
            }

            return $days;
        };

        $this->assertSame(['2027-01-05', '2027-04-05', '2027-07-05', '2027-10-05'], $dueOn('quarterly'));
        $this->assertSame(['2027-01-05'], $dueOn('annual'));
        $this->assertCount(12, $dueOn('monthly'));

        $early = new ReportSchedule(['cadence' => 'annual', 'hour' => 7, 'day_of_month' => 5]);
        $this->assertFalse($early->isDue(CarbonImmutable::parse('2027-01-05 06:59', 'Asia/Kuwait')));
    }

    /** A turn is read in the business's own day: 22:30 in London on the last day of a year is already the next one in Kuwait. */
    #[Test]
    public function the_turn_is_the_business_day_and_not_the_servers(): void
    {
        $annual = new ReportSchedule(['cadence' => 'annual']);

        $this->assertSame('2027', $annual->slotFor(CarbonImmutable::parse('2026-12-31 22:30', 'UTC')));
    }
}

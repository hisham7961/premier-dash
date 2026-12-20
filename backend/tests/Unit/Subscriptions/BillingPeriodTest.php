<?php

declare(strict_types=1);

namespace Tests\Unit\Subscriptions;

use App\Domain\Business\Subscriptions\BillingPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * One month of a subscription, from a cycle that is not a month.
 *
 * §17 asks for recurring billing periods to be normalised correctly, and the whole of that word
 * is in two places: the arithmetic, and the honesty about which half of it is arithmetic. A
 * yearly plan restates exactly; a fortnightly one rests on the mean length of a month and is
 * reported as resting on it. Both are tested here, and so is the case that produces no figure
 * at all — a line with no recurrence, which §17 says must be excluded from recurring revenue
 * rather than treated as monthly.
 */
final class BillingPeriodTest extends TestCase
{
    // ── Reading Odoo's two vocabularies ────────────────────────────────────────────────

    /**
     * @return array<string, array{mixed, mixed, ?string, ?int}>
     */
    public static function vocabulary(): array
    {
        return [
            // Odoo 16 and older: recurring_rule_type + recurring_interval.
            'daily' => ['daily', 1, BillingPeriod::DAY, 1],
            'weekly' => ['weekly', 1, BillingPeriod::WEEK, 1],
            'monthly' => ['monthly', 1, BillingPeriod::MONTH, 1],
            'yearly' => ['yearly', 1, BillingPeriod::YEAR, 1],
            // Billed on the last day of the month is still a month long.
            'monthlylastday' => ['monthlylastday', 1, BillingPeriod::MONTH, 1],
            // A quarter is three months, and two quarters are six.
            'quarterly' => ['quarterly', 1, BillingPeriod::MONTH, 3],
            'quarterly twice' => ['quarterly', 2, BillingPeriod::MONTH, 6],
            'semesterly' => ['semesterly', 1, BillingPeriod::MONTH, 6],
            // Odoo 17 and newer: billing_period_unit + billing_period_value.
            'unit week' => ['week', 2, BillingPeriod::WEEK, 2],
            'unit month' => ['month', 3, BillingPeriod::MONTH, 3],
            'unit year' => ['year', 1, BillingPeriod::YEAR, 1],
            // Whatever case and spacing the database happens to hold.
            'untrimmed' => ['  Monthly  ', 1, BillingPeriod::MONTH, 1],
            // Numbers that arrive as strings or floats from JSON.
            'string interval' => ['month', '6', BillingPeriod::MONTH, 6],
            'float interval' => ['month', 6.0, BillingPeriod::MONTH, 6],
            'null interval' => ['month', null, BillingPeriod::MONTH, 1],
            // And everything that is not a cycle at all.
            'no recurrence' => [null, 1, null, null],
            'odoo false' => [false, 1, null, null],
            'empty' => ['', 1, null, null],
            'unknown word' => ['fortnightly', 1, null, null],
            'zero interval' => ['monthly', 0, null, null],
            'negative interval' => ['monthly', -3, null, null],
            'fractional interval' => ['month', 1.5, null, null],
        ];
    }

    #[Test]
    #[DataProvider('vocabulary')]
    public function it_reads_either_of_odoos_vocabularies(mixed $unit, mixed $interval, ?string $expectedUnit, ?int $expectedInterval): void
    {
        $period = BillingPeriod::tryFrom($unit, $interval);

        if ($expectedUnit === null) {
            self::assertNull($period, 'a cycle this class cannot read must not be guessed at');

            return;
        }

        self::assertNotNull($period);
        self::assertSame($expectedUnit, $period->unit);
        self::assertSame($expectedInterval, $period->interval);
    }

    // ── The arithmetic ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_year_restates_per_month_exactly(): void
    {
        $period = BillingPeriod::of(BillingPeriod::YEAR);

        self::assertSame('12.000000000000', (string) $period->monthsPerCycle());
        self::assertSame('100.000000', (string) $period->monthlyFrom('1200.00'));
        self::assertSame('1200.000000', (string) $period->annualFrom('1200.00'));
        self::assertTrue($period->isExactInMonths());
    }

    #[Test]
    public function a_quarter_is_three_months_and_not_a_quarter_of_a_year_rounded(): void
    {
        $period = BillingPeriod::tryFrom('quarterly', 1);

        self::assertNotNull($period);
        self::assertSame('3.000000000000', (string) $period->monthsPerCycle());
        self::assertSame('100.000000', (string) $period->monthlyFrom('300.00'));
        self::assertTrue($period->isExactInMonths());
    }

    #[Test]
    public function a_monthly_plan_is_its_own_monthly_figure(): void
    {
        $period = BillingPeriod::of(BillingPeriod::MONTH);

        self::assertSame('49.990000', (string) $period->monthlyFrom('49.99'));
        self::assertSame('599.880000', (string) $period->annualFrom('49.99'));
    }

    #[Test]
    public function a_multi_year_plan_divides_by_all_of_its_months(): void
    {
        $period = BillingPeriod::of(BillingPeriod::YEAR, 3);

        self::assertSame('36.000000000000', (string) $period->monthsPerCycle());
        self::assertSame('100.000000', (string) $period->monthlyFrom('3600.00'));
    }

    /**
     * The two conventional cycles, and the convention stated on the figure.
     *
     * A week is 7 ÷ 30.436875 of a month, so a weekly 100 is 438.13 a month rather than the
     * 433.33 that a 30-day month would give — a 1.1% difference, which on a book of recurring
     * revenue is not a rounding error.
     */
    #[Test]
    public function a_week_and_a_day_rest_on_the_mean_gregorian_month_and_say_so(): void
    {
        $weekly = BillingPeriod::of(BillingPeriod::WEEK);
        $daily = BillingPeriod::of(BillingPeriod::DAY);

        self::assertFalse($weekly->isExactInMonths());
        self::assertFalse($daily->isExactInMonths());

        // 100 a week is 100 x 30.436875 / 7 a month.
        self::assertSame('434.812500', (string) $weekly->monthlyFrom('100.00'));
        self::assertSame('3043.687500', (string) $daily->monthlyFrom('100.00'));

        // Twelve months of a weekly plan is 52.17750 weeks, the mean Gregorian year over seven.
        self::assertSame('5217.750000', (string) $weekly->annualFrom('100.00'));
    }

    #[Test]
    public function the_mean_month_is_the_calendars_own_and_not_thirty_days(): void
    {
        self::assertSame('30.436875', BillingPeriod::DAYS_PER_MONTH);

        // A unit of currency a day is 30.436875 a month, and 365.2425 a year: the mean Gregorian
        // year, which is what 30 days a month (360) and 365/12 (365) both miss.
        self::assertSame('30.436875', (string) BillingPeriod::of(BillingPeriod::DAY)->monthlyFrom('1'));
        self::assertSame('365.242500', (string) BillingPeriod::of(BillingPeriod::DAY)->annualFrom('1'));
    }

    // ── What the figure is, and what it is not ─────────────────────────────────────────

    #[Test]
    public function annual_is_twelve_months_of_the_monthly_figure_whatever_the_cycle(): void
    {
        // A plan billed 1,200 once a year and one billed 100 a month are the same ARR. That is
        // the definition §17 needs: annualised contractual revenue, not revenue billed this year.
        foreach ([['yearly', 1, '1200.00'], ['monthly', 1, '100.00'], ['quarterly', 1, '300.00']] as [$unit, $interval, $amount]) {
            $period = BillingPeriod::tryFrom($unit, $interval);

            self::assertNotNull($period);
            self::assertSame('1200.000000', (string) $period->annualFrom($amount), "{$unit} x{$interval}");
        }
    }

    #[Test]
    public function a_period_cannot_be_built_from_a_unit_this_class_does_not_know(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        BillingPeriod::of('fortnight');
    }

    #[Test]
    public function a_period_cannot_repeat_zero_times(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        BillingPeriod::of(BillingPeriod::MONTH, 0);
    }

    // ── How it is named ────────────────────────────────────────────────────────────────

    #[Test]
    public function each_cycle_has_a_stable_key_for_grouping_revenue_by_billing_cycle(): void
    {
        self::assertSame('month', BillingPeriod::of(BillingPeriod::MONTH)->key());
        self::assertSame('3_month', BillingPeriod::of(BillingPeriod::MONTH, 3)->key());
        self::assertSame('year', BillingPeriod::of(BillingPeriod::YEAR)->key());

        // Two spellings of the same cycle group together, which is the point of the key.
        self::assertSame(
            BillingPeriod::tryFrom('quarterly', 1)?->key(),
            BillingPeriod::tryFrom('month', 3)?->key(),
        );
        self::assertSame(
            BillingPeriod::tryFrom('monthly', 1)?->key(),
            BillingPeriod::tryFrom('monthlylastday', 1)?->key(),
        );
    }

    #[Test]
    public function every_cycle_is_named_in_both_languages(): void
    {
        foreach (BillingPeriod::UNITS as $unit) {
            foreach ([1, 2, 3, 18] as $interval) {
                $period = BillingPeriod::of($unit, $interval);

                self::assertNotSame('', trim($period->label()), "{$unit} x{$interval}");
                self::assertNotSame('', trim($period->labelAr()), "{$unit} x{$interval}");
                self::assertDoesNotMatchRegularExpression('/[A-Za-z]/', $period->labelAr(), 'the Arabic label must not fall back to English');
            }
        }

        self::assertSame('Monthly', BillingPeriod::of(BillingPeriod::MONTH)->label());
        self::assertSame('شهري', BillingPeriod::of(BillingPeriod::MONTH)->labelAr());
        self::assertSame('Every 2 weeks', BillingPeriod::of(BillingPeriod::WEEK, 2)->label());
        self::assertSame('كل أسبوعين', BillingPeriod::of(BillingPeriod::WEEK, 2)->labelAr());
        self::assertSame('كل 3 أشهر', BillingPeriod::of(BillingPeriod::MONTH, 3)->labelAr());
        self::assertSame('كل 18 شهر', BillingPeriod::of(BillingPeriod::MONTH, 18)->labelAr());
    }

    #[Test]
    public function the_published_shape_carries_the_convention_with_the_figure(): void
    {
        $weekly = BillingPeriod::of(BillingPeriod::WEEK)->toArray();

        self::assertSame('week', $weekly['unit']);
        self::assertSame('0.229984', $weekly['months_per_cycle']);
        self::assertFalse($weekly['exact']);

        $yearly = BillingPeriod::of(BillingPeriod::YEAR)->toArray();

        self::assertSame('12', $yearly['months_per_cycle']);
        self::assertTrue($yearly['exact']);
    }
}

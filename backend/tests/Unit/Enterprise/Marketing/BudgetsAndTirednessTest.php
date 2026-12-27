<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\Disruption;
use App\Domain\Enterprise\Marketing\Fatigue;
use App\Domain\Enterprise\Marketing\Pace;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The engines alone, against figures worked out by hand. */
final class BudgetsAndTirednessTest extends TestCase
{
    /** X6.3 as the specification has it: 50,000 a day, 25,000 for a week, 50,000 again. Results do not come back with the budget. */
    #[Test]
    public function a_cut_from_fifty_to_twenty_five_thousand_and_back_is_held_against_its_ground(): void
    {
        $days = self::days('2026-04-06', 28, '50000', 100) + self::days('2026-05-04', 7, '25000', 45) + self::days('2026-05-11', 14, '50000', 80);
        [$one] = Disruption::of([['day' => '2026-05-04', 'was' => '50000', 'is' => '25000'], ['day' => '2026-05-11', 'was' => '25000', 'is' => '50000']], $days, '2026-05-24');

        $this->assertTrue($one->isRepeated() && $one->isBack());
        $this->assertSame(['2026-04-06', '2026-05-03'], $one->ground, 'four whole weeks before the first change');
        $this->assertSame(['2026-05-12', '2026-05-18'], [$one->spans['after']['from'], $one->spans['after']['to']], 'the day of the change is half of each, and only whole weeks are compared');
        $this->assertSame('-20.0', (string) $one->spans['after']['moved']['attributed_orders']);
        // 500 for each of a hundred orders, 625 for each of eighty.
        $this->assertSame('25.0', (string) $one->spans['after']['moved']['ad_cost_per_claimed_order']);
        $this->assertSame('-55.0', (string) $one->spans['during']['moved']['attributed_orders']);
        $this->assertSame(Disruption::WENT_TOGETHER, $one->verdict());
    }

    #[Test]
    public function a_few_claims_say_nothing_and_four_small_steps_are_one_sharp_change(): void
    {
        $few = self::days('2026-04-06', 28, '100', 0) + self::days('2026-05-04', 14, '50', 1);
        $this->assertSame(Disruption::TOO_LITTLE, Disruption::of([['day' => '2026-05-04', 'was' => '100', 'is' => '50']], $few, '2026-05-17')[0]->verdict());

        $steps = [['day' => '2026-05-04', 'was' => '100', 'is' => '90'], ['day' => '2026-05-06', 'was' => '90', 'is' => '80'], ['day' => '2026-05-08', 'was' => '80', 'is' => '65']];
        $this->assertCount(1, Disruption::of($steps, $few, '2026-05-17'));
        $this->assertSame([], Disruption::of([$steps[0]], $few, '2026-05-17'), 'a tenth less is what everybody does');
    }

    #[Test]
    public function people_tire_only_where_they_see_it_more_and_click_less_and_nothing_else_explains_it(): void
    {
        $half = static fn (string $often, string $clicks, int $shown = 100000): array => ['ad_frequency' => Metric::ok(BigDecimal::of($often)), 'ad_click_rate' => Metric::ok(BigDecimal::of($clicks)), 'ad_cost_per_claimed_order' => Metric::unavailable(Unavailable::NO_ACTIVITY), 'ad_impressions' => Metric::ok($shown)];

        $this->assertSame(Fatigue::TIRES, Fatigue::of($half('2', '2'), $half('3', '1.5'), 20, false)['state']);
        $this->assertSame(Fatigue::EXPLAINED, Fatigue::of($half('2', '2'), $half('3', '1.5'), 20, true)['state']);
        $this->assertSame(Fatigue::WATCH, Fatigue::of($half('2', '2'), $half('2', '1.5'), 20, false)['state'], 'fewer clicks alone are any of a dozen things');
        $this->assertSame(Fatigue::STEADY, Fatigue::of($half('2', '2'), $half('2.1', '1.9'), 20, false)['state']);
        $this->assertSame(Fatigue::TOO_LITTLE, Fatigue::of($half('2', '2'), $half('3', '1'), 2, false)['state']);
        $this->assertSame(Fatigue::TOO_LITTLE, Fatigue::of($half('2', '2', 100), $half('3', '1', 100), 20, false)['state']);
    }

    /** 3,100 for a month of 31 days: on the tenth 1,000 should be spent. */
    #[Test]
    public function the_pace_of_a_month_is_told_against_an_even_spending(): void
    {
        $on = static fn (?string $planned, string $spent, string $day): Pace => Pace::of($planned === null ? null : Money::of($planned, 'KWD'), Metric::ok(Money::of($spent, 'KWD')), Metric::ok(Money::of('100', 'KWD')), '2026-05-01', '2026-05-31', $day);

        $this->assertSame([Pace::ON_PLAN, Pace::AHEAD, Pace::BEHIND, Pace::SPENT, Pace::TOO_EARLY, Pace::NO_PLAN], array_map(static fn (Pace $one): string => $one->state, [
            $on('3100', '1050', '2026-05-10'), $on('3100', '1200', '2026-05-10'), $on('3100', '800', '2026-05-10'), $on('3100', '3100', '2026-05-10'), $on('3100', '900', '2026-05-02'), $on(null, '900', '2026-05-10'),
        ]));
        $one = $on('3100', '1000', '2026-05-10');
        $this->assertSame(['1000', '2100', '100', '3100'], array_map(static fn (Metric $of): string => (string) BigDecimal::of($of->money()->toDecimalString())->strippedOfTrailingZeros(), [$one->byNow, $one->left, $one->aDayLeft, $one->wouldEnd]));
        $this->assertSame([10, 31], [$one->gone, $one->of]);
    }

    /** Of money that may be more than was told, only that it is too much can be said. */
    #[Test]
    public function too_little_is_only_said_of_a_month_whose_spending_is_known(): void
    {
        $on = static fn (Money|Metric $planned, string $spent): Pace => Pace::of($planned, Metric::ok(Money::of($spent, 'KWD'))->doubted('One account is read to the fifth.', 'حساب مقروء حتى الخامس.'), Metric::ok(Money::of('100', 'KWD')), '2026-05-01', '2026-05-31', '2026-05-10');
        $plan = Money::of('3100', 'KWD');

        $this->assertSame([Pace::UNKNOWN, Pace::UNKNOWN, Pace::AHEAD, Pace::SPENT], array_map(static fn (string $spent): string => $on($plan, $spent)->state, ['800', '1050', '1200', '3100']));
        $this->assertStringContainsString('One account is read to the fifth.', $on($plan, '800')->whyUnknown()->in('en'));
        $this->assertSame([Pace::NO_RATE, Pace::KEPT], [$on(Metric::unavailable('missing_exchange_rate'), '800')->state, $on(Metric::unavailable('not_permitted'), '800')->state]);
    }

    #[Test]
    public function a_share_of_several_comes_from_their_sums_and_nothing_is_divided_by_nought(): void
    {
        // 2 of 100 and 90 of 1,000 are 92 of 1,100, and not the middle of 2 and 9.
        $sum = Pooled::ratio(Pooled::sum([Metric::ok(2), Metric::ok(90)]), Pooled::sum([Metric::ok(100), Metric::ok(1000)]), 100);
        $this->assertStringStartsWith('8.36', (string) $sum->decimal());
        $this->assertFalse(Pooled::ratio(Metric::ok(5), Metric::ok(0))->isAvailable());
        $this->assertNull(Pooled::moved(Metric::ok(0), Metric::ok(5)));
    }

    /** @return array<string, array<string, Metric>> */
    private static function days(string $from, int $many, string $spend, int $orders): array
    {
        $days = [];

        for ($day = CarbonImmutable::parse($from), $one = 0; $one < $many; $one++, $day = $day->addDay()) {
            $days[$day->toDateString()] = ['ad_spend' => Metric::ok(Money::of($spend, 'KWD')), 'attributed_orders' => Metric::ok($orders), 'attributed_revenue' => Metric::ok(Money::of((string) ($orders * 900), 'KWD')), 'ad_impressions' => Metric::ok(100000), 'ad_clicks' => Metric::ok(1000)];
        }

        return $days;
    }
}

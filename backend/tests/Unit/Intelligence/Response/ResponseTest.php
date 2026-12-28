<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\Response;

use App\Domain\Intelligence\Response\Channel;
use App\Domain\Intelligence\Response\Curve;
use App\Domain\Intelligence\Response\Response;
use App\Domain\Intelligence\Response\ResponseTold;
use App\Domain\Intelligence\Response\ScalingAdvice;
use App\Domain\Intelligence\Response\Week;
use App\Domain\Intelligence\WhatIf\Models\Number;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** When the past may be said to show how sales follow the spend, and what may follow from it. */
final class ResponseTest extends TestCase
{
    /** Spends that go up and down without an order of their own. */
    private const array SPENDS = [400, 900, 200, 1200, 600, 1500, 300, 1000, 700, 1300, 500, 1100, 250, 1400, 800, 350];

    #[Test]
    public function a_curve_that_is_there_is_found_with_its_bend(): void
    {
        // 2,000 anyway and at most 6,000 beside it, half of them at a spend of 781.25, the average of these weeks.
        $told = Response::of(self::weeks(static fn (int $spend): string => (string) round(2000 + 6000 * $spend / (781.25 + $spend), 2)));

        self::assertSame(ResponseTold::LEARNED, $told->state);
        self::assertSame(['2000', '6000', '781'], [$told->curve->base->told(0), $told->curve->top->told(0), $told->curve->half?->told(0)]);
        self::assertSame(['200', '1500'], [$told->seenLeast, $told->seenMost]);
        // At 781.25 a week the next amount brings 6,000 * 781.25 / 1,562.5² = 1.92.
        self::assertSame('1.92', $told->curve->next(Number::of('781.25'))->told(2));
    }

    #[Test]
    public function eight_weeks_are_too_few(): void
    {
        $told = Response::of(array_slice(self::weeks(static fn (int $spend): string => (string) (4 * $spend)), 0, 8));

        self::assertSame([ResponseTold::TOO_FEW_WEEKS, 8, null], [$told->state, $told->weeks, $told->curve]);
    }

    #[Test]
    public function a_spend_that_never_changed_shows_nothing(): void
    {
        $weeks = array_map(static fn (int $at): Week => new Week(self::week($at), (string) (1000 + $at % 3 * 50), (string) (4000 + $at % 5 * 100)), range(0, 19));

        self::assertSame(ResponseTold::SPEND_NEVER_CHANGED, Response::of($weeks)->state);
    }

    #[Test]
    public function sales_that_go_their_own_way_are_not_explained_by_the_spend(): void
    {
        $told = Response::of(self::weeks(static fn (int $spend, int $at): string => (string) (5000 + [0, 0, 300, 300][$at % 4])));

        self::assertSame(ResponseTold::NO_BETTER, $told->state);
        self::assertNull($told->curve);
    }

    #[Test]
    public function a_series_that_knows_its_future_is_not_believed(): void
    {
        // The sales of each week follow the spend of the week after it: whoever fits over all weeks at once with a
        // shift would find a perfect rule, and nobody could have used it.
        $spends = [...self::SPENDS, 950];
        $weeks = array_map(static fn (int $at): Week => new Week(self::week($at), (string) $spends[$at], (string) (4 * $spends[$at + 1])), range(0, 15));
        $told = Response::of($weeks);

        self::assertSame(ResponseTold::NO_BETTER, $told->state);

        // What a week is foretold from ends before it: other sales in the last week change its own error and no other.
        $true = self::weeks(static fn (int $spend): string => (string) (4 * $spend));
        $last = [...array_slice($true, 0, 15), new Week($true[15]->on, $true[15]->spend, '2000')];
        self::assertSame('0.000000', Response::of($true)->error);
        // Five weeks are foretold; the last is missed by 1,400 - 2,000 and the four before it by nothing.
        self::assertSame('120.000000', Response::of($last)->error);
    }

    #[Test]
    public function the_next_amount_goes_where_it_brings_most_until_it_brings_less_than_it_costs(): void
    {
        $curve = static fn (int $top, int $half): Curve => new Curve(Number::of(0), Number::of($top), Number::of($half), Number::of($top), Number::of($top));
        $advice = ScalingAdvice::of([
            new Channel('a', 'A', Number::of(1000), $curve(10000, 1000)), new Channel('b', 'B', Number::of(1000), $curve(1000, 1000)), new Channel('c', 'C', Number::of(500)),
        ], Number::of(50));

        // 2,000 between A and B. B's first amount leaves 0.5 of itself, less than it costs, so all A may take goes there: A pays until 5,000 * 1,000 / (1,000 + x)² = 1, at 1,236.
        $by = array_column($advice->channels, null, 'key');
        self::assertSame(['more', 'less', 'not_known'], array_column($advice->channels, 'state'));
        self::assertSame('500', $by['c']['to']->told(0));
        self::assertSame('0', $by['b']['to']->told(0));
        self::assertEqualsWithDelta(1236, (int) $by['a']['to']->told(0), 20);
        self::assertSame(['brings_less_than_it_costs'], $advice->stoppedBy);
        // Now 2,500 - 1,000 and 250 - 1,000; then 5,000 * 1,220 / 2,220 - 1,220 or close to it.
        self::assertEqualsWithDelta(750 + 1527.8 - 1500, (float) $advice->more?->told(1), 3);
    }

    #[Test]
    public function what_a_person_allows_what_was_seen_and_the_stock_hold_it_back(): void
    {
        $curve = new Curve(Number::of(0), Number::of(10000), Number::of(1000), Number::of(8000), Number::of(12000));
        $one = static fn (?int $seen = null, ?int $most = null): array => [new Channel('a', 'A', Number::of(400), $curve, $seen === null ? null : Number::of($seen), null, $most === null ? null : Number::of($most))];

        self::assertSame('a_person', ScalingAdvice::of($one(null, 500), Number::of(50), Number::of(2000))->channels[0]['held_by']);
        $seen = ScalingAdvice::of($one(400), Number::of(50), Number::of(2000))->channels[0];
        self::assertSame(['never_seen', '500'], [$seen['held_by'], $seen['to']->told(0)]);
        self::assertSame(['stock'], ScalingAdvice::of($one(), Number::of(50), Number::of(2000), Number::of(3000))->stoppedBy);
        // The lowest and the highest curve make it a range: 4,000 * 1,000 / (1,000 + x)² = 1 at 1,000 and 6,000 at 1,449.
        $range = ScalingAdvice::of($one(), Number::of(50), Number::of(2000))->channels[0];
        self::assertEqualsWithDelta(1000, (int) $range['least']->told(0), 25);
        self::assertEqualsWithDelta(1449, (int) $range['most']->told(0), 25);
        self::assertSame('nothing_learned', ScalingAdvice::of([new Channel('a', 'A', Number::of(1))], Number::of(50))->why);
        self::assertSame('no_margin', ScalingAdvice::of($one(), Number::of(null, 'margin'))->why);
    }

    #[Test]
    public function two_that_are_always_spent_alike_are_told_as_not_known_apart(): void
    {
        // Each spends the same as the other, and a week sells 1,000 and 8 for each of the two amounts together.
        $weeks = array_map(static fn (int $at, int $spend): Week => new Week(self::week($at), (string) $spend, (string) (1000 + 8 * $spend), (string) $spend), array_keys(self::SPENDS), self::SPENDS);
        $told = Response::of($weeks);

        self::assertSame([ResponseTold::MOVES_WITH_THE_OTHERS, null, '1500'], [$told->state, $told->curve, $told->seenMost]);
    }

    #[Test]
    public function what_the_others_sold_is_never_credited_to_this_one(): void
    {
        // A week sells 1,000 anyway, 3 for each amount here and 5 for each amount elsewhere, where the spend goes partly along.
        $beside = static fn (int $at): int => 200 + intdiv(self::SPENDS[$at], 5) + [0, 500, 100, 700, 300][$at % 5];
        $told = Response::of(array_map(static fn (int $at): Week => new Week(self::week($at), (string) self::SPENDS[$at], (string) (1000 + 3 * self::SPENDS[$at] + 5 * $beside($at)), (string) $beside($at)), array_keys(self::SPENDS)));

        self::assertSame([ResponseTold::LEARNED, '3.000', '1000.00', null], [$told->state, $told->curve?->top->told(3), $told->curve?->base->told(2), $told->curve?->half]);

        // Where only the others sell, nothing is learned of this one, however well the two go together.
        $only = Response::of(array_map(static fn (int $at): Week => new Week(self::week($at), (string) self::SPENDS[$at], (string) (1000 + 5 * $beside($at)), (string) $beside($at)), array_keys(self::SPENDS)));
        self::assertSame(ResponseTold::NO_BETTER, $only->state);
    }

    #[Test]
    public function the_advice_stays_near_the_least_that_was_ever_spent(): void
    {
        // Each amount brings 1.5 and leaves 0.675, so less would always be better. The least week ever cost 8,000: a quarter below it is 6,000.
        $curve = new Curve(Number::of(50000), Number::of('1.5'), null, Number::of('1.4'), Number::of('1.6'));
        $one = static fn (?string $least = null): array => [new Channel('a', 'A', Number::of(10000), $curve, Number::of(12800), Number::of($least), null, Number::of(8000))];
        $advice = ScalingAdvice::of([new Channel('a', 'A', Number::of(10000), $curve, Number::of(12800), null, null, Number::of(8000))], Number::of(45));

        self::assertSame(['less', '6000', 'never_less'], [$advice->channels[0]['state'], $advice->channels[0]['to']->told(0), $advice->channels[0]['held_by']]);
        // 4,000 less at a loss of 0.325 each.
        self::assertSame('1300', $advice->more?->told(0));
        // Less than that in all can be divided by nobody, and what a person set above it stands.
        self::assertSame('never_so_little', ScalingAdvice::of([new Channel('a', 'A', Number::of(10000), $curve, null, null, null, Number::of(8000))], Number::of(45), Number::of(3000))->why);
        self::assertSame(['9000', null], [ScalingAdvice::of($one('9000'), Number::of(45))->channels[0]['to']->told(0), ScalingAdvice::of($one('9000'), Number::of(45))->channels[0]['held_by']]);
    }

    /** @return list<Week> */
    private static function weeks(callable $sales): array
    {
        return array_map(static fn (int $at): Week => new Week(self::week($at), (string) self::SPENDS[$at], $sales(self::SPENDS[$at], $at)), array_keys(self::SPENDS));
    }

    private static function week(int $at): string
    {
        return date('Y-m-d', strtotime('2026-01-05 +'.$at.' weeks'));
    }
}

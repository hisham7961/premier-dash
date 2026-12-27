<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\ModelLever;
use App\Domain\Intelligence\WhatIf\Models\Number;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Sales against spend by week, with a point at which more brings little more.
 *
 * It is learned only from enough whole weeks in which the spend really changed, and only if weeks it had not seen are
 * told clearly better than by supposing that advertising does nothing: each week is foretold from the weeks before it
 * and never from a later one. That two things move together proves no cause: seasons and prices move sales too.
 */
final class Response
{
    public const int VERSION = 1;

    public const int LEAST_WEEKS = 13;

    /** The spend has to differ by so much of its average, out of a hundred, between the least and the most week. */
    public const int LEAST_CHANGE = 30;

    /** And a week has to be missed by so much less than without any effect, out of a hundred. */
    public const int BETTER_BY = 10;

    /** Where the bend may lie, as parts of the average spend of a week. */
    private const array BENDS = [[1, 4], [1, 2], [1, 1], [2, 1], [4, 1], [8, 1]];

    private const int TAUGHT_AT_LEAST = 8;

    /** @param  list<Week>  $weeks  one after the other, whole ones only */
    public static function of(array $weeks): ResponseTold
    {
        usort($weeks, static fn (Week $one, Week $other): int => strcmp($one->on, $other->on));
        $count = count($weeks);

        if ($count < self::LEAST_WEEKS) {
            return new ResponseTold(ResponseTold::TOO_FEW_WEEKS, $count);
        }

        [$spend, $sales] = [array_map(static fn (Week $one): Number => Number::of($one->spend), $weeks), array_map(static fn (Week $one): Number => Number::of($one->sales), $weeks)];
        [$least, $most] = [array_reduce($spend, static fn (Number $so, Number $one): Number => $so->atMost($one), $spend[0]), array_reduce($spend, static fn (Number $so, Number $one): Number => $so->atLeast($one), $spend[0])];
        $average = Number::sum($spend)->over($count);
        $seen = [ModelLever::plain($least), ModelLever::plain($most)];

        if (! $most->minus($least)->times(100)->over($average)->isAbove(self::LEAST_CHANGE)) {
            return new ResponseTold(ResponseTold::SPEND_NEVER_CHANGED, $count, seenLeast: $seen[0], seenMost: $seen[1]);
        }

        // No bend at all is one of them, and the first: a bend is only taken where it tells the weeks better.
        $halves = [null, ...array_map(static fn (array $part): Number => $average->times($part[0])->over($part[1])->short(), self::BENDS)];
        $first = max(self::TAUGHT_AT_LEAST, $count - max(4, intdiv($count, 3)));
        [$best, $error] = [null, null];

        foreach ($halves as $half) {
            $missed = self::missed($spend, $sales, $first, $half);

            if ($missed !== null && ($error === null || $missed->isBelow($error))) {
                [$best, $error] = [['half' => $half], $missed];
            }
        }

        // Nothing happens, told in two ways: as on average, and as the week before. The better one has to be beaten.
        $asBefore = $asUsual = Number::of(0);

        for ($at = $first; $at < $count; $at++) {
            $asBefore = $asBefore->plus(self::away($sales[$at], $sales[$at - 1]));
            $asUsual = $asUsual->plus(self::away($sales[$at], Number::sum(array_slice($sales, 0, $at))->over($at)));
        }

        $without = $asBefore->atMost($asUsual)->over($count - $first)->short();
        $fit = $best === null ? null : self::fit($spend, $sales, $best['half']);

        if ($fit === null || ! $error->times(100)->isBelow($without->times(100 - self::BETTER_BY))) {
            return new ResponseTold(ResponseTold::NO_BETTER, $count, null, $error?->told(6), $without->told(6), ...$seen);
        }

        $sure = self::howSure($spend, $sales, $fit, $best['half']);

        // Where the weeks lie so far around the curve that it could as well be flat, nothing was learned.
        if (! $fit['top']->isAbove($sure)) {
            return new ResponseTold(ResponseTold::NO_BETTER, $count, null, $error->told(6), $without->told(6), ...$seen);
        }

        return new ResponseTold(ResponseTold::LEARNED, $count, new Curve($fit['base'], $fit['top'], $best['half'], $fit['top']->minus($sure)->short(), $fit['top']->plus($sure)->short()), $error->told(6), $without->told(6), ...$seen);
    }

    /**
     * How far a week was missed on average, each foretold from the weeks before it and from no other.
     *
     * @param  list<Number>  $spend
     * @param  list<Number>  $sales
     */
    private static function missed(array $spend, array $sales, int $first, ?Number $half): ?Number
    {
        $so = new Sums;
        $off = Number::of(0);

        foreach ($spend as $at => $its) {
            $bent = self::bent($its, $half);

            if ($at >= $first) {
                $line = $so->line();

                if ($line === null) {
                    return null;
                }

                $off = $off->plus(self::away($sales[$at], $line['base']->plus($line['top']->times($bent))));
            }

            $so->add($bent, $sales[$at]);
        }

        return $off->over(count($spend) - $first)->short();
    }

    private static function away(Number $one, Number $other): Number
    {
        $by = $one->minus($other);

        return $by->atLeast(Number::of(0)->minus($by));
    }

    /**
     * @param  list<Number>  $spend
     * @param  list<Number>  $sales
     * @return array{base: Number, top: Number}|null
     */
    private static function fit(array $spend, array $sales, ?Number $half): ?array
    {
        $so = new Sums;

        foreach ($spend as $at => $its) {
            $so->add(self::bent($its, $half), $sales[$at]);
        }

        return $so->line();
    }

    private static function bent(Number $spend, ?Number $half): Number
    {
        return $half === null ? $spend : $spend->over($half->plus($spend))->short();
    }

    /**
     * Twice the error of the top, as the weeks lie around the curve.
     *
     * @param  list<Number>  $spend
     * @param  list<Number>  $sales
     * @param  array{base: Number, top: Number}  $fit
     */
    private static function howSure(array $spend, array $sales, array $fit, ?Number $half): Number
    {
        $bent = array_map(static fn (Number $one): Number => self::bent($one, $half), $spend);
        $x = Number::sum($bent)->over(count($bent));
        $off = Number::sum(array_map(static function (Number $one, Number $sold) use ($fit): Number {
            $by = $sold->minus($fit['base'])->minus($fit['top']->times($one));

            return $by->times($by);
        }, $bent, $sales))->over(count($bent) - 2);
        $square = $off->over(Number::sum(array_map(static fn (Number $one): Number => $one->minus($x)->times($one->minus($x)), $bent)));

        return Number::of(BigDecimal::of((string) $square->told(24))->sqrt(12, RoundingMode::HalfUp))->times(2);
    }
}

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
 * told clearly better than by supposing that this advertising does nothing: each week is foretold from the weeks before
 * it and never from a later one. What all other advertising cost in the week has its own part, so a sale is credited to
 * one of them; an amount that mostly goes up and down with the others cannot be told apart from them, and says so. That two things move together proves no cause: seasons and prices move sales too.
 */
final class Response
{
    public const int VERSION = 2;

    public const int LEAST_WEEKS = 13;

    /** The spend has to differ by so much of its average, out of a hundred, between the least and the most week. */
    public const int LEAST_CHANGE = 30;

    /** And a week has to be missed by so much less than without any effect, out of a hundred. */
    public const int BETTER_BY = 10;

    /** So much of its ups and downs have to be its own and not those of the other advertising, out of a hundred. */
    public const int LEAST_OF_ITS_OWN = 50;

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

        $beside = array_map(static fn (Week $one): Number => Number::of($one->beside), $weeks);

        if (self::shared($spend, $beside)->times(100)->isAbove(100 - self::LEAST_OF_ITS_OWN)) {
            return new ResponseTold(ResponseTold::MOVES_WITH_THE_OTHERS, $count, seenLeast: $seen[0], seenMost: $seen[1]);
        }

        // No bend at all is one of them, and the first: a bend is only taken where it tells the weeks better.
        $halves = [null, ...array_map(static fn (array $part): Number => $average->times($part[0])->over($part[1])->short(), self::BENDS)];
        $first = max(self::TAUGHT_AT_LEAST, $count - max(4, intdiv($count, 3)));
        [$best, $error] = [null, null];

        foreach ($halves as $half) {
            $missed = self::missed($spend, $sales, $beside, $first, $half);

            if ($missed !== null && ($error === null || $missed->isBelow($error))) {
                [$best, $error] = [['half' => $half], $missed];
            }
        }

        // Nothing happens, told in three ways: as on average, as the week before, and as all other advertising says by itself. The best of them has to be beaten.
        $asBefore = $asUsual = Number::of(0);

        for ($at = $first; $at < $count; $at++) {
            $asBefore = $asBefore->plus(self::away($sales[$at], $sales[$at - 1]));
            $asUsual = $asUsual->plus(self::away($sales[$at], Number::sum(array_slice($sales, 0, $at))->over($at)));
        }

        $without = $asBefore->atMost($asUsual)->over($count - $first)->short();
        $byOthers = self::missed($beside, $sales, null, $first, null);
        $without = $byOthers === null ? $without : $without->atMost($byOthers);
        $fit = $best === null ? null : self::fit($spend, $sales, $beside, $best['half']);

        if ($fit === null || ! $error->times(100)->isBelow($without->times(100 - self::BETTER_BY))) {
            return new ResponseTold(ResponseTold::NO_BETTER, $count, null, $error?->told(6), $without->told(6), ...$seen);
        }

        $sure = self::howSure($spend, $sales, $beside, $fit, $best['half']);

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
     * @param  list<Number>|null  $beside
     */
    private static function missed(array $spend, array $sales, ?array $beside, int $first, ?Number $half): ?Number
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

                $off = $off->plus(self::away($sales[$at], $line['base']->plus($line['top']->times($bent))->plus($line['beside']->times($beside[$at] ?? 0))));
            }

            $so->add($bent, $sales[$at], $beside[$at] ?? null);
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
     * @param  list<Number>  $beside
     * @return array{base: Number, top: Number, beside: Number}|null
     */
    private static function fit(array $spend, array $sales, array $beside, ?Number $half): ?array
    {
        $so = new Sums;

        foreach ($spend as $at => $its) {
            $so->add(self::bent($its, $half), $sales[$at], $beside[$at]);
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
     * @param  list<Number>  $beside
     * @param  array{base: Number, top: Number, beside: Number}  $fit
     */
    private static function howSure(array $spend, array $sales, array $beside, array $fit, ?Number $half): Number
    {
        $bent = array_map(static fn (Number $one): Number => self::bent($one, $half), $spend);
        $off = Number::sum(array_map(static function (Number $one, Number $sold, Number $other) use ($fit): Number {
            $by = $sold->minus($fit['base'])->minus($fit['top']->times($one))->minus($fit['beside']->times($other));

            return $by->times($by);
        }, $bent, $sales, $beside))->over(count($bent) - ($fit['beside']->isAbove(0) ? 3 : 2));
        // Only what is its own of the ups and downs says anything about it.
        $square = $off->over(self::spread($bent)->times(Number::of(1)->minus(self::shared($bent, $beside))));

        return Number::of(BigDecimal::of((string) $square->told(24))->sqrt(12, RoundingMode::HalfUp))->times(2);
    }

    /** @param  list<Number>  $these */
    private static function spread(array $these): Number
    {
        $average = Number::sum($these)->over(count($these));

        return Number::sum(array_map(static fn (Number $one): Number => $one->minus($average)->times($one->minus($average)), $these))->short();
    }

    /**
     * Which part of the ups and downs of the one go with those of the other, between nought and one.
     *
     * @param  list<Number>  $these
     * @param  list<Number>  $others
     */
    private static function shared(array $these, array $others): Number
    {
        [$one, $other] = [self::spread($these), self::spread($others)];

        if (! $one->isAbove(0) || ! $other->isAbove(0)) {
            return Number::of(0);
        }

        [$its, $their] = [Number::sum($these)->over(count($these)), Number::sum($others)->over(count($others))];
        $together = Number::sum(array_map(static fn (Number $a, Number $b): Number => $a->minus($its)->times($b->minus($their)), $these, $others))->short();

        return $together->times($together)->over($one->times($other))->atMost(1)->short();
    }
}

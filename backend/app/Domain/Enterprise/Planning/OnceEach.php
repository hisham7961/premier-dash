<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Money\Money;
use Closure;

/**
 * One payment that two places tell of is counted once. What stands for a commitment already is taken off it, and never
 * twice, so that together they come to the larger of the two and to no more.
 */
final class OnceEach
{
    /**
     * @param  list<Commitment>  $some
     * @param  list<ToldPaper>  $papers
     * @param  Closure(Commitment, ToldPaper): bool  $isOne
     * @param  Closure(Money, string, string): ?Money  $in  an amount in another currency at the rate of a day, or null without one
     * @param  Closure(Commitment, Money, ToldPaper): ?Commitment  $then  what it is with this much left, or null where nothing is
     * @return list<Commitment>
     */
    public static function of(array $some, array $papers, Closure $isOne, Closure $in, Closure $then): array
    {
        $all = [];

        foreach ($some as $one) {
            foreach ($papers as $paper) {
                $left = $one->beside ?? $one->amount;

                if (! $left->isPositive() || ! $paper->left->isPositive() || ! $isOne($one, $paper) || ($there = $in($paper->left, $left->currency, $paper->on)) === null || ! $there->isPositive()) {
                    continue;
                }

                $isWhole = $there->compareTo($left) >= 0;
                // In its own currency, so that what is left of it stands for something else.
                $paper->left = $isWhole ? $paper->left->minus($in($left, $paper->left->currency, $paper->on) ?? $paper->left) : Money::zero($paper->left->currency);
                $one = $then($one, $isWhole ? Money::zero($left->currency) : $left->minus($there), $paper);

                if ($one === null) {
                    break;
                }
            }

            $one === null || $all[] = $one;
        }

        return $all;
    }
}

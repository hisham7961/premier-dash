<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Models\EnterpriseImprovementOverlap;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Adds amounts of which some speak of the same money, so that none of it is in the sum twice. Pure: amounts in, amounts out.
 *
 * Of a later one, the part a person said is in an earlier one already is left out. Where it shares with several, nobody
 * knows how much of that is one and the same, and the sum is from-to. Two of which nobody has said yet whether they are one
 * count as one: the larger of them. What each cost to do was spent for each and is never shared.
 */
final class CountedOnce
{
    /**
     * @param  array<int, array{0: string, 1: string}>  $amounts  from and to, by the number of the improvement, in one currency
     * @param  list<array{first: int, second: int, state: string, share: string|null}>  $overlaps
     * @return array{0: BigDecimal, 1: BigDecimal, 2: array<int, true>} from, to, and which of them were cut
     */
    public static function sum(array $amounts, array $overlaps): array
    {
        ksort($amounts);
        [$low, $high, $cut] = [BigDecimal::zero(), BigDecimal::zero(), []];

        foreach ($amounts as $id => $its) {
            $ends = array_map(BigDecimal::of(...), $its);
            // How much of each end is in others already: at most all of what each has, and at least what the largest has.
            [$most, $least] = [[BigDecimal::zero(), BigDecimal::zero()], [BigDecimal::zero(), BigDecimal::zero()]];

            foreach ($overlaps as $one) {
                if ($one['second'] !== $id || ! isset($amounts[$one['first']]) || $one['state'] === EnterpriseImprovementOverlap::APART) {
                    continue;
                }

                foreach ($ends as $at => $end) {
                    $part = self::shared($end, BigDecimal::of($amounts[$one['first']][$at]), $one['share']);
                    $most[$at] = $most[$at]->plus($part);
                    $least[$at] = $part->isGreaterThan($least[$at]) ? $part : $least[$at];
                    $part->isPositive() && $cut[$id] = true;
                }
            }

            $left = [];

            foreach ($ends as $at => $end) {
                foreach ([$most[$at], $least[$at]] as $part) {
                    $rest = $end->abs()->minus($part);
                    $rest = $rest->isNegative() ? BigDecimal::zero() : $rest;
                    $left[] = $end->isNegative() ? $rest->negated() : $rest;
                }
            }

            $low = $low->plus(BigDecimal::min(...$left));
            $high = $high->plus(BigDecimal::max(...$left));
        }

        return [$low, $high, $cut];
    }

    /** One that won and one that lost do not tell of the same money, whatever they have in common. */
    private static function shared(BigDecimal $end, BigDecimal $other, ?string $share): BigDecimal
    {
        if ($end->isZero() || $end->getSign() !== $other->getSign()) {
            return BigDecimal::zero();
        }

        return $share !== null ? $end->abs()->multipliedBy($share)->dividedBy(100, 6, RoundingMode::HalfUp) : BigDecimal::min($end->abs(), $other->abs());
    }
}

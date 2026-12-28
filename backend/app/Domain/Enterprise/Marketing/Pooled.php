<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Several figures of one kind taken together: the parts are added and only then one is divided by the other, so a small
 * account never weighs as much as a large one. A part that is not known leaves the whole a sum of the others, and says so.
 */
final class Pooled
{
    private const SCALE = 6;

    /** @param  list<Metric>  $parts */
    public static function sum(array $parts): Metric
    {
        $known = array_values(array_filter($parts, static fn (Metric $one): bool => $one->isAvailable() && $one->value !== null));

        if ($known === []) {
            return $parts === [] ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::missingAs($parts[0]);
        }

        $first = $known[0]->value;
        $all = $first instanceof Money ? Money::zero($first->currency) : BigDecimal::zero();

        foreach ($known as $one) {
            $all = $all->plus($all instanceof Money ? $one->money() : BigDecimal::of((string) $one->decimal()));
        }

        $sum = Metric::ok($all instanceof BigDecimal && $all->getScale() > 0 ? $all->strippedOfTrailingZeros() : $all)->asSureAs(...$known);
        $short = count($parts) - count($known);

        return $short === 0 ? $sum : $sum->doubted("{$short} of ".count($parts).' parts are not known, so the whole may be higher.', "{$short} من ".count($parts).' أجزاء غير معروفة، فقد يكون المجموع أعلى.');
    }

    /** One divided by the other. Where the lower side is nought there is no answer: neither nought nor without end. */
    public static function ratio(Metric $of, Metric $by, int $times = 1): Metric
    {
        foreach ([$of, $by] as $side) {
            if (! $side->isAvailable() || $side->value === null) {
                return Metric::missingAs($side);
            }
        }

        $under = BigDecimal::of((string) $by->decimal());

        if ($under->isZero() || $under->isNegative()) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY);
        }

        $upper = $of->money();
        $figure = $upper !== null && $by->money() === null
            ? Money::of($upper->amount->multipliedBy($times)->dividedBy($under, self::SCALE, RoundingMode::HalfUp), $upper->currency)
            : BigDecimal::of((string) $of->decimal())->multipliedBy($times)->dividedBy($under, self::SCALE, RoundingMode::HalfUp);

        return Metric::ok($figure instanceof BigDecimal ? $figure->strippedOfTrailingZeros() : $figure)->asSureAs($of, $by);
    }

    /** What a piece was sold for, of those whose money was not given back: the sales are told without what was. */
    public static function pieceKept(Metric $sales, Metric $pieces, Metric $givenBack): Metric
    {
        foreach ([$pieces, $givenBack] as $one) {
            if (! $one->isAvailable() || $one->value === null) {
                return Metric::missingAs($one);
            }
        }

        return self::ratio($sales, Metric::ok(BigDecimal::of((string) $pieces->decimal())->minus((string) $givenBack->decimal()))->asSureAs($pieces, $givenBack));
    }

    /** By how many of a hundred the second differs from the first, to a tenth. Null where one of them is not known or the first is nought. */
    public static function moved(Metric $from, Metric $to): ?BigDecimal
    {
        if (! $from->isAvailable() || ! $to->isAvailable() || $from->value === null || $to->value === null) {
            return null;
        }

        [$was, $is] = [BigDecimal::of((string) $from->decimal()), BigDecimal::of((string) $to->decimal())];

        return $was->isZero() ? null : $is->minus($was)->multipliedBy(100)->dividedBy($was->abs(), 1, RoundingMode::HalfUp);
    }
}

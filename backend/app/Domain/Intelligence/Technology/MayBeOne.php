<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * What things come to that several sources tell of under one name. They may be one that is paid once, or several, and
 * nobody but the company knows: the sum is told from the one to the other.
 */
final readonly class MayBeOne
{
    /**
     * @param  non-empty-array<array-key, non-empty-array<array-key, non-empty-list<Money>>>  $things  in one currency, by what it is and by who tells it
     * @param  ?Money  $most  what they come to where each is one of its own, if that is more than all of these together
     */
    public static function sum(array $things, ?Money $most = null): Metric
    {
        $sum = static fn (array $some): Money => array_reduce(array_slice($some, 1), static fn (Money $sum, Money $one): Money => $sum->plus($one), $some[0]);
        // What each source tells of a thing, and of several that tell the same one the smallest.
        $bySource = array_map(static fn (array $sources): array => array_values(array_map($sum, $sources)), array_values($things));
        $least = $sum(array_map(static fn (array $some): Money => array_reduce($some, static fn (Money $least, Money $one): Money => $one->compareTo($least) < 0 ? $one : $least, $some[0]), $bySource));

        return self::between($least, $most ?? $sum(array_merge(...$bySource)));
    }

    public static function between(Money $least, Money $most): Metric
    {
        return $least->compareTo($most) === 0 ? Metric::ok($most)
            : Metric::range($least, $most, 'Two sources tell of a thing of the same name. It may be one that is paid once.', basisAr: 'يذكر مصدران شيئاً بالاسم نفسه، وقد يكون واحداً يُدفع مرة واحدة.');
    }
}

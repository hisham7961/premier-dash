<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What an order, a line, a product, a channel or a campaign leaves once its own costs are paid.
 *
 * A cost nobody told is not nought: the result is then what is left before that cost, and names it. It is no accounting
 * profit, because nothing of what the company spends anyway is in it.
 */
final class Contribution
{
    /** Digits a share is worked out to before it is rounded to be shown. */
    private const SCALE = 12;

    /** @param  list<Part>  $costs  every cost of this kind of sale, the missing ones too */
    public static function of(Metric $sale, array $costs): Left
    {
        $of = $sale->money();
        $before = array_values(array_filter($costs, static fn (Part $one): bool => $one->isOpen()));

        if (! $sale->isAvailable() || $of === null) {
            $none = $sale->isAvailable() ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::missingAs($sale);

            return new Left($sale, $none, $none, $costs, $before);
        }

        $left = array_reduce($costs, static fn (Money $rest, Part $one): Money => $one->amount === null ? $rest : $rest->minus($one->amount), $of);
        $amount = self::marked(Metric::ok($left), $costs, $before)->asSureAs($sale);
        $share = $of->isPositive()
            ? Metric::ok(self::hundredths($left, $of))->asSureAs($amount)
            : Metric::unavailable(Unavailable::NO_ACTIVITY);

        return new Left($sale, $amount, $share, $costs, $before);
    }

    private static function hundredths(Money $left, Money $of): BigDecimal
    {
        return BigDecimal::of($left->toDecimalString())->multipliedBy(100)->dividedBy(BigDecimal::of($of->toDecimalString()), self::SCALE, RoundingMode::HalfUp);
    }

    /**
     * @param  list<Part>  $costs
     * @param  list<Part>  $before
     */
    private static function marked(Metric $left, array $costs, array $before): Metric
    {
        $rests = array_values(array_filter($costs, static fn (Part $one): bool => in_array($one->standing, [Part::ALLOCATED, Part::ASSUMED], true)));

        if ($before !== []) {
            $missing = array_values(array_filter($before, static fn (Part $one): bool => $one->untold === null));
            $left = $missing === [] ? $left : $left->doubted('Before '.self::named($missing, 'en').', which nobody told.', 'قبل خصم '.self::named($missing, 'ar').'، إذ لم يذكره أحد.');

            foreach ($before as $one) {
                $left = $one->untold === null ? $left : $left->doubted("{$one->en} is not told for {$one->untold['n']} of {$one->untold['of']} and is taken off for the others alone.", "لم يُذكر «{$one->ar}» في {$one->untold['n']} من أصل {$one->untold['of']}، وخُصم من البقية وحدها.");
            }

            $left = $left->withMeta(['before' => array_map(static fn (Part $one): string => $one->key, $before)]);
        }

        return $rests === [] ? $left : $left->doubted('Rests on '.self::named($rests, 'en').', which is shared out or assumed.', 'يستند إلى '.self::named($rests, 'ar').'، وهو موزّع أو مفترض.');
    }

    /** @param  list<Part>  $parts */
    private static function named(array $parts, string $locale): string
    {
        $names = array_map(static fn (Part $one): string => $locale === 'ar' ? $one->ar : mb_strtolower($one->en), $parts);
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode($locale === 'ar' ? '، ' : ', ', $names).($locale === 'ar' ? ' و' : ' and ').$last;
    }
}

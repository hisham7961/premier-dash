<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The lots of one article against how fast it goes: the one that ends first is taken first, each waits until those before
 * it are gone or over, and what is left of it on its day is what will not be sold in time. What of an earlier lot is not
 * sold by its day takes nothing of the days that are left to the next.
 *
 * A lot whose day is over, or that is under doubt, is out of it: it is never sold, never moved and never offered for less. One without a day stands
 * at the end of the row, because nobody knows when it ends, and nothing is promised of it.
 */
final class Expiry
{
    /** From so many days on a lot is told as near its end, where nobody said otherwise. */
    public const SOON = 60;

    /**
     * @param  list<LotLying>  $lots
     * @param  ?string  $aDay  how many go in a day; null is not known, nought is that none goes
     * @return list<LotOutlook> in the order they are to be taken, those that are over and those under doubt first
     */
    public static function of(array $lots, ?string $aDay, string $today, int $soon = self::SOON): array
    {
        $over = array_values(array_filter($lots, static fn (LotLying $one): bool => $one->expiresOn !== null && $one->expiresOn < $today));
        $good = array_filter($lots, static fn (LotLying $one): bool => $one->expiresOn === null || $one->expiresOn >= $today);
        [$held, $row] = [array_values(array_filter($good, static fn (LotLying $one): bool => $one->isHeld)), array_values(array_filter($good, static fn (LotLying $one): bool => ! $one->isHeld))];
        usort($over, self::byDay(...));
        usort($held, self::byDay(...));
        usort($row, self::byDay(...));
        $unsold = static fn (string $state): Closure => static fn (LotLying $one): LotOutlook => new LotOutlook($one, $state, $one->expiresOn === null ? null : self::days($today, $one->expiresOn), null, Metric::ok(0), Metric::ok(BigDecimal::of($one->onHand)));
        $told = [...array_map($unsold(LotOutlook::EXPIRED), $over), ...array_map($unsold(LotOutlook::HELD), $held)];
        $before = BigDecimal::zero();

        foreach ($row as $turn => $one) {
            // Where a store does not say what is reserved, all that lies there is taken for it: less would hide what is left over.
            $its = BigDecimal::of($one->free ?? $one->onHand);
            $its = $its->isNegative() ? BigDecimal::zero() : $its;
            $told[] = $of = self::one($one, $its, $before, $aDay, $today, $soon, $turn + 1);
            $before = $before->plus($of->sold->decimal() ?? '0');
        }

        return $told;
    }

    private static function one(LotLying $lot, BigDecimal $free, BigDecimal $before, ?string $aDay, string $today, int $soon, int $turn): LotOutlook
    {
        $left = $lot->expiresOn === null ? null : self::days($today, $lot->expiresOn);

        if ($left === null) {
            $unknown = Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'No day of expiry was told for this lot.', 'لم يُذكر تاريخ انتهاء لهذه التشغيلة.');

            return new LotOutlook($lot, LotOutlook::NO_DAY, null, $turn, $unknown, $unknown);
        }

        if ($aDay === null) {
            $unknown = Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'It is not known how fast this article goes.', 'لا يُعرف بأي سرعة يُباع هذا الصنف.');

            return new LotOutlook($lot, $left <= $soon ? LotOutlook::SOON : LotOutlook::NO_PACE, $left, $turn, $unknown, $unknown);
        }

        $until = BigDecimal::of($aDay)->multipliedBy($left)->minus($before);
        $sold = $until->isNegative() ? BigDecimal::zero() : ($until->isGreaterThan($free) ? $free : $until->toScale(4, RoundingMode::Down));
        $rest = $free->minus($sold);
        $basis = ['At the pace of the last weeks, the lot that ends first taken first.', 'بوتيرة الأسابيع الأخيرة، مع البدء بما ينتهي أولاً.'];
        $guess = static fn (BigDecimal $of): Metric => Metric::estimated($of->strippedOfTrailingZeros(), $basis[0], basisAr: $basis[1]);

        return new LotOutlook($lot, $rest->isPositive() ? LotOutlook::LEFT_OVER : ($left <= $soon ? LotOutlook::SOON : LotOutlook::FINE), $left, $turn, $guess($sold), $guess($rest));
    }

    private static function byDay(LotLying $one, LotLying $other): int
    {
        return [$one->expiresOn ?? '9999-12-31', $one->key] <=> [$other->expiresOn ?? '9999-12-31', $other->key];
    }

    private static function days(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false);
    }
}

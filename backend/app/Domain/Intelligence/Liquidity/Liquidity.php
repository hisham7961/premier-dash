<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;

/**
 * From the balances of an account to what may be used of it.
 *
 * What one bank calls available another calls booked, so neither is taken at its word: what may be used is the smaller
 * of what is available and of what is booked less everything that is held. That way a line of credit the bank counts as
 * available never becomes money of the company, and a hold the bank already took off is not taken off twice.
 */
final class Liquidity
{
    /** By kind, what stands there and is not to be used. */
    private const HELD = ['reserved', 'restricted'];

    public static function of(AccountTold $told): Position
    {
        $day = $told->day();
        $only = static fn (string $kind): ?Money => $told->kinds[$kind]['amount'] ?? null;
        $metric = static fn (?Money $one): Metric => $one === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($one);

        if ($told->isWithAPayer) {
            // What a payment company calls available can be paid out. It is at the company's bank when the bank says so.
            $there = self::sum(array_filter([$only('available') ?? $only('booked'), $only('pending')]), $told->currency);

            return new Position($told->currency, $day ?? ($told->kinds['pending']['day'] ?? null), $metric(null), $metric($there), $metric(self::sum(array_filter([$only('reserved'), $only('restricted')]), $told->currency)),
                self::marked($told), $metric(null), Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'A payment company holds it. It can be used once it was paid out.', 'هذا المبلغ لدى شركة دفع، ويمكن استخدامه بعد تحويله.'), $metric(null));
        }

        [$free, $missing] = self::free($told, $day);

        return new Position($told->currency, $day, $metric($only('booked')), $metric($only('pending') ?? self::sum($told->waiting, $told->currency)), $metric($only('reserved')), self::restricted($told), $metric($only('credit_line')), $free, $missing);
    }

    /**
     * Several accounts, or several companies, in one currency. One that is not known leaves the sum an estimate that says so.
     *
     * @param  list<Metric>  $parts
     */
    public static function total(array $parts, string $currency): Metric
    {
        $known = array_values(array_filter($parts, static fn (Metric $one): bool => $one->money()?->currency === $currency));

        if ($known === []) {
            return $parts === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::missingAs($parts[0]);
        }

        $sum = Metric::ok(array_reduce($known, static fn (Money $sum, Metric $one): Money => $sum->plus($one->money() ?? Money::zero($currency)), Money::zero($currency)))->asSureAs(...$known);
        $missing = count($parts) - count($known);

        return $missing === 0 ? $sum : $sum->doubted(
            "{$missing} of ".count($parts).' are not known and not in it.', "لا يُعرف {$missing} من أصل ".count($parts).' وليس ضمن المجموع.', ['missing' => $missing],
        );
    }

    /** @param  list<CompanyStands>  $companies */
    public static function together(array $companies, string $currency): Together
    {
        $short = [];

        foreach ($companies as $one) {
            $free = $one->free->money();
            $due = $one->due->money();

            if ($free?->currency === $currency && $due?->currency === $currency && $due->compareTo($free) > 0) {
                $short[$one->company] = $due->minus($free);
            }
        }

        $free = self::total(array_column($companies, 'free'), $currency);
        $due = self::total(array_column($companies, 'due'), $currency)->money();

        return new Together($free, $short, $short !== [] && $due !== null && $free->money() !== null && $free->money()->compareTo($due) >= 0);
    }

    /** What is left of an amount without another. Where one of them is not known, or is in another currency, nothing is. */
    public static function less(Metric $whole, Metric $part): Metric
    {
        [$from, $of] = [$whole->money(), $part->money()];

        return match (true) {
            $from === null => Metric::missingAs($whole),
            $of === null => Metric::missingAs($part),
            $from->currency !== $of->currency => Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE),
            default => Metric::ok($from->minus($of))->asSureAs($whole, $part),
        };
    }

    /**
     * What came in and went out without what only moved between accounts of the same company.
     *
     * @param  list<Money>  $moved  each transfer once, where both of its sides were seen
     * @return array{in: Metric, out: Metric}
     */
    public static function withoutOwn(Metric $in, Metric $out, array $moved): array
    {
        $less = static function (Metric $whole) use ($moved): Metric {
            $money = $whole->money();
            $own = $money === null ? [] : array_filter($moved, static fn (Money $one): bool => $one->currency === $money->currency);

            return $money === null || $own === [] ? $whole : Metric::ok(array_reduce($own, static fn (Money $left, Money $one): Money => $left->minus($one), $money))->asSureAs($whole);
        };

        return ['in' => $less($in), 'out' => $less($out)];
    }

    /**
     * From what is booked to what may be used, over several accounts in one currency: what is held, what is restricted,
     * and what the bank takes off without saying what it is. Nothing where one of them does not say what is booked.
     *
     * @param  non-empty-list<Position>  $accounts
     * @return ?array{booked: Metric, held: Metric, restricted: Metric, other: Metric, free: Metric}
     */
    public static function steps(array $accounts): ?array
    {
        $currency = $accounts[0]->currency;
        $sum = static fn (string $part): Money => array_reduce($accounts, static fn (Money $sum, Position $one): Money => $sum->plus($one->{$part}->money() ?? Money::zero($one->currency)), Money::zero($currency));

        if (array_any($accounts, static fn (Position $one): bool => $one->booked->money() === null || $one->free->money() === null || $one->currency !== $currency)) {
            return null;
        }

        [$booked, $held, $restricted, $free] = [$sum('booked'), $sum('heldBack')->abs(), $sum('restricted'), $sum('free')];
        $sure = array_column($accounts, 'free');

        return [
            'booked' => Metric::ok($booked), 'held' => Metric::ok($held->negated()), 'restricted' => Metric::ok($restricted->negated()),
            'other' => Metric::ok($free->minus($booked)->plus($held)->plus($restricted))->asSureAs(...$sure), 'free' => Metric::ok($free)->asSureAs(...$sure),
        ];
    }

    /** @return array{0: Metric, 1: Metric} what may be used, and how far it is below nought */
    private static function free(AccountTold $told, ?string $day): array
    {
        $booked = $told->kinds['booked'] ?? null;
        $available = $told->kinds['available'] ?? null;

        if ($day === null) {
            $why = Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'No balance of this account was ever told.', 'لم يُذكر أي رصيد لهذا الحساب.');

            return [$why, $why];
        }

        $nothing = Money::zero($told->currency);
        $held = self::sum(array_map(static fn (string $kind): Money => $told->kinds[$kind]['amount']->abs(), array_values(array_filter(self::HELD, static fn (string $kind): bool => isset($told->kinds[$kind])))), $told->currency) ?? $nothing;
        [$leftOut, $besides] = [$nothing, $nothing];

        foreach ($told->marked as $one) {
            $one->isLeftOut ? $leftOut = $leftOut->plus($one->amount) : $besides = $besides->plus($one->amount);
        }

        // What a person says the bank leaves out and what the bank itself says is held are the same money.
        $held = $leftOut->compareTo($held) > 0 ? $leftOut : $held;
        $doubts = [];
        $left = null;

        if ($booked !== null) {
            $left = $booked['amount']->minus($held);
        }

        if ($available !== null && ($booked === null || $available['day'] === $booked['day'])) {
            $left = $left === null || $available['amount']->compareTo($left) < 0 ? $available['amount'] : $left;

            if ($booked === null && isset($told->kinds['credit_line'])) {
                $doubts[] = ['The bank does not say what is booked, so part of it may be the line of credit.', 'لا يذكر البنك الرصيد المقيّد، فقد يكون جزء منه من حد الائتمان.'];
            }
        } elseif ($available !== null && $available['day'] > ($booked['day'] ?? '')) {
            // A newer word of what is available is nearer to today than an older balance less its holds.
            $left = $available['amount'];
            $doubts[] = ['The booked balance is of an earlier day than the available one.', 'الرصيد المقيّد ليوم أقدم من يوم الرصيد المتاح.'];
        } elseif ($booked !== null) {
            $doubts[] = ['The bank does not say what is available on that day. Holds it did not tell of are not taken off.', 'لا يذكر البنك المتاح في ذلك اليوم، ولم تُخصم حجوزات لم يذكرها.'];
        }

        foreach (self::HELD as $kind) {
            if (isset($told->kinds[$kind]) && $told->kinds[$kind]['day'] < $day) {
                $doubts[] = ['What is held was told on an earlier day and is taken to hold still.', 'ذُكر المحجوز في يوم أقدم واعتُبر قائماً.'];

                break;
            }
        }

        $left = ($left ?? $nothing)->minus($besides);
        $sure = static function (Money $amount) use ($doubts): Metric {
            return $doubts === [] ? Metric::ok($amount) : Metric::estimated($amount, implode(' ', array_column($doubts, 0)), basisAr: implode(' ', array_column($doubts, 1)));
        };

        return $left->isNegative() ? [$sure($nothing), $sure($left->abs())] : [$sure($left), $sure($nothing)];
    }

    private static function restricted(AccountTold $told): Metric
    {
        $bank = $told->kinds['restricted']['amount'] ?? null;
        $leftOut = self::sum(array_map(static fn (Marked $one): Money => $one->amount, array_filter($told->marked, static fn (Marked $one): bool => $one->isLeftOut)), $told->currency);
        $besides = self::sum(array_map(static fn (Marked $one): Money => $one->amount, array_filter($told->marked, static fn (Marked $one): bool => ! $one->isLeftOut)), $told->currency);
        $known = $bank === null || ($leftOut !== null && $leftOut->compareTo($bank->abs()) > 0) ? $leftOut : $bank->abs();
        $all = self::sum(array_filter([$known, $besides]), $told->currency);

        return $all === null ? Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'Neither the bank nor anybody here says that something of it is not to be used.', 'لا البنك ولا أحد هنا يذكر أن جزءاً منه لا يجوز استخدامه.') : Metric::ok($all);
    }

    private static function marked(AccountTold $told): Metric
    {
        return self::restricted(new AccountTold($told->currency, [], $told->marked));
    }

    /** @param  array<Money>  $amounts */
    private static function sum(array $amounts, string $currency): ?Money
    {
        return $amounts === [] ? null : array_reduce($amounts, static fn (Money $sum, Money $one): Money => $sum->plus($one), Money::zero($currency));
    }
}

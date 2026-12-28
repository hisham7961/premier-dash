<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use Carbon\CarbonImmutable;

/**
 * From the balances of an account to what may be used of it.
 *
 * What one bank calls available another calls booked, so neither is taken at its word: what may be used is the smaller
 * of what is available and of what is booked less everything that is held. That way a line of credit the bank counts as
 * available never becomes money of the company, and a hold the bank already took off is not taken off twice.
 */
final class Liquidity
{
    /** So many days without a newer balance, and what an account holds today is not known. */
    public const FRESH_DAYS = 3;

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
                self::marked($told), $metric(null), Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'A payment company holds it. It can be used once it was paid out.', 'هذا المبلغ لدى شركة دفع، ويمكن استخدامه بعد تحويله.'), $metric(null), $metric(null), $metric(self::sum(array_filter([$only('reserved')?->abs(), $only('restricted')?->abs()]), $told->currency)));
        }

        [$free, $missing, $goingOut, $kept] = self::free($told, $day);

        return new Position($told->currency, $day, $metric($only('booked')), $metric($only('pending') ?? self::sum(array_column($told->waiting, 'amount'), $told->currency)), $metric($only('reserved')), self::restricted($told), $metric($only('credit_line')), $free, $missing, $metric($goingOut), $metric($kept));
    }

    /** The same account as it is seen today: what could be used on an earlier day is an estimate of today, and names that day. */
    public static function asOf(Position $one, string $today): Position
    {
        if ($one->day === null || $one->day >= CarbonImmutable::parse($today)->subDays(self::FRESH_DAYS)->toDateString()) {
            return $one;
        }

        [$en, $ar] = [PeriodName::day($one->day, 'en'), PeriodName::day($one->day, 'ar')];
        $old = static fn (Metric $amount): Metric => $amount->doubted("The balance is of {$en}. What the account holds today is not known.", "الرصيد ليوم {$ar}، ولا يُعرف ما في الحساب اليوم.");

        return new Position($one->currency, $one->day, $one->booked, $one->onItsWay, $one->heldBack, $one->restricted, $one->credit, $old($one->free), $old($one->missing), $one->goingOut, $one->kept);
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

    /**
     * What a company is below nought at one account is taken off what it may use at the others before it is held against what
     * it has to pay.
     *
     * @param  list<CompanyStands>  $companies
     */
    public static function together(array $companies, string $currency): Together
    {
        $short = [];
        $own = array_map(self::own(...), $companies);

        foreach ($companies as $at => $one) {
            $free = $own[$at]->money();
            $due = $one->due->money();

            if ($free?->currency === $currency && $due?->currency === $currency && $due->compareTo($free) > 0) {
                $short[$one->company] = $due->minus($free);
            }
        }

        $free = self::total(array_column($companies, 'free'), $currency);
        $due = self::total(array_column($companies, 'due'), $currency)->money();
        $all = self::total($own, $currency)->money();

        return new Together($free, $short, $short !== [] && $due !== null && $all !== null && $all->compareTo($due) >= 0);
    }

    /** What a company may use less what it is below nought elsewhere. Where the one is not known, neither is the other. */
    public static function own(CompanyStands $one): Metric
    {
        return $one->below === null ? $one->free : self::less($one->free, $one->below);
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
     * @param  list<Money>  $moved  what came in by transfers of the company to itself, each once
     * @param  ?list<Money>  $left  what went out by them, where that is not the same: one side can lie outside of the days
     * @return array{in: Metric, out: Metric}
     */
    public static function withoutOwn(Metric $in, Metric $out, array $moved, ?array $left = null): array
    {
        $less = static function (Metric $whole, array $moved): Metric {
            $money = $whole->money();
            $own = $money === null ? [] : array_filter($moved, static fn (Money $one): bool => $one->currency === $money->currency);

            return $money === null || $own === [] ? $whole : Metric::ok(array_reduce($own, static fn (Money $left, Money $one): Money => $left->minus($one), $money))->asSureAs($whole);
        };

        return ['in' => $less($in, $moved), 'out' => $less($out, $left ?? $moved)];
    }

    /**
     * From what is booked to what may be used, over several accounts in one currency: what is held, what is restricted, what
     * is on its way out, and what the bank takes off without saying what it is. An account below nought gives nothing to use
     * and takes nothing from the others here, so what it is below stands as a step of its own. Nothing where one of them
     * does not say what is booked.
     *
     * @param  non-empty-list<Position>  $accounts
     * @return ?array{booked: Metric, held: Metric, restricted: Metric, pending: Metric, below: Metric, other: Metric, newer: Metric, free: Metric}
     */
    public static function steps(array $accounts): ?array
    {
        $currency = $accounts[0]->currency;
        $sum = static fn (string $part): Money => array_reduce($accounts, static fn (Money $sum, Position $one): Money => $sum->plus($one->{$part}->money() ?? Money::zero($one->currency)), Money::zero($currency));

        if (array_any($accounts, static fn (Position $one): bool => $one->booked->money() === null || $one->free->money() === null || $one->currency !== $currency)) {
            return null;
        }

        $nothing = Money::zero($currency);
        [$booked, $kept, $restricted, $goingOut, $below, $free] = [$sum('booked'), $sum('kept'), $sum('restricted'), $sum('goingOut'), $sum('missing'), $sum('free')];
        $rest = $free->minus($booked)->plus($kept)->plus($goingOut)->minus($below);
        $sure = array_column($accounts, 'free');

        return [
            // What is held and what is restricted can be the same money. It goes off once.
            'booked' => Metric::ok($booked), 'held' => Metric::ok($restricted->minus($kept)), 'restricted' => Metric::ok($restricted->negated()), 'pending' => Metric::ok($goingOut->negated()), 'below' => Metric::ok($below),
            'other' => Metric::ok($rest->isNegative() ? $rest : $nothing)->asSureAs(...$sure), 'newer' => Metric::ok($rest->isNegative() ? $nothing : $rest)->asSureAs(...$sure), 'free' => Metric::ok($free)->asSureAs(...$sure),
        ];
    }

    /** @return array{0: Metric, 1: Metric, 2: ?Money, 3: ?Money} what may be used, how far it is below nought, what goes out and was taken off, and what is held or restricted, each once */
    private static function free(AccountTold $told, ?string $day): array
    {
        $booked = $told->kinds['booked'] ?? null;
        $available = $told->kinds['available'] ?? null;

        $nothing = Money::zero($told->currency);
        $held = self::sum(array_map(static fn (string $kind): Money => $told->kinds[$kind]['amount']->abs(), array_values(array_filter(self::HELD, static fn (string $kind): bool => isset($told->kinds[$kind])))), $told->currency) ?? $nothing;
        [$leftOut, $besides] = [$nothing, $nothing];

        foreach ($told->marked as $one) {
            $one->isLeftOut ? $leftOut = $leftOut->plus($one->amount) : $besides = $besides->plus($one->amount);
        }

        // What a person says the bank leaves out and what the bank itself says is held are the same money.
        $held = $leftOut->compareTo($held) > 0 ? $leftOut : $held;
        $kept = $held->plus($besides);
        $kept = $kept->isPositive() ? $kept : null;

        if ($day === null) {
            $why = Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'No balance of this account was ever told.', 'لم يُذكر أي رصيد لهذا الحساب.');

            return [$why, $why, null, $kept];
        }

        $doubts = [];
        $isAvailableNewest = $available !== null && $available['day'] >= ($booked['day'] ?? '');

        if ($booked !== null && $available !== null && $available['day'] === $booked['day']) {
            $less = $booked['amount']->minus($held);
            $left = $available['amount']->compareTo($less) < 0 ? $available['amount'] : $less;
        } elseif ($available !== null && $isAvailableNewest) {
            [$left, $doubts] = self::ofTheAvailable($told, $held);

            if ($left === null) {
                $why = Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The bank may count the line of credit as available, and does not say what is booked. What of it belongs to the company cannot be told.', 'قد يحتسب البنك حد الائتمان ضمن المتاح ولا يذكر الرصيد المقيّد، فلا يمكن معرفة ما يخص الشركة منه.');

                return [$why, $why, null, $kept];
            }
        } else {
            $left = ($booked['amount'] ?? $nothing)->minus($held);
            $doubts[] = ['The bank does not say what is available on that day. Holds it did not tell of are not taken off.', 'لا يذكر البنك المتاح في ذلك اليوم، ولم تُخصم حجوزات لم يذكرها.'];
        }

        foreach (self::HELD as $kind) {
            if (isset($told->kinds[$kind]) && $told->kinds[$kind]['day'] < $day) {
                $doubts[] = ['What is held was told on an earlier day and is taken to hold still.', 'ذُكر المحجوز في يوم أقدم واعتُبر قائماً.'];

                break;
            }
        }

        $goingOut = self::goingOut($told, $isAvailableNewest ? $available['day'] : null);

        if ($goingOut !== null) {
            $doubts[] = ['What is pending at the bank and goes out is taken off. What comes in counts once it is booked.', 'خُصمت الحركات الصادرة التي ما زالت معلّقة لدى البنك، ولا يُحتسب الوارد منها إلا بعد قيده.'];
        }

        $left = $left->minus($besides)->minus($goingOut ?? $nothing);
        $sure = static function (Money $amount) use ($doubts): Metric {
            return $doubts === [] ? Metric::ok($amount) : Metric::estimated($amount, implode(' ', array_column($doubts, 0)), basisAr: implode(' ', array_column($doubts, 1)));
        };

        return [...$left->isNegative() ? [$sure($nothing), $sure($left->abs())] : [$sure($left), $sure($nothing)], $goingOut, $kept];
    }

    /**
     * What is the company's own of an available balance no booked one of the same day stands beside. The line of credit is
     * taken off, and no more is told than was booked before less what is held, unless the bank is known to leave both out.
     *
     * @return array{0: ?Money, 1: list<array{0: string, 1: string}>} nothing where it cannot be told
     */
    private static function ofTheAvailable(AccountTold $told, Money $held): array
    {
        $amount = $told->kinds['available']['amount'];
        $booked = $told->kinds['booked']['amount'] ?? null;
        $credit = $told->kinds['credit_line']['amount'] ?? null;
        $credit = $credit?->isZero() ? null : $credit?->abs();
        $before = $told->availableBefore;
        $earlier = ['The booked balance is of an earlier day than the available one.', 'الرصيد المقيّد ليوم أقدم من يوم الرصيد المتاح.'];

        if ($booked !== null && $before !== null && $before->compareTo($booked) <= 0) {
            return [$before->compareTo($booked->minus($held)) <= 0 ? $amount : $amount->minus($held), [$earlier]];
        }

        // Smaller than the line of credit, it either leaves that out or is money the company owes. Nothing told says which.
        if ($credit !== null && $before === null && $amount->compareTo($credit) < 0) {
            return [null, []];
        }

        $own = $credit === null ? $amount : $amount->minus($credit);

        if ($booked === null) {
            return [$own, $credit === null ? [] : [['The bank does not say what is booked. The line of credit is taken off, because it may be among the available.', 'لا يذكر البنك الرصيد المقيّد، فخُصم حد الائتمان لأنه قد يكون ضمن المتاح.']]];
        }

        $less = $booked->minus($held);

        return $less->compareTo($own) < 0
            ? [$less, [$earlier, ['More may be available by now. It is not counted, because credit or a hold may be among it.', 'قد يكون المتاح الآن أكثر، ولم يُحتسب الفرق لأنه قد يشمل ائتماناً أو مبالغ محجوزة.']]]
            : [$own, [$earlier]];
    }

    /** What is pending and goes out, as far as the balance does not know of it: all of it beside a booked one, and what is of a later day beside an available one. */
    private static function goingOut(AccountTold $told, ?string $isInUpTo): ?Money
    {
        $counts = static fn (Money $amount, string $day): bool => $amount->isNegative() && ($isInUpTo === null || $day > $isInUpTo);
        $moved = self::sum(array_map(static fn (Waiting $one): Money => $one->amount->abs(), array_values(array_filter($told->waiting, static fn (Waiting $one): bool => $counts($one->amount, $one->day)))), $told->currency);
        $said = $told->kinds['pending'] ?? null;
        $said = $said !== null && $counts($said['amount'], $said['day']) ? $said['amount']->abs() : null;

        return $said !== null && ($moved === null || $said->compareTo($moved) > 0) ? $said : $moved;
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

<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;

/**
 * From what was taken to what reached the bank: 300 taken less a fee of 6 is 294 to be expected, and that is all that is
 * known until a movement at the bank is tied to it. Where a fee is missing or assumed the bank is held against what the
 * payer says it paid, and where the payer says nothing either, nobody can tell whether something is short.
 */
final class Settlement
{
    /**
     * @param  Metric  $taken  what the payment company took from customers
     * @param  list<Part>  $kept  fees, refunds, reserves and the rest it takes off; a missing one leaves the expectation before it
     * @param  ?Money  $told  what the payer says it paid out
     * @param  list<BankRecord>  $atTheBank  movements that might be it; only tied ones count, and a payout may come in several
     */
    public static function of(Metric $taken, array $kept, ?Money $told = null, array $atTheBank = []): Settled
    {
        $expected = Contribution::of($taken, $kept)->amount;
        $says = $told === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok($told);
        $tied = array_values(array_filter($atTheBank, static fn (BankRecord $one): bool => $one->link !== null));

        if ($tied === []) {
            $none = $atTheBank === []
                ? Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'No movement at the bank is tied to it yet.', 'لا توجد بعد حركة في البنك مرتبطة به.')
                : Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'A movement at the bank looks like it, and nothing ties the two together.', 'توجد في البنك حركة تشبهه، ولا يربط بينهما شيء.');

            return new Settled($expected, $says, $none, $none, Settled::UNVERIFIED);
        }

        $link = implode(', ', array_unique(array_map(static fn (BankRecord $one): string => (string) $one->link, $tied)));
        $currency = $tied[0]->amount->currency;

        if (array_any($tied, static fn (BankRecord $one): bool => $one->amount->currency !== $currency)) {
            $none = Metric::missing(Unavailable::MISSING_EXCHANGE_RATE, 'What came is in several currencies.', 'ما وصل بعملات متعددة.');

            return new Settled($expected, $says, $none, $none, Settled::NOT_COMPARABLE, $link);
        }

        $came = array_reduce($tied, static fn (Money $sum, BankRecord $one): Money => $sum->plus($one->amount), Money::zero($currency));
        $due = $expected->money();

        if ($due === null || $due->currency !== $currency) {
            $none = $due === null ? Metric::missingAs($expected) : Metric::missing(Unavailable::MISSING_EXCHANGE_RATE, 'The bank shows another currency than the payer.', 'يذكر البنك عملة غير عملة المزوّد.');

            return new Settled($expected, $says, Metric::ok($came), $none, Settled::NOT_COMPARABLE, $link);
        }

        if ($expected->isEstimated()) {
            // What is not known of a fee cannot be told from what did not arrive. The payer's own word can be held against the bank.
            return $told?->currency === $currency ? self::against($told, $came, $expected, $says, $link, Settled::AGAINST_TOLD)
                : new Settled($expected, $says, Metric::ok($came), Metric::ok($came->minus($due))->asSureAs($expected), Settled::NOT_ENOUGH_TOLD, $link);
        }

        return self::against($due, $came, $expected, $says, $link, Settled::AGAINST_EXPECTED);
    }

    private static function against(Money $due, Money $came, Metric $expected, Metric $says, string $link, string $against): Settled
    {
        $difference = $came->minus($due);

        return new Settled($expected, $says, Metric::ok($came), Metric::ok($difference), match (true) {
            $difference->isZero() => Settled::VERIFIED,
            $difference->isNegative() => Settled::SHORT,
            default => Settled::OVER,
        }, $link, $against);
    }
}

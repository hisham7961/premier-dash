<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * What the own ledger says a month of a provider cost, beside what the provider charged for it. Both tell of the same
 * money: they are never added, and the difference is what is asked about.
 */
final readonly class BillAgainstLedger
{
    public const string AGREES = 'agrees';

    public const string BILL_IS_MORE = 'bill_is_more';

    public const string BILL_IS_LESS = 'bill_is_less';

    /** The month is not over or its bill is still an estimate, so a difference would say nothing. */
    public const string STILL_OPEN = 'still_open';

    /** The bill was not read for every day the ledger is asked about, so it is short by what nobody knows. */
    public const string NOT_READ_WHOLE = 'not_read_whole';

    public const string NO_BILL = 'no_bill';

    public const string NOT_IN_THE_LEDGER = 'not_in_the_ledger';

    /** Two that differ by less than this part of a hundred agree: a price is rounded on both sides. */
    private const string ALIKE = '1';

    private function __construct(public string $state, public Metric $ledger, public Metric $bill, public Metric $difference) {}

    public static function of(?Money $ledger, bool $isLedgerEstimated, ?Money $bill, bool $isStillOpen, bool $isReadWhole = true): self
    {
        $none = Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);
        $own = match (true) {
            $ledger === null => $none,
            $isLedgerEstimated => Metric::ok($ledger)->doubted('Some calls came back without a price and stand at an estimate.', 'عادت بعض الطلبات دون سعر، فحُسبت تقديراً.'),
            default => Metric::ok($ledger),
        };
        $theirs = match (true) {
            $bill === null => $none,
            ! $isReadWhole => Metric::ok($bill)->doubted('The bill is read for a part of these days only.', 'قُرئت الفاتورة لبعض هذه الأيام فقط.'),
            $isStillOpen => Metric::ok($bill)->doubted('The month is not closed at the provider.', 'لم يُغلق الشهر لدى المزوّد.'),
            default => Metric::ok($bill),
        };

        if ($ledger === null || $bill === null) {
            return new self($bill === null ? self::NO_BILL : self::NOT_IN_THE_LEDGER, $own, $theirs, $none);
        }

        $difference = $bill->minus($ledger);
        $isAlike = BigDecimal::of($difference->abs()->toDecimalString())->multipliedBy(100)->isLessThanOrEqualTo(BigDecimal::of($bill->abs()->toDecimalString())->multipliedBy(self::ALIKE));

        return new self(match (true) {
            ! $isReadWhole => self::NOT_READ_WHOLE,
            $isStillOpen => self::STILL_OPEN,
            $isAlike => self::AGREES,
            default => $difference->isPositive() ? self::BILL_IS_MORE : self::BILL_IS_LESS,
        }, $own, $theirs, Metric::ok($difference)->asSureAs($own, $theirs));
    }
}

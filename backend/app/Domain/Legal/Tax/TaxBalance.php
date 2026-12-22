<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;

/**
 * What is still owed on one tax for one period: what is due, less what was paid to the authority, and
 * with what the authority gave back added on again.
 *
 * Worked out from the register each time and kept nowhere. The tax suppliers charged plays no part
 * here: it is already inside what is due. A result below nought is what the authority owes.
 */
final readonly class TaxBalance
{
    /**
     * @param  iterable<LegalTaxPayment>  $payments  the ones that stand
     * @param  iterable<LegalTaxRefundClaim>  $claims
     * @param  string  $books  the currency to add up in where what is due names none
     * @return array{due: Metric, paid: Metric, given_back: Metric, awaited: Metric, outstanding: Metric}
     */
    public static function of(Metric $due, iterable $payments, iterable $claims, string $books): array
    {
        $payments = [...$payments];
        $claims = [...$claims];
        $currency = $due->money()->currency ?? self::theOneCurrencyOf($payments, $claims) ?? $books;
        $paid = self::sum($currency);
        $back = self::sum($currency);
        $awaited = self::sum($currency);
        $received = 0;
        $open = 0;

        foreach ($payments as $payment) {
            $paid->addMoney($payment->money(), $payment->paid_on, $payment->company_id);
        }

        foreach ($claims as $claim) {
            foreach ($claim->steps->where('state', LegalTaxRefundStep::RECEIVED) as $step) {
                $back->add((string) $step->amount, (string) $claim->currency_code, $step->happened_on, $claim->company_id);
                $received++;
            }

            $left = self::stillAwaited($claim);

            if ($left !== null) {
                // Not received yet, so it is read at the day the authority was last heard from.
                $awaited->addMoney($left, $claim->steps->last()->happened_on, $claim->company_id);
                $open++;
            }
        }

        $paidFigure = $payments === []
            ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'No payment of this tax for this period is recorded here.', [], 'لا يوجد هنا سداد مسجَّل لهذه الضريبة عن هذه الفترة.')
            : Metric::summed($paid);

        return [
            'due' => $due,
            'paid' => $paidFigure,
            'given_back' => $received === 0
                ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'No refund of this tax for this period is recorded as received.', [], 'لا يوجد استرداد مسجَّل كمستلَم لهذه الضريبة عن هذه الفترة.')
                : Metric::summed($back),
            'awaited' => $open === 0
                ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'Nothing is recorded as asked back and still awaited.', [], 'لا يوجد مبلغ مسجَّل كمطلوب استرداده ولم يصل بعد.')
                : Metric::summed($awaited),
            'outstanding' => self::outstanding($due, $paid, $back, $payments !== []),
        ];
    }

    private static function outstanding(Metric $due, MoneySum $paid, MoneySum $back, bool $anyPaid): Metric
    {
        $owed = $due->money();

        if ($owed === null) {
            return Metric::unavailable(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'What is due for this period is not known, so what is still owed of it is not either.', [],
                'ما هو مستحق عن هذه الفترة غير معروف، فلا يُعرف ما بقي منه.',
            );
        }

        foreach ([$paid, $back] as $sum) {
            if (! $sum->isComplete()) {
                return Metric::summed($sum);
            }
        }

        $left = $owed->minus($paid->total())->plus($back->total());

        // A return that was handed in states what is due. Everything else is somebody's estimate, and
        // so is a balance that takes silence for "nothing was paid".
        return match (true) {
            ! $anyPaid => Metric::estimated(
                $left, 'No payment is recorded here, so all that is due is shown as still owed.', [],
                'لا يوجد هنا سداد مسجَّل، فيظهر كامل المستحق على أنه لم يُسدَّد.',
            ),
            $due->state !== Metric::OK => Metric::estimated(
                $left, 'The tax worked out for the period, less what is recorded as paid.', [],
                'الضريبة المحتسبة عن الفترة ناقص ما هو مسجَّل كمدفوع.',
            ),
            default => Metric::ok($left),
        };
    }

    /** What the authority has yet to give back: what it agreed to, or what it was asked for. */
    private static function stillAwaited(LegalTaxRefundClaim $claim): ?Money
    {
        if (! in_array($claim->state(), [
            LegalTaxRefundStep::CLAIMED, LegalTaxRefundStep::QUERIED, LegalTaxRefundStep::AGREED, LegalTaxRefundStep::RECEIVED,
        ], true)) {
            return null;
        }

        $agreed = $claim->steps->last(static fn (LegalTaxRefundStep $step): bool => $step->state === LegalTaxRefundStep::AGREED);
        $left = $agreed === null ? $claim->money() : Money::of((string) $agreed->amount, (string) $claim->currency_code);

        foreach ($claim->steps->where('state', LegalTaxRefundStep::RECEIVED) as $step) {
            $left = $left->minus(Money::of((string) $step->amount, (string) $claim->currency_code));
        }

        return $left->isPositive() ? $left : null;
    }

    /**
     * @param  list<LegalTaxPayment>  $payments
     * @param  list<LegalTaxRefundClaim>  $claims
     */
    private static function theOneCurrencyOf(array $payments, array $claims): ?string
    {
        $used = array_values(array_unique(array_map(
            static fn (LegalTaxPayment|LegalTaxRefundClaim $row): string => (string) $row->currency_code, [...$payments, ...$claims],
        )));

        return count($used) === 1 ? $used[0] : null;
    }

    private static function sum(string $currency): MoneySum
    {
        return new MoneySum($currency, CurrencyConverter::make());
    }
}

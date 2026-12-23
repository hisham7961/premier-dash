<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;

/**
 * What is still owed on one tax for one period: what is due, with penalties added, less what was paid to
 * the authority and what a decision took off, and with what the authority gave back added on again.
 *
 * Worked out from the register each time and kept nowhere. The tax suppliers charged plays no part
 * here: it is already inside what is due. A result below nought is what the authority owes.
 */
final readonly class TaxBalance
{
    /**
     * A payment is taken off what is owed where a document or the books show it. One that somebody only
     * wrote down is told beside the balance until then.
     *
     * @param  iterable<LegalTaxPayment>  $payments  the ones that stand
     * @param  iterable<LegalTaxRefundClaim>  $claims
     * @param  ?string  $books  the currency to add up in where what is due names none, or null where those books name none
     * @param  iterable<LegalTaxLiabilityEvent>  $events  penalties and what was taken off, the ones that stand
     * @param  ?Money  $paidInTheBooks  what the entry the tax was tied to shows as paid
     * @return array{due: Metric, charged: Metric, paid: Metric, said_paid: ?Metric, given_back: Metric, removed: Metric, awaited: Metric, outstanding: Metric}
     */
    public static function of(Metric $due, iterable $payments, iterable $claims, ?string $books, iterable $events = [], ?Money $paidInTheBooks = null): array
    {
        $payments = [...$payments];
        $said = array_filter($payments, static fn (LegalTaxPayment $one): bool => ! $one->hasAPaper());
        $claims = [...$claims];
        $events = [...$events];
        $rows = [...$payments, ...$claims, ...$events];
        // With nothing on record there is nothing to add, and any code will do. This one is ISO's own for no currency.
        $currency = $due->money()->currency ?? self::theOneCurrencyOf($rows) ?? $books ?? (string) ($rows[0]->currency_code ?? 'XXX');
        $payments = array_filter($payments, static fn (LegalTaxPayment $one): bool => $one->hasAPaper());
        $paid = self::sum($currency);
        $unproven = self::sum($currency);
        $back = self::sum($currency);
        $awaited = self::sum($currency);
        $charged = self::sum($currency);
        $removed = self::sum($currency);
        $received = 0;
        $open = 0;

        foreach ($payments as $payment) {
            $paid->addMoney($payment->money(), $payment->paid_on, $payment->company_id);
        }

        foreach ($said as $payment) {
            $unproven->addMoney($payment->money(), $payment->paid_on, $payment->company_id);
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

        foreach ($events as $event) {
            ($event->addsToWhatIsOwed() ? $charged : $removed)->addMoney($event->money(), $event->happened_on, $event->book()->companyId);
        }

        [$added, $taken] = [
            count(array_filter($events, static fn (LegalTaxLiabilityEvent $event): bool => $event->addsToWhatIsOwed())),
            count(array_filter($events, static fn (LegalTaxLiabilityEvent $event): bool => ! $event->addsToWhatIsOwed())),
        ];
        $paidFigure = self::paid($paid, $payments !== [], self::noMoreThan($paidInTheBooks, $due, $charged), $said !== []);

        return [
            'due' => $due,
            'charged' => $added === 0
                ? Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'No penalty or interest on this tax is recorded for this period.', 'لا توجد غرامة أو فائدة مسجَّلة على هذه الضريبة عن هذه الفترة.')
                : Metric::summed($charged),
            'paid' => $paidFigure,
            // Said to be paid, and taken off nothing.
            'said_paid' => $said === [] ? null : Metric::summed($unproven),
            'given_back' => $received === 0
                ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'No refund of this tax for this period is recorded as received.', [], 'لا يوجد استرداد مسجَّل كمستلَم لهذه الضريبة عن هذه الفترة.')
                : Metric::summed($back),
            'removed' => $taken === 0
                ? Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'Nothing was reversed, cancelled or settled another way.', 'لم يُعكس شيء منها ولم يُلغَ ولم يُسوَّ بطريقة أخرى.')
                : Metric::summed($removed),
            'awaited' => $open === 0
                ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'Nothing is recorded as asked back and still awaited.', [], 'لا يوجد مبلغ مسجَّل كمطلوب استرداده ولم يصل بعد.')
                : Metric::summed($awaited),
            'outstanding' => self::outstanding($due, $paidFigure, $paid, $back, $charged, $removed, $said !== []),
        ];
    }

    /** An entry of the books can hold more than this tax. What was paid of it is this tax's up to all that was to be paid of that. */
    private static function noMoreThan(?Money $books, Metric $due, MoneySum $charged): ?Money
    {
        $owes = $due->money();

        if ($books === null || $owes === null || ! $charged->isComplete() || $owes->currency !== $books->currency) {
            return $books;
        }

        $owes = $owes->plus($charged->total());

        return $owes->isPositive() && $books->compareTo($owes) > 0 ? $owes : $books;
    }

    /**
     * What was paid, as the register says and as the books say.
     *
     * One payment can be in both, so they are not added. The larger is taken: whoever recorded less
     * than the books show has not finished recording.
     */
    private static function paid(MoneySum $recorded, bool $anything, ?Money $books, bool $anySaid): Metric
    {
        $here = $anything && $recorded->isComplete() ? $recorded->total() : null;

        if ($books !== null && $books->isPositive() && ($anything === false || ($here !== null && $here->currency === $books->currency && $books->compareTo($here) > 0))) {
            return Metric::ok($books, ['from' => 'books']);
        }

        return match (true) {
            $anything => Metric::summed($recorded),
            $anySaid => Metric::missing(
                Unavailable::NOBODY_RECORDED_IT,
                'A payment is recorded here without a document, so it is taken off nothing until a document or the books show it.',
                'سُجِّل هنا سداد بلا مستند، فلا يُنقص من المستحق شيء حتى يُظهره مستند أو تُظهره الدفاتر.',
            ),
            default => Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, 'No payment of this tax for this period is recorded here.', [], 'لا يوجد هنا سداد مسجَّل لهذه الضريبة عن هذه الفترة.'),
        };
    }

    private static function outstanding(Metric $due, Metric $paidFigure, MoneySum $paid, MoneySum $back, MoneySum $charged, MoneySum $removed, bool $anySaid): Metric
    {
        $owed = $due->money();

        if ($due->reason === Unavailable::NOT_PERMITTED) {
            // What is left of a figure this reader may not see is one they may not see either, and not one nobody knows.
            return $due;
        }

        if ($owed === null) {
            return Metric::unavailable(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'What is due for this period is not known, so what is still owed of it is not either.', [],
                'ما هو مستحق عن هذه الفترة غير معروف، فلا يُعرف ما بقي منه.',
            );
        }

        foreach ([$paid, $back, $charged, $removed] as $sum) {
            if (! $sum->isComplete()) {
                return Metric::summed($sum);
            }
        }

        $gone = $paidFigure->money();
        $anyPaid = $gone !== null;

        if ($gone !== null && $gone->currency !== $owed->currency) {
            // The books keep it in another currency than the return states it in.
            return Metric::missing(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'The books show it paid in another currency than what is due, so what is left is not known.',
                'تُظهره الدفاتر مسدَّداً بعملة غير عملة المستحق، فلا يُعرف ما بقي منه.',
            );
        }

        $left = $owed->plus($charged->total())->minus($gone ?? Money::zero($owed->currency))->minus($removed->total())->plus($back->total());

        // A return that was handed in states what is due. Everything else is somebody's estimate, and
        // so is a balance that takes silence for "nothing was paid".
        return match (true) {
            // Taken off in full, there is nothing left for a payment to have been of.
            $due->state === Metric::OK && $left->isZero() => Metric::ok($left),
            ! $anyPaid && $anySaid => Metric::estimated(
                $left, 'The payment recorded here has no document, so all that is due is shown as still owed.', [],
                'السداد المسجَّل هنا بلا مستند، فيظهر كامل المستحق على أنه لم يُسدَّد.',
            ),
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

    /** @param  list<LegalTaxPayment|LegalTaxRefundClaim|LegalTaxLiabilityEvent>  $rows */
    private static function theOneCurrencyOf(array $rows): ?string
    {
        $used = array_values(array_unique(array_map(
            static fn (LegalTaxPayment|LegalTaxRefundClaim|LegalTaxLiabilityEvent $row): string => (string) $row->currency_code, $rows,
        )));

        return count($used) === 1 ? $used[0] : null;
    }

    private static function sum(string $currency): MoneySum
    {
        return new MoneySum($currency, CurrencyConverter::make());
    }
}

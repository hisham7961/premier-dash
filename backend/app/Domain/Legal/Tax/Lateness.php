<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\LegalTaxPayment;
use Carbon\CarbonImmutable;

/**
 * One thing that was late on one tax for one period: the return, or the money.
 *
 * It says how late and on how much, from the register. What that costs is a rule's to say and is
 * asked of {@see LatenessCharge}.
 */
final readonly class Lateness
{
    /**
     * @param  string  $breach  one of {@see RuleOutcome::BREACHES}
     * @param  CarbonImmutable  $since  the day it was due
     * @param  CarbonImmutable  $until  the day it was done, or the day the question is about
     * @param  bool  $goesOn  nothing on record says that it was done
     * @param  Metric  $due  the whole of the tax for the period
     * @param  list<array{amount: Money, until: CarbonImmutable, unpaid: bool}>|Metric  $late  each part of the tax that was not paid by its day, or why that is not known
     */
    private function __construct(
        public string $breach,
        public CarbonImmutable $since,
        public CarbonImmutable $until,
        public bool $goesOn,
        public Metric $due,
        public array|Metric $late,
    ) {}

    /**
     * The return, or null where it was handed in by its day.
     *
     * @param  iterable<LegalTaxPayment>  $payments  as {@see self::ofThePayment()}
     */
    public static function ofTheReturn(string $dueOn, ?string $handedInOn, string $asOf, Metric $due, iterable $payments): ?self
    {
        $until = $handedInOn ?? $asOf;

        return $until <= $dueOn ? null : new self(
            RuleOutcome::LATE_FILING, CarbonImmutable::parse($dueOn), CarbonImmutable::parse($until), $handedInOn === null, $due, self::parts($due, $payments, $dueOn, $asOf),
        );
    }

    /**
     * The money, or null where all of it was paid by its day.
     *
     * @param  iterable<LegalTaxPayment>  $payments  the ones that stand, in the order they were made
     */
    public static function ofThePayment(string $dueOn, string $asOf, Metric $due, iterable $payments): ?self
    {
        $parts = $asOf <= $dueOn ? [] : self::parts($due, $payments, $dueOn, $asOf);

        if ($parts === []) {
            return null;
        }

        // Where it is not known what was paid late, it is not known to have stopped either.
        $goesOn = ! is_array($parts) || array_filter($parts, static fn (array $part): bool => $part['unpaid']) !== [];

        return new self(
            RuleOutcome::LATE_PAYMENT, CarbonImmutable::parse($dueOn),
            $goesOn ? CarbonImmutable::parse($asOf) : $parts[count($parts) - 1]['until'],
            $goesOn, $due, $parts,
        );
    }

    public function days(): int
    {
        return (int) $this->since->diffInDays($this->until);
    }

    /**
     * What was paid late, payment by payment, and what is not paid yet.
     *
     * A payment settles the tax in the order the payments were made. What was paid beyond what is
     * due was late for nothing. What an authority gave back is not the business paying late.
     *
     * @param  iterable<LegalTaxPayment>  $payments
     * @return list<array{amount: Money, until: CarbonImmutable, unpaid: bool}>|Metric
     */
    private static function parts(Metric $due, iterable $payments, string $dueOn, string $asOf): array|Metric
    {
        $left = $due->money();

        if (! $left instanceof Money) {
            return $due;
        }

        $parts = [];

        foreach ($payments as $payment) {
            $paid = new MoneySum($left->currency, CurrencyConverter::make());
            $paid->addMoney($payment->money(), $payment->paid_on, $payment->company_id);

            if (! $paid->isComplete()) {
                return Metric::summed($paid);
            }

            $counts = $paid->total()->compareTo($left) > 0 ? $left : $paid->total();
            $left = $left->minus($counts);

            if ($counts->isPositive() && $payment->paid_on->toDateString() > $dueOn) {
                $parts[] = ['amount' => $counts, 'until' => CarbonImmutable::parse($payment->paid_on->toDateString()), 'unpaid' => false];
            }
        }

        return $left->isPositive() ? [...$parts, ['amount' => $left, 'until' => CarbonImmutable::parse($asOf), 'unpaid' => true]] : $parts;
    }
}

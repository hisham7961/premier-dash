<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** So much of a hundred and so much besides for each order, payment or parcel, never under the least and never above the most. */
final readonly class Tariff
{
    public function __construct(public ?string $percent, public ?string $fixed, public string $currency, public ?string $least = null, public ?string $most = null) {}

    public function on(string $amount): Money
    {
        $fee = BigDecimal::of($amount)->multipliedBy($this->percent ?? '0')->withPointMovedLeft(2)->plus($this->fixed ?? '0');
        $fee = $this->least === null ? $fee : BigDecimal::max($fee, $this->least);

        return Money::of($this->most === null ? $fee : BigDecimal::min($fee, $this->most), $this->currency)->rounded();
    }

    /**
     * What was taken beside what was agreed. Another currency than the agreed one is left out where a fixed amount is part
     * of it, and one whose fee nobody told always. Less than half of the smallest coin at each is rounding and no difference.
     *
     * @param  iterable<Charge>  $charges
     */
    public function against(iterable $charges): Taken
    {
        [$agreed, $taken, $on, $number, $above, $out] = [Money::zero($this->currency), Money::zero($this->currency), BigDecimal::zero(), 0, [], []];

        foreach ($charges as $one) {
            if ($one->currency !== $this->currency || $one->taken === null) {
                $out[] = ['charge' => $one, 'why' => $one->taken === null ? 'fee_unknown' : Reckon::ANOTHER_CURRENCY];

                continue;
            }

            [$should, $was] = [$this->on($one->amount), Money::of($one->taken, $one->currency)];
            [$agreed, $taken, $on, $number] = [$agreed->plus($should), $taken->plus($was), $on->plus($one->amount), $number + 1];
            $more = $was->minus($should);

            // A provider rounds each fee in its own way: one of the smallest coin is not told.
            if ($more->abs()->amount->isGreaterThan(BigDecimal::one()->withPointMovedLeft(CurrencyPrecision::for($this->currency)))) {
                $above[] = ['charge' => $one, 'agreed' => $should, 'more' => $more];
            }
        }

        usort($above, static fn (array $a, array $b): int => $b['more']->abs()->amount->compareTo($a['more']->abs()->amount));

        return new Taken($agreed, $taken, $on, $number, $above, $out);
    }
}
